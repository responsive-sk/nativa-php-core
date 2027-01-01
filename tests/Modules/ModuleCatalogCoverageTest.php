<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\ToolingFs;

/**
 * Direct ModuleCatalog coverage for the install lookup, missing-root lists and
 * scanner edge branches. The CLI tests exercise the common paths; these cases
 * pin the refusals and route-expression branches without a lifecycle run.
 */
final class ModuleCatalogCoverageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nativa-catalog-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->root);
    }

    #[Test]
    public function installedManifestReadsTheSliceAndRefusesMissingOrInvalidNames(): void
    {
        $this->write('modules/Alpha/src/Alpha.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/Alpha.php', "<?php\n");

        $catalog = $this->catalog();

        self::assertSame('Alpha', $catalog->installedManifest('Alpha')->name);

        $this->assertRefuses(fn () => $catalog->installedManifest('Beta'), "Module 'Beta' is not installed.");
        $this->assertRefuses(fn () => $catalog->installedManifest('Themes'), "'Themes' is a module GROUP");
        $this->assertRefuses(fn () => $catalog->installedManifest('bad-name'), "Invalid module name 'bad-name'");

        $this->assertRefuses(fn () => $catalog->manifest('Themes'), "'Themes' is a catalogue GROUP");
        $this->assertRefuses(fn () => $catalog->manifest('Absent'), "Module 'Absent' is not in the catalog");
    }

    #[Test]
    public function missingRootsListNoModulesAndInvalidLookupsReturnNull(): void
    {
        $catalog = new ModuleCatalog($this->root . '/missing-modules', $this->root . '/missing-src');

        self::assertSame([], $catalog->catalogued());
        self::assertSame([], $catalog->installed());
        self::assertNull($catalog->cataloguePath('Alpha'));
        self::assertSame([], $catalog->installedCopies('Themes'));
        self::assertFalse($catalog->isInstalled('Alpha'));
    }

    #[Test]
    public function manifestScansRouteExpressionBranches(): void
    {
        $this->write('modules/Top/src/Top.php', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\Top;

#[Route('/top')]
function top(): void
{
}

#[Route(path: '/unterminated)]
function broken(): void
{
}
PHP);
        $this->write('modules/Alpha/src/Action.php', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\Alpha;

final class Action
{
    public const PATH = '/constant';
    public const NUMBER = 42;

    #[Route('/literal', method: 'POST', name: 'alpha.action')]
    public function literal(): void
    {
    }

    #[Route(path: self::PATH, method: 'PATCH')]
    public function constant(): void
    {
    }

    #[Route('/positional')]
    public function positional(): void
    {
    }

    #[Route(path: '/escaped\'quote')]
    public function escaped(): void
    {
    }

    #[Route(path: '/nested', opts: ['a' => 'b'])]
    public function nested(): void
    {
    }

    #[Route(path: '')]
    public function emptyPath(): void
    {
    }

    #[Route(path: Missing::PATH)]
    public function unknownConstant(): void
    {
    }

    #[Route(path: , method: 'GET')]
    public function absentPath(): void
    {
    }
}
PHP);

        $top = $this->catalog()->manifest('Top');
        self::assertSame([['file' => 'src/Top.php', 'path' => '/top', 'method' => 'GET', 'name' => null]], $top->routes);

        $alpha = $this->catalog()->manifest('Alpha');
        $paths = array_column($alpha->routes, 'path');

        self::assertContains('/literal', $paths);
        self::assertContains('/constant', $paths);
        self::assertContains('/positional', $paths);
        self::assertContains('/escaped\'quote', $paths);
        self::assertContains('/nested', $paths);

        $literal = $alpha->routes[0];
        self::assertSame('POST', $literal['method']);
        self::assertSame('alpha.action', $literal['name']);
    }

    #[Test]
    public function manifestScansAttributesThemesDependenciesAndAssets(): void
    {
        $this->write('modules/Themeish/src/Widget.php', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\Themeish;

use Modules\Themes\Thing\Thing;

#[AsMigrator]
#[AsMiddleware]
#[AsNavBadge]
#[AsMarkdownBlock]
#[AsShellContextProvider]
final class Widget implements ThemeModule
{
}
PHP);
        $this->write('modules/Themeish/assets/app.css', 'body{}');
        $this->write('modules/Themeish/README.md', 'not an asset');

        $manifest = $this->catalog()->manifest('Themeish');

        self::assertSame(['src/Widget.php'], $manifest->migrators);
        self::assertSame(['src/Widget.php'], $manifest->middleware);
        self::assertSame(['src/Widget.php'], $manifest->navBadges);
        self::assertSame(['src/Widget.php'], $manifest->markdownBlocks);
        self::assertSame(['src/Widget.php'], $manifest->shellProviders);
        self::assertSame(['src/Widget.php'], $manifest->themeModules);
        self::assertSame(['assets/app.css'], $manifest->assets);
        self::assertSame(['Thing'], $manifest->dependencies);
    }

    #[Test]
    public function manifestScansTokenEdgeBranches(): void
    {
        $this->write('modules/Edges/src/Truncated.php', '<?php class');
        $this->write('modules/Edges/src/NonString.php', '<?php class extends {}');
        $this->write('modules/Edges/src/NoBrace.php', '<?php class NoBrace');
        $this->write('modules/Edges/src/Unclosed.php', '<?php class Unclosed {');
        $this->write('modules/Edges/src/Edges.php', <<<'PHP'
<?php

namespace Modules\Edges;

final class Edges
{
    public const string A = 'a', B = 'b';
    public const array LIST = ['a' => 'b'];
    public const number = 1 + 2;
    public const = 'bad';
    public const string T = "x{$y}z";
    public const string BIN = b"bin";

    public function template(): string
    {
        $x = 'y';

        return "pre {$x} post";
    }

    #[Route(path: $dynamic)]
    public function dynamic(): void
    {
    }
}
PHP);

        $manifest = $this->catalog()->manifest('Edges');

        self::assertSame('Edges', $manifest->name);
        self::assertSame([], $manifest->routes);
    }

    #[Test]
    public function aGroupNameHasNoCataloguePath(): void
    {
        $group = ModuleCatalog::catalogueGroups()[0];

        self::assertNull($this->catalog()->cataloguePath($group));
    }

    #[Test]
    public function malformedModuleJsonIsIgnored(): void
    {
        $this->write('modules/Beta/src/Beta.php', "<?php\n");
        $this->write('modules/Beta/module.json', '{not json');
        $this->write('modules/Gamma/src/Gamma.php', "<?php\n");
        $this->write('modules/Gamma/module.json', '["not", "an", "object"]');

        self::assertNull($this->catalog()->manifest('Beta')->extra);
        self::assertNull($this->catalog()->manifest('Gamma')->extra);
    }

    #[Test]
    public function manifestSkipsAnUnreadablePhpFile(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $this->write('modules/Alpha/src/Alpha.php', "<?php\n");
        $unreadable = $this->root . '/modules/Alpha/src/Unreadable.php';
        file_put_contents($unreadable, "<?php\n");
        chmod($unreadable, 0o000);

        set_error_handler(static fn (): bool => true);

        try {
            $manifest = $this->catalog()->manifest('Alpha');

            self::assertSame('Alpha', $manifest->name);
            self::assertSame([], $manifest->routes);
        } finally {
            restore_error_handler();
            chmod($unreadable, 0o644);
        }
    }

    #[Test]
    public function driftSkipsASymlinkedDirectoryInASlice(): void
    {
        $this->write('modules/Alpha/src/Alpha.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/Alpha.php', "<?php\n");
        $link = $this->root . '/modules/Alpha/src/link';

        if (!@symlink('../src', $link)) {
            self::markTestSkipped('This platform cannot create symlinks.');
        }

        $drift = $this->catalog()->drift('Alpha');

        self::assertSame('identical', $drift['status']);
        self::assertSame([], $drift['onlyInCatalog']);
    }

    #[Test]
    public function importedBySkipsAnUnreadablePhpFile(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $unreadable = $this->root . '/src/Modules/Beta/src/Unreadable.php';

        if (!is_dir(dirname($unreadable))) {
            mkdir(dirname($unreadable), 0o775, true);
        }

        file_put_contents($unreadable, "<?php\n");
        chmod($unreadable, 0o000);

        set_error_handler(static fn (): bool => true);

        try {
            self::assertSame([], $this->catalog()->importedBy('Alpha'));
        } finally {
            restore_error_handler();
            chmod($unreadable, 0o644);
        }
    }

    #[Test]
    public function missingDirectoriesAndFailedRegexesReturnEmptyLists(): void
    {
        $catalog = $this->catalog();
        $missing = $this->root . '/missing-dir';
        $phpFiles = new \ReflectionMethod($catalog, 'phpFiles');
        $relativeFiles = new \ReflectionMethod($catalog, 'relativeFiles');

        self::assertSame([], $phpFiles->invoke($catalog, $missing));
        self::assertSame([], $relativeFiles->invoke($catalog, $missing));

        $parseRoutes = new \ReflectionMethod($catalog, 'parseRoutes');
        $importedModules = new \ReflectionMethod($catalog, 'importedModules');
        $previous = ini_get('pcre.backtrack_limit');
        $routes = null;
        $modules = null;

        // @mago-expect lint:no-ini-set
        ini_set('pcre.backtrack_limit', '1');

        try {
            $routes = $parseRoutes->invoke($catalog, '#[Route("/x")]', [], ['map' => [], 'self' => [], 'classes' => []]);
            $modules = $importedModules->invoke($catalog, 'use Modules\\Alpha;');
        } finally {
            // @mago-expect lint:no-ini-set
            ini_set('pcre.backtrack_limit', false === $previous ? '1000000' : $previous);
        }

        self::assertSame([], $routes);
        self::assertSame([], $modules);
    }

    #[Test]
    public function importedBySkipsAnInstalledDirectoryThatVanishesAfterListing(): void
    {
        $this->write('modules/Alpha/src/Alpha.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/Alpha.php', "<?php\n");
        $this->write('src/Modules/Beta/src/Beta.php', "<?php\n");

        $vanished = $this->root . '/src/Modules/Beta';

        $holders = ToolingFs::with(
            'is_dir',
            static function (string $path) use ($vanished): bool {
                if ($path !== $vanished) {
                    return \is_dir($path);
                }

                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                    if ('childDirs' === $frame['function']) {
                        return true;
                    }
                }

                return false;
            },
            fn () => $this->catalog()->importedBy('Alpha'),
        );

        self::assertSame([], $holders);
    }

    #[Test]
    public function importedByRefusesAnInvalidModuleName(): void
    {
        $this->assertRefuses(
            fn () => $this->catalog()->importedBy('bad-name'),
            "Invalid module name 'bad-name'",
        );
    }

    #[Test]
    public function privateTokenHelpersReturnTheirBounds(): void
    {
        $catalog = $this->catalog();
        $anonymous = new \ReflectionMethod($catalog, 'isAnonymousOrClassConstant');
        $previous = new \ReflectionMethod($catalog, 'previousSignificantIndex');

        self::assertFalse($anonymous->invoke($catalog, [[T_CLASS, 'class', 1]], 0));
        self::assertNull($previous->invoke($catalog, [], 0));
    }

    private function catalog(): ModuleCatalog
    {
        return new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules');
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
