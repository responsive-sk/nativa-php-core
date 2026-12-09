<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Domain\DiscoverySpec;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Actions\DiscoveryManifestAction;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DiscoveryManifestTest — the machine-readable answer to "what can an agent
 * reach on this origin?".
 *
 * The tree ships no MCP server or agent skill, so the manifest's entry list is
 * empty. What is asserted here is that the document is still a valid one, that
 * both the ARD path and its predecessor answer with the same bytes, and that
 * the shell points at the canonical one.
 */
final class DiscoveryManifestTest extends TestCase
{
    #[Test]
    public function theArdManifestIsValidJsonWithAnEmptyEntryList(): void
    {
        $response = self::handle(DiscoveryManifestAction::ARD_PATH);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeader('Content-Type'));
        self::assertSame('public, max-age=3600', $response->getHeader('Cache-Control'));

        $manifest = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame(DiscoverySpec::AiCatalog->value, $manifest['specVersion']);
        self::assertSame([], $manifest['entries'], 'The tree offers no agentic resource; an invented entry would be a lie.');

        $host = $manifest['host'];

        self::assertIsArray($host);
        self::assertArrayHasKey('displayName', $host);
        self::assertIsString($host['displayName']);
        self::assertNotSame('', $host['displayName']);
    }

    #[Test]
    public function theAiCatalogPredecessorServesTheSameDocument(): void
    {
        $ard = self::handle(DiscoveryManifestAction::ARD_PATH);
        $catalog = self::handle(DiscoveryManifestAction::AI_CATALOG_PATH);

        self::assertSame($ard->getContent(), $catalog->getContent(), 'One manifest, two names; the bytes must not drift.');
        self::assertSame(
            'application/ai-catalog+json; charset=utf-8',
            $catalog->getHeader('Content-Type'),
            'The predecessor path keeps the media type its spec names.',
        );
    }

    /**
     * The regression this pins: `php -S -t public` answers a missing file from
     * the front controller only while no real directory shadows it. A Chrome
     * DevTools workspace file used to be tracked as
     * `public/.well-known/appspecific/com.chrome.devtools.json`, so the built-in
     * server answered both discovery paths with its own 404 and an agent
     * auditing a checkout found no catalog to validate. The file is ignored
     * now; this test keeps the router start honest for a checkout where the
     * browser has written the directory back.
     */
    #[Test]
    public function theDevServerAnswersTheWellKnownPaths(): void
    {
        $server = self::startDevServer();

        try {
            foreach ([
                DiscoveryManifestAction::ARD_PATH => 'application/json',
                DiscoveryManifestAction::AI_CATALOG_PATH => 'application/ai-catalog+json',
            ] as $path => $mediaType) {
                [$status, $headers, $body] = self::get(self::$devUrl . $path);

                self::assertSame(200, $status, 'The dev server must answer ' . $path . '.');
                self::assertStringContainsString($mediaType, strtolower($headers));

                $manifest = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

                self::assertIsArray($manifest);
                self::assertSame(
                    [],
                    $manifest['entries'] ?? null,
                    'The path a dev origin answers is the manifest, not the server\'s 404.',
                );
            }
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    #[Test]
    public function theRouterServesBothWellKnownPaths(): void
    {
        $router = new Router([APP_BASE_PATH . '/src/Modules']);

        self::assertTrue($router->hasPath(DiscoveryManifestAction::ARD_PATH));
        self::assertTrue($router->hasPath(DiscoveryManifestAction::AI_CATALOG_PATH));
    }

    #[Test]
    public function thePublicShellPointsAtTheArdManifest(): void
    {
        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        self::assertStringContainsString(
            '<link rel="ard" href="' . DiscoveryManifestAction::ARD_PATH . '">',
            $html,
            'An agent reading the page needs the same pointer robots.txt carries.',
        );
    }

    private static function handle(string $path): \Modules\Core\Infrastructure\Http\Response
    {
        return (new DiscoveryManifestAction())->handle(Request::create('GET', $path));
    }

    private static string $devUrl = '';

    /**
     * The real `php -S` the tree documents, started with the router `make dev`
     * uses. A subprocess rather than an in-process call, because the defect was
     * in the server's own path resolution and no in-process test can see it.
     *
     * @return resource
     */
    private static function startDevServer()
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

        if (false === $probe) {
            self::fail(sprintf('Could not reserve a loopback port: %s (%d).', $error, $errno));
        }

        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        $port = (int) substr($name, (int) strrpos($name, ':') + 1);
        $root = dirname(__DIR__, 2);

        $server = proc_open(
            [
                PHP_BINARY,
                '-d',
                'opcache.enable_cli=0',
                '-S',
                '127.0.0.1:' . $port,
                '-t',
                'public',
                'bin/dev/dev-server-router.php',
            ],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ],
            $pipes,
            $root,
        );

        if (!is_resource($server)) {
            self::fail('Could not start the dev server with php -S.');
        }

        self::$devUrl = 'http://127.0.0.1:' . $port;

        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);

            if (is_resource($connection)) {
                fclose($connection);

                return $server;
            }

            usleep(20_000);
        }

        self::fail('The dev server did not accept a connection within five seconds.');
    }

    /**
     * @return array{int, string, string}
     */
    private static function get(string $url): array
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
        $body = file_get_contents($url, false, $context);
        $headers = implode("\n", $http_response_header);

        if (!is_string($body)) {
            self::fail('No response from ' . $url . '.');
        }

        preg_match('#^HTTP/\S+\s+(\d{3})#', $headers, $matches);

        return [(int) ($matches[1] ?? 0), $headers, $body];
    }
}
