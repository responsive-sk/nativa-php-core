<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Kernel;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PreservesCache;

/**
 * ModuleLifecycleTest (task 3.3) — the round trip the CLI promises:
 *
 *   hash → add Scratch → its route 200s → second add refuses →
 *   remove → its route 404s → hash equals the pre-add value.
 *
 * Plus the negative from the guard's contract: removing a module another
 * installed module imports is refused, with the importing file named.
 *
 * Two process subtleties are load-bearing, not incidental:
 *
 * - The 404 leg runs in a SUBPROCESS. PHP's class table persists per
 *   process: after remove(), the in-process Router would still resolve the
 *   deleted ScratchAction (already declared) and answer 200 — the exact
 *   staleness trap the opcache incident taught us. A fresh `php -r` is the
 *   only honest 404.
 * - The tree hash excludes what the shell hash excludes (.git, volatile
 *   storage, sqlite journals) plus .phpunit.result.cache, which PHPUnit
 *   itself writes mid-run.
 */
final class ModuleLifecycleTest extends TestCase
{
    use PreservesCache;

    private const string LEAF = 'Scratch';

    private const string HOLDER = 'TempHolder';

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(APP_BASE_PATH . '/modules/' . self::LEAF)) {
            self::markTestSkipped('The catalogue is pruned to the export closure and does not carry the fixture.');
        }

        $this->captureCache();
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/modules/' . self::LEAF)) {
            $this->restoreCache();
        }

        parent::tearDown();
    }

    #[Test]
    public function roundTripLeavesAByteIdenticalTree(): void
    {
        $before = self::hashTree();

        try {
            $installer = ModuleInstaller::fromAppPaths();

            // Add the measured leaf; its route answers through the Kernel.
            $added = $installer->add(self::LEAF);
            $this->assertGreaterThan(0, $added['copied']);

            $kernel = new Kernel(new Router([APP_BASE_PATH . '/src/Modules']));
            $response = $kernel->handle(Request::create('GET', '/scratch'));
            $this->assertSame(200, $response->getStatusCode());

            // A second add refuses — the installed slice is never overwritten.
            try {
                $installer->add(self::LEAF);
                $this->fail('Second add should refuse.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('already installed', $e->getMessage());
            }

            $installer->remove(self::LEAF);

            // 404 in a FRESH process — see the class-table note above.
            $this->assertSame('404', $this->dispatchInSubprocess('/scratch'));

            // Negative: Scratch is imported by an installed holder → refusal names it.
            self::createHolderFixture();
            $installer = ModuleInstaller::fromAppPaths();
            $installer->add(self::LEAF);
            $installer->add(self::HOLDER);

            try {
                $installer->remove(self::LEAF);
                $this->fail('Removal while imported should refuse.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString(self::HOLDER, $e->getMessage());
            }
        } finally {
            self::cleanup();
        }

        $this->assertSame($before, self::hashTree(), 'Round trip must leave a byte-identical tree.');
    }

    /**
     * The slice leaves the module set in one rename, before a single file is
     * deleted. A delete that fails afterwards must not turn a removal that has
     * already happened into an error: the module is gone, the trash path is
     * named as a leftover and the next operation sweeps it.
     *
     * The failure is a `locked/` directory with mode 0500, so unlinking its
     * child is refused for a normal user. Root bypasses the mode, so the test
     * skips there and says why rather than passing on a write it did not stop.
     */
    #[Test]
    public function removalRenamesBeforeDeleting(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Running as root: mode 0500 does not block unlink, so the delete cannot be made to fail.');
        }

        ModuleInstaller::fromAppPaths()->add(self::LEAF);

        $locked = APP_BASE_PATH . '/src/Modules/' . self::LEAF . '/locked';

        if (!is_dir($locked) && !mkdir($locked, 0o775, true) && !is_dir($locked)) {
            throw new RuntimeException('Cannot create the locked fixture directory: ' . $locked);
        }

        file_put_contents($locked . '/kept.txt', "a file the delete cannot remove\n");
        chmod($locked, 0o500);

        try {
            $result = ModuleInstaller::fromAppPaths()->remove(self::LEAF, true);
            $report = implode("\n", $result['leftovers']);

            $this->assertStringContainsString(
                '/src/Modules/.trash-' . self::LEAF . '-',
                $report,
                'a failed trash delete must name the trash path it left behind.',
            );
            $this->assertStringContainsString('could not be deleted', $report);
            $this->assertDirectoryDoesNotExist(APP_BASE_PATH . '/src/Modules/' . self::LEAF);
        } finally {
            foreach (glob(APP_BASE_PATH . '/src/Modules/.trash-' . self::LEAF . '-*') ?: [] as $trash) {
                foreach (glob($trash . '/locked', GLOB_ONLYDIR) ?: [] as $dir) {
                    chmod($dir, 0o775);
                }

                if (is_dir($trash)) {
                    ModuleInstaller::deleteTree($trash);
                }
            }
        }
    }

    /**
     * Installing a slice must drop the first-request migration marker.
     *
     * The marker says "the migrators of this module set have run"; a new
     * module is a new set. Left standing, it suppressed the new module's
     * migration and the first admin write died on a missing table
     * (`audit_log`, Boot 16) — no table, no audit row, 500 on a create.
     */
    #[Test]
    public function installingAModuleInvalidatesTheMigrationMarker(): void
    {
        $marker = APP_BASE_PATH . '/storage/cache/.migrations-applied';

        if (!is_dir(dirname($marker)) && !mkdir(dirname($marker), 0o775, true) && !is_dir(dirname($marker))) {
            throw new RuntimeException('Cannot create storage/cache: ' . dirname($marker));
        }

        file_put_contents($marker, "config\n");

        try {
            $installer = ModuleInstaller::fromAppPaths();
            $installer->add(self::LEAF);

            $this->assertFileDoesNotExist(
                $marker,
                'Installing a module must invalidate the first-request migration marker.',
            );
        } finally {
            self::removeLeaf();
        }
    }

    /**
     * Dispatch one path through a fresh interpreter and return the status.
     */
    private function dispatchInSubprocess(string $path): string
    {
        $init = var_export(APP_BASE_PATH . '/src/init.php', true);
        $code = 'require ' . $init . '; '
            . '$router = new Modules\\Core\\Interfaces\\HTTP\\Router([APP_BASE_PATH . \'/src/Modules\']); '
            . '$kernel = new Modules\\Core\\Interfaces\\HTTP\\Kernel($router); '
            . '$response = $kernel->handle(Modules\\Core\\Infrastructure\\Http\\Request::create('
            . '"GET", ' . var_export($path, true) . ')); '
            . 'echo $response->getStatusCode();';

        $lines = [];
        $exit = -1;
        exec('php -r ' . escapeshellarg($code) . ' 2>&1', $lines, $exit);

        $this->assertSame(0, $exit, 'Subprocess dispatch failed: ' . implode("\n", $lines));

        return trim(implode('', $lines));
    }

    /**
     * The code is not the data: removal deletes the slice and names what the
     * module wrote, so an operator can back it up or delete it on purpose.
     *
     * Both shapes are created here rather than borrowed from an installed
     * module: the database file and a module-scoped uploads directory. The
     * test fails if either is missing from the report, and it also asserts the
     * files are still there afterwards, because a report that describes a
     * deletion it also performed is worse than no report.
     */
    #[Test]
    public function removalReportsTheDatabaseAndTheUploadsItKeeps(): void
    {
        $db = APP_BASE_PATH . '/storage/data/' . strtolower(self::LEAF) . '.db';
        $uploads = APP_BASE_PATH . '/storage/uploads/' . strtolower(self::LEAF);

        ModuleInstaller::fromAppPaths()->add(self::LEAF);

        try {
            file_put_contents($db, "sqlite placeholder\n");

            if (!is_dir($uploads) && !mkdir($uploads, 0o775, true) && !is_dir($uploads)) {
                throw new RuntimeException('Cannot create the uploads fixture dir: ' . $uploads);
            }

            file_put_contents($uploads . '/cover.txt', "a cover\n");

            $result = ModuleInstaller::fromAppPaths()->remove(self::LEAF, true);
            $report = implode("\n", $result['leftovers']);

            self::assertStringContainsString(
                $db . ' (module database — kept)',
                $report,
                'removal did not name the module database it left behind.',
            );
            self::assertStringContainsString(
                $uploads . ' (module uploads — kept)',
                $report,
                'removal did not name the module uploads it left behind.',
            );

            self::assertFileExists($db, 'the report named the database, so removal must not delete it.');
            self::assertFileExists($uploads . '/cover.txt', 'the report named the uploads, so removal must not delete them.');
        } finally {
            if (is_file($db)) {
                unlink($db);
            }

            if (is_dir($uploads)) {
                ModuleInstaller::deleteTree($uploads);
            }
        }
    }

    /**
     * `--force` is the one way past the importer guard, and it must say which
     * files it overrode: the holders keep a class that no longer exists, so the
     * operator needs the list to repair or remove them.
     */
    #[Test]
    public function forcedRemovalReportsTheHoldersItOverrides(): void
    {
        self::createHolderFixture();

        try {
            $installer = ModuleInstaller::fromAppPaths();
            $installer->add(self::LEAF);
            $installer->add(self::HOLDER);

            $result = $installer->remove(self::LEAF, true);
            $holders = implode("\n", $result['holders']);

            $this->assertStringContainsString(self::HOLDER, $holders, 'A forced removal must name the holder it overrode.');
            $this->assertStringContainsString('Holder.php', $holders);
            $this->assertDirectoryDoesNotExist(APP_BASE_PATH . '/src/Modules/' . self::LEAF);
            $this->assertDirectoryExists(APP_BASE_PATH . '/src/Modules/' . self::HOLDER);
        } finally {
            self::cleanup();
        }
    }

    /**
     * A throwaway catalog fixture: one file importing the leaf, so the
     * removal guard has a holder to name. Removed in cleanup().
     */
    private static function createHolderFixture(): void
    {
        $dir = APP_BASE_PATH . '/modules/' . self::HOLDER . '/src';

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create holder fixture dir: ' . $dir);
        }

        file_put_contents(
            APP_BASE_PATH . '/modules/' . self::HOLDER . '/module.json',
            json_encode([
                'name'        => self::HOLDER,
                'version'     => '0.0.1',
                'description' => 'Lifecycle-test fixture (removed by the test).',
                'routes'      => [],
                'scripts'     => [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );

        file_put_contents(
            $dir . '/Holder.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\TempHolder\\Application;\n\nuse Modules\\Scratch\\ScratchService;\n\n/** Lifecycle-test fixture: exists only so the removal guard has a holder to name. */\nfinal class Holder\n{\n    public function service(): string\n    {\n        return ScratchService::class;\n    }\n}\n",
        );
    }

    /**
     * Best-effort restore: every step is attempted even if one fails, the
     * first failure rethrown afterwards — a half-cleaned tree must be loud.
     * Explicit per-step blocks (not a dynamic dispatch loop): PHPStan sees
     * the @throws on each step, so the catches are provably live.
     */
    private static function cleanup(): void
    {
        /** @var list<RuntimeException> $failures */
        $failures = [];

        try {
            self::removeHolder();
        } catch (RuntimeException $e) {
            $failures[] = $e;
        }

        try {
            self::removeLeaf();
        } catch (RuntimeException $e) {
            $failures[] = $e;
        }

        try {
            self::deleteHolderFixture();
        } catch (RuntimeException $e) {
            $failures[] = $e;
        }

        if ([] !== $failures) {
            throw $failures[0];
        }
    }

    /**
     * @throws RuntimeException
     */
    private static function removeHolder(): void
    {
        $installer = ModuleInstaller::fromAppPaths();

        try {
            $installer->remove(self::HOLDER);
        } catch (RuntimeException $e) {
            if (!str_contains($e->getMessage(), 'is not installed')) {
                throw $e;
            }
        }
    }

    /**
     * @throws RuntimeException
     */
    private static function removeLeaf(): void
    {
        $installer = ModuleInstaller::fromAppPaths();

        try {
            $installer->remove(self::LEAF, true);
        } catch (RuntimeException $e) {
            if (!str_contains($e->getMessage(), 'is not installed')) {
                throw $e;
            }
        }
    }

    /**
     * @throws RuntimeException
     */
    private static function deleteHolderFixture(): void
    {
        $dir = APP_BASE_PATH . '/modules/' . self::HOLDER;

        if (is_dir($dir)) {
            ModuleInstaller::deleteTree($dir);
        }
    }

    /**
     * md5 over every tracked byte, sorted — the in-test twin of the shell
     * `find … | sort | md5sum` from the Mono/Cardboard measurements.
     *
     * Streamed (hash_update per file): the first version held every file's
     * content in one array and died at 128M on vendor/ — a test harness
     * that OOMs on a normal tree is a broken harness.
     */
    private static function hashTree(): string
    {
        $base = APP_BASE_PATH;
        $paths = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            $rel = substr($file->getPathname(), strlen($base) + 1);
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);

            if (!self::isExcluded($rel)) {
                $paths[] = $rel;
            }
        }

        sort($paths);

        $ctx = hash_init('md5');

        foreach ($paths as $rel) {
            hash_update($ctx, $rel . "\0");
            $content = file_get_contents($base . '/' . $rel);
            hash_update($ctx, is_string($content) ? $content : '');
            hash_update($ctx, "\0");
        }

        return hash_final($ctx);
    }

    private static function isExcluded(string $rel): bool
    {
        if (str_starts_with($rel, '.git/') || '.phpunit.result.cache' === $rel) {
            return true;
        }

        if (str_starts_with($rel, 'storage/logs/')
            || str_starts_with($rel, 'storage/cache/')
            || str_starts_with($rel, 'storage/sessions/')
        ) {
            return true;
        }

        // pnpm's dependency store and every package-local `node_modules/`:
        // gitignored state, and full of symlinks the hash walk would report as
        // leaves and then try to read as files (`file_get_contents(): ... Is a
        // directory`). Measured twice: on `Frontend/packages/griffe/node_modules/lit`
        // after griffe gained the `lit` dependency, and on
        // `themes/gallery/node_modules/vite` after the gallery moved under this
        // tree and `pnpm install` ran beside it. Not part of the tree.
        if (1 === preg_match('#(?:^|/)node_modules(/|$)#', $rel)) {
            return true;
        }

        if (str_starts_with($rel, 'storage/data/')) {
            foreach (['.db', '.db-wal', '.db-shm', '.db-journal'] as $suffix) {
                if (str_ends_with($rel, $suffix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
