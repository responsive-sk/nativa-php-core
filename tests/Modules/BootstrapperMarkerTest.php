<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Core\Infrastructure\Bootstrap\Bootstrapper;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\CLI\MigratorInterface;
use Modules\Core\Interfaces\CLI\Support\DatabaseMigrator;
use Modules\Core\Kernel\Contracts\KernelException;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Database\Infrastructure\Persistence\Driver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BootstrapperMarkerTest — the marker is a claim about DATABASES.
 *
 * A deployed artifact carried storage/cache/.migrations-applied and no
 * storage/data: the first request trusted the file, skipped the run that
 * creates the schema, and answered 500 with `no such table: settings`. The
 * cases below pin both directions: a marker whose databases are gone is
 * ignored and the migration runs, and one whose databases are there still
 * saves the work.
 *
 * The marker lives in the real tree's storage/cache/, so setUp() saves the
 * existing content and tearDown() puts it back — the same discipline the
 * skip-guarded module tests use, for the same reason: a test that leaves
 * runtime state behind changes what the next test measures.
 */
final class BootstrapperMarkerTest extends TestCase
{
    private string $dir = '';

    private string|false $previousDriver = false;

    /** @var array<string, string|false> */
    private array $previousDb = [];

    private ?string $savedMarker = null;

    protected function setUp(): void
    {
        AppPaths::resetInstance();
        DatabaseConnectionManager::resetInstance();

        $path = self::markerPath();
        $this->savedMarker = is_file($path) ? (string) file_get_contents($path) : null;

        $this->dir = sys_get_temp_dir() . '/marker-' . bin2hex(random_bytes(6));

        if (!mkdir($this->dir, 0o775, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create ' . $this->dir);
        }

        $this->previousDriver = getenv('DB_DRIVER');
        putenv('DB_DRIVER=' . Driver::Sqlite->value);
    }

    protected function tearDown(): void
    {
        // PHPUnit runs tearDown() even after a skipped setUp(), and this class
        // writes into the real storage/cache — so every step is guarded and
        // the saved marker is restored before the singletons are reset.
        foreach ($this->previousDb as $key => $value) {
            if (false === $value) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
        }

        if (false === $this->previousDriver) {
            putenv('DB_DRIVER');
        } else {
            putenv('DB_DRIVER=' . $this->previousDriver);
        }

        if (is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($this->dir);
        }

        $path = self::markerPath();
        @chmod(\dirname($path), 0o775);

        if (is_dir($path)) {
            @rmdir($path);
        }

        if (is_file($path)) {
            @chmod($path, 0o644);
        }

        if (null === $this->savedMarker) {
            if (is_file($path)) {
                unlink($path);
            }
        } else {
            file_put_contents($path, $this->savedMarker);
        }

        AppPaths::resetInstance();
        DatabaseConnectionManager::resetInstance();
    }

    #[Test]
    public function aMarkerWithoutItsDatabasesIsIgnored(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if (!isset($modules[0])) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        $missing = $modules[0];

        foreach (array_slice($modules, 1) as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $missingDatabase = $this->dir . '/missing-' . $missing . '.db';
        $this->setDatabase($missing, $missingDatabase);
        $this->writeMarker($modules);

        self::assertFalse(
            (new Bootstrapper())->isMigrated(),
            'a marker naming a database that is not on disk must not suppress the migration',
        );

        file_put_contents($missingDatabase, 'x');
        clearstatcache();

        self::assertTrue(
            (new Bootstrapper())->isMigrated(),
            'the same marker is trusted once the missing database file exists and is non-empty',
        );
    }

    #[Test]
    public function aMarkerWithItsDatabasesIsTrusted(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $this->writeMarker($modules);

        self::assertTrue((new Bootstrapper())->isMigrated());
    }

    #[Test]
    public function aMarkerWhoseDatabaseIsEmptyIsIgnored(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            touch($database);
            $this->setDatabase($module, $database);
        }

        $this->writeMarker($modules);

        self::assertFalse(
            (new Bootstrapper())->isMigrated(),
            'a zero-byte database has no schema, so the marker must not suppress the migration',
        );
    }

    #[Test]
    public function aMarkerThatPredatesAMigratorIsIgnored(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if (count($modules) < 2) {
            self::markTestSkipped('The tree has fewer than two migrators.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $this->writeMarker(array_slice($modules, 0, -1));

        self::assertFalse(
            (new Bootstrapper())->isMigrated(),
            'a marker that does not name every current migrator must not suppress the migration',
        );

        self::assertSame(
            $modules,
            (new Bootstrapper())->migrate(),
            'the migration must run and cover the module the old marker did not know',
        );
    }

    #[Test]
    public function anEmptyMarkerIsIgnored(): void
    {
        $this->writeMarker([]);

        self::assertFalse((new Bootstrapper())->isMigrated());
    }

    #[Test]
    public function aNameThisTreeNeverWritesMakesTheMarkerUntrusted(): void
    {
        $path = self::markerPath();
        file_put_contents($path, "../../etc/passwd\n");

        self::assertFalse((new Bootstrapper())->isMigrated());
    }

    #[Test]
    public function theFirstRequestMigratesWhenTheDatabasesAreMissing(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $this->setDatabase($module, $this->dir . '/' . $module . '.db');
        }

        $this->writeMarker($modules);

        $migrated = (new Bootstrapper())->migrate();

        self::assertSame(
            $modules,
            $migrated,
            'the migration must run when the databases it claims are gone',
        );

        foreach ($modules as $module) {
            self::assertFileExists($this->dir . '/' . $module . '.db', $module . ' was not migrated');
        }

        self::assertSame(
            $modules,
            $this->markerModules(),
            'the marker must be rewritten with the modules that actually ran',
        );
    }

    #[Test]
    public function cachedMigratorListKeepsTheMarkerDecision(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if (count($modules) < 2) {
            self::markTestSkipped('The tree has fewer than two migrators.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $this->writeMarker(array_slice($modules, 0, -1));
        $cached = array_fill_keys($modules, MigratorInterface::class);

        self::assertFalse(
            (new Bootstrapper())->isMigrated($cached),
            'a cached migrator map must reject a marker that predates one of its modules',
        );

        $hidden = $this->hideMigrators();

        try {
            self::assertFalse(
                (new Bootstrapper())->isMigrated($cached),
                'the cached migrator list must keep its decision without rescanning migrator files',
            );
            self::assertTrue(
                (new Bootstrapper())->isMigrated(),
                'live discovery sees no migrators while they are hidden; the cached map still keeps its own decision',
            );
        } finally {
            $this->restoreHidden($hidden);
        }
    }

    #[Test]
    public function ensureStorageAcceptsTheTreesStorageDirectories(): void
    {
        (new Bootstrapper())->ensureStorage();

        foreach (['data', 'logs', 'cache', 'sessions', 'uploads'] as $directory) {
            self::assertDirectoryExists(AppPaths::instance()->storage($directory));
        }
    }

    #[Test]
    public function anUnwritableStorageDirectoryIsRefusedWithItsPath(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Directory permissions do not stop root from writing.');
        }

        $directory = AppPaths::instance()->storage('sessions');
        AppPaths::instance()->ensureDir($directory);
        $previous = fileperms($directory) & 0o7777;
        self::assertTrue(chmod($directory, 0o500));
        clearstatcache();

        try {
            (new Bootstrapper())->ensureStorage();
            self::fail('an unwritable storage directory must stop the boot with a KernelException.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('storage/sessions is not writable', $exception->getMessage());
            self::assertStringContainsString($directory, $exception->getMessage());
        } finally {
            chmod($directory, $previous);
            clearstatcache();
        }
    }

    #[Test]
    public function aTreeWithoutItsMarkerIsNotMigrated(): void
    {
        $path = self::markerPath();

        if (is_file($path)) {
            unlink($path);
        }

        self::assertFalse((new Bootstrapper())->isMigrated());
    }

    #[Test]
    public function aServerBackedDatabaseTrustsTheMarkerWithoutFiles(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        $this->writeMarker($modules);
        putenv('DB_DRIVER=' . Driver::Pgsql->value);
        DatabaseConnectionManager::resetInstance();

        self::assertTrue(
            (new Bootstrapper())->isMigrated(),
            'a server-backed database outlives the tree, so the marker stands without local files',
        );
    }

    #[Test]
    public function migrateSkipsWorkWhenTheMarkerIsTrusted(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $this->writeMarker($modules);

        self::assertSame([], (new Bootstrapper())->migrate());
    }

    #[Test]
    public function bootChecksStorageAndReturnsAnEmptyMigrationWhenTrusted(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $database = $this->dir . '/' . $module . '.db';
            file_put_contents($database, 'x');
            $this->setDatabase($module, $database);
        }

        $this->writeMarker($modules);

        self::assertSame([], (new Bootstrapper())->boot());
    }

    #[Test]
    public function migrateFailsWhenTheMarkerCannotBeWritten(): void
    {
        $modules = (new DatabaseMigrator())->databases();

        if ([] === $modules) {
            self::markTestSkipped('No module in this tree ships a migrator.');
        }

        foreach ($modules as $module) {
            $this->setDatabase($module, $this->dir . '/' . $module . '.db');
        }

        $path = self::markerPath();

        if (is_file($path)) {
            unlink($path);
        }

        self::assertTrue(mkdir($path, 0o775), 'a directory at the marker path makes the write fail.');

        try {
            (new Bootstrapper())->migrate();
            self::fail('a failed marker write must raise a KernelException.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('Cannot write the migration marker', $exception->getMessage());
            self::assertStringContainsString($path, $exception->getMessage());
        }
    }

    #[Test]
    public function anUnreadableMarkerIsTreatedAsUntrusted(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Root can read a file with mode 000.');
        }

        $path = self::markerPath();
        $this->writeMarker(['users']);
        self::assertTrue(chmod($path, 0o000));

        try {
            self::assertFalse((new Bootstrapper())->isMigrated());
        } finally {
            chmod($path, 0o644);
        }
    }

    #[Test]
    public function invalidateMigrationsFailsWhenTheMarkerCannotBeRemoved(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Directory permissions do not stop root from unlinking.');
        }

        $this->writeMarker(['users']);
        $cache = \dirname(self::markerPath());
        $previous = fileperms($cache) & 0o7777;
        self::assertTrue(chmod($cache, 0o555));
        clearstatcache();

        try {
            Bootstrapper::invalidateMigrations();
            self::fail('an unremovable marker must raise a KernelException.');
        } catch (KernelException $exception) {
            self::assertStringContainsString('Cannot remove the migration marker', $exception->getMessage());
        } finally {
            chmod($cache, $previous);
            clearstatcache();
        }
    }

    /**
     * Redirect one module's database to a temp file, remembering the previous
     * value so tearDown() can restore the process environment exactly.
     */
    private function setDatabase(string $module, string $path): void
    {
        $key = 'DB_' . strtoupper($module);

        if (!array_key_exists($key, $this->previousDb)) {
            $this->previousDb[$key] = getenv($key);
        }

        putenv($key . '=' . $path);
        DatabaseConnectionManager::resetInstance();
    }

    /**
     * @param list<string> $modules
     */
    private function writeMarker(array $modules): void
    {
        $path = self::markerPath();
        $dir = \dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }

        file_put_contents($path, [] === $modules ? '' : implode(PHP_EOL, $modules) . PHP_EOL);
    }

    /**
     * @return list<string>
     */
    private function markerModules(): array
    {
        $content = (string) file_get_contents(self::markerPath());
        $modules = [];

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $module = trim($line);

            if ('' !== $module) {
                $modules[] = $module;
            }
        }

        return $modules;
    }

    /**
     * @return list<array{from: string, to: string}>
     */
    private function hideMigrators(): array
    {
        $backup = sys_get_temp_dir() . '/nativa-bootstrapper-hidden-' . bin2hex(random_bytes(6));

        if (!mkdir($backup, 0o775, true) && !is_dir($backup)) {
            throw new \RuntimeException('Cannot create migrator backup dir: ' . $backup);
        }

        $hidden = [];

        foreach (glob(APP_BASE_PATH . '/src/Modules/*/Infrastructure/Persistence/Migrations/*DatabaseMigrator.php') ?: [] as $index => $file) {
            $to = $backup . '/' . $index . '-' . basename($file);

            if (!rename($file, $to)) {
                foreach (array_reverse($hidden) as $pair) {
                    @rename($pair['to'], $pair['from']);
                }
                @rmdir($backup);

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

        if ([] !== $hidden) {
            @rmdir(\dirname($hidden[0]['to']));
        }
    }

    private static function markerPath(): string
    {
        return AppPaths::instance()->cache(Bootstrapper::MARKER);
    }
}
