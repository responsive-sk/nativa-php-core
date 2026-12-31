<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Interfaces\HTTP\Theme\KernelFallbackTheme;
use Modules\Core\Interfaces\HTTP\ThemeKernel;
use Modules\Core\Interfaces\HTTP\ThemeRegistry;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\CapturedErrorLog;

/**
 * ThemeRegistryCoverageTest — the discovery edges around an installed theme.
 *
 * A theme registry whose failure mode is silence needs tests for the silence:
 * an unknown name, a class that stops constructing after discovery, a file
 * outside the autoloader, a declaration that never runs, an empty name and a
 * constructor that throws while the tree is being scanned.
 */
final class ThemeRegistryCoverageTest extends TestCase
{
    private string $probeRoot = '';

    protected function setUp(): void
    {
        ThemeRegistry::reset();
    }

    protected function tearDown(): void
    {
        if ('' !== $this->probeRoot && is_dir($this->probeRoot)) {
            ModuleInstaller::deleteTree($this->probeRoot);
        }

        $this->probeRoot = '';
        ThemeRegistry::reset();

        parent::tearDown();
    }

    #[Test]
    public function getAnswersNullForAnUnknownThemeName(): void
    {
        self::assertNull(ThemeRegistry::get('probe-missing-theme'));
    }

    #[Test]
    public function themeKernelFallsBackWhenACachedThemeClassDoesNotExist(): void
    {
        $property = new \ReflectionProperty(ThemeRegistry::class, 'themes');
        $property->setValue(null, ['probe-missing-theme' => 'Modules\\Missing\\MissingTheme']);

        self::assertInstanceOf(KernelFallbackTheme::class, ThemeKernel::for('probe-missing-theme'));
    }

    #[Test]
    public function getLogsAndAnswersNullWhenAThemeFailsToConstructLater(): void
    {
        $members = <<<'PHP'
            private static int $constructed = 0;

            public function __construct()
            {
                self::$constructed++;

                if (self::$constructed > 1) {
                    throw new \RuntimeException('probe construct failure');
                }
            }
            PHP;

        $this->writeProbe(
            'TempThemeCatch',
            'ProbeCatchTheme',
            self::themeSource('Modules\\TempThemeCatch\\Theme', 'ProbeCatchTheme', "'temp-catch-probe'", $members),
        );
        ThemeRegistry::reset();

        $log = new CapturedErrorLog();

        try {
            $theme = ThemeRegistry::get('temp-catch-probe');
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertNull($theme);
        $logged = implode("\n", $messages);
        self::assertStringContainsString('[ThemeRegistry] theme Modules\\TempThemeCatch\\Theme\\ProbeCatchTheme failed to construct:', $logged);
        self::assertStringContainsString('probe construct failure', $logged);
    }

    #[Test]
    public function aConstructorThatThrowsDuringDiscoveryIsSkippedWithALogLine(): void
    {
        $members = <<<'PHP'
            public function __construct()
            {
                throw new \RuntimeException('probe discovery failure');
            }
            PHP;

        $this->writeProbe(
            'TempThemeThrow',
            'ProbeThrowTheme',
            self::themeSource('Modules\\TempThemeThrow\\Theme', 'ProbeThrowTheme', "'temp-throw-probe'", $members),
        );
        ThemeRegistry::reset();

        $log = new CapturedErrorLog();

        try {
            $themes = ThemeRegistry::all();
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertNotContains('Modules\\TempThemeThrow\\Theme\\ProbeThrowTheme', $themes);
        $logged = implode("\n", $messages);
        self::assertStringContainsString('[ThemeRegistry] skipping', $logged);
        self::assertStringContainsString('probe discovery failure', $logged);
    }

    #[Test]
    public function aFileNamingTheContractWithoutADeclarationIsIgnored(): void
    {
        $before = array_keys(ThemeRegistry::all());

        $this->writeRaw('TempThemeNoDeclaration', 'ProbeNoDeclaration.php', "<?php\n\n// implements ThemeModule\n");
        ThemeRegistry::reset();

        self::assertSame($before, array_keys(ThemeRegistry::all()));
    }

    #[Test]
    public function aThemeOutsideTheAutoloaderIsLoadedFromItsFile(): void
    {
        $this->writeProbe(
            'TempThemeRequire',
            'ProbeRequireTheme',
            self::themeSource('ProbeAlias\\Theme', 'ProbeRequireTheme', "'temp-require-probe'"),
        );
        ThemeRegistry::reset();

        self::assertTrue(ThemeRegistry::has('temp-require-probe'));
    }

    #[Test]
    public function aFileWhoseClassDeclarationNeverRunsIsIgnored(): void
    {
        $before = array_keys(ThemeRegistry::all());

        $this->writeRaw('TempThemeGhost', 'ProbeGhostTheme.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace ProbeGhost;

            if (false) {
                final class ProbeGhostTheme implements ThemeModule
                {
                }
            }
            PHP);
        ThemeRegistry::reset();

        self::assertSame($before, array_keys(ThemeRegistry::all()));
    }

    #[Test]
    public function aThemeThatDoesNotNameItselfIsIgnored(): void
    {
        $before = array_keys(ThemeRegistry::all());

        $this->writeProbe(
            'TempThemeEmpty',
            'ProbeEmptyTheme',
            self::themeSource('Modules\\TempThemeEmpty\\Theme', 'ProbeEmptyTheme', "''"),
        );
        ThemeRegistry::reset();

        self::assertSame($before, array_keys(ThemeRegistry::all()));
    }

    private function writeProbe(string $module, string $class, string $source): void
    {
        $this->writeRaw($module, $class . '.php', $source, 'Theme');
    }

    private function writeRaw(string $module, string $file, string $source, string $dir = ''): void
    {
        $this->probeRoot = APP_BASE_PATH . '/src/Modules/' . $module;
        $root = $this->probeRoot . ('' === $dir ? '' : '/' . $dir);

        if (!is_dir($root) && !mkdir($root, 0o775, true) && !is_dir($root)) {
            throw new \RuntimeException('Cannot create theme probe dir: ' . $root);
        }

        file_put_contents($root . '/' . $file, $source . "\n");
    }

    private static function themeSource(
        string $namespace,
        string $class,
        string $name,
        string $members = '',
    ): string {
        return <<<PHP
<?php

declare(strict_types = 1);

namespace {$namespace};

use Modules\Core\Domain\Contracts\ThemeModule;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Core\Interfaces\HTTP\ShellContext;

final class {$class} implements ThemeModule
{
    {$members}

    public function name(): string
    {
        return {$name};
    }

    public function bundle(): string
    {
        return '';
    }

    public function jsKey(): string
    {
        return '';
    }

    public function criticalCss(?string \$surface = null): array
    {
        return [];
    }

    public function themeInitScript(): string
    {
        return '';
    }

    public function prefix(): string
    {
        return 'p';
    }

    public function header(ShellContext \$context): string
    {
        return '';
    }

    public function footer(ShellContext \$context): string
    {
        return '';
    }

    public function pageWrap(string \$content): string
    {
        return \$content;
    }

    public function homepage(PageContext \$context): string
    {
        return '';
    }

    public function blogIndex(PageContext \$context): string
    {
        return '';
    }

    public function blogSearch(PageContext \$context): string
    {
        return '';
    }

    public function blogArticle(PageContext \$context): string
    {
        return '';
    }

    public function articleTail(string \$html): string
    {
        return \$html;
    }

    /**
     * @param list<object> \$articles
     */
    public function relatedArticles(array \$articles, string \$heading, string \$moreLabel, string \$locale): ?string
    {
        return null;
    }

    public function blogTags(PageContext \$context): string
    {
        return '';
    }

    public function blogCategories(PageContext \$context): string
    {
        return '';
    }

    public function authorProfile(PageContext \$context): string
    {
        return '';
    }

    public function errorContent(int \$status, string \$title, string \$detail): string
    {
        return '';
    }
}
PHP;
    }
}
