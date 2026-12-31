<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\DsnBuilder;
use Modules\Database\Infrastructure\Persistence\PdoConnection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DriverSeamTest — the configuration seam, not a running PostgreSQL.
 *
 * Step 1 of the driver plan is the DSN and the session: `DB_DRIVER` chooses
 * the engine, and `pgsql` needs the shared `DB_DSN` (or a test/legacy
 * `DB_<NAME>` override). No server is reachable here, so this file pins what
 * can be pinned without one: the DSN
 * text, the refused driver name, the refusal that names the missing variable,
 * and the contract's own answers on a real SQLite handle.
 */
final class DriverSeamTest extends TestCase
{
    private string|false $previousDriver = false;

    private string|false $previousDsn = false;

    protected function setUp(): void
    {
        // The class proves the default by removing the variable, but the
        // ambient engine belongs to the run: putting the old value back is
        // what keeps a PostgreSQL run from falling into SQLite halfway
        // through, with DB_DSN still holding a DSN. The DSN is removed too, so
        // a PostgreSQL job cannot satisfy the missing-target refusal by
        // accident.
        $this->previousDriver = getenv('DB_DRIVER');
        $this->previousDsn = getenv('DB_DSN');
        putenv('DB_DRIVER');
        putenv('DB_DSN');
        putenv('DB_PROBE');
        DatabaseConnectionManager::resetInstance();
    }

    protected function tearDown(): void
    {
        if (false === $this->previousDriver) {
            putenv('DB_DRIVER');
        } else {
            putenv('DB_DRIVER=' . $this->previousDriver);
        }

        if (false === $this->previousDsn) {
            putenv('DB_DSN');
        } else {
            putenv('DB_DSN=' . $this->previousDsn);
        }

        putenv('DB_PROBE');
        DatabaseConnectionManager::resetInstance();
    }

    #[Test]
    public function sqliteIsTheDefaultAndItsTargetIsAFile(): void
    {
        self::assertSame(Driver::Sqlite->value, DatabaseConnectionManager::instance()->driverName());
        self::assertSame('sqlite:/tmp/probe.db', DsnBuilder::build(Driver::Sqlite, '/tmp/probe.db'));
    }

    #[Test]
    public function aPostgresTargetBecomesADsnBody(): void
    {
        self::assertSame(
            'pgsql:host=db;port=5432;dbname=probe',
            DsnBuilder::build(Driver::Pgsql, 'host=db;port=5432;dbname=probe'),
        );
    }

    #[Test]
    public function aMariaDbTargetUsesTheMysqlPdoScheme(): void
    {
        self::assertSame(
            'mysql:host=db;port=3306;dbname=nativa_users',
            DsnBuilder::build(Driver::MariaDb, 'host=db;port=3306;dbname=nativa_users'),
        );
        self::assertSame(Driver::MariaDb, Driver::fromName('mysql'));
    }

    #[Test]
    public function aMariaDbServerDsnSelectsOneModuleDatabase(): void
    {
        self::assertSame(
            'host=db;port=3306;user=root;charset=utf8mb4;dbname=nativa_users',
            DsnBuilder::withDatabase('host=db;port=3306;user=root', 'nativa_users'),
        );
        self::assertSame(
            'host=db;user=root',
            DsnBuilder::withoutDatabase('host=db;dbname=old;user=root'),
        );
    }

    #[Test]
    public function anExistingCharsetIsLeftAlone(): void
    {
        self::assertSame(
            'host=db;charset=latin1',
            DsnBuilder::withCharset('host=db;charset=latin1'),
        );
        self::assertSame('charset=utf8mb4', DsnBuilder::withCharset(''));
    }

    #[Test]
    public function anUnknownDriverIsRefusedBeforeAnyConnection(): void
    {
        putenv('DB_DRIVER=oracle');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('sqlite, pgsql, mariadb');

        DatabaseConnectionManager::instance()->driverName();
    }

    #[Test]
    public function aMariaDbModuleWithoutATargetNamesTheMissingVariable(): void
    {
        putenv('DB_DRIVER=mariadb');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DB_PROBE');

        DatabaseConnectionManager::instance()->connection('probe');
    }

    #[Test]
    public function aPostgresModuleWithoutATargetNamesTheMissingVariable(): void
    {
        putenv('DB_DRIVER=pgsql');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DB_PROBE');

        DatabaseConnectionManager::instance()->connection('probe');
    }

    #[Test]
    public function aBoundExecuteReturnsTheRowCountAndLastInsertId(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE probe (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        $connection = new PdoConnection($pdo, 'probe');

        self::assertSame(1, $connection->execute('INSERT INTO probe (name) VALUES (?)', ['a']));
        self::assertSame('1', $connection->lastInsertId());
    }

    #[Test]
    public function aSilentDriverFailureBecomesARuntimeException(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);
        $connection = new PdoConnection($pdo, 'probe');

        try {
            $connection->execute('BROKEN SQL');
            self::fail('a failed exec must raise');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('Failed to execute statement', $failure->getMessage());
        }

        try {
            $connection->prepare('BROKEN SQL');
            self::fail('a failed prepare must raise');
        } catch (\RuntimeException $failure) {
            self::assertStringContainsString('Failed to prepare statement', $failure->getMessage());
        }
    }

    #[Test]
    public function aDriverWithoutANameIsRefused(): void
    {
        $pdo = new class ('sqlite::memory:') extends \PDO {
            public function __construct(string $dsn)
            {
                parent::__construct($dsn);
            }

            public function getAttribute(int $attribute): mixed
            {
                return $attribute === \PDO::ATTR_DRIVER_NAME ? '' : parent::getAttribute($attribute);
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PDO did not report a driver name for probe');

        (new PdoConnection($pdo, 'probe'))->driverName();
    }

    #[Test]
    public function aFailedLastInsertIdRaisesInsteadOfReturningFalse(): void
    {
        $pdo = new class ('sqlite::memory:') extends \PDO {
            public function __construct(string $dsn)
            {
                parent::__construct($dsn);
            }

            public function lastInsertId(?string $name = null): string|false
            {
                return false;
            }
        };

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to read the last insert id on probe');

        (new PdoConnection($pdo, 'probe'))->lastInsertId();
    }

    #[Test]
    public function theContractAnswersFromTheHandleItOwns(): void
    {
        $connection = new PdoConnection(new \PDO('sqlite::memory:'), 'probe');

        self::assertSame('sqlite', $connection->driverName());
        self::assertSame('"users"', $connection->quoteIdentifier('users'));
        self::assertTrue($connection->supportsReturning());
    }
}
