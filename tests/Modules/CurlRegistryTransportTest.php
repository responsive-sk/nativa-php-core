<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\CurlRegistryTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * CurlRegistryTransportTest — the transport's policy checks, redirects, limits
 * and HTTP failures against a local loopback server started with php -S.
 */
final class CurlRegistryTransportTest extends TestCase
{
    #[Test]
    #[DataProvider('refusedUrls')]
    public function refusesUrlsOutsideThePolicy(string $url): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Registry URL must use HTTPS');

        (new CurlRegistryTransport())->get($url, 1024);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedUrls(): iterable
    {
        yield 'plain HTTP outside localhost' => ['http://example.test/registry.json'];

        yield 'file scheme'                  => ['file:///tmp/registry.json'];

        yield 'credentials in URL'           => ['https://user:pass@example.test/registry.json'];

        yield 'missing host'                 => ['https:///registry.json'];
    }

    #[Test]
    public function getFollowsRedirectsAndReportsFailures(): void
    {
        [$server, $base, $router] = self::startServer();
        $transport = new CurlRegistryTransport(connectTimeout: 1, timeout: 2);

        set_error_handler(static fn (int $severity, string $message): bool => $severity === E_DEPRECATED
            && str_contains($message, 'curl_close'));

        try {
            self::assertSame('registry-body', $transport->get($base . '/ok', 100));
            self::assertSame('registry-body', $transport->get($base . '/redirect', 100));

            self::assertRefuses(
                fn () => $transport->get($base . '/large', 10),
                'exceeds 10 bytes',
            );
            self::assertRefuses(
                fn () => $transport->get($base . '/error500', 100),
                'HTTP 500',
            );
            self::assertRefuses(
                fn () => $transport->get($base . '/no-location', 100),
                'no location',
            );
            self::assertRefuses(
                fn () => $transport->get($base . '/external', 100),
                'must use HTTPS',
            );
            self::assertRefuses(
                fn () => $transport->get($base . '/loop', 100),
                'too many times',
            );
            self::assertRefuses(
                fn () => $transport->get('http://127.0.0.1:1/closed', 100),
                'Registry request failed',
            );
            self::assertRefuses(
                fn () => $transport->get('https://127.0.0.1:1/closed', 100),
                'Registry request failed',
            );
        } finally {
            restore_error_handler();
            proc_terminate($server);
            proc_close($server);
            @unlink($router);
        }
    }

    private static function assertRefuses(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException containing: ' . $message);
        } catch (RuntimeException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    /**
     * @return array{resource, string, string}
     */
    private static function startServer(): array
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

        if (false === $probe) {
            self::fail(sprintf('Could not reserve a loopback port: %s (%d).', $error, $errno));
        }

        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        $port = (int) substr($name, (int) strrpos($name, ':') + 1);
        $router = sys_get_temp_dir() . '/nativa-curl-router-' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($router, <<<'PHP'
<?php

declare(strict_types = 1);

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$host = (string) ($_SERVER['HTTP_HOST'] ?? '127.0.0.1');

switch ($path) {
    case '/ok':
        header('Content-Type: text/plain');
        echo 'registry-body';
        break;
    case '/redirect':
        header('Location: http://' . $host . '/ok', true, 302);
        break;
    case '/loop':
        header('Location: http://' . $host . '/loop', true, 302);
        break;
    case '/no-location':
        http_response_code(302);
        break;
    case '/external':
        header('Location: http://example.test/registry.json', true, 302);
        break;
    case '/error500':
        http_response_code(500);
        echo 'server-error';
        break;
    case '/large':
        echo str_repeat('x', 200);
        break;
    default:
        http_response_code(404);
        echo 'missing';
}
PHP);

        $server = proc_open(
            [
                PHP_BINARY,
                '-d',
                'opcache.enable_cli=0',
                '-S',
                '127.0.0.1:' . $port,
                $router,
            ],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ],
            $pipes,
        );

        if (!is_resource($server)) {
            @unlink($router);
            self::fail('Could not start the loopback registry server with php -S.');
        }

        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);

            if (is_resource($connection)) {
                fclose($connection);

                return [$server, 'http://127.0.0.1:' . $port, $router];
            }

            usleep(20_000);
        }

        proc_terminate($server);
        proc_close($server);
        @unlink($router);
        self::fail('The loopback registry server did not accept a connection within five seconds.');
    }
}
