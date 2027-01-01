<?php

declare(strict_types = 1);

namespace Tests\Http;

use FilesystemIterator;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\Router;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * RouterTest: route cache, trailing-slash canonicalization and the 405 marker.
 *
 * The cache file lives in a temporary directory removed in tearDown(). No
 * production source changed for these paths; the cases only drive the router
 * through `fromEntries()`, `register()` and a temporary action directory.
 */
final class RouterTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-router-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->tmpDir, 0o775, true));
    }

    protected function tearDown(): void
    {
        if ('' !== $this->tmpDir && is_dir($this->tmpDir)) {
            $this->removeTree($this->tmpDir);
        }

        parent::tearDown();
    }

    #[Test]
    public function writeCacheCreatesTheMissingDirectoryAndTheCacheFile(): void
    {
        $actions = $this->tmpDir . '/actions';
        self::assertTrue(mkdir($actions));

        $cache = $this->tmpDir . '/nested/routes.php';
        $router = new Router([$actions], true, $cache);

        self::assertFileExists($cache);
        self::assertSame([], $router->toEntries());

        $cached = include $cache;

        self::assertIsArray($cached);
        self::assertSame([], $cached);
    }

    #[Test]
    public function aCachedArrayHydratesTheRoutes(): void
    {
        $cache = $this->tmpDir . '/routes.php';
        $entries = [[
            'path'          => '/cached',
            'method'        => 'GET',
            'name'          => 'cached.route',
            'handlerMethod' => null,
            'action'        => Router::class,
        ]];
        file_put_contents($cache, '<?php return ' . var_export($entries, true) . ";\n");

        $router = new Router([], true, $cache);

        self::assertTrue($router->hasRouteName('cached.route'));

        $match = $router->match(Request::create('GET', '/cached'));

        self::assertNotNull($match);
        self::assertSame(Router::class, $match['action']);
        self::assertSame([], $match['params']);
    }

    #[Test]
    public function aNonArrayCacheFallsBackToAScanAndIsRewritten(): void
    {
        $actions = $this->tmpDir . '/actions';
        self::assertTrue(mkdir($actions));

        $cache = $this->tmpDir . '/routes.php';
        file_put_contents($cache, "<?php return 'junk';\n");

        $router = new Router([$actions], true, $cache);

        self::assertSame([], $router->toEntries());

        $rewritten = include $cache;

        self::assertIsArray($rewritten);
        self::assertSame([], $rewritten);
    }

    #[Test]
    public function trailingSlashesRedirectToTheCanonicalPath(): void
    {
        $router = Router::fromEntries([], [
            [
                'path'          => '/plain',
                'method'        => 'GET',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Router::class,
            ],
            [
                'path'          => '/items/{id}',
                'method'        => 'GET',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Request::class,
            ],
        ]);

        $request = Request::create('GET', '/plain/');
        $match = $router->match($request);

        self::assertNotNull($match);
        self::assertSame('/plain', $match['redirect'] ?? null);
        self::assertSame('/plain', $match['route']->path);
        self::assertSame('/plain/', $request->getPathInfo());

        $withQuery = $router->match(Request::create('GET', '/plain/', ['q' => '2']));

        self::assertNotNull($withQuery);
        self::assertSame('/plain?q=2', $withQuery['redirect'] ?? null);

        $param = $router->match(Request::create('GET', '/items/7/'));

        self::assertNotNull($param);
        self::assertSame('/items/7', $param['redirect'] ?? null);
        self::assertSame(['id' => '7'], $param['params']);

        $paramQuery = $router->match(Request::create('GET', '/items/7/', ['a' => 'b']));

        self::assertNotNull($paramQuery);
        self::assertSame('/items/7?a=b', $paramQuery['redirect'] ?? null);

        self::assertNull($router->match(Request::create('GET', '/missing/')));
        self::assertNull($router->match(Request::create('GET', '/')));
        self::assertNull($router->match(Request::create('GET', '/other')));
    }

    #[Test]
    public function aSymlinkedActionOutsideTheActionDirectoryIsIgnored(): void
    {
        $actions = $this->tmpDir . '/actions';
        self::assertTrue(mkdir($actions));

        $outside = $this->tmpDir . '/OutsideAction.php';
        file_put_contents($outside, "<?php\n// #[Route('/outside')]\n");

        if (!@symlink($outside, $actions . '/LinkedAction.php')) {
            self::markTestSkipped('symlinks are not available here.');
        }

        $router = new Router([$actions]);

        self::assertSame([], $router->toEntries());
    }

    #[Test]
    public function aMethodMismatchReportsTheMatchedRoute(): void
    {
        $router = Router::fromEntries([], [
            [
                'path'          => '/submit',
                'method'        => 'POST',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Router::class,
            ],
            [
                'path'          => '/entry/{id}',
                'method'        => 'POST',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Request::class,
            ],
        ]);

        $static = $router->match(Request::create('GET', '/submit'));

        self::assertNotNull($static);
        self::assertTrue($static['methodNotAllowed'] ?? false);
        self::assertSame([], $static['params']);
        self::assertSame('/submit', $static['route']->path);

        $param = $router->match(Request::create('GET', '/entry/9'));

        self::assertNotNull($param);
        self::assertTrue($param['methodNotAllowed'] ?? false);
        self::assertSame([], $param['params']);
        self::assertSame('/entry/{id}', $param['route']->path);
    }

    #[Test]
    public function warmAndColdRoutersMatchTheSameRequests(): void
    {
        $entries = [
            ['path' => '/literal', 'method' => 'GET', 'name' => 'literal', 'handlerMethod' => null, 'action' => Router::class],
            ['path' => '/items/special', 'method' => 'GET', 'name' => null, 'handlerMethod' => null, 'action' => Router::class],
            ['path' => '/items/{id}', 'method' => 'GET', 'name' => null, 'handlerMethod' => null, 'action' => Request::class],
            ['path' => '/submit', 'method' => 'POST', 'name' => null, 'handlerMethod' => null, 'action' => Router::class],
            ['path' => '/entry/{id}', 'method' => 'POST', 'name' => null, 'handlerMethod' => null, 'action' => Request::class],
        ];

        $cold = new Router([], discover: false);

        foreach ($entries as $entry) {
            $cold->register(
                new Route($entry['path'], $entry['method'], $entry['name'], $entry['handlerMethod']),
                $entry['action'],
            );
        }

        $warm = Router::fromEntries([], $entries);
        $requests = [
            Request::create('GET', '/literal'),
            Request::create('GET', '/items/special'),
            Request::create('GET', '/items/7'),
            Request::create('GET', '/submit'),
            Request::create('GET', '/entry/9'),
            Request::create('GET', '/literal/'),
            Request::create('GET', '/items/7/', ['q' => '2']),
            Request::create('GET', '/missing'),
        ];

        foreach ($requests as $request) {
            self::assertSame(
                $this->comparableMatch($cold->match($request)),
                $this->comparableMatch($warm->match($request)),
                'Warm and cold routers must agree on ' . $request->getMethod() . ' ' . $request->getPathInfo(),
            );
        }
    }

    #[Test]
    public function hasPathAnswersForStaticAndPatternRoutes(): void
    {
        $router = Router::fromEntries([], [
            [
                'path'          => '/plain',
                'method'        => 'GET',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Router::class,
            ],
            [
                'path'          => '/items/{id}',
                'method'        => 'GET',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Request::class,
            ],
            [
                'path'          => '/admin/{id}',
                'method'        => 'POST',
                'name'          => null,
                'handlerMethod' => null,
                'action'        => Router::class,
            ],
        ]);

        self::assertTrue($router->hasPath('/plain'));
        self::assertTrue($router->hasPath('/items/7'));
        self::assertTrue($router->hasPath('/items/{id}'));
        self::assertFalse($router->hasPath('/admin/7'));
        self::assertFalse($router->hasPath('/missing'));
    }

    #[Test]
    public function aRegexFailureFallsBackToNoMatch(): void
    {
        $router = Router::fromEntries([], []);
        $matchPath = new \ReflectionMethod($router, 'matchPath');
        $previous = ini_get('pcre.backtrack_limit');
        $result = null;

        // @mago-expect lint:no-ini-set
        ini_set('pcre.backtrack_limit', '1');

        try {
            $result = $matchPath->invoke($router, '/entry/{id}', '/entry/9');
        } finally {
            // @mago-expect lint:no-ini-set
            ini_set('pcre.backtrack_limit', false === $previous ? '1000000' : $previous);
        }

        self::assertNull($result);
    }

    /**
     * @param array{route: Route, action: class-string, params: array<string, string>, methodNotAllowed?: bool, redirect?: string}|null $match
     *
     * @return array{action: class-string, params: array<string, string>, path: string, methodNotAllowed: bool, redirect: string|null}|null
     */
    private function comparableMatch(?array $match): ?array
    {
        if (null === $match) {
            return null;
        }

        return [
            'action'          => $match['action'],
            'params'          => $match['params'],
            'path'            => $match['route']->path,
            'methodNotAllowed' => $match['methodNotAllowed'] ?? false,
            'redirect'        => $match['redirect'] ?? null,
        ];
    }

    private function removeTree(string $path): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }

            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($path);
    }
}
