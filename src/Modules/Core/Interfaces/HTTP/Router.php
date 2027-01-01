<?php

declare(strict_types = 1);

namespace Modules\Core\Interfaces\HTTP;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Kernel\Contracts\KernelException;
use Modules\Core\Kernel\Contracts\RouterInterface;

/**
 * Router — scans action classes for #[Route] attributes and matches requests.
 *
 * Features:
 * - #[Route] attribute scanning over configured action directories
 * - path, method, name, handlerMethod support
 * - {param} and {param*} placeholders
 * - route-name → URL resolver for templates
 * - route cache (serialized) for production
 */
final class Router implements RouterInterface
{
    /** @var list<array{route: Route, action: class-string}> */
    private array $routes = [];

    /** @var array<string, list<array{route: Route, action: class-string}>> Routes indexed by exact path for conflict checks. */
    private array $routesByPath = [];

    /** @var array<string, list<array{route: Route, action: class-string}>> Static (placeholder-free) routes indexed by exact path. */
    private array $staticRoutesByPath = [];

    /** @var list<array{route: Route, action: class-string}> Parameterized routes, in registration order. */
    private array $patternRoutes = [];

    /** @var list<string> Directories to scan for action classes. */
    private readonly array $actionDirs;

    /** @var array<string, array{route: Route, action: class-string}> Cache of route-name → entry. */
    private array $nameIndex = [];

    /**
     * @param list<string> $actionDirs
     */
    public function __construct(
        array $actionDirs,
        private readonly bool $useCache = false,
        private readonly string $cacheFile = '',
        bool $discover = true,
    ) {
        $this->actionDirs = $discover
            ? array_values(array_filter($actionDirs, is_dir(...)))
            : $actionDirs;

        if ($discover) {
            $this->discover();
        }
    }

    /**
     * Build a Router from cached entries (see `DiscoveryCache::routes()`)
     * without rescanning — the warm path of the composition root.
     *
     * @param list<string>                                                                                                   $actionDirs
     * @param list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}> $entries
     */
    public static function fromEntries(array $actionDirs, array $entries): self
    {
        $router = new self($actionDirs, false, '', false);
        $router->hydrateFromCache($entries);

        return $router;
    }

    /**
     * The scan result as plain arrays — the shape `DiscoveryCache` stores
     * and `fromEntries()` rehydrates.
     *
     * @return list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}>
     */
    public function toEntries(): array
    {
        return array_map($this->entryToArray(...), $this->routes);
    }

    /**
     * Register a route manually (used for testing or explicit registration).
     *
     * A second route with the same path and a shared method is a programming
     * error: at equal specificity matching keeps the first entry, so the later
     * route would never run for that method. The check runs before the route
     * joins the list, so a refused registration leaves the router as it was.
     * Discovery and cache hydration both pass through here, so a collision
     * fails a cold and a warm boot alike.
     *
     * @param class-string $actionClass
     */
    public function register(Route $route, string $actionClass): void
    {
        foreach ($this->routesByPath[$route->path] ?? [] as $entry) {
            $shared = array_values(array_intersect(
                $this->methodsOf($route->method),
                $this->methodsOf($entry['route']->method),
            ));

            if ([] === $shared) {
                continue;
            }

            throw new KernelException(
                sprintf(
                    'Duplicate route %s %s: %s and %s both declare it.',
                    implode('|', $shared),
                    $route->path,
                    $entry['action'],
                    $actionClass,
                ),
                [
                    'method'  => implode('|', $shared),
                    'path'    => $route->path,
                    'action'  => $actionClass,
                    'claimed' => $entry['action'],
                ],
                'Keep one #[Route] per method and path: rename or remove one of the two declarations.',
            );
        }

        $entry = ['route' => $route, 'action' => $actionClass];
        $this->routes[] = $entry;
        $this->routesByPath[$route->path][] = $entry;

        if (str_contains($route->path, '{')) {
            $this->patternRoutes[] = $entry;
        } else {
            $this->staticRoutesByPath[$route->path][] = $entry;
        }

        if (null !== $route->name) {
            $this->nameIndex[$route->name] = $entry;
        }
    }

    /**
     * Match a request to a route.
     *
     * @return array{route: Route, action: class-string, params: array<string, string>, methodNotAllowed?: bool, redirect?: string}|null
     */
    public function match(Request $request): ?array
    {
        // Literal (placeholder-free) paths win over parameterized patterns:
        // /blog/feed.atom must match the feed route, not /blog/{slug}. Two
        // passes over the routes — first static paths, then patterns — and
        // inside the second pass the pattern with more literal segments wins.
        $match = $this->matchPass($request, true)
            ?? $this->matchPass($request, false);

        if (null !== $match) {
            return $match;
        }

        // Trailing-slash canonicalization: /blog/ is the same resource as
        // /blog, so a missed literal path ending in '/' (except the bare
        // root) is retried with the slash stripped. On a hit the match
        // carries a 'redirect' marker — the Kernel answers with a 301 to
        // the canonical URL (query string preserved).
        $path = $request->getPathInfo();

        if ('/' === $path || !str_ends_with($path, '/')) {
            return null;
        }

        $canonical = rtrim($path, '/');
        $request->setPathInfo($canonical);
        $match = $this->matchPass($request, true)
            ?? $this->matchPass($request, false);
        $request->setPathInfo($path);

        if (null === $match) {
            return null;
        }

        $query = http_build_query($request->getQueryParams());
        $match['redirect'] = '' === $query ? $canonical : $canonical . '?' . $query;

        return $match;
    }

    /**
     * Match a request against one class of routes (static or parameterized).
     * Static routes come from the exact-path index; the pattern pass walks only
     * the parameterized list.
     *
     * In the pattern pass the more specific pattern wins: a literal segment
     * beats a placeholder one. `/mark/presentations/{id}/slides/create` and
     * `/mark/presentations/{id}/slides/{slideId}` both match
     * `/mark/presentations/1/slides/create`, and only the first is the route the
     * panel serves. The scan order is the filesystem's, so "first registered"
     * is not an answer; equal specificity keeps the first one.
     *
     * @return array{route: Route, action: class-string, params: array<string, string>, methodNotAllowed?: bool, redirect?: string}|null
     */
    private function matchPass(Request $request, bool $staticOnly): ?array
    {
        $path = $request->getPathInfo();
        $method = $request->getMethod();

        $best = null;
        $bestScore = 0;
        $pathMatch = null;
        $methodMismatch = false;

        $entries = $staticOnly ? ($this->staticRoutesByPath[$path] ?? []) : $this->patternRoutes;

        foreach ($entries as $entry) {
            if ($staticOnly) {
                $params = [];
            } else {
                $params = $this->matchPath($entry['route']->path, $path);
                if (null === $params) {
                    continue;
                }
            }

            if (in_array($method, explode('|', $entry['route']->method), true)) {
                $score = $this->literalSegments($entry['route']->path);

                if (null === $best || $score > $bestScore) {
                    $best = [
                        'route'   => $entry['route'],
                        'action'  => $entry['action'],
                        'params'  => $params,
                    ];
                    $bestScore = $score;
                }

                continue;
            }

            // Path matched but method didn't — remember for 405
            $pathMatch ??= $entry;
            $methodMismatch = true;
        }

        if (null !== $best) {
            return $best;
        }

        if ($methodMismatch && null !== $pathMatch) {
            // Return special marker for 405
            return [
                'route'   => $pathMatch['route'],
                'action'  => $pathMatch['action'],
                'params'  => [],
                'methodNotAllowed' => true,
            ];
        }

        return null;
    }

    /**
     * Resolve a route name to a URL, substituting {param} placeholders.
     *
     * @param array<string, string> $params
     */
    public function url(string $name, array $params = []): string
    {
        $entry = $this->nameIndex[$name] ?? null;
        if (null === $entry) {
            throw new KernelException(
                "Unknown route name: {$name}",
                ['name' => $name],
                'Check the name passed to url() against the #[Route(name: ...)] attributes, or use hasRouteName() before building a link.',
            );
        }

        $url = $entry['route']->path;

        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', (string) $value, $url);
            $url = str_replace('{' . $key . '*}', (string) $value, $url);
        }

        // Remove any remaining unfilled placeholders
        return preg_replace('#\{[^}]+\}#', '', $url) ?? $url;
    }
    public function hasRouteName(string $name): bool
    {
        return isset($this->nameIndex[$name]);
    }

    /**
     * Does a GET route serve this exact path?
     *
     * Used by site-level text surfaces before they advertise a module's URL:
     * an installed module answers yes, a kernel-only tree answers no, and the
     * surface omits the link instead of teaching a crawler a 404.
     */
    public function hasPath(string $path): bool
    {
        foreach ($this->staticRoutesByPath[$path] ?? [] as $entry) {
            if (in_array(strtoupper($entry['route']->method), ['GET', '*'], true)) {
                return true;
            }
        }

        foreach ($this->patternRoutes as $entry) {
            if (!in_array(strtoupper($entry['route']->method), ['GET', '*'], true)) {
                continue;
            }

            if (null !== $this->matchPath($entry['route']->path, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The HTTP methods a route declares, normalized to upper case.
     *
     * @return list<string>
     */
    private function methodsOf(string $method): array
    {
        $methods = [];

        foreach (explode('|', $method) as $token) {
            $normalized = strtoupper(trim($token));

            if ('' !== $normalized) {
                $methods[] = $normalized;
            }
        }

        return $methods;
    }

    private function discover(): void
    {
        if ($this->useCache && '' !== $this->cacheFile && is_file($this->cacheFile)) {
            $cached = include $this->cacheFile;
            if (is_array($cached)) {
                /** @var list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}> $cached */
                $this->hydrateFromCache($cached);

                return;
            }
        }

        foreach ($this->actionDirs as $dir) {
            $this->scanDirectory($dir);
        }

        if ($this->useCache && '' !== $this->cacheFile) {
            $this->writeCache();
        }
    }

    private function scanDirectory(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }

            // A file that cannot declare a route is never loaded. This scan
            // used to class_exists() every class under the action dirs, which
            // made every class's PARENT a load-time dependency of ROUTING —
            // and $actionDirs is the whole of src/Modules, so its route-less
            // files are exactly the ones that must not be loaded: `modules/Blog`'s
            // GenerateImagesCommand and `modules/Outbox`'s ProcessOutboxCommand
            // extend symfony/console's Command, a DEV-only dependency (see
            // composer.json), and neither declares a route. Boot 19 caught it in
            // a vendor-less checkout of this very tree: `/` answered **500**
            // with `Class "Symfony\Component\Console\Command\Command" not found
            // in .../ServeCommand.php:24` — every request, kernel-only or not,
            // which is the opposite of the zero-dependency bootstrap this tree
            // documents. The kernel's own route-less commands that produced
            // that measurement are deleted as dead code; the guard is not,
            // because the module-level ones named above are its live case.
            if (!$this->mayDeclareRoute($file->getPathname())) {
                continue;
            }

            $class = $this->pathToClass($file->getPathname());
            if (null === $class || !class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            $attributes = $reflection->getAttributes(Route::class);

            foreach ($attributes as $attribute) {
                /** @var Route $route */
                $route = $attribute->newInstance();
                $this->register($route, $class);
            }
        }
    }

    /**
     * Could this file declare a #[Route]? Read as TEXT, before the class is
     * loaded — loading it is exactly what makes the class's parent a load-time
     * dependency of routing.
     *
     * Deliberately permissive in the miss direction: a docblock that merely
     * mentions #[Route] costs one reflection over a file that declares nothing,
     * while a filter that were too strict would silently drop a real route. The
     * attribute cannot be written without its token appearing in the source,
     * which is what makes the permissive reading safe. Same shape as
     * `MiddlewareRegistry`'s `str_contains($content, 'AsMiddleware')` and
     * `MarkdownBlockRegistry`'s `AsMarkdownBlock` — the two other discovery
     * scans in the kernel.
     */
    private function mayDeclareRoute(string $path): bool
    {
        $content = file_get_contents($path);

        return is_string($content) && 1 === preg_match('/#\[\s*\\\\?[A-Za-z\\\\]*Route\s*\(/', $content);
    }

    private function pathToClass(string $filePath): ?string
    {
        $relative = null;

        foreach ($this->actionDirs as $dir) {
            $dirReal = realpath($dir);
            $fileReal = realpath($filePath);

            if (false !== $dirReal && false !== $fileReal && str_starts_with($fileReal, $dirReal)) {
                $relative = substr($fileReal, strlen($dirReal) + 1);

                break;
            }
        }

        if (null === $relative) {
            return null;
        }

        $classPath = str_replace(['/', '.php'], ['\\', ''], $relative);

        return 'Modules\\' . $classPath;
    }

    /**
     * How many segments of a pattern are literal rather than a placeholder.
     * A higher count is the more specific pattern, so `.../slides/create` (four)
     * beats `.../slides/{slideId}` (three) whatever order the scan found them in.
     */
    private function literalSegments(string $pattern): int
    {
        $literal = 0;

        foreach (explode('/', $pattern) as $segment) {
            if ('' !== $segment && !str_contains($segment, '{')) {
                $literal++;
            }
        }

        return $literal;
    }

    /**
     * Match a route path pattern against a request path.
     *
     * @return array<string, string>|null
     */
    private function matchPath(string $pattern, string $path): ?array
    {
        if ($path === $pattern) {
            return [];
        }

        $regex = preg_replace_callback('#\{(\w+)(\*)?\}#', static fn (array $m): string => ($m[2] ?? '') === '*' ? '(?P<' . $m[1] . '>.+)' : '(?P<' . $m[1] . '>[^/]+)', $pattern);

        if (null === $regex) {
            return null;
        }

        if (1 !== preg_match('#^' . $regex . '$#', $path, $matches)) {
            return null;
        }

        return array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param list<array{path: string, method: string, name: ?string, handlerMethod: ?string, action: class-string}> $entries
     */
    private function hydrateFromCache(array $entries): void
    {
        foreach ($entries as $entry) {
            $route = new Route(
                $entry['path'],
                $entry['method'],
                $entry['name'],
                $entry['handlerMethod'],
            );
            $this->register($route, $entry['action']);
        }
    }

    /**
     * @param array{route: Route, action: class-string} $entry
     *
     * @return array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}
     */
    private function entryToArray(array $entry): array
    {
        $route = $entry['route'];

        return [
            'path'          => $route->path,
            'method'        => $route->method,
            'name'          => $route->name,
            'handlerMethod' => $route->handlerMethod,
            'action'        => $entry['action'],
        ];
    }

    private function writeCache(): void
    {
        $data = $this->toEntries();

        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }

        $export = var_export($data, true);
        file_put_contents(
            $this->cacheFile,
            "<?php\n// Route cache — generated by Router. Do not edit manually.\nreturn {$export};\n",
        );
    }
}
