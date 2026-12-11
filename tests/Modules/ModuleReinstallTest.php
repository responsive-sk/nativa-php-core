<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleCatalog;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PreservesCache;

/**
 * Reinstall is one operation: the drifted slice is replaced by its catalogue
 * copy, and a failed swap puts the previous slice back.
 *
 * The failure fixture is the dangling symlink from ModuleAtomicInstallTest,
 * added to the catalogue after the good slice was installed, so the copy fails
 * deterministically for any user.
 */
final class ModuleReinstallTest extends TestCase
{
    use PreservesCache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureCache();

        self::cleanup('TempDrift', 'TempImportBase', 'TempImportHolder');
    }

    protected function tearDown(): void
    {
        self::cleanup('TempDrift', 'TempImportBase', 'TempImportHolder');

        $this->restoreCache();

        parent::tearDown();
    }

    #[Test]
    public function reinstallRestoresADriftedSlice(): void
    {
        $module = 'TempDrift';

        self::writeModule($module);
        ModuleInstaller::fromAppPaths()->add($module);

        $installed = APP_BASE_PATH . '/src/Modules/' . $module . '/src/' . $module . '.php';
        file_put_contents($installed, "<?php\n\n// operator edit that must not survive a reinstall\n");

        $catalog = ModuleCatalog::fromAppPaths();
        $this->assertSame('drifted', $catalog->drift($module)['status']);

        $result = ModuleInstaller::fromAppPaths()->reinstall($module);

        $this->assertGreaterThan(0, $result['copied']);
        $this->assertSame('identical', $catalog->drift($module)['status']);
        $this->assertSame([], $result['leftovers']);
    }

    #[Test]
    public function reinstallRestoresThePreviousSlice(): void
    {
        $module = 'TempDrift';

        self::writeModule($module);
        ModuleInstaller::fromAppPaths()->add($module);

        $installed = APP_BASE_PATH . '/src/Modules/' . $module . '/src/' . $module . '.php';
        $good = (string) file_get_contents($installed);

        self::writeModule($module, broken: true);

        try {
            ModuleInstaller::fromAppPaths()->reinstall($module);
            $this->fail('A catalogue copy with a dangling symlink must not replace the slice.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("Cannot reinstall '" . $module . "': the previous slice was restored:", $e->getMessage());
            $this->assertStringContainsString('broken.php', $e->getMessage());
        }

        $this->assertDirectoryExists(APP_BASE_PATH . '/src/Modules/' . $module);
        $this->assertSame($good, (string) file_get_contents($installed), 'The previous slice must be untouched.');
        $this->assertSame([], glob(APP_BASE_PATH . '/src/Modules/.install-' . $module . '-*') ?: []);
        $this->assertSame([], glob(APP_BASE_PATH . '/src/Modules/.trash-' . $module . '-*') ?: []);
    }

    #[Test]
    public function reinstallRefusesAModuleThatIsNotInstalled(): void
    {
        $module = 'TempDrift';

        self::writeModule($module);

        try {
            ModuleInstaller::fromAppPaths()->reinstall($module);
            $this->fail('A module that is not installed cannot be reinstalled.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('is not installed', $e->getMessage());
        }

        $this->assertDirectoryDoesNotExist(APP_BASE_PATH . '/src/Modules/' . $module);
    }

    #[Test]
    public function reinstallIgnoresImporters(): void
    {
        $base = 'TempImportBase';
        $holder = 'TempImportHolder';

        self::writeModule($base);
        self::writeModule($holder, imports: $base);

        $installer = ModuleInstaller::fromAppPaths();
        $installer->addWithDependencies($holder);

        $this->assertDirectoryExists(APP_BASE_PATH . '/src/Modules/' . $holder);

        $result = $installer->reinstall($base);

        $this->assertGreaterThan(0, $result['copied']);
        $this->assertDirectoryExists(APP_BASE_PATH . '/src/Modules/' . $holder);
        $this->assertFileExists(APP_BASE_PATH . '/src/Modules/' . $holder . '/src/' . $holder . '.php');
    }

    private static function writeModule(string $name, ?string $imports = null, bool $broken = false): void
    {
        $root = APP_BASE_PATH . '/modules/' . $name;
        $dir = $root . '/src';

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the fixture directory: ' . $dir);
        }

        file_put_contents(
            $root . '/module.json',
            json_encode([
                'name'        => $name,
                'version'     => '0.0.1',
                'description' => 'Reinstall test fixture (removed by the test).',
                'routes'      => [],
                'scripts'     => [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );

        $use = null === $imports ? '' : 'use Modules\\' . $imports . '\\' . $imports . ";\n\n";
        $body = null === $imports
            ? 'final class ' . $name . "\n{\n}\n"
            : 'final class ' . $name . "\n{\n    public function dependency(): string\n    {\n        return " . $imports . "::class;\n    }\n}\n";

        file_put_contents(
            $dir . '/' . $name . '.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\" . $name . ";\n\n" . $use . $body,
        );

        if (!$broken) {
            return;
        }

        $link = $dir . '/broken.php';

        if (is_link($link) || is_file($link)) {
            @unlink($link);
        }

        if (false === @symlink('../missing/Target.php', $link)) {
            self::markTestSkipped('This platform cannot create symlinks; the copy-failure fixture needs one.');
        }
    }

    private static function cleanup(string ...$names): void
    {
        $installer = ModuleInstaller::fromAppPaths();

        foreach (array_reverse($names) as $name) {
            try {
                $installer->remove($name, true);
            } catch (RuntimeException $e) {
                if (!str_contains($e->getMessage(), 'is not installed')) {
                    throw $e;
                }
            }

            foreach (['install', 'trash'] as $kind) {
                foreach (glob(APP_BASE_PATH . '/src/Modules/.' . $kind . '-' . $name . '-*') ?: [] as $path) {
                    if (is_dir($path)) {
                        ModuleInstaller::deleteTree($path);
                    }
                }
            }

            $dir = APP_BASE_PATH . '/modules/' . $name;

            if (is_dir($dir)) {
                ModuleInstaller::deleteTree($dir);
            }
        }
    }
}
