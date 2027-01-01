<?php

declare(strict_types = 1);

namespace Tests\Boot;

use Modules\Core\Infrastructure\Env;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EnvTest: a real .env file is parsed once, immutably, and its weird lines
 * are skipped rather than trusted.
 *
 * The suite runs both with and without a checkout .env. A test that relied on
 * the operator's file covered the loader on one machine and left its lines
 * uncovered in CI. This file writes its own file, so the parser has one owner
 * and the coverage of it does not depend on whether .env exists.
 */
final class EnvTest extends TestCase
{
    private string $directory = '';

    /** @var array<string, string|false> */
    private array $previousProcess = [];

    /** @var array<string, mixed> */
    private array $previousEnv = [];

    /** @var array<string, mixed> */
    private array $previousServer = [];

    /**
     * The keys this file writes into the process. A method, not a constant:
     * `NameOwnershipContractTest` holds the const declaration ceiling.
     *
     * @return list<string>
     */
    private static function keys(): array
    {
        return [
            'ENV_TEST_PLAIN',
            'ENV_TEST_DOUBLE',
            'ENV_TEST_SINGLE',
            'ENV_TEST_PREEXISTING',
        ];
    }

    protected function setUp(): void
    {
        foreach (self::keys() as $key) {
            $this->previousProcess[$key] = getenv($key);
            $this->previousEnv[$key] = $_ENV[$key] ?? null;
            $this->previousServer[$key] = $_SERVER[$key] ?? null;

            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        Env::reset();

        $this->directory = sys_get_temp_dir() . '/nativa-env-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->directory, 0o700, true));
    }

    protected function tearDown(): void
    {
        foreach (self::keys() as $key) {
            $process = $this->previousProcess[$key] ?? false;

            if (false === $process) {
                putenv($key);
            } else {
                putenv($key . '=' . $process);
            }

            $env = $this->previousEnv[$key] ?? null;

            if (null === $env) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $env;
            }

            $server = $this->previousServer[$key] ?? null;

            if (null === $server) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }
        }

        Env::reset();
        Env::loadImmutable('');

        @unlink($this->directory . '/.env');

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    #[Test]
    public function itParsesTheFileAndStripsQuotes(): void
    {
        file_put_contents(
            $this->directory . '/.env',
            implode("\n", [
                '# a comment is not a value',
                'NOT_A_PAIR',
                '=orphan',
                'ENV_TEST_PLAIN=plain',
                'ENV_TEST_DOUBLE="double quoted"',
                "ENV_TEST_SINGLE='single quoted'",
                'ENV_TEST_PREEXISTING=from-file',
            ]) . "\n",
        );

        $_ENV['ENV_TEST_PREEXISTING'] = 'from-process';

        Env::loadImmutable($this->directory . '/.env');

        self::assertSame('plain', Env::get('ENV_TEST_PLAIN'));
        self::assertSame('double quoted', Env::get('ENV_TEST_DOUBLE'));
        self::assertSame('single quoted', Env::get('ENV_TEST_SINGLE'));
        self::assertSame(
            'from-process',
            Env::get('ENV_TEST_PREEXISTING'),
            'a value already present in the process must never be overwritten',
        );
        self::assertSame('.env', Env::origin('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function aMissingFileLeavesTheEnvironmentAlone(): void
    {
        Env::loadImmutable($this->directory . '/absent.env');

        self::assertNull(Env::get('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function duplicateKeysInOneFileKeepTheFirstValue(): void
    {
        file_put_contents(
            $this->directory . '/.env',
            implode("\n", [
                'ENV_TEST_PLAIN=first',
                'ENV_TEST_PLAIN=second',
                'ENV_TEST_DOUBLE="quoted"',
            ]) . "\n",
        );

        Env::loadImmutable($this->directory . '/.env');

        self::assertSame('first', Env::get('ENV_TEST_PLAIN'));
        self::assertSame('quoted', Env::get('ENV_TEST_DOUBLE'));
        self::assertSame('.env', Env::origin('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function aFileWithoutPairsAppliesNothing(): void
    {
        file_put_contents(
            $this->directory . '/.env',
            "# comment only\nNOT_A_PAIR\n=orphan\n\n",
        );

        Env::loadImmutable($this->directory . '/.env');

        self::assertNull(Env::get('ENV_TEST_PLAIN'));
        self::assertNull(Env::origin('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function aSecondLoadIsIgnoredOnceTheLoaderHasRun(): void
    {
        file_put_contents($this->directory . '/.env', "ENV_TEST_PLAIN=first\n");
        $second = $this->directory . '/.env.second';
        file_put_contents($second, "ENV_TEST_DOUBLE=second\n");

        try {
            Env::loadImmutable($this->directory . '/.env');
            Env::loadImmutable($second);

            self::assertSame('first', Env::get('ENV_TEST_PLAIN'));
            self::assertNull(Env::get('ENV_TEST_DOUBLE'));
        } finally {
            @unlink($second);
        }
    }

    #[Test]
    public function anUnreadableFileLeavesTheEnvironmentAlone(): void
    {
        $file = $this->directory . '/.env.unreadable';
        file_put_contents($file, "ENV_TEST_PLAIN=hidden\n");
        chmod($file, 0o000);
        clearstatcache();

        if (is_readable($file)) {
            chmod($file, 0o600);
            @unlink($file);
            self::markTestSkipped('File permissions do not prevent reading here.');
        }

        set_error_handler(static fn (): bool => true);

        try {
            Env::loadImmutable($file);
        } finally {
            restore_error_handler();
            chmod($file, 0o600);
            @unlink($file);
        }

        self::assertNull(Env::get('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function aServerValueIsReadWhenTheEnvironmentHasNoValue(): void
    {
        $_SERVER['ENV_TEST_PLAIN'] = 'from-server';

        self::assertSame('from-server', Env::get('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function boolReturnsTheDefaultWhenTheKeyIsAbsent(): void
    {
        self::assertTrue(Env::bool('ENV_TEST_PLAIN', true));
        self::assertFalse(Env::bool('ENV_TEST_PLAIN'));
    }

    #[Test]
    public function requestSchemeHttpsCountsAsHttps(): void
    {
        $keys = ['HTTPS', 'REQUEST_SCHEME', 'SERVER_PORT'];
        $had = [];
        $values = [];

        foreach ($keys as $key) {
            $had[$key] = array_key_exists($key, $_SERVER);
            $values[$key] = $_SERVER[$key] ?? null;
            unset($_SERVER[$key]);
        }

        $_SERVER['REQUEST_SCHEME'] = 'https';

        try {
            self::assertTrue(Env::isHttps());
        } finally {
            foreach ($keys as $key) {
                if ($had[$key]) {
                    $_SERVER[$key] = $values[$key];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
