<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleCatalog;
use Modules\Tooling\ModuleManifest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ModuleRouteScanTest — the manifest reports the routes the router registers.
 *
 * `ModuleCatalog` reads action files as text so a kernel-only checkout can
 * describe a module without loading its classes. That scan has to resolve the
 * shapes the actions really write: a foreign class constant, `self::CONST`
 * concatenated with a suffix, a dot inside a quoted literal, a constant that
 * lives in a file sorting after the action, and more than one `#[Route]`
 * attribute on one class. A value the scan cannot resolve is skipped, never
 * reported as a method word in the path column.
 *
 * @internal
 *
 * @coversNothing
 */
final class ModuleRouteScanTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/nativa-route-scan-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);

        $this->write(
            'modules/Probe/Application/ProbeUrl.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Application;\n\nfinal class ProbeUrl\n{\n    public const string PATH = '/probe';\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/ProbeIndexAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\nuse Modules\\Probe\\Application\\ProbeUrl;\n\n#[Route(path: ProbeUrl::PATH, method: 'GET', name: 'probe.index')]\nfinal readonly class ProbeIndexAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/MultiAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\n\n#[Route(path: '/probe/feed.atom', method: 'GET|HEAD', name: 'probe.feed')]\n#[Route(\n    path: self::TERMS_PATH . '/terms',\n    method: 'GET',\n    name: 'probe.terms',\n)]\nfinal readonly class MultiAction\n{\n    private const string TERMS_PATH = '/probe-terms';\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/LateAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\nuse Modules\\Probe\\Zeta\\LatePaths;\n\n#[Route(path: LatePaths::PATH, name: 'probe.late')]\nfinal readonly class LateAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Zeta/LatePaths.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Zeta;\n\nfinal class LatePaths\n{\n    public const string PATH = '/probe-late';\n}\n",
        );
        $this->write(
            'modules/Probe/Application/CommentedUrl.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Application;\n\n/**\n * Prose mentioning class ShadowUrl and const REMOVED = '/shadow'.\n */\nfinal class CommentedUrl\n{\n    public const string PATH = '/probe-commented';\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/CommentedAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\nuse Modules\\Probe\\Application\\CommentedUrl;\n\n#[Route(path: CommentedUrl::PATH, method: 'GET', name: 'probe.commented')]\nfinal readonly class CommentedAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Zeta/SplitPaths.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Zeta;\n\nfinal class FirstPaths extends BasePaths\n{\n    public const string PATH = '/probe-first';\n}\n\nfinal class SecondPaths\n{\n    public const string PATH = '/probe-second';\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/FirstAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\nuse Modules\\Probe\\Zeta\\FirstPaths;\n\n#[Route(path: FirstPaths::PATH, method: 'GET', name: 'probe.first')]\nfinal readonly class FirstAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/SecondAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\nuse Modules\\Probe\\Zeta\\SecondPaths;\n\n#[Route(path: SecondPaths::PATH, method: 'GET', name: 'probe.second')]\nfinal readonly class SecondAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/TwinAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\n\n#[Route(path: self::PATH, method: 'GET', name: 'probe.alpha')]\nfinal readonly class AlphaAction\n{\n    private const string PATH = '/probe-alpha';\n}\n\n#[Route(path: self::PATH, method: 'GET', name: 'probe.beta')]\nfinal readonly class BetaAction\n{\n    private const string PATH = '/probe-beta';\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/MethodRouteAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\n\n#[Route(path: self::INDEX_PATH, method: 'GET', name: 'probe.method.index')]\nfinal readonly class MethodIndexAction\n{\n    private const string INDEX_PATH = '/probe-method-index';\n}\n\nfinal readonly class MethodHandlerAction\n{\n    private const string RUN_PATH = '/probe-method-run';\n\n    #[Route(path: self::RUN_PATH, method: 'POST', name: 'probe.method.run')]\n    public function run(): void\n    {\n    }\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/BrokenAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nuse Modules\\Core\\Interfaces\\HTTP\\Attributes\\Route;\n\n#[Route(path: MissingPaths::UNKNOWN, method: 'GET', name: 'probe.broken')]\nfinal readonly class BrokenAction\n{\n}\n",
        );
        $this->write(
            'modules/Probe/Interfaces/HTTP/Actions/PlainAction.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace Modules\\Probe\\Interfaces\\HTTP\\Actions;\n\nfinal readonly class PlainAction\n{\n}\n",
        );
    }

    protected function tearDown(): void
    {
        foreach (['/modules', '/src/Modules'] as $side) {
            $base = $this->root . $side;

            if (!is_dir($base)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($iterator as $entry) {
                /** @var \SplFileInfo $entry */
                $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
            }

            @rmdir($base);
        }

        @rmdir($this->root);

        parent::tearDown();
    }

    #[Test]
    public function aForeignClassConstantIsResolvedAsThePath(): void
    {
        self::assertSame(
            [['Interfaces/HTTP/Actions/ProbeIndexAction.php', '/probe', 'GET', 'probe.index']],
            self::rowsFor('Interfaces/HTTP/Actions/ProbeIndexAction.php'),
        );
    }

    #[Test]
    public function aSelfConstantAndConcatenationAreResolved(): void
    {
        self::assertSame(
            [
                ['Interfaces/HTTP/Actions/MultiAction.php', '/probe/feed.atom', 'GET|HEAD', 'probe.feed'],
                ['Interfaces/HTTP/Actions/MultiAction.php', '/probe-terms/terms', 'GET', 'probe.terms'],
            ],
            self::rowsFor('Interfaces/HTTP/Actions/MultiAction.php'),
        );
    }

    #[Test]
    public function aDotInsideALiteralPathStaysIntact(): void
    {
        self::assertSame(
            ['/probe/feed.atom'],
            array_column(
                array_filter(
                    self::routes(),
                    static fn (array $route): bool => 'probe.feed' === $route['name'],
                ),
                'path',
            ),
        );
    }

    #[Test]
    public function aConstantInAFileSortingAfterTheActionIsResolved(): void
    {
        self::assertSame(
            [['Interfaces/HTTP/Actions/LateAction.php', '/probe-late', 'GET', 'probe.late']],
            self::rowsFor('Interfaces/HTTP/Actions/LateAction.php'),
        );
    }

    #[Test]
    public function everyRouteAttributeOnOneFileIsReported(): void
    {
        self::assertSame(
            ['/probe/feed.atom', '/probe-terms/terms'],
            array_column(self::rowsFor('Interfaces/HTTP/Actions/MultiAction.php'), 1),
        );
    }

    #[Test]
    public function aCommentMentioningAnotherClassDoesNotMiskeyConstants(): void
    {
        self::assertSame(
            [['Interfaces/HTTP/Actions/CommentedAction.php', '/probe-commented', 'GET', 'probe.commented']],
            self::rowsFor('Interfaces/HTTP/Actions/CommentedAction.php'),
        );
    }

    #[Test]
    public function aFileWithTwoClassesKeysEachConstantUnderItsOwnClass(): void
    {
        self::assertSame(
            [['Interfaces/HTTP/Actions/FirstAction.php', '/probe-first', 'GET', 'probe.first']],
            self::rowsFor('Interfaces/HTTP/Actions/FirstAction.php'),
        );
        self::assertSame(
            [['Interfaces/HTTP/Actions/SecondAction.php', '/probe-second', 'GET', 'probe.second']],
            self::rowsFor('Interfaces/HTTP/Actions/SecondAction.php'),
        );
    }

    #[Test]
    public function eachClassResolvesItsOwnSelfConstant(): void
    {
        self::assertSame(
            [
                ['Interfaces/HTTP/Actions/TwinAction.php', '/probe-alpha', 'GET', 'probe.alpha'],
                ['Interfaces/HTTP/Actions/TwinAction.php', '/probe-beta', 'GET', 'probe.beta'],
            ],
            self::rowsFor('Interfaces/HTTP/Actions/TwinAction.php'),
        );
    }

    #[Test]
    public function aMethodAttributeInsideAMultiClassFileUsesItsOwnClassConstants(): void
    {
        self::assertSame(
            [
                ['Interfaces/HTTP/Actions/MethodRouteAction.php', '/probe-method-index', 'GET', 'probe.method.index'],
                ['Interfaces/HTTP/Actions/MethodRouteAction.php', '/probe-method-run', 'POST', 'probe.method.run'],
            ],
            self::rowsFor('Interfaces/HTTP/Actions/MethodRouteAction.php'),
        );
    }

    #[Test]
    public function anUnresolvablePathIsSkippedAndAFileWithoutARouteAddsNothing(): void
    {
        $routes = self::routes();
        $files = array_column($routes, 'file');

        self::assertNotContains('Interfaces/HTTP/Actions/BrokenAction.php', $files);
        self::assertNotContains('Interfaces/HTTP/Actions/PlainAction.php', $files);
        self::assertSame(
            [],
            array_filter(
                array_column($routes, 'path'),
                static fn (string $path): bool => 'GET' === $path,
            ),
        );
        self::assertCount(11, $routes);
    }

    private function manifest(): ModuleManifest
    {
        return (new ModuleCatalog(
            $this->root . '/modules',
            $this->root . '/src/Modules',
        ))->manifest('Probe');
    }

    /**
     * @return list<array{file: string, path: string, method: string, name: string|null}>
     */
    private function routes(): array
    {
        return $this->manifest()->routes;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string|null}>
     */
    private function rowsFor(string $file): array
    {
        $rows = [];

        foreach ($this->routes() as $route) {
            if ($route['file'] === $file) {
                $rows[] = [$route['file'], $route['path'], $route['method'], $route['name']];
            }
        }

        return $rows;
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
}
