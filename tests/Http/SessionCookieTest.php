<?php

declare(strict_types = 1);

namespace Tests\Http;

use FilesystemIterator;
use Modules\Core\Infrastructure\Env;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * SessionCookieTest — the session cookie is attached to the Response, not
 * emitted by PHP, and session_cache_limiter adds no Cache-Control header.
 *
 * Each case boots the real config/session.php and Kernel in a child process
 * with a temporary APP_BASE_PATH, so the response cookie can be inspected
 * without headers already being sent by the test runner.
 */
final class SessionCookieTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-session-cookie-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir . '/storage/sessions', 0o775, true);
    }

    protected function tearDown(): void
    {
        if ('' !== $this->tmpDir) {
            self::removeTree($this->tmpDir);
        }

        parent::tearDown();
    }

    #[Test]
    public function anActiveSessionCookieTravelsOnTheResponse(): void
    {
        $result = $this->runKernel(<<<'PHP'
final class SessionCookieProbeAction
{
    public function handle(\Modules\Core\Infrastructure\Http\Request $request): \Modules\Core\Infrastructure\Http\Response
    {
        session_start();
        $_SESSION['sample_marker'] = 'sample_value';

        return \Modules\Core\Infrastructure\Http\Response::html('probe');
    }
}
PHP);

        self::assertSame(0, $result['exit'], $result['stderr']);
        $cookies = $result['json']['cookies'] ?? [];
        self::assertIsArray($cookies);
        self::assertCount(1, $cookies);
        $cookie = $cookies[0];
        self::assertIsArray($cookie);

        $name = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        self::assertSame($name, $cookie['name'] ?? null);
        self::assertSame($result['json']['id'] ?? null, $cookie['value'] ?? null);
        self::assertNotSame('', $cookie['value'] ?? null);

        $options = $cookie['options'] ?? [];
        self::assertIsArray($options);
        self::assertSame('/', $options['path'] ?? null);
        self::assertTrue($options['httponly'] ?? false);
        self::assertSame('Lax', $options['samesite'] ?? null);

        $headers = $result['json']['headers'] ?? [];
        self::assertIsArray($headers);
        self::assertArrayNotHasKey('Cache-Control', $headers);
    }

    #[Test]
    public function aDestroyedSessionClearsTheCookieOnTheResponse(): void
    {
        $id = str_repeat('e', 32);
        $cookieName = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        file_put_contents(
            $this->tmpDir . '/storage/sessions/sess_' . $id,
            serialize(['sample_marker' => 'sample_value']),
        );

        $result = $this->runKernel(<<<'PHP'
final class SessionCookieProbeAction
{
    public function handle(\Modules\Core\Infrastructure\Http\Request $request): \Modules\Core\Infrastructure\Http\Response
    {
        session_start();
        session_destroy();

        return \Modules\Core\Infrastructure\Http\Response::html('logged-out');
    }
}
PHP, ['cookie' => [$cookieName => $id]]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        $cookies = $result['json']['cookies'] ?? [];
        self::assertIsArray($cookies);
        self::assertCount(1, $cookies);
        $cookie = $cookies[0];
        self::assertIsArray($cookie);
        self::assertSame($cookieName, $cookie['name'] ?? null);
        self::assertSame('', $cookie['value'] ?? null);

        $options = $cookie['options'] ?? [];
        self::assertIsArray($options);
        self::assertLessThan(time(), $options['expires'] ?? 0);
    }

    #[Test]
    public function aRequestThatNeverStartsItsSessionCarriesNoCookie(): void
    {
        $id = str_repeat('f', 32);
        $cookieName = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        file_put_contents(
            $this->tmpDir . '/storage/sessions/sess_' . $id,
            serialize(['sample_marker' => 'sample_value']),
        );

        $result = $this->runKernel(<<<'PHP'
final class SessionCookieProbeAction
{
    public function handle(\Modules\Core\Infrastructure\Http\Request $request): \Modules\Core\Infrastructure\Http\Response
    {
        return \Modules\Core\Infrastructure\Http\Response::html('idle');
    }
}
PHP, ['cookie' => [$cookieName => $id]]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame([], $result['json']['cookies'] ?? null);
    }

    /**
     * @param array{cookie?: array<string, string>, body?: string} $setup
     *
     * @return array{exit: int, stdout: string, stderr: string, json: array<string, mixed>}
     */
    private function runKernel(string $probeCode, array $setup = []): array
    {
        $root = dirname(__DIR__, 2);
        $script = $this->tmpDir . '/kernel-' . bin2hex(random_bytes(4)) . '.php';

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . 'define(' . var_export('APP_BASE_PATH', true) . ', ' . var_export($this->tmpDir, true) . ");\n"
            . 'require ' . var_export($root . '/vendor/autoload.php', true) . ";\n"
            . 'require ' . var_export($root . '/src/Modules/Core/Infrastructure/Env.php', true) . ";\n";

        foreach ($setup['cookie'] ?? [] as $name => $value) {
            $code .= '$_COOKIE[' . var_export($name, true) . '] = ' . var_export($value, true) . ";\n";
        }

        $code .= 'require ' . var_export($root . '/config/session.php', true) . ";\n"
            . $probeCode . "\n"
            . '$router = \\Modules\\Core\\Interfaces\\HTTP\\Router::fromEntries([], [['
            . "'path' => '/probe', 'method' => 'GET', 'name' => 'probe', 'handlerMethod' => 'handle',"
            . " 'action' => 'SessionCookieProbeAction'"
            . ']]);' . "\n"
            . '$kernel = new \\Modules\\Core\\Interfaces\\HTTP\\Kernel($router, false);' . "\n"
            . '$response = $kernel->handle(\\Modules\\Core\\Infrastructure\\Http\\Request::create("GET", "/probe"));' . "\n"
            . 'echo json_encode(['
            . "'id' => session_id(), "
            . "'cookies' => \$response->getCookies(), "
            . "'headers' => \$response->getHeaders()"
            . ']);' . "\n";

        file_put_contents($script, $code);

        $process = proc_open(
            [PHP_BINARY, '-d', 'opcache.enable_cli=0', $script],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
        );

        if (!is_resource($process)) {
            self::fail('Could not start the PHP child process for the session cookie test.');
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $decoded = json_decode(trim(is_string($stdout) ? $stdout : ''), true);

        return [
            'exit' => $exit,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
            'json' => is_array($decoded) ? $decoded : [],
        ];
    }

    private static function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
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

        @rmdir($directory);
    }
}
