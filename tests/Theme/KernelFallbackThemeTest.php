<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Core\Interfaces\HTTP\ShellContext;
use Modules\Core\Interfaces\HTTP\Theme\KernelFallbackTheme;
use Modules\Core\Interfaces\HTTP\ThemeKernel;
use Modules\Core\Interfaces\HTTP\ThemeRegistry;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * KernelFallbackThemeTest — the kernel's built-in default theme.
 *
 * It is what the kernel renders with when no theme module answers, so it
 * must be unstyled, escape its inputs, and never be discovered as a module.
 */
final class KernelFallbackThemeTest extends TestCase
{
    #[Test]
    public function fallbackShipsNoStylesheet(): void
    {
        $this->assertSame([], (new KernelFallbackTheme())->criticalCss());
    }

    #[Test]
    public function theFallbackIsNotADiscoveredThemeModule(): void
    {
        ThemeRegistry::reset();

        $themes = ThemeRegistry::all();

        $this->assertNotContains(
            KernelFallbackTheme::class,
            $themes,
            'the kernel ships the fallback, not a theme: discovery must skip the kernel slice',
        );

        // `Modules\KernelTheme` names its theme `kernel` too. When that slice is
        // installed it stays discovered; the skip may only hide the fallback.
        if (class_exists('Modules\\KernelTheme\\Theme\\KernelTheme')) {
            $this->assertContains(
                'Modules\\KernelTheme\\Theme\\KernelTheme',
                $themes,
                'the installed theme module must stay discovered',
            );
        }
    }

    #[Test]
    public function unknownThemeNameReachesTheFallback(): void
    {
        $this->assertInstanceOf(KernelFallbackTheme::class, ThemeKernel::for('no-such-theme'));
    }

    #[Test]
    public function errorBlockEscapesItsInputs(): void
    {
        $html = (new KernelFallbackTheme())->errorContent(404, 'Not <b>Found</b>', 'gone <script>');

        $this->assertStringContainsString('&lt;b&gt;Found&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    #[Test]
    public function metadataNamesTheKernelBundleAndPrefix(): void
    {
        $theme = new KernelFallbackTheme();

        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->name());
        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->bundle());
        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->jsKey());
        $this->assertSame('k', $theme->prefix());
        $this->assertSame('', $theme->themeInitScript());
    }

    #[Test]
    public function headerFooterAndWrapRenderTheSiteChrome(): void
    {
        $theme = new KernelFallbackTheme();
        $context = ShellContext::from('Probe & <Site>', [], [], '/', null, '', [], false);

        $this->assertStringContainsString(
            '<header><a href="/">Probe &amp; &lt;Site&gt;</a></header>',
            $theme->header($context),
        );
        $this->assertStringContainsString('Probe &amp; &lt;Site&gt;', $theme->footer($context));
        $this->assertStringContainsString('&copy; ' . date('Y'), $theme->footer($context));
        $this->assertSame("<main>\n    body\n</main>\n", $theme->pageWrap('body'));
    }

    #[Test]
    public function everySurfaceRendersEscapedHeadingsAndPassesTheArticleBody(): void
    {
        $theme = new KernelFallbackTheme();
        $request = Request::create('GET', '/');

        $home = $theme->homepage(PageContext::forHomepage($request, 'probe', 'sk', ['title' => 'Home <x>']));
        $this->assertStringContainsString('<h1>Home &lt;x&gt;</h1>', $home);

        $fallback = $theme->homepage(PageContext::forHomepage($request, 'probe', 'sk'));
        $this->assertMatchesRegularExpression('/<main>\s*<section><h1>[^<]+<\/h1><\/section>\s*<\/main>/', $fallback);

        $search = $theme->blogSearch(PageContext::forBlogSearch($request, 'probe', 'sk', 'a <b>', []));
        $this->assertStringContainsString('Search: a &lt;b&gt;', $search);

        $article = $theme->blogArticle(PageContext::forBlogArticle(
            $request,
            'probe',
            'sk',
            'probe-slug',
            'Title <x>',
            '<p>raw body</p>',
            '',
            '',
            '',
            '',
            [],
            [],
        ));
        $this->assertStringContainsString('<h1>Title &lt;x&gt;</h1>', $article);
        $this->assertStringContainsString('<p>raw body</p>', $article);

        foreach ([
            $theme->blogIndex(PageContext::forBlogIndex($request, 'probe', 'sk', [])),
            $theme->blogTags(PageContext::forBlogTags($request, 'probe', 'sk', [], [])),
            $theme->blogCategories(PageContext::forBlogCategories($request, 'probe', 'sk', [], [])),
            $theme->authorProfile(PageContext::forAuthorProfile(
                $request,
                'probe',
                'sk',
                ['id' => 'probe', 'name' => 'Probe', 'avatar' => null],
                [],
                '2026',
            )),
        ] as $html) {
            $this->assertMatchesRegularExpression('/<main>\s*<section><h1>[^<]+<\/h1><\/section>\s*<\/main>/', $html);
        }

        $tagged = $theme->blogTags(PageContext::forBlogTags($request, 'probe', 'sk', [], [], 'probe-tag'));
        $this->assertStringContainsString('Tag: probe-tag', $tagged);

        $categorized = $theme->blogCategories(PageContext::forBlogCategories($request, 'probe', 'sk', [], [], 'probe-cat'));
        $this->assertStringContainsString('probe-cat', $categorized);

        $this->assertSame('<p>tail</p>', $theme->articleTail('<p>tail</p>'));
        $this->assertNull($theme->relatedArticles([], 'heading', 'more', 'sk'));
    }
}
