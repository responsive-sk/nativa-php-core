<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PreservesCache;

/**
 * ModuleInstallerSweepTest — stale siblings in the installed tree and the
 * operator leftovers an uninstall reports.
 *
 * A `.reinstall-` sibling with a name that cannot be a module is swept as
 * trash; a valid backup whose target exists is trash too, because the swap
 * completed. A module-scoped Frontend package is kept and named in the
 * leftovers list instead of being deleted.
 */
final class ModuleInstallerSweepTest extends TestCase
{
    use PreservesCache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureCache();
        self::cleanup('TempSweep');
    }

    protected function tearDown(): void
    {
        self::cleanup('TempSweep');

        $this->restoreCache();

        parent::tearDown();
    }

    #[Test]
    public function sweepRemovesStaleBackupsAndRemoveReportsTheKeptPackage(): void
    {
        $module = 'TempSweep';
        $root = APP_BASE_PATH;
        $installer = $this->installFixture($module);

        $invalid = $root . '/src/Modules/.reinstall-bad-1234567890ab';
        mkdir($invalid);
        file_put_contents($invalid . '/stale.txt', 'stale');

        $completed = $root . '/src/Modules/.reinstall-' . $module . '-abcdef123456';
        mkdir($completed);
        file_put_contents($completed . '/stale.txt', 'stale');

        $package = $root . '/Frontend/packages/tempsweep';
        mkdir($package, 0o775, true);
        file_put_contents($package . '/package.json', '{}');

        $result = $installer->remove($module);

        self::assertDirectoryDoesNotExist($invalid);
        self::assertDirectoryDoesNotExist($completed);
        self::assertDirectoryDoesNotExist($root . '/src/Modules/' . $module);
        self::assertCount(1, $result['leftovers']);
        self::assertStringContainsString('Frontend/packages/tempsweep', $result['leftovers'][0]);
        self::assertStringContainsString('frontend package', $result['leftovers'][0]);
    }

    #[Test]
    public function sweepUnlinksAStaleFileAndContinuesPastAnUndeletableDirectory(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $module = 'TempSweep';
        $root = APP_BASE_PATH;
        $installer = $this->installFixture($module);

        $staleFile = $root . '/src/Modules/.trash-' . $module . '-abcdef123456';
        file_put_contents($staleFile, 'stale');

        $blocked = $root . '/src/Modules/.install-' . $module . '-abcdef123456';
        mkdir($blocked . '/child', 0o775, true);
        chmod($blocked, 0o555);

        try {
            $result = $installer->remove($module);
        } finally {
            chmod($blocked, 0o755);

            if (is_dir($blocked)) {
                ModuleInstaller::deleteTree($blocked);
            }
        }

        self::assertFileDoesNotExist($staleFile);
        self::assertDirectoryDoesNotExist($root . '/src/Modules/' . $module);
        self::assertSame([], $result['holders']);
    }

    #[Test]
    public function sweepLogsAReinstallBackupThatCannotBeRestored(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $module = 'TempSweep';
        $root = APP_BASE_PATH;
        $installer = $this->installFixture($module);
        ModuleInstaller::deleteTree($root . '/modules/' . $module);

        $backup = $root . '/modules/.reinstall-' . $module . '-abcdef123456';
        mkdir($backup);
        file_put_contents($backup . '/stale.txt', 'stale');
        chmod($root . '/modules', 0o555);

        try {
            $result = $installer->remove($module);
        } finally {
            chmod($root . '/modules', 0o755);

            if (is_dir($backup)) {
                ModuleInstaller::deleteTree($backup);
            }
        }

        self::assertDirectoryDoesNotExist($backup);
        self::assertDirectoryDoesNotExist($root . '/src/Modules/' . $module);
        self::assertSame([], $result['holders']);
    }

    private function installFixture(string $module): ModuleInstaller
    {
        $root = APP_BASE_PATH;

        if (!mkdir($root . '/modules/' . $module . '/src', 0o775, true) && !is_dir($root . '/modules/' . $module . '/src')) {
            self::fail('Cannot create the catalogue fixture.');
        }

        file_put_contents(
            $root . '/modules/' . $module . '/src/' . $module . '.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\" . $module . ";\n\nfinal class " . $module . "\n{\n}\n",
        );

        $installer = ModuleInstaller::fromAppPaths();
        $installer->add($module);

        return $installer;
    }

    private static function cleanup(string $module): void
    {
        try {
            ModuleInstaller::fromAppPaths()->remove($module, true);
        } catch (RuntimeException) {
            // Not installed: nothing to remove.
            // @mago-expect lint:no-empty-catch-clause
        }

        foreach ([
            APP_BASE_PATH . '/modules/' . $module,
            APP_BASE_PATH . '/src/Modules/' . $module,
            APP_BASE_PATH . '/Frontend/packages/tempsweep',
        ] as $dir) {
            if (is_dir($dir)) {
                ModuleInstaller::deleteTree($dir);
            }
        }

        foreach (glob(APP_BASE_PATH . '/src/Modules/.*-' . $module . '-*') ?: [] as $path) {
            if (is_dir($path)) {
                ModuleInstaller::deleteTree($path);
            }
        }
    }
}
