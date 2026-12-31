<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\SqlDialect;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\FakePdo;
use Throwable;

/**
 * SqlDialectFallbackTest — the server-dialect branches without a server.
 *
 * The live-schema methods read `information_schema` on PostgreSQL and MariaDB.
 * Here a fake handle answers the query instead, so the SQL text, the
 * boolean normalisation and the refused paths are still exercised.
 */
final class SqlDialectFallbackTest extends TestCase
{
    #[Test]
    public function forPdoRefusesAHandleThatDoesNotNameItsDriver(): void
    {
        $this->assertThrows(
            fn () => SqlDialect::forPdo(new FakePdo(driverName: null)),
            \InvalidArgumentException::class,
            'does not name its driver',
        );
    }

    #[Test]
    public function columnNamesOnServerDialectsReadInformationSchema(): void
    {
        $rows = [['name' => 'id'], ['name' => 'title'], ['name' => 42]];

        foreach ([Driver::MariaDb, Driver::Pgsql] as $driver) {
            $dialect = SqlDialect::forDriver($driver);
            $pdo = new FakePdo($rows);

            self::assertSame(['id', 'title'], $dialect->columnNames($pdo, 'probe'));
            self::assertNotSame([], $pdo->prepared);
            self::assertSame([], $dialect->columnNames(new FakePdo(prepareFails: true), 'probe'));
        }
    }

    #[Test]
    public function columnTypesReadInformationSchemaAndNormaliseMariaDbBooleans(): void
    {
        $rows = [
            ['name' => 'id', 'type' => 'bigint', 'full_type' => 'bigint(20)'],
            ['name' => 'enabled', 'type' => 'tinyint', 'full_type' => 'tinyint(1)'],
            ['name' => 'plain', 'type' => 'tinyint', 'full_type' => 'tinyint(4)'],
            ['name' => 'title', 'type' => 'varchar', 'full_type' => 'varchar(255)'],
            ['type' => 'no-name'],
            'not-a-row',
        ];
        $mariadb = SqlDialect::forDriver(Driver::MariaDb);

        self::assertSame(
            [
                'id'      => 'bigint',
                'enabled' => 'boolean',
                'plain'   => 'tinyint',
                'title'   => 'varchar',
            ],
            $mariadb->columnTypes(new FakePdo($rows), 'probe'),
        );
        self::assertSame([], $mariadb->columnTypes(new FakePdo(prepareFails: true), 'probe'));

        $pgsql = SqlDialect::forDriver(Driver::Pgsql);

        self::assertSame(
            ['id' => 'bigint'],
            $pgsql->columnTypes(new FakePdo([['name' => 'id', 'type' => 'bigint']]), 'probe'),
        );
        self::assertSame([], $pgsql->columnTypes(new FakePdo(prepareFails: true), 'probe'));
    }

    #[Test]
    public function supportsReturningFollowsTheDriverAndEngineVersion(): void
    {
        $sqlite = SqlDialect::forDriver(Driver::Sqlite);

        self::assertFalse(SqlDialect::forDriver(Driver::MariaDb)->supportsReturning(new FakePdo()));
        self::assertTrue(SqlDialect::forDriver(Driver::Pgsql)->supportsReturning(new FakePdo()));
        self::assertTrue($sqlite->supportsReturning(new FakePdo(serverVersion: '3.40.0')));
        self::assertFalse($sqlite->supportsReturning(new FakePdo(serverVersion: null)));
        self::assertFalse($sqlite->supportsReturning(new FakePdo(serverVersion: '3.34.0')));
    }

    #[Test]
    public function tableNamesOnServerDialectsReadTheCatalogue(): void
    {
        foreach ([Driver::MariaDb, Driver::Pgsql] as $driver) {
            $dialect = SqlDialect::forDriver($driver);

            self::assertSame(
                ['alpha', 'beta'],
                $dialect->tableNames(new FakePdo([['name' => 'alpha'], ['name' => 'beta'], ['name' => 5]])),
            );
            $this->assertThrows(
                fn () => $dialect->tableNames(new FakePdo(failingQueries: ['information_schema', 'pg_catalog'])),
                \RuntimeException::class,
                'Cannot list the tables of this database.',
            );
        }
    }

    #[Test]
    public function foreignKeysOnServerDialectsReadEdgesAndSkipMalformedRows(): void
    {
        $rows = [
            ['child' => 'beta', 'parent' => 'alpha'],
            ['child' => 'orphan'],
            ['child' => 'gamma', 'parent' => 'beta'],
        ];

        foreach ([Driver::MariaDb, Driver::Pgsql] as $driver) {
            self::assertSame(
                ['beta' => ['alpha'], 'gamma' => ['beta']],
                SqlDialect::forDriver($driver)->foreignKeys(new FakePdo($rows)),
            );
        }

        $sqlite = SqlDialect::forDriver(Driver::Sqlite);

        self::assertSame(
            [],
            $sqlite->foreignKeys(new FakePdo(
                [['name' => 'probe']],
                failingQueries: ['PRAGMA foreign_key_list'],
            )),
        );
    }

    #[Test]
    public function identityColumnsAndResetIdentityBelongToPostgres(): void
    {
        $pgsql = SqlDialect::forDriver(Driver::Pgsql);
        $sqlite = SqlDialect::forDriver(Driver::Sqlite);
        $mariadb = SqlDialect::forDriver(Driver::MariaDb);
        $rows = [['name' => 'id'], ['name' => 'code'], ['name' => 7]];

        self::assertSame(['id', 'code'], $pgsql->identityColumns(new FakePdo($rows), 'probe'));
        self::assertSame([], $pgsql->identityColumns(new FakePdo(prepareFails: true), 'probe'));
        self::assertSame([], $sqlite->identityColumns(new FakePdo($rows), 'probe'));
        self::assertSame([], $mariadb->identityColumns(new FakePdo($rows), 'probe'));

        $target = new FakePdo();
        $pgsql->resetIdentity($target, 'probe', 'id');

        self::assertSame(
            "SELECT setval(pg_get_serial_sequence('probe', 'id'), COALESCE((SELECT MAX(\"id\") FROM \"probe\"), 1), EXISTS (SELECT 1 FROM \"probe\"))",
            $target->executed[0],
        );

        $this->assertThrows(
            fn () => $pgsql->resetIdentity(new FakePdo(quoteFails: true), 'probe', 'id'),
            \RuntimeException::class,
            'Cannot quote the identity column probe.id.',
        );

        $sqlite->resetIdentity(new FakePdo(), 'probe', 'id');
        $mariadb->resetIdentity(new FakePdo(), 'probe', 'id');

        self::assertSame(' OVERRIDING SYSTEM VALUE', $pgsql->overridingIdentity());
        self::assertSame('', $sqlite->overridingIdentity());
        self::assertSame('', $mariadb->overridingIdentity());
    }

    #[Test]
    public function anUnsupportedMariaDbIntervalUnitIsRefused(): void
    {
        $this->assertThrows(
            fn () => SqlDialect::forDriver(Driver::MariaDb)->shiftedTimestamp(':ttl', 'fortnight'),
            \InvalidArgumentException::class,
            'Unsupported MariaDB interval unit "FORTNIGHT".',
        );
    }

    /**
     * @param class-string<Throwable> $type
     */
    private function assertThrows(callable $operation, string $type, string $message): void
    {
        try {
            $operation();
            self::fail('Expected ' . $type . ' containing: ' . $message);
        } catch (Throwable $failure) {
            self::assertInstanceOf($type, $failure);
            self::assertStringContainsString($message, $failure->getMessage());
        }
    }
}
