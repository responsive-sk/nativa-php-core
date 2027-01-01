<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\CurlRegistryTransport;
use Modules\Tooling\ModuleCatalog;
use Modules\Tooling\ModuleInstaller;
use Modules\Tooling\ModuleRegistry;
use Modules\Tooling\RegistryTransport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\ToolingCurl;
use Tests\Support\Fakes\ToolingFs;

/**
 * ToolingBuiltinCoverageTest — the filesystem and transport failures that
 * need a controlled builtin call instead of a race or a broken disk.
 */
final class ToolingBuiltinCoverageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nativa-tooling-builtins-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
        mkdir($this->root . '/storage', 0o775, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->root);
    }

    #[Test]
    public function curlInitFailureIsReportedAsARuntimeRefusal(): void
    {
        $this->assertRefuses(
            fn () => ToolingCurl::with(
                static fn (?string $url): bool => false,
                fn () => (new CurlRegistryTransport())->get('https://example.test/registry.json', 100),
            ),
            'Could not initialise the registry HTTP client.',
        );
    }

    #[Test]
    public function flushPageCacheReturnsZeroWhenGlobFails(): void
    {
        $installer = $this->installer();

        self::assertSame(
            0,
            ToolingFs::with(
                'glob',
                static fn (string $pattern, int $flags): bool => false,
                fn () => $installer->flushPageCache(),
            ),
        );
    }

    #[Test]
    public function stageReportsTempnamArchiveWriteAndDirectoryFailures(): void
    {
        $registry = $this->registry();
        $stage = new \ReflectionMethod(ModuleRegistry::class, 'stage');
        $entry = $this->entry('archive-body');

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'tempnam',
                static fn (string $directory, string $prefix): bool => false,
                fn () => $stage->invoke($registry, 'Alpha', $entry),
            ),
            'Could not create a temporary file for the module archive.',
        );

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'file_put_contents',
                static function (string $filename, mixed $data, int $flags = 0): int|false {
                    if (str_ends_with($filename, '.tar.gz')) {
                        return false;
                    }

                    return 0 === $flags
                        ? \file_put_contents($filename, $data)
                        : \file_put_contents($filename, $data, $flags);
                },
                fn () => $stage->invoke($registry, 'Alpha', $entry),
            ),
            'Could not write the archive for',
        );

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'mkdir',
                static function (string $directory, int $permissions = 0o777, bool $recursive = false): bool {
                    if (str_contains($directory, 'nativa-module-Alpha-')) {
                        return false;
                    }

                    return $recursive
                        ? \mkdir($directory, $permissions, true)
                        : \mkdir($directory, $permissions);
                },
                fn () => $stage->invoke($registry, 'Alpha', $entry),
            ),
            'Could not create a temporary directory for',
        );
    }

    #[Test]
    public function writeLockReportsTempnamAndWriteFailures(): void
    {
        $registry = $this->registry();
        $writeLock = new \ReflectionMethod(ModuleRegistry::class, 'writeLock');
        $lock = ['schema_version' => 1, 'snapshot' => null, 'modules' => []];

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'tempnam',
                static fn (string $directory, string $prefix): bool => false,
                fn () => $writeLock->invoke($registry, $lock),
            ),
            'Could not create a temporary registry lock file.',
        );

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'file_put_contents',
                static function (string $filename, mixed $data, int $flags = 0): int|false {
                    if (str_contains($filename, '.module-registry-')) {
                        return false;
                    }

                    return 0 === $flags
                        ? \file_put_contents($filename, $data)
                        : \file_put_contents($filename, $data, $flags);
                },
                fn () => $writeLock->invoke($registry, $lock),
            ),
            'Cannot write the registry lock at',
        );
    }

    #[Test]
    public function prepareInstallRefusesAPlannedDependencyThatLeavesTheCatalogue(): void
    {
        mkdir($this->root . '/modules/Beta/src', 0o775, true);
        file_put_contents($this->root . '/modules/Beta/src/Beta.php', "<?php\n");

        $catalog = new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules');
        $index = json_encode([
            'schema_version' => 1,
            'modules'        => [
                'Top' => [
                    'requires' => ['Beta'],
                    'archive'  => 'https://registry.test/archives/Top.tar.gz',
                    'sha256'   => str_repeat('a', 64),
                    'version'  => '1.0.0',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $registry = new ModuleRegistry(
            $catalog,
            new ModuleInstaller($catalog),
            new class ($index) implements RegistryTransport {
                public function __construct(private readonly string $index)
                {
                }

                public function get(string $url, int $limit): string
                {
                    return $this->index;
                }
            },
            'https://registry.test/registry.json',
            $this->root . '/modules',
            $this->root . '/storage/module-registry.json',
        );
        $beta = $this->root . '/modules/Beta';

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'is_dir',
                static function (string $path) use ($beta): bool {
                    if ($path !== $beta) {
                        return \is_dir($path);
                    }

                    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                        if ('walk' === $frame['function']) {
                            return true;
                        }
                    }

                    return false;
                },
                fn () => $registry->install('Top'),
            ),
            "Cannot install 'Top': module 'Beta' is not installed, catalogued or in the registry.",
        );

        self::assertDirectoryDoesNotExist($this->root . '/modules/Top');
    }

    #[Test]
    public function replaceCatalogueRestoresTheTrashWhenTheStagingMoveFails(): void
    {
        $parent = $this->root . '/replace';
        $catalogue = $parent . '/Alpha';
        mkdir($catalogue . '/src', 0o775, true);
        file_put_contents($catalogue . '/src/Old.php', "<?php\n");

        $source = $this->root . '/replace-source';
        mkdir($source . '/src', 0o775, true);
        file_put_contents($source . '/src/Alpha.php', "<?php\n");

        $replace = new \ReflectionMethod(ModuleRegistry::class, 'replaceCatalogue');

        $this->assertRefuses(
            fn () => ToolingFs::with(
                'rename',
                static function (string $from, string $to) use ($catalogue): bool {
                    if (str_contains($from, '/.install-') && $to === $catalogue) {
                        return false;
                    }

                    return \rename($from, $to);
                },
                fn () => $replace->invoke($this->registry(), 'Alpha', $catalogue, $source),
            ),
            'Cannot move the new catalogue of Alpha into place.',
        );

        self::assertFileExists($catalogue . '/src/Old.php');
        self::assertFileDoesNotExist($catalogue . '/src/Alpha.php');
        self::assertSame([], glob($parent . '/.install-*') ?: []);
        self::assertSame([], glob($parent . '/.trash-*') ?: []);
    }

    private function installer(): ModuleInstaller
    {
        return new ModuleInstaller(new ModuleCatalog(
            $this->root . '/modules',
            $this->root . '/src/Modules',
        ));
    }

    private function registry(): ModuleRegistry
    {
        $catalog = new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules');

        return new ModuleRegistry(
            $catalog,
            new ModuleInstaller($catalog),
            new class () implements RegistryTransport {
                public function get(string $url, int $limit): string
                {
                    return 'archive-body';
                }
            },
            'https://registry.test/registry.json',
            $this->root . '/modules',
            $this->root . '/storage/module-registry.json',
        );
    }

    /**
     * @return array{requires: list<string>, archive: string, sha256: string, version: ?string}
     */
    private function entry(string $body): array
    {
        return [
            'requires' => [],
            'archive'  => 'https://registry.test/archives/Alpha.tar.gz',
            'sha256'   => hash('sha256', $body),
            'version'  => '1.0.0',
        ];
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
