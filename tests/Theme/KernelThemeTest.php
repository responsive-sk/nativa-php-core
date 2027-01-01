<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Application\Services\View\InlineCss;
use Modules\Core\Domain\ShellNavItem;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\ErrorPageRenderer;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Core\Interfaces\HTTP\ShellContext;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use Modules\KernelTheme\Theme\KernelTheme;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * KernelThemeTest (task 2.2) — the trimmed design, pinned.
 *
 * The kernel theme is one hand-written file with no build step; what keeps
 * it that way is this test, not the docblock: the CSS file must exist,
 * survive the inline loader non-empty, style the theme's own vocabulary,
 * and ship none of the at-rules the loader strips. The error block must
 * escape its inputs and wear no other theme's class names.
 */
final class KernelThemeTest extends TestCase
{
    private const string CSS = 'Modules/KernelTheme/assets/critical/kernel.css';

    #[Test]
    public function criticalCssResolvesToShippedFile(): void
    {
        $this->assertSame([self::CSS], (new KernelTheme())->criticalCss());
        $this->assertFileExists(APP_BASE_PATH . '/src/' . self::CSS);
    }

    #[Test]
    public function inlineCssSurvivesTheLoader(): void
    {
        $source = (string) file_get_contents(APP_BASE_PATH . '/src/' . self::CSS);

        foreach (['@charset', '@import', '@layer'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $source, 'InlineCss strips ' . $forbidden);
        }

        $inlined = InlineCss::files([self::CSS]);

        $this->assertNotSame('', $inlined);
        $this->assertStringContainsString('.k-header', $inlined);
        $this->assertStringContainsString('.k-error__code', $inlined);
        $this->assertStringContainsString('.k-footer', $inlined);
    }

    #[Test]
    public function kernelLayoutWearsItsOwnDesign(): void
    {
        $html = FrontendLayout::render('T', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString('.k-header', $html);
        $this->assertStringContainsString('k-header__brand', $html);
    }

    #[Test]
    public function errorPageIsThemeVocabularyWithoutShowcase(): void
    {
        $response = ErrorPageRenderer::response(404, 'Not Found', 'gone <script>');

        $this->assertSame(404, $response->getStatusCode());

        $html = $response->getContent();
        $this->assertStringContainsString('k-error', $html);
        $this->assertStringNotContainsString('st-hero', $html);
        $this->assertStringNotContainsString('Nativa Starter', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    #[Test]
    public function blogIndexRendersLinksAndSkipsInvalidArticles(): void
    {
        $theme = new KernelTheme();
        $request = Request::create('GET', '/blog');
        $valid = (object) ['slug' => 'a&b', 'title' => 'T <x>'];
        $missingTitle = (object) ['slug' => 'only-slug'];

        /** @var list<object> $articles a non-object entry proves the runtime guard */
        $articles = ['not-an-object', $missingTitle, $valid];

        $html = $theme->blogIndex(PageContext::forBlogIndex(
            $request,
            ThemeResolver::KERNEL_THEME,
            'sk',
            $articles,
        ));

        $this->assertStringContainsString('<h1 class="k-section__title">Blog</h1>', $html);
        $this->assertStringContainsString('<li><a href="/blog/a&amp;b">T &lt;x&gt;</a></li>', $html);
        $this->assertStringNotContainsString('only-slug', $html);
        $this->assertStringNotContainsString('not-an-object', $html);
    }

    #[Test]
    public function anEmptyArticleListSaysNothingIsPublished(): void
    {
        $html = (new KernelTheme())->blogIndex(PageContext::forBlogIndex(
            Request::create('GET', '/blog'),
            ThemeResolver::KERNEL_THEME,
            'sk',
            [],
        ));

        $this->assertStringContainsString('Nothing published yet.', $html);
    }

    #[Test]
    public function searchRendersTheQueryAndResults(): void
    {
        $valid = (object) ['slug' => 'found', 'title' => 'Found'];
        $html = (new KernelTheme())->blogSearch(PageContext::forBlogSearch(
            Request::create('GET', '/blog/search'),
            ThemeResolver::KERNEL_THEME,
            'sk',
            'quiz',
            [$valid],
        ));

        $this->assertStringContainsString('<h1 class="k-section__title">Search: quiz</h1>', $html);
        $this->assertStringContainsString('<a href="/blog/found">Found</a>', $html);
    }

    #[Test]
    public function blogTagsAndCategoriesRenderActiveAndPlainTitles(): void
    {
        $theme = new KernelTheme();
        $request = Request::create('GET', '/blog');

        $plainTags = $theme->blogTags(PageContext::forBlogTags($request, ThemeResolver::KERNEL_THEME, 'sk', [], []));
        $this->assertStringContainsString('<h1 class="k-section__title">Tags</h1>', $plainTags);

        $activeTag = $theme->blogTags(PageContext::forBlogTags($request, ThemeResolver::KERNEL_THEME, 'sk', [], [], 'php'));
        $this->assertStringContainsString('<h1 class="k-section__title">Tag: php</h1>', $activeTag);

        $plainCategories = $theme->blogCategories(PageContext::forBlogCategories($request, ThemeResolver::KERNEL_THEME, 'sk', [], []));
        $this->assertStringContainsString('<h1 class="k-section__title">Categories</h1>', $plainCategories);

        $activeCategory = $theme->blogCategories(PageContext::forBlogCategories($request, ThemeResolver::KERNEL_THEME, 'sk', [], [], 'php'));
        $this->assertStringContainsString('<h1 class="k-section__title">php</h1>', $activeCategory);
    }

    #[Test]
    public function authorProfileNamesTheAuthorAndFallsBackToALabel(): void
    {
        $theme = new KernelTheme();
        $request = Request::create('GET', '/blog/author/jane');
        $article = (object) ['slug' => 'post', 'title' => 'Post'];

        $named = $theme->authorProfile(PageContext::forAuthorProfile(
            $request,
            ThemeResolver::KERNEL_THEME,
            'sk',
            ['id' => 'u1', 'name' => 'Jane <x>', 'avatar' => null],
            [$article],
            '2026',
        ));
        $this->assertStringContainsString('<h1 class="k-section__title">Jane &lt;x&gt;</h1>', $named);
        $this->assertStringContainsString('<a href="/blog/post">Post</a>', $named);

        $emptyName = $theme->authorProfile(PageContext::forAuthorProfile(
            $request,
            ThemeResolver::KERNEL_THEME,
            'sk',
            ['id' => 'u1', 'name' => '', 'avatar' => null],
            [],
            '2026',
        ));
        $this->assertStringContainsString('<h1 class="k-section__title">Author</h1>', $emptyName);

        $noAuthor = $theme->authorProfile(PageContext::forBlogIndex($request, ThemeResolver::KERNEL_THEME, 'sk', []));
        $this->assertStringContainsString('<h1 class="k-section__title">Author</h1>', $noAuthor);
    }

    #[Test]
    public function headerAndFooterRenderNestedNavAndLocaleSwitcher(): void
    {
        $theme = new KernelTheme();
        $child = new ShellNavItem('Sub', '/sub', active: true);
        $item = new ShellNavItem('Ext', 'https://x.test', external: true, children: [$child]);
        $context = ShellContext::from(
            'Site <x>',
            [$item],
            [$item],
            '/',
            ['sk_SK' => '/', 'en_US' => '/en_US'],
            'sk_SK',
            ['sk_SK', 'en_US'],
            false,
        );

        $header = $theme->header($context);
        $this->assertStringContainsString('<a class="k-header__brand" href="/">Site &lt;x&gt;</a>', $header);
        $this->assertStringContainsString('aria-current="page"', $header);
        $this->assertStringContainsString('rel="noopener noreferrer"', $header);
        $this->assertStringContainsString('<a class="k-nav__link" href="/sub" aria-current="page">Sub</a>', $header);
        $this->assertStringContainsString('<a class="k-locale__link" href="/" aria-current="true">sk_SK</a>', $header);
        $this->assertStringContainsString('<a class="k-locale__link" href="/en_US">en_US</a>', $header);

        $footer = $theme->footer($context);
        $this->assertStringContainsString('© ' . date('Y') . ' Site &lt;x&gt;', $footer);
        $this->assertStringContainsString('<nav class="k-nav">', $footer);

        $singleLocale = $theme->header(ShellContext::from('Site', [], [], '/', null, 'sk_SK', ['sk_SK'], false));
        $this->assertStringNotContainsString('k-locale', $singleLocale);
    }

    #[Test]
    public function homepageUsesCopyTitleOrFallsBack(): void
    {
        $theme = new KernelTheme();
        $request = Request::create('GET', '/');

        $titled = $theme->homepage(PageContext::forHomepage($request, ThemeResolver::KERNEL_THEME, 'sk', ['title' => 'Welcome']));
        $this->assertStringContainsString('<h1 class="k-section__title">Welcome</h1>', $titled);

        $fallback = $theme->homepage(PageContext::forHomepage($request, ThemeResolver::KERNEL_THEME, 'sk'));
        $this->assertStringContainsString('<h1 class="k-section__title">Home</h1>', $fallback);
    }

    #[Test]
    public function articleAndErrorBlocksKeepEscapingAndBodyMarkup(): void
    {
        $theme = new KernelTheme();
        $request = Request::create('GET', '/blog/post');
        $article = $theme->blogArticle(PageContext::forBlogArticle(
            $request,
            ThemeResolver::KERNEL_THEME,
            'sk',
            'post',
            'Title <x>',
            '<p>raw</p>',
            '',
            '',
            '',
            '',
            [],
            [],
        ));
        $this->assertStringContainsString('<h1 class="k-section__title">Title &lt;x&gt;</h1>', $article);
        $this->assertStringContainsString('<div class="k-article__body"><p>raw</p></div>', $article);
        $this->assertSame('<p>tail</p>', $theme->articleTail('<p>tail</p>'));
        $this->assertNull($theme->relatedArticles([], 'heading', 'more', 'sk'));

        $error = $theme->errorContent(404, 'Not <x>', 'gone <script>');
        $this->assertStringContainsString('<p class="k-error__code">404</p>', $error);
        $this->assertStringContainsString('Not &lt;x&gt;', $error);
        $this->assertStringContainsString('gone &lt;script&gt;', $error);
    }

    #[Test]
    public function metadataNamesTheKernelTheme(): void
    {
        $theme = new KernelTheme();

        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->name());
        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->bundle());
        $this->assertSame(ThemeResolver::KERNEL_THEME, $theme->jsKey());
        $this->assertSame('k', $theme->prefix());
        $this->assertSame('', $theme->themeInitScript());
    }

    #[Test]
    public function escapeHelperDropsNonScalarValues(): void
    {
        $escape = new \ReflectionMethod(KernelTheme::class, 'e');

        self::assertSame('', $escape->invoke(null, ['not scalar']));
        self::assertSame('', $escape->invoke(null, null));
    }

    #[Test]
    public function pageWrapKeepsTheSingleMainLandmark(): void
    {
        $this->assertSame("<main class=\"k-main\">\n    body\n</main>\n", (new KernelTheme())->pageWrap('body'));
    }

    #[Test]
    public function localeHrefFallsBackToTheShortPrefixWithoutContentLocale(): void
    {
        $script = 'require ' . var_export(APP_BASE_PATH . '/src/Modules/Core/Domain/Contracts/ThemeModule.php', true)
            . '; require ' . var_export(APP_BASE_PATH . '/src/Modules/KernelTheme/Theme/KernelTheme.php', true)
            . '; $method = new ReflectionMethod(\\Modules\\KernelTheme\\Theme\\KernelTheme::class, "localeHref");'
            . ' echo $method->invoke(null, "sk_SK", "/x");';
        $command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1';
        $lines = [];
        exec($command, $lines, $exit);
        $output = implode("\n", $lines);

        self::assertSame(0, $exit, $output);
        self::assertSame('/sk/x', $output);
    }
}
