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
}
