<?php

declare(strict_types = 1);

namespace Tests\Boot;

use FilesystemIterator;
use Modules\Core\Infrastructure\Env;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * SessionStrictIdTest — an inbound session ID is checked against the store.
 *
 * `config/session.php` pins `session.use_strict_mode` to `1` and, before PHP
 * opens the session, refuses an unknown or malformed cookie and removes an
 * expired session file. PHP's native file handler checks that the file exists
 * but not how old it is, so a file GC has not yet removed could still resume.
 *
 * Every boot runs in a child PHP process with its own APP_BASE_PATH and a short
 * SESSION_LIFETIME, so the test never touches the repository's storage/sessions/.
 */
final class SessionStrictIdTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-session-strict-id-' . bin2hex(random_bytes(6));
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
    public function theBootPinsStrictMode(): void
    {
        self::assertSame('1', ini_get('session.use_strict_mode'));
    }

    #[Test]
    public function aStoredSessionWithinItsLifetimeIsResumed(): void
    {
        $id = str_repeat('a', 32);
        $file = $this->sessionFile($id);
        file_put_contents($file, serialize(['sample_marker' => 'sample_value']));

        $result = $this->boot($id, 60);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('kept', $result['cookie']);
        self::assertTrue($result['started']);
        self::assertSame($id, $result['id']);
        self::assertSame('sample_value', $result['value']);
        self::assertFileExists($file);
    }

    #[Test]
    public function anExpiredSessionIsRemovedAndReplaced(): void
    {
        $id = str_repeat('b', 32);
        $file = $this->sessionFile($id);
        file_put_contents($file, serialize(['sample_marker' => 'stale_value']));
        touch($file, time() - 120);

        $result = $this->boot($id, 60);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('cleared', $result['cookie']);
        self::assertTrue($result['started']);
        self::assertNotSame($id, $result['id']);
        self::assertNull($result['value']);
        self::assertFileDoesNotExist($file);
    }

    #[Test]
    public function anUnknownSessionIdIsClearedAndReplaced(): void
    {
        $id = str_repeat('c', 32);

        $result = $this->boot($id, 60);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('cleared', $result['cookie']);
        self::assertTrue($result['started']);
        self::assertNotSame($id, $result['id']);
        self::assertNull($result['value']);
        self::assertFileDoesNotExist($this->sessionFile($id));
    }

    #[Test]
    public function aMalformedSessionIdIsClearedAndReplaced(): void
    {
        $id = 'sample id!';

        $result = $this->boot($id, 60);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('cleared', $result['cookie']);
        self::assertTrue($result['started']);
        self::assertNotSame($id, $result['id']);
        self::assertNull($result['value']);
        self::assertFileDoesNotExist($this->sessionFile($id));
    }

    private function sessionFile(string $id): string
    {
        return $this->tmpDir . '/storage/sessions/sess_' . $id;
    }

    /**
     * @return array{exit: int, stdout: string, stderr: string, cookie: string, started: bool, id: string, value: mixed}
     */
    private function boot(string $sessionId, int $lifetime): array
    {
        $root = dirname(__DIR__, 2);
        $name = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        $script = $this->tmpDir . '/boot-' . bin2hex(random_bytes(4)) . '.php';
        $sessionFile = $this->sessionFile($sessionId);

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . 'define(' . var_export('APP_BASE_PATH', true) . ', ' . var_export($this->tmpDir, true) . ");\n"
            . '$_COOKIE[' . var_export($name, true) . '] = ' . var_export($sessionId, true) . ";\n"
            . 'require ' . var_export($root . '/src/Modules/Core/Infrastructure/Env.php', true) . ";\n"
            . 'require ' . var_export($root . '/config/session.php', true) . ";\n"
            . '$cookie = isset($_COOKIE[' . var_export($name, true) . "]) ? 'kept' : 'cleared';\n"
            . "\$started = session_start();\n"
            . "\$id = session_id();\n"
            . "\$value = \$_SESSION['sample_marker'] ?? null;\n"
            . "session_write_close();\n"
            . 'echo json_encode(['
            . "'cookie' => \$cookie, "
            . "'started' => \$started, "
            . "'id' => \$id, "
            . "'value' => \$value, "
            . "'old_file' => is_file(" . var_export($sessionFile, true) . ')'
            . ']);' . "\n";

        file_put_contents($script, $code);

        $environment = getenv();
        $environment['SESSION_LIFETIME'] = (string) $lifetime;

        $process = proc_open(
            [PHP_BINARY, '-d', 'opcache.enable_cli=0', $script],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
            $environment,
        );

        if (!is_resource($process)) {
            self::fail('Could not start the PHP child process for config/session.php.');
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $decoded = json_decode(trim(is_string($stdout) ? $stdout : ''), true);
        $output = is_array($decoded) ? $decoded : [];

        return [
            'exit' => $exit,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
            'cookie' => is_string($output['cookie'] ?? null) ? $output['cookie'] : '',
            'started' => true === ($output['started'] ?? null),
            'id' => is_string($output['id'] ?? null) ? $output['id'] : '',
            'value' => $output['value'] ?? null,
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
