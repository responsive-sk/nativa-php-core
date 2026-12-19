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
 * SessionSerializerTest — the session serializer is a code decision.
 *
 * `config/session.php` pins `session.serialize_handler` to `php_serialize` so
 * the stored encoding does not follow the host's `php.ini`. A file written by
 * PHP's legacy `php` handler carries concatenated `key|serialized-value` pairs
 * and is converted once, before the handler switch, for the current request's
 * cookie only. The conversion refuses malformed data instead of overwriting it.
 *
 * The conversion runs at boot in a child process with its own APP_BASE_PATH,
 * so the test never touches the repository's storage/sessions/.
 */
final class SessionSerializerTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-session-serializer-' . bin2hex(random_bytes(6));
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
    public function theBootPinsThePhpSerializeHandler(): void
    {
        self::assertSame('php_serialize', ini_get('session.serialize_handler'));
    }

    #[Test]
    public function aLegacySessionPayloadIsConvertedOnce(): void
    {
        $id = str_repeat('a', 32);
        $otherId = str_repeat('b', 32);
        $legacy = 'sample_text|s:4:"a|;b";sample_locale|s:5:"sk_SK";sample_int|i:7;sample_flag|b:1;sample_null|N;sample_list|a:1:{s:5:"entry";i:1700000000;}';
        $expected = serialize([
            'sample_text' => 'a|;b',
            'sample_locale' => 'sk_SK',
            'sample_int' => 7,
            'sample_flag' => true,
            'sample_null' => null,
            'sample_list' => ['entry' => 1_700_000_000],
        ]);

        $current = $this->sessionFile($id);
        $other = $this->sessionFile($otherId);
        file_put_contents($current, $legacy);
        file_put_contents($other, $legacy);

        $first = $this->bootConfig($id);

        self::assertSame(0, $first['exit'], $first['stderr']);
        self::assertSame('php_serialize', trim($first['stdout']));
        self::assertSame($expected, file_get_contents($current));
        self::assertSame($legacy, file_get_contents($other), 'another session file must not be read or rewritten');

        $second = $this->bootConfig($id);

        self::assertSame(0, $second['exit'], $second['stderr']);
        self::assertSame($expected, file_get_contents($current), 'the converted payload must stay unchanged on the next boot');
    }

    #[Test]
    public function aPhpSerializePayloadIsLeftUntouched(): void
    {
        $id = str_repeat('c', 32);
        $payload = serialize(['sample_text' => 'abcd', 'sample_map' => ['sample_inner' => 'sample_value']]);
        $file = $this->sessionFile($id);
        file_put_contents($file, $payload);

        $result = $this->bootConfig($id);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame($payload, file_get_contents($file));
    }

    #[Test]
    public function aMalformedLegacyPayloadIsLeftUntouched(): void
    {
        $id = str_repeat('d', 32);
        $payload = 'csrf_token|not-a-serialized-value';
        $file = $this->sessionFile($id);
        file_put_contents($file, $payload);

        $result = $this->bootConfig($id);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame($payload, file_get_contents($file));
    }

    private function sessionFile(string $id): string
    {
        return $this->tmpDir . '/storage/sessions/sess_' . $id;
    }

    /**
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function bootConfig(string $sessionId): array
    {
        $root = dirname(__DIR__, 2);
        $name = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
        $script = $this->tmpDir . '/boot-' . bin2hex(random_bytes(4)) . '.php';

        $code = "<?php\n"
            . "declare(strict_types = 1);\n"
            . 'define(' . var_export('APP_BASE_PATH', true) . ', ' . var_export($this->tmpDir, true) . ");\n"
            . '$_COOKIE[' . var_export($name, true) . '] = ' . var_export($sessionId, true) . ";\n"
            . 'require ' . var_export($root . '/src/Modules/Core/Infrastructure/Env.php', true) . ";\n"
            . 'require ' . var_export($root . '/config/session.php', true) . ";\n"
            . 'echo ini_get("session.serialize_handler");' . "\n";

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
            self::fail('Could not start the PHP child process for config/session.php.');
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'exit' => proc_close($process),
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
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
