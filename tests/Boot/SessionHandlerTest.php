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
use Tests\Support\Fakes\SessionIni;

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
    public function phpCreatesIdsFromTheFiveBitAlphabetAndConfiguredLength(): void
    {
        $result = $this->boot(<<<'PHP'
$started = session_start();
$id = session_id();
session_write_close();
echo json_encode(['started' => $started, 'id' => $id]);
PHP, ini: [
            'session.sid_bits_per_character' => 5,
            'session.sid_length' => 22,
        ]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertTrue($result['json']['started'] ?? false);
        $id = $result['json']['id'] ?? '';
        self::assertIsString($id);
        self::assertSame(22, strlen($id));
        self::assertMatchesRegularExpression('/^[0-9a-v]{22}$/', $id);
    }

    #[Test]
    public function phpCreatesIdsFromTheSixBitAlphabetAndConfiguredLength(): void
    {
        $result = $this->boot(<<<'PHP'
$started = session_start();
$id = session_id();
session_write_close();
echo json_encode(['started' => $started, 'id' => $id]);
PHP, ini: [
            'session.sid_bits_per_character' => 6,
            'session.sid_length' => 256,
        ]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertTrue($result['json']['started'] ?? false);
        $id = $result['json']['id'] ?? '';
        self::assertIsString($id);
        self::assertSame(256, strlen($id));
        self::assertMatchesRegularExpression('/^[0-9a-zA-Z,-]{256}$/', $id);
    }

    #[Test]
    public function createSidFallsBackToA32CharacterHexIdForOutOfRangeSettings(): void
    {
        $configured = $this->createSidUnderIni([
            'session.sid_bits_per_character' => '4',
            'session.sid_length' => '40',
        ]);

        self::assertSame(0, $configured['exit'], $configured['stderr']);
        $configuredId = $configured['json']['id'] ?? '';
        self::assertIsString($configuredId);
        self::assertSame(40, strlen($configuredId), 'the faked ini_get must reach the handler');
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $configuredId);

        foreach (['0', '21', '257', '300'] as $length) {
            $result = $this->createSidUnderIni([
                'session.sid_bits_per_character' => '9',
                'session.sid_length' => $length,
            ]);

            self::assertSame(0, $result['exit'], $result['stderr']);
            $id = $result['json']['id'] ?? '';
            self::assertIsString($id);
            self::assertSame(32, strlen($id), 'sid_length ' . $length . ' must use the 32 character fallback');
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
            self::assertTrue($result['json']['valid'] ?? false, 'the fallback ID must pass isValidId()');
        }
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

    #[Test]
    public function createSidFollowsTheConfiguredAlphabetsAndLengthFallback(): void
    {
        $handler = new FileSessionHandler($this->tmpDir . '/storage/sessions', 120);

        $five = SessionIni::with(
            ['session.sid_length' => '22', 'session.sid_bits_per_character' => '5'],
            $handler->create_sid(...),
        );
        $six = SessionIni::with(
            ['session.sid_length' => '22', 'session.sid_bits_per_character' => '6'],
            $handler->create_sid(...),
        );
        $fallback = SessionIni::with(
            ['session.sid_length' => '10', 'session.sid_bits_per_character' => '4'],
            $handler->create_sid(...),
        );

        self::assertSame(22, strlen($five));
        self::assertMatchesRegularExpression('/^[0-9a-v]{22}$/', $five);
        self::assertSame(22, strlen($six));
        self::assertMatchesRegularExpression('/^[0-9a-zA-Z,-]{22}$/', $six);
        self::assertSame(32, strlen($fallback));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $fallback);
    }

    #[Test]
    public function theConstructorReadsTheDefaultLifetimeFromIni(): void
    {
        $dir = $this->tmpDir . '/storage/sessions';
        $handler = new FileSessionHandler($dir);
        $id = str_repeat('j', 32);
        file_put_contents(FileSessionHandler::pathFor($dir, $id), 'a:0:{}');

        self::assertTrue($handler->validateId($id));
    }

    #[Test]
    public function openCreatesAMissingSessionDirectory(): void
    {
        $dir = $this->tmpDir . '/fresh/sessions';
        $handler = new FileSessionHandler($dir, 60);

        self::assertTrue($handler->open('', 'sess'));
        self::assertDirectoryExists($dir);
    }

    #[Test]
    public function gcOnAMissingDirectoryRemovesNothing(): void
    {
        $handler = new FileSessionHandler($this->tmpDir . '/gone/sessions', 60);

        self::assertSame(0, $handler->gc(60));
    }

    #[Test]
    public function updateTimestampWritesWhenNoFileExistsYet(): void
    {
        $dir = $this->tmpDir . '/storage/sessions';
        $handler = new FileSessionHandler($dir, 120);
        $id = str_repeat('k', 32);
        $payload = serialize(['sample_marker' => 'created']);

        self::assertTrue($handler->updateTimestamp($id, $payload));
        self::assertSame($payload, file_get_contents(FileSessionHandler::pathFor($dir, $id)));
    }

    private function sessionFile(string $id): string
    {
        return $this->tmpDir . '/storage/sessions/sess_' . $id;
    }

    /**
     * @param array<string, string|int> $ini
     *
     * @return array{exit: int, stdout: string, stderr: string, json: array<string, mixed>}
     */
    private function boot(string $body, ?string $sessionId = null, ?int $lifetime = null, array $ini = []): array
    {
        $root = dirname(__DIR__, 2);
        $name = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . 'define(' . var_export('APP_BASE_PATH', true) . ', ' . var_export($this->tmpDir, true) . ");\n";

        if (null !== $sessionId) {
            $code .= '$_COOKIE[' . var_export($name, true) . '] = ' . var_export($sessionId, true) . ";\n";
        }

        $code .= 'require ' . var_export($root . '/src/Modules/Core/Infrastructure/Env.php', true) . ";\n"
            . 'require ' . var_export($root . '/config/session.php', true) . ";\n"
            . $body . "\n";

        $environment = getenv();

        if (null !== $lifetime) {
            $environment['SESSION_LIFETIME'] = (string) $lifetime;
        }

        return $this->runScript($code, $ini, $environment);
    }

    /**
     * create_sid() with a fake ini_get() in the handler's namespace. PHP's own
     * INI layer rejects session.sid_length outside 22..256 and
     * session.sid_bits_per_character outside 4..6, so a child process defines
     * the namespaced function to reach the handler's fallback branches.
     *
     * @param array<string, string> $fake
     *
     * @return array{exit: int, stdout: string, stderr: string, json: array<string, mixed>}
     */
    private function createSidUnderIni(array $fake): array
    {
        $root = dirname(__DIR__, 2);

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . "namespace Modules\\Core\\Infrastructure\\Session {\n"
            . "    function ini_get(string \$option): string|false\n"
            . "    {\n"
            . '        $fake = ' . var_export($fake, true) . ";\n"
            . "        return \$fake[\$option] ?? \\ini_get(\$option);\n"
            . "    }\n"
            . "}\n"
            . "namespace {\n"
            . '    require ' . var_export($root . '/src/Modules/Core/Infrastructure/Session/FileSessionHandler.php', true) . ";\n"
            . '    $handler = new \\Modules\\Core\\Infrastructure\\Session\\FileSessionHandler('
            . var_export($this->tmpDir . '/storage/sessions', true) . ", 120);\n"
            . "    \$id = \$handler->create_sid();\n"
            . "    echo json_encode(['id' => \$id, 'valid' => \\Modules\\Core\\Infrastructure\\Session\\FileSessionHandler::isValidId(\$id)]);\n"
            . "}\n";

        return $this->runScript($code);
    }

    /**
     * @param array<string, string|int>  $ini
     * @param array<string, string>|null $environment
     *
     * @return array{exit: int, stdout: string, stderr: string, json: array<string, mixed>}
     */
    private function runScript(string $code, array $ini = [], ?array $environment = null): array
    {
        $root = dirname(__DIR__, 2);
        $script = $this->tmpDir . '/run-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($script, $code);

        $command = [PHP_BINARY, '-d', 'opcache.enable_cli=0'];

        foreach ($ini as $name => $value) {
            $command[] = '-d';
            $command[] = $name . '=' . $value;
        }

        $command[] = $script;

        $process = proc_open(
            $command,
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
            $environment ?? getenv(),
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
