<?php

declare(strict_types = 1);

namespace Tests\Boot;

use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\CLI\MigratorInterface;
use Modules\Core\Interfaces\CLI\Support\DatabaseMigrator;
use Modules\Core\Kernel\Contracts\KernelException;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DatabaseMigratorTest: discovery refuses a bad migrator file loudly, and a
 * failed migration is reported and re-thrown.
 *
 * The discovery branches need a real file under src/Modules, so each test
 * writes one probe slice, runs the migrator and removes the slice in
 * tearDown(). The names are unique per test because a loaded class cannot be
 * redeclared in the same process.
 */
final class DatabaseMigratorTest extends TestCase
{
    private string $tmpDir = '';

    /** @var list<string> */
    private array $probeRoots = [];

    /** @var array<string, string|false> */
    private array $previousProcess = [];

    protected function setUp(): void
    {
        AppPaths::resetInstance();
        DatabaseConnectionManager::resetInstance();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-migrator-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->tmpDir, 0o775, true));
    }

    protected function tearDown(): void
    {
        foreach ($this->previousProcess as $key => $value) {
            if (false === $value) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
        }

        foreach ($this->probeRoots as $root) {
            $this->removeTree($root);
        }

        if (is_dir($this->tmpDir)) {
            $this->removeTree($this->tmpDir);
        }

        DatabaseConnectionManager::resetInstance();
        AppPaths::resetInstance();
    }

    #[Test]
    public function aMigratorFileWhoseClassCannotBeAutoloadedIsRefused(): void
    {
        $this->writeProbe('ZzProbeUnload', 'ZzProbeUnloadDatabaseMigrator', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Wrong\NamespaceForProbe;

final class ZzProbeUnloadDatabaseMigrator
{
}
PHP);

        try {
            (new DatabaseMigrator())->databases();
            self::fail('a migrator file whose class cannot be autoloaded must be reported.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('cannot be autoloaded', $exception->getMessage());
        }
    }

    #[Test]
    public function anUnannotatedDatabaseMigratorFileIsSkipped(): void
    {
        $this->writeProbe('ZzProbePlain', 'ZzProbePlainDatabaseMigrator', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\ZzProbePlain\Infrastructure\Persistence\Migrations;

final class ZzProbePlainDatabaseMigrator
{
}
PHP);

        self::assertNotContains('zz_probe_plain', (new DatabaseMigrator())->databases());
    }

    #[Test]
    public function anAnnotatedClassWithoutTheInterfaceIsRefused(): void
    {
        $this->writeProbe('ZzProbeNoInterface', 'ZzProbeNoInterfaceDatabaseMigrator', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\ZzProbeNoInterface\Infrastructure\Persistence\Migrations;

use Modules\Core\Infrastructure\Attributes\AsMigrator;

#[AsMigrator(module: 'zz_probe_no_interface', table: 'probe')]
final class ZzProbeNoInterfaceDatabaseMigrator
{
}
PHP);

        try {
            (new DatabaseMigrator())->databases();
            self::fail('an annotated class without MigratorInterface must be reported.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('must implement', $exception->getMessage());
            self::assertStringContainsString('ZzProbeNoInterfaceDatabaseMigrator', $exception->getMessage());
        }
    }

    #[Test]
    public function twoMigratorsForOneModuleAreRefused(): void
    {
        foreach (['One', 'Two'] as $suffix) {
            $class = 'ZzProbeDup' . $suffix . 'DatabaseMigrator';

            $this->writeProbe('ZzProbeDup' . $suffix, $class, <<<PHP
<?php

declare(strict_types = 1);

namespace Modules\ZzProbeDup{$suffix}\Infrastructure\Persistence\Migrations;

use Modules\Core\Infrastructure\Attributes\AsMigrator;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\CLI\MigratorInterface;

#[AsMigrator(module: 'zz_probe_dup', table: 'probe')]
final readonly class {$class} implements MigratorInterface
{
    public function __construct(private \PDO \$pdo)
    {
    }

    public function run(CliOutput \$output): void
    {
    }
}
PHP);
        }

        try {
            (new DatabaseMigrator())->databases();
            self::fail('two migrators claiming one module name must be reported.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('Duplicate #[AsMigrator] module "zz_probe_dup"', $exception->getMessage());
        }
    }

    #[Test]
    public function aFailedMigrationIsReportedAndRethrown(): void
    {
        $this->writeProbe('AaaProbeFail', 'AaaProbeFailDatabaseMigrator', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\AaaProbeFail\Infrastructure\Persistence\Migrations;

use Modules\Core\Infrastructure\Attributes\AsMigrator;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\CLI\MigratorInterface;

#[AsMigrator(module: 'aaa_probe_fail', table: 'probe')]
final readonly class AaaProbeFailDatabaseMigrator implements MigratorInterface
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function run(CliOutput $output): void
    {
        throw new \RuntimeException('probe migration failed');
    }
}
PHP);

        // The probe keeps a SQLite file whatever driver the suite was run on;
        // a server job's DB_DRIVER would make the connection, not run(), fail.
        $this->setProcessVariable('DB_DRIVER', 'sqlite');
        $this->setProcessVariable('DB_AAA_PROBE_FAIL', $this->tmpDir . '/probe.db');
        DatabaseConnectionManager::resetInstance();

        $output = new class () implements CliOutput {
            /** @var list<string> */
            public array $lines = [];

            public function writeln(string $message): void
            {
                $this->lines[] = $message;
            }
        };

        try {
            (new DatabaseMigrator())->run($output);
            self::fail('a failed migration must not be swallowed.');
        } catch (\RuntimeException $exception) {
            self::assertSame('probe migration failed', $exception->getMessage());
        }

        self::assertContains(
            '<error>✗ aaa_probe_fail migration failed: probe migration failed</error>',
            $output->lines,
        );
    }

    #[Test]
    public function aPrecomputedMigratorMapRunsWithoutScanningTheTree(): void
    {
        $this->setProcessVariable('DB_DRIVER', 'sqlite');
        $this->setProcessVariable('DB_ZZ_CACHED_PROBE', $this->tmpDir . '/cached-probe.db');
        DatabaseConnectionManager::resetInstance();

        $output = new class () implements CliOutput {
            /** @var list<string> */
            public array $lines = [];

            public function writeln(string $message): void
            {
                $this->lines[] = $message;
            }
        };

        $migrated = (new DatabaseMigrator())->run($output, ['zz_cached_probe' => PrecomputedProbeMigrator::class]);

        self::assertSame(['zz_cached_probe'], $migrated);
        self::assertContains(
            '<info>Migrating zz_cached_probe (' . PrecomputedProbeMigrator::class . ')...</info>',
            $output->lines,
        );
        self::assertContains('<info>cached probe ran</info>', $output->lines);
        self::assertContains('<info>✓ Migrated: zz_cached_probe</info>', $output->lines);
    }

    #[Test]
    public function aTreeWithNoMigratorsReportsTheEmptyAnswer(): void
    {
        $hidden = $this->hideMigrators();
        $output = new class () implements CliOutput {
            /** @var list<string> */
            public array $lines = [];

            public function writeln(string $message): void
            {
                $this->lines[] = $message;
            }
        };

        try {
            $migrated = (new DatabaseMigrator())->run($output);
        } finally {
            $this->restoreHidden($hidden);
        }

        self::assertSame([], $migrated);
        self::assertCount(1, $output->lines);
        self::assertStringContainsString('<info>No migrators found', $output->lines[0]);
    }

    /**
     * @return list<array{from: string, to: string}>
     */
    private function hideMigrators(): array
    {
        $backup = $this->tmpDir . '/hidden-migrators';

        if (!is_dir($backup) && !mkdir($backup, 0o775, true) && !is_dir($backup)) {
            throw new \RuntimeException('Cannot create migrator backup dir: ' . $backup);
        }

        $hidden = [];

        foreach (glob(APP_BASE_PATH . '/src/Modules/*/Infrastructure/Persistence/Migrations/*DatabaseMigrator.php') ?: [] as $index => $file) {
            $to = $backup . '/' . $index . '-' . basename($file);

            if (!rename($file, $to)) {
                throw new \RuntimeException('Cannot hide migrator: ' . $file);
            }

            $hidden[] = ['from' => $file, 'to' => $to];
        }

        return $hidden;
    }

    /**
     * @param list<array{from: string, to: string}> $hidden
     */
    private function restoreHidden(array $hidden): void
    {
        foreach ($hidden as $pair) {
            if (!rename($pair['to'], $pair['from'])) {
                throw new \RuntimeException('Cannot restore migrator: ' . $pair['from']);
            }
        }
    }

    /**
     * Write one temporary module slice with a single migrator file.
     */
    private function writeProbe(string $moduleDirectory, string $className, string $source): void
    {
        $root = APP_BASE_PATH . '/src/Modules/' . $moduleDirectory;
        $migrations = $root . '/Infrastructure/Persistence/Migrations';

        if (!is_dir($migrations)) {
            self::assertTrue(mkdir($migrations, 0o775, true));
        }

        $this->probeRoots[] = $root;

        file_put_contents($migrations . '/' . $className . '.php', $source . "\n");
    }

    private function setProcessVariable(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->previousProcess)) {
            $this->previousProcess[$key] = getenv($key);
        }

        putenv($key . '=' . $value);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            @unlink($path);

            return;
        }

        foreach (glob($path . '/*') ?: [] as $entry) {
            if (is_dir($entry)) {
                $this->removeTree($entry);
            } else {
                @unlink($entry);
            }
        }

        @rmdir($path);
    }
}

final readonly class PrecomputedProbeMigrator implements MigratorInterface
{
    public function __construct(private \PDO $pdo)
    {
    }

    public function run(CliOutput $output): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS cached_probe (id INTEGER PRIMARY KEY)');
        $output->writeln('<info>cached probe ran</info>');
    }
}
