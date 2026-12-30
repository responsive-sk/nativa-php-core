<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Core\Infrastructure\Env;
use Modules\Database\Infrastructure\Persistence\ConnectionSummary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ConnectionSummaryTest — the environment snapshot's precedence and redaction.
 *
 * The class reads the process environment and the file that lost to it, so
 * each test records the ambient variables and restores them. Equal values are
 * not reported as shadowed, a non-driver key compares as its raw text, and an
 * unknown driver name still shows the environment value.
 */
final class ConnectionSummaryTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $previous = [];

    protected function setUp(): void
    {
        foreach (['DB_DRIVER', 'DB_DSN', 'DB_DATABASE_PREFIX'] as $variable) {
            $this->previous[$variable] = getenv($variable);
            putenv($variable);
            unset($_ENV[$variable], $_SERVER[$variable]);
        }

        Env::reset();
        Env::loadImmutable('');
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $variable => $value) {
            if (false === $value) {
                putenv($variable);
            } else {
                putenv($variable . '=' . $value);
            }
        }

        Env::reset();
        Env::loadImmutable('');

        parent::tearDown();
    }

    #[Test]
    public function matchingValuesAreNotShadowed(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DATABASE_PREFIX=p_');
        Env::reset();

        $summary = ConnectionSummary::fromEnvironment(['driver' => 'mariadb', 'prefix' => 'p_']);

        self::assertSame([], $summary->shadowed);
        self::assertNull($summary->overrideNotice());
        self::assertTrue($summary->usesPrefix());
        self::assertSame('environment', $summary->driverSource);
    }

    #[Test]
    public function aShadowedDsnIsRedactedAndNamedInTheNotice(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DSN=host=db;password=envsecret;dbname=x');
        Env::reset();

        $summary = ConnectionSummary::fromEnvironment([
            'driver' => 'mariadb',
            'dsn'    => 'host=db;password=filesecret;dbname=x',
        ]);

        self::assertCount(1, $summary->shadowed);
        self::assertSame('DB_DSN', $summary->shadowed[0]['key']);
        self::assertStringContainsString('password=***', $summary->shadowed[0]['file']);

        $notice = $summary->overrideNotice() ?? '';
        self::assertStringContainsString('DB_DSN is', $notice);
        self::assertStringNotContainsString('envsecret', $notice);
        self::assertStringNotContainsString('filesecret', $notice);
    }

    #[Test]
    public function anUnknownDriverValueStillCountsAsAShadowedValue(): void
    {
        putenv('DB_DRIVER=bogus');
        Env::reset();

        $summary = ConnectionSummary::fromEnvironment(['driver' => 'pgsql']);

        self::assertSame('bogus', $summary->driver);
        self::assertCount(1, $summary->shadowed);
        self::assertSame('DB_DRIVER', $summary->shadowed[0]['key']);
    }
}
