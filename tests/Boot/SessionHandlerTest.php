<?php

declare(strict_types = 1);

namespace Tests\Boot;

use FilesystemIterator;
use Modules\Core\Infrastructure\Env;
use Modules\Core\Infrastructure\Session\FileSessionHandler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * SessionHandlerTest — the custom handler saves only a modified or resumed
 * session. A new empty session leaves no file, an unmodified resumed session
 * only touches its timestamp, and a modified session writes its data.
 *
 * The storage rules are pinned on the handler directly, and the PHP engine
 * wiring runs in child processes with a temporary APP_BASE_PATH, so the test
 * never touches the repository's storage/sessions/.
 */
final class SessionHandlerTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-session-handler-' . bin2hex(random_bytes(6));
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
    public function theBootTurnsOffPhpCookieAndCacheHeaders(): void
    {
        self::assertSame('0', ini_get('session.use_cookies'));
        self::assertSame('', ini_get('session.cache_limiter'));
        self::assertSame('1', ini_get('session.lazy_write'));
    }

    #[Test]
    public function theHandlerCreatesValidUniqueIds(): void
    {
        $handler = new FileSessionHandler($this->tmpDir . '/storage/sessions', 120);
        $first = $handler->create_sid();
        $second = $handler->create_sid();

        self::assertTrue(FileSessionHandler::isValidId($first));
        self::assertNotSame($first, $second);
    }

    #[Test]
    public function anUnmodifiedResumedSessionOnlyTouchesItsFile(): void
    {
        $handler = new FileSessionHandler($this->tmpDir . '/storage/sessions', 120);
        $id = str_repeat('a', 32);
        $file = FileSessionHandler::pathFor($this->tmpDir . '/storage/sessions', $id);
        file_put_contents($file, 'original-bytes');
        touch($file, time() - 120);
        clearstatcache();
        $before = filemtime($file);

        self::assertTrue($handler->updateTimestamp($id, serialize(['sample_marker' => 'sample_value'])));
        clearstatcache();

        self::assertSame('original-bytes', file_get_contents($file));
        self::assertGreaterThan($before, filemtime($file));
    }

    #[Test]
    public function aNewEmptySessionIsNotSavedAndModifiedDataIsWritten(): void
    {
        $handler = new FileSessionHandler($this->tmpDir . '/storage/sessions', 120);
        $emptyId = str_repeat('b', 32);
        $dataId = str_repeat('c', 32);

        self::assertTrue($handler->write($emptyId, serialize([])));
        self::assertFileDoesNotExist(FileSessionHandler::pathFor($this->tmpDir . '/storage/sessions', $emptyId));

        $payload = serialize(['sample_marker' => 'saved_value']);
        self::assertTrue($handler->write($dataId, $payload));
        self::assertSame(
            $payload,
            file_get_contents(FileSessionHandler::pathFor($this->tmpDir . '/storage/sessions', $dataId)),
        );
    }

    #[Test]
    public function theHandlerValidatesStoredIdsAndLifetime(): void
    {
        $dir = $this->tmpDir . '/storage/sessions';
        $handler = new FileSessionHandler($dir, 60);
        $id = str_repeat('d', 32);
        $file = FileSessionHandler::pathFor($dir, $id);
        file_put_contents($file, serialize(['sample_marker' => 'kept']));

        self::assertTrue($handler->validateId($id));
        self::assertFalse($handler->validateId(str_repeat('e', 32)));
        self::assertFalse($handler->validateId('sample id!'));

        touch($file, time() - 120);
        clearstatcache();

        self::assertFalse($handler->validateId($id));
    }

    #[Test]
    public function theHandlerGcRemovesOnlyExpiredSessionFiles(): void
    {
        $dir = $this->tmpDir . '/storage/sessions';
        $handler = new FileSessionHandler($dir, 60);
        $expired = $dir . '/sess_' . str_repeat('f', 32);
        $fresh = $dir . '/sess_' . str_repeat('g', 32);
        $other = $dir . '/keep.txt';
        file_put_contents($expired, 'a:0:{}');
        file_put_contents($fresh, 'a:0:{}');
        file_put_contents($other, 'keep');
        touch($expired, time() - 120);
        touch($other, time() - 120);
        clearstatcache();

        self::assertSame(1, $handler->gc(60));
        self::assertFileDoesNotExist($expired);
        self::assertFileExists($fresh);
        self::assertFileExists($other);
    }

    #[Test]
    public function phpLeavesNoFileForANewEmptySession(): void
    {
        $result = $this->boot(<<<'PHP'
$started = session_start();
$id = session_id();
session_write_close();
echo json_encode(['started' => $started, 'id' => $id]);
PHP);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertTrue($result['json']['started'] ?? false);
        $id = $result['json']['id'] ?? '';
        self::assertIsString($id);
        self::assertNotSame('', $id);
        self::assertFileDoesNotExist($this->sessionFile($id));
    }

    #[Test]
    public function phpSavesModifiedSessionData(): void
    {
        $result = $this->boot(<<<'PHP'
$started = session_start();
$id = session_id();
$_SESSION['sample_marker'] = 'saved_value';
session_write_close();
echo json_encode(['started' => $started, 'id' => $id]);
PHP);

        self::assertSame(0, $result['exit'], $result['stderr']);
        $id = $result['json']['id'] ?? '';
        self::assertIsString($id);
        $file = $this->sessionFile($id);
        self::assertFileExists($file);
        self::assertSame(
            ['sample_marker' => 'saved_value'],
            unserialize((string) file_get_contents($file)),
        );
    }

    #[Test]
    public function phpTouchesAnUnmodifiedResumedSession(): void
    {
        $id = str_repeat('h', 32);
        $file = $this->sessionFile($id);
        file_put_contents($file, serialize(['sample_marker' => 'kept_value']));
        touch($file, time() - 300);
        clearstatcache();
        $before = filemtime($file);

        $result = $this->boot(<<<'PHP'
$started = session_start();
$id = session_id();
$value = $_SESSION['sample_marker'] ?? null;
session_write_close();
echo json_encode(['started' => $started, 'id' => $id, 'value' => $value]);
PHP, $id, 3600);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertTrue($result['json']['started'] ?? false);
        self::assertSame($id, $result['json']['id'] ?? null);
        self::assertSame('kept_value', $result['json']['value'] ?? null);
        self::assertSame(serialize(['sample_marker' => 'kept_value']), file_get_contents($file));
        clearstatcache();
        self::assertGreaterThan($before, filemtime($file));
    }

    private function sessionFile(string $id): string
    {
        return $this->tmpDir . '/storage/sessions/sess_' . $id;
    }

    /**
     * @return array{exit: int, stdout: string, stderr: string, json: array<string, mixed>}
     */
    private function boot(string $body, ?string $sessionId = null, ?int $lifetime = null): array
    {
        $root = dirname(__DIR__, 2);
        $name = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        $script = $this->tmpDir . '/run-' . bin2hex(random_bytes(4)) . '.php';

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . 'define(' . var_export('APP_BASE_PATH', true) . ', ' . var_export($this->tmpDir, true) . ");\n";

        if (null !== $sessionId) {
            $code .= '$_COOKIE[' . var_export($name, true) . '] = ' . var_export($sessionId, true) . ";\n";
        }

        $code .= 'require ' . var_export($root . '/src/Modules/Core/Infrastructure/Env.php', true) . ";\n"
            . 'require ' . var_export($root . '/config/session.php', true) . ";\n"
            . $body . "\n";

        file_put_contents($script, $code);

        $environment = getenv();

        if (null !== $lifetime) {
            $environment['SESSION_LIFETIME'] = (string) $lifetime;
        }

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
