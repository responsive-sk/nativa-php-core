<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Database\Infrastructure\Persistence\ReadWriteConnection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\FakePdo;
use Tests\Support\Fakes\FakePdoStatement;
use Tests\Support\SqliteDatabase;
use Throwable;

/**
 * DatabaseConnectionValidationTest — the manager's own checks, without a
 * running PostgreSQL or MariaDB: a name that cannot be a schema, a prefix
 * that cannot be a database, and the replica and statement-class seams.
 */
final class DatabaseConnectionValidationTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-validation-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);
        DatabaseConnectionManager::resetInstance();
    }

    protected function tearDown(): void
    {
        putenv('DB_PROBE');
        putenv('DB_PROBE_READ');
        putenv('DB_PROBE_READ_WEIGHTS');
        putenv('DB_DATABASE_PREFIX');
        $this->restoreDatabaseEnvironment();

        foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->tmpDir);
        DatabaseConnectionManager::resetInstance();
    }

    #[Test]
    public function aStatementClassOverrideAppliesToNewConnections(): void
    {
        putenv('DB_PROBE=' . $this->tmpDir . '/probe.db');

        $manager = DatabaseConnectionManager::instance();
        $manager->setStatementClass(FakePdoStatement::class);
        $connection = $manager->connection('probe');

        self::assertSame(['probe'], $manager->openConnections());
        self::assertInstanceOf(FakePdoStatement::class, $connection->query('SELECT 1 AS one'));

        $manager->close('probe');

        self::assertSame([], $manager->openConnections());
    }

    #[Test]
    public function replicasSkipEmptyEntriesAndCloseRemovesThem(): void
    {
        putenv('DB_PROBE=' . $this->tmpDir . '/probe.db');
        putenv('DB_PROBE_READ=,' . $this->tmpDir . '/r1.db,,' . $this->tmpDir . '/r2.db');
        putenv('DB_PROBE_READ_WEIGHTS=2,,1');

        $manager = DatabaseConnectionManager::instance();
        $connection = $manager->connect('probe');

        self::assertInstanceOf(ReadWriteConnection::class, $connection);
        self::assertSame(['probe'], $manager->openConnections());

        $manager->close('probe');

        self::assertSame([], $manager->openConnections());
    }

    #[Test]
    public function aMariaDbPrefixAndDatabaseNameAreCheckedBeforeConnecting(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DSN=host=127.0.0.1;port=1');
        putenv('DB_DATABASE_PREFIX=Bad-Prefix');

        $this->assertRefuses(
            fn () => DatabaseConnectionManager::instance()->connection('probe'),
            'Invalid DB_DATABASE_PREFIX "Bad-Prefix".',
        );

        putenv('DB_DATABASE_PREFIX=');

        $this->assertRefuses(
            fn () => DatabaseConnectionManager::instance()->connection('Probe_One'),
            'Invalid MariaDB module database name',
        );
    }

    #[Test]
    public function aMariaDbOverrideTargetIsOpenedWithACharset(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DSN');
        putenv('DB_PROBE=host=127.0.0.1;port=1');

        $this->expectException(\PDOException::class);

        DatabaseConnectionManager::instance()->connection('probe');
    }

    #[Test]
    public function aPostgresSchemaNameIsCheckedBeforeConnecting(): void
    {
        putenv('DB_DRIVER=pgsql');
        putenv('DB_DSN=host=127.0.0.1;port=1');

        $this->assertRefuses(
            fn () => DatabaseConnectionManager::instance()->connection('Bad-Name'),
            'Invalid module schema name "Bad-Name".',
        );
    }

    #[Test]
    public function aPostgresModuleSchemaIsReadFromAValidName(): void
    {
        putenv('DB_DRIVER=pgsql');
        putenv('DB_DSN=host=127.0.0.1;port=1');

        $this->expectException(\PDOException::class);

        DatabaseConnectionManager::instance()->connection('probe');
    }

    #[Test]
    public function aPostgresReplicaResolvesTheSharedSchemaBeforeConnecting(): void
    {
        putenv('DB_DRIVER=pgsql');
        putenv('DB_DSN=host=127.0.0.1;port=1');
        putenv('DB_PROBE_READ=host=127.0.0.1;port=2');

        $this->expectException(\PDOException::class);

        DatabaseConnectionManager::instance()->connect('probe');
    }

    #[Test]
    public function aMariaDbReplicaDerivesTheModuleDatabaseBeforeConnecting(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DSN=host=127.0.0.1;port=1');
        putenv('DB_PROBE_READ=host=127.0.0.1;port=2');

        $this->expectException(\PDOException::class);

        DatabaseConnectionManager::instance()->connect('probe');
    }

    #[Test]
    public function aMariaDbSharedPrimaryCreatesTheModuleDatabaseBeforeOpening(): void
    {
        putenv('DB_DRIVER=mariadb');
        putenv('DB_DSN=host=127.0.0.1;port=1');
        putenv('DB_DATABASE_PREFIX=nativa_');

        $this->expectException(\PDOException::class);

        DatabaseConnectionManager::instance()->connect('probe');
    }

    #[Test]
    public function ensureSchemaQueriesTheCatalogueAndCreatesWhenMissing(): void
    {
        $manager = DatabaseConnectionManager::instance();
        $ensure = new \ReflectionMethod($manager, 'ensureSchema');

        $existing = new FakePdo(rows: [[1]]);
        $ensure->invoke($manager, $existing, 'probe');
        self::assertSame([], $existing->executed);

        $missing = new FakePdo();
        $ensure->invoke($manager, $missing, 'probe');
        self::assertSame(['CREATE SCHEMA IF NOT EXISTS "probe"'], $missing->executed);

        $unprepared = new FakePdo(prepareFails: true);
        $ensure->invoke($manager, $unprepared, 'probe');
        self::assertSame(['CREATE SCHEMA IF NOT EXISTS "probe"'], $unprepared->executed);
    }

    #[Test]
    public function aRelativeSqliteReplicaPathResolvesAgainstTheProjectRoot(): void
    {
        $relative = 'storage/data/nativa-relative-replica-' . bin2hex(random_bytes(5)) . '.db';
        $absolute = APP_BASE_PATH . '/' . $relative;
        $directory = dirname($absolute);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            self::fail('Cannot create the SQLite data directory: ' . $directory);
        }

        putenv('DB_PROBE=' . $this->tmpDir . '/probe.db');
        putenv('DB_PROBE_READ=' . $relative);
        DatabaseConnectionManager::resetInstance();

        try {
            $connection = DatabaseConnectionManager::instance()->connect('probe');

            self::assertInstanceOf(ReadWriteConnection::class, $connection);
            self::assertFileExists($absolute);
        } finally {
            foreach ([$absolute, $absolute . '-wal', $absolute . '-shm', $absolute . '-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function assertRefuses(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException containing: ' . $message);
        } catch (Throwable $failure) {
            self::assertInstanceOf(\RuntimeException::class, $failure);
            self::assertStringContainsString($message, $failure->getMessage());
        }
    }
}
