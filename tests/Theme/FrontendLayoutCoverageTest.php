<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Application\Services\View\Paths;
use Modules\Core\Domain\PageSurface;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\ThemeRegistry;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * FrontendLayoutCoverageTest — the shell's head and chrome edge paths.
 *
 * A theme supplies the markup and the shell owns the rules around it: which
 * stylesheet names widen for a surface, which font URLs may be preloaded, which
 * form a search rewrite may touch, how the session cookie is read and how the
 * fallback values escape.
 */
final class FrontendLayoutCoverageTest extends TestCase
{
    private string $probeRoot = '';

    private string $backupDir = '';

    /** @var list<array{from: string, to: string}> */
    private array $hidden = [];

    protected function setUp(): void
    {
        parent::setUp();

        Paths::overrideBase(null);
        ThemeRegistry::reset();
        $this->writeProbe();
        ThemeRegistry::reset();
    }

    protected function tearDown(): void
    {
        Paths::overrideBase(null);
        $this->restoreHidden();

        if ('' !== $this->probeRoot && is_dir($this->probeRoot)) {
            ModuleInstaller::deleteTree($this->probeRoot);
        }

        $this->probeRoot = '';
        ThemeRegistry::reset();

        $name = session_name();
        unset($_COOKIE[$name]);

        if (PHP_SESSION_ACTIVE === session_status()) {
            $_SESSION = [];
            session_write_close();
        }

        parent::tearDown();
    }

    #[Test]
    public function aNonStylesheetNameIsNotWidenedForASurface(): void
    {
        self::assertSame(
            ['Modules/Probe/not-a-stylesheet'],
            FrontendLayout::themeCriticalCss(['Modules/Probe/not-a-stylesheet'], PageSurface::ARTICLE),
        );
    }

    #[Test]
    public function blankStylesheetUrlsAreSkipped(): void
    {
        $html = FrontendLayout::render(
            'Test',
            '<p>x</p>',
            theme: 'temp-layout-probe',
            headStylesheets: ['', '   ', '/probe.css'],
        );

        self::assertStringContainsString('<link rel="stylesheet" href="/probe.css">', $html);
        self::assertStringNotContainsString('href=""', $html);
    }

    #[Test]
    public function aSearchRewriteLeavesAFormWithoutTheQueryFieldAlone(): void
    {
        $html = FrontendLayout::render(
            'Test',
            '<p>x</p>',
            theme: 'temp-layout-probe',
            searchAction: '/probe-search',
        );

        self::assertStringContainsString('action="/old"', $html);
        self::assertStringNotContainsString('action="/probe-search"', $html);
    }

    #[Test]
    public function relativeFontUrlsAreNotPreloaded(): void
    {
        $html = FrontendLayout::render('Test', '<p>x</p>', theme: 'temp-layout-probe');

        self::assertStringContainsString('fonts/probe.woff2', $html);
        self::assertStringNotContainsString('rel="preload"', $html);
    }

    #[Test]
    public function aMissingSharedThemeInitScriptLeavesNoScriptBlock(): void
    {
        Paths::overrideBase(sys_get_temp_dir() . '/nativa-layout-missing-' . bin2hex(random_bytes(6)));

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: 'temp-layout-probe');

        self::assertStringStartsWith('<!DOCTYPE html>', $html);
        self::assertStringNotContainsString('Sync theme init', $html);
    }

    #[Test]
    public function theSessionNamedByTheCookieSuppliesTheSignedInFlag(): void
    {
        $this->hideProviders();

        try {
            if (PHP_SESSION_ACTIVE === session_status()) {
                session_write_close();
            }

            if (PHP_SESSION_NONE === session_status()) {
                session_start();
            }

            $_SESSION['auth'] = ['user_id' => 'probe-user'];
            $name = session_name();
            $id = session_id();
            session_write_close();
            $_COOKIE[$name] = $id;

            $html = FrontendLayout::render('Test', '<p>x</p>', theme: 'temp-layout-probe');
        } finally {
            unset($_COOKIE[$name]);
            $this->restoreHidden();
        }

        self::assertStringContainsString('<header>signed-in', $html);
    }

    #[Test]
    public function eRendersNumbersAndIgnoresOtherValues(): void
    {
        self::assertSame('42', FrontendLayout::e(42));
        self::assertSame('1.5', FrontendLayout::e(1.5));
        self::assertSame('', FrontendLayout::e(null));
        self::assertSame('', FrontendLayout::e(['value']));
    }

    private function hideProviders(): void
    {
        $this->backupDir = sys_get_temp_dir() . '/nativa-layout-providers-' . bin2hex(random_bytes(6));

        if (!mkdir($this->backupDir, 0o775, true) && !is_dir($this->backupDir)) {
            throw new \RuntimeException('Cannot create provider backup dir: ' . $this->backupDir);
        }

        $index = 0;

        foreach (glob(APP_BASE_PATH . '/src/Modules/*/Interfaces/HTTP/*ShellContextProvider.php') ?: [] as $file) {
            $to = $this->backupDir . '/' . $index . '-' . basename($file);

            if (!rename($file, $to)) {
                throw new \RuntimeException('Cannot hide shell provider: ' . $file);
            }

            $this->hidden[] = ['from' => $file, 'to' => $to];
            $index++;
        }

        ShellContextProviderRegistry::reset();
    }

    private function restoreHidden(): void
    {
        foreach (array_reverse($this->hidden) as $pair) {
            if (!rename($pair['to'], $pair['from'])) {
                throw new \RuntimeException('Cannot restore shell provider: ' . $pair['from']);
            }
        }

        $this->hidden = [];

        if ('' !== $this->backupDir && is_dir($this->backupDir)) {
            rmdir($this->backupDir);
        }

        $this->backupDir = '';
        ShellContextProviderRegistry::reset();
    }

    private function writeProbe(): void
    {
        $this->probeRoot = APP_BASE_PATH . '/src/Modules/TempLayoutProbe';
        $themeDir = $this->probeRoot . '/Theme';
        $criticalDir = $this->probeRoot . '/critical';

        foreach ([$themeDir, $criticalDir] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create layout probe dir: ' . $dir);
            }
        }

        file_put_contents($criticalDir . '/probe.css', <<<'CSS'
            @font-face { font-family: "Probe"; src: url("fonts/probe.woff2") format("woff2"); }
            .tp-probe { color: red; }
            CSS . "\n");

        file_put_contents($themeDir . '/TempLayoutProbeTheme.php', <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\TempLayoutProbe\Theme;

use Modules\Core\Domain\Contracts\ThemeModule;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Core\Interfaces\HTTP\ShellContext;
use Modules\Core\Interfaces\HTTP\ThemeResolver;

final class TempLayoutProbeTheme implements ThemeModule
{
    public function name(): string
    {
        return 'temp-layout-probe';
    }

    public function bundle(): string
    {
        return ThemeResolver::KERNEL_THEME;
    }

    public function jsKey(): string
    {
        return ThemeResolver::KERNEL_THEME;
    }

    public function criticalCss(?string $surface = null): array
    {
        return ['Modules/TempLayoutProbe/critical/probe.css'];
    }

    public function themeInitScript(): string
    {
        return '';
    }

    public function prefix(): string
    {
        return 'tp';
    }

    public function header(ShellContext $context): string
    {
        return '<header>' . ($context->signedIn ? 'signed-in' : 'guest') . '<form action="/old"><input name="other"></form></header>';
    }

    public function footer(ShellContext $context): string
    {
        return '';
    }

    public function pageWrap(string $content): string
    {
        return '<main>' . $content . '</main>';
    }

    public function homepage(PageContext $context): string
    {
        return '';
    }

    public function blogIndex(PageContext $context): string
    {
        return '';
    }

    public function blogSearch(PageContext $context): string
    {
        return '';
    }

    public function blogArticle(PageContext $context): string
    {
        return '';
    }

    public function articleTail(string $html): string
    {
        return $html;
    }

    /**
     * @param list<object> $articles
     */
    public function relatedArticles(array $articles, string $heading, string $moreLabel, string $locale): ?string
    {
        return null;
    }

    public function blogTags(PageContext $context): string
    {
        return '';
    }

    public function blogCategories(PageContext $context): string
    {
        return '';
    }

    public function authorProfile(PageContext $context): string
    {
        return '';
    }

    public function errorContent(int $status, string $title, string $detail): string
    {
        return '';
    }
}
PHP . "\n");
    }
}
