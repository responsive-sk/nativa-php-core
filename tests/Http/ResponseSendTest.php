<?php

declare(strict_types = 1);

namespace Tests\Http;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ResponseSendTest — Response::send() puts its status, headers and cookies on
 * the wire through a real SAPI.
 *
 * Boot 113 moved the session cookie onto the Response and noted one gap it
 * did not close: tests inspected the response object and child processes, not
 * the headers a SAPI actually sends. This test boots the built-in PHP server
 * with a router that calls send() and reads the raw HTTP response, so the
 * status line, named headers and separate Set-Cookie lines are measured rather
 * than inferred.
 */
final class ResponseSendTest extends TestCase
{
    private string $tmpDir = '';

    /** @var resource|null */
    private $server = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-response-send-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        if ('' !== $this->tmpDir && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->tmpDir);
        }

        parent::tearDown();
    }

    #[Test]
    public function sendWritesTheStatusNamedHeadersAndEachCookieAsItsOwnHeader(): void
    {
        $port = $this->startServer();
        [$status, $headers, $body] = self::parse($this->rawGet($port, '/probe'));

        self::assertSame(201, $status);
        self::assertSame('text/plain; charset=UTF-8', $headers['content-type'][0] ?? null);
        self::assertSame('yes', $headers['x-probe'][0] ?? null);
        self::assertSame('probe-body', $body);
        self::assertSame(
            [
                'first=a%20b%2Fc; Expires=Tue, 01 Jan 2030 00:00:00 GMT; Path=/; Domain=example.test; Secure; HttpOnly; SameSite=Lax',
                'second=v2; Path=/mark; HttpOnly',
                'third=v3',
            ],
            $headers['set-cookie'] ?? [],
            'Each cookie must be a separate Set-Cookie header with its options formatted.',
        );
    }

    #[Test]
    public function aRedirectSendsItsStatusAndLocationThroughTheSapi(): void
    {
        $port = $this->startServer();
        [$status, $headers, $body] = self::parse($this->rawGet($port, '/redirect'));

        self::assertSame(302, $status);
        self::assertSame('/target', $headers['location'][0] ?? null);
        self::assertSame('', $body);
        self::assertArrayNotHasKey('set-cookie', $headers);
    }

    private function startServer(): int
    {
        $root = dirname(__DIR__, 2);
        $router = $this->tmpDir . '/router.php';
        $responseFile = $root . '/src/Modules/Core/Infrastructure/Http/Response.php';

        $script = <<<'PHP'
<?php
declare(strict_types = 1);
require __RESPONSE__;

if ('/redirect' === ($_SERVER['REQUEST_URI'] ?? '')) {
    \Modules\Core\Infrastructure\Http\Response::redirect('/target', 302)->send();

    return;
}

$response = new \Modules\Core\Infrastructure\Http\Response('probe-body', 201);
$response->setHeader('Content-Type', 'text/plain; charset=UTF-8');
$response->setHeader('X-Probe', 'yes');
$response->setCookie('first', 'a b/c', [
    'expires'  => 1893456000,
    'path'     => '/',
    'domain'   => 'example.test',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
$response->setCookie('second', 'v2', ['path' => '/mark', 'httponly' => true]);
$response->setCookie('third', 'v3', ['domain' => '', 'samesite' => '']);
$response->send();
PHP;
        file_put_contents($router, str_replace('__RESPONSE__', var_export($responseFile, true), $script));

        $probe = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

        if (false === $probe) {
            self::fail(sprintf('Could not reserve a loopback port: %s (%d).', $error, $errno));
        }

        $name = (string) stream_socket_get_name($probe, false);
        fclose($probe);

        $port = (int) substr($name, (int) strrpos($name, ':') + 1);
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
                1 => ['file', $this->tmpDir . '/server.out', 'w'],
                2 => ['file', $this->tmpDir . '/server.err', 'w'],
            ],
            $pipes,
            $this->tmpDir,
        );

        if (!is_resource($server)) {
            self::fail('Could not start the built-in PHP server for the Response::send() probe.');
        }

        $this->server = $server;

        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);

            if (is_resource($connection)) {
                fclose($connection);

                return $port;
            }

            usleep(20_000);
        }

        self::fail(
            'The built-in PHP server did not accept a connection within five seconds: '
            . trim((string) @file_get_contents($this->tmpDir . '/server.err')),
        );
    }

    private function rawGet(int $port, string $path): string
    {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $error, 5);

        if (!is_resource($socket)) {
            self::fail(sprintf('Could not connect to the built-in server: %s (%d).', $error, $errno));
        }

        stream_set_timeout($socket, 5);
        fwrite(
            $socket,
            'GET ' . $path . " HTTP/1.1\r\n"
            . 'Host: 127.0.0.1:' . $port . "\r\n"
            . "Connection: close\r\n\r\n",
        );
        $raw = stream_get_contents($socket);
        fclose($socket);

        if (!is_string($raw)) {
            self::fail('The built-in server returned no response.');
        }

        return $raw;
    }

    /**
     * @return array{int, array<string, list<string>>, string}
     */
    private static function parse(string $raw): array
    {
        $parts = explode("\r\n\r\n", $raw, 2);
        $lines = explode("\r\n", $parts[0]);
        $statusLine = array_shift($lines);

        self::assertSame(
            1,
            preg_match('/^HTTP\/\S+\s+(\d{3})/', (string) $statusLine, $matches),
            'The response must begin with an HTTP status line.',
        );

        $headers = [];

        foreach ($lines as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))][] = trim($value);
        }

        return [(int) ($matches[1] ?? 0), $headers, $parts[1] ?? ''];
    }
}
