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
 * Installer refusals that run before any copy: invalid names on every entry
 * point and the missing-dependency message from add().
 */
final class ModuleInstallerRefusalTest extends TestCase
{
    use PreservesCache;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureCache();

        $this->root = sys_get_temp_dir() . '/nativa-installer-refusal-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->root);

        $this->restoreCache();

        parent::tearDown();
    }

    #[Test]
    public function everyEntryPointRefusesAnInvalidName(): void
    {
        $installer = $this->installer();

        $this->assertRefuses(fn () => $installer->add('bad-name'), "Invalid module name 'bad-name'");
        $this->assertRefuses(fn () => $installer->addWithDependencies('bad-name'), "Invalid module name 'bad-name'");
        $this->assertRefuses(fn () => $installer->reinstall('bad-name'), "Invalid module name 'bad-name'");
        $this->assertRefuses(fn () => $installer->installAll(['bad-name']), "Invalid module name 'bad-name'");
        $this->assertRefuses(fn () => $installer->remove('bad-name'), "Invalid module name 'bad-name'");
    }

    #[Test]
    public function removeRefusesTheKernelItself(): void
    {
        $this->assertRefuses(
            fn () => $this->installer()->remove('Core'),
            "Module 'Core' is the kernel itself",
        );
    }

    #[Test]
    public function addWithDependenciesRefusesAnInstalledModule(): void
    {
        $this->write('modules/Alpha/src/Alpha.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/Alpha.php', "<?php\n");

        $this->assertRefuses(
            fn () => $this->installer()->addWithDependencies('Alpha'),
            "Module 'Alpha' is already installed",
        );
    }

    #[Test]
    public function addRefusesAMissingDependencyBeforeCopying(): void
    {
        $this->write('modules/NeedsGhost/src/NeedsGhost.php', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\NeedsGhost;

use Modules\Ghost\Ghost;

final class NeedsGhost
{
    public function dependency(): string
    {
        return Ghost::class;
    }
}
PHP);

        $this->assertRefuses(
            fn () => $this->installer()->add('NeedsGhost'),
            'missing dependencies: Ghost',
        );
        self::assertDirectoryDoesNotExist($this->root . '/src/Modules/NeedsGhost');
    }

    #[Test]
    public function addRefusesAnUnknownModule(): void
    {
        $this->assertRefuses(
            fn () => $this->installer()->add('Absent'),
            "Module 'Absent' is not in the catalog",
        );
    }

    private function installer(): ModuleInstaller
    {
        return new ModuleInstaller(new ModuleCatalog(
            $this->root . '/modules',
            $this->root . '/src/Modules',
        ));
    }

    private function write(string $relative, string $content): void
    {
        $path = $this->root . '/' . $relative;
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        file_put_contents($path, $content);
    }

    private function assertRefuses(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException containing: ' . $message);
        } catch (RuntimeException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isDir() && !$entry->isLink()
                ? @rmdir($entry->getPathname())
                : @unlink($entry->getPathname());
        }

        @rmdir($path);
    }
}
