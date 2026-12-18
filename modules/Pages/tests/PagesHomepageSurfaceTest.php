<?php

declare(strict_types = 1);

namespace Modules\Pages\Tests;

use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Application\Services\HomepageSectionRegistry;
use Modules\Core\Domain\SitemapEntry;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockRegistry;
use Modules\Pages\Application\Services\PageCrudService;
use Modules\Pages\Application\Services\PagesSitemapContributor;
use Modules\Pages\Domain\HomePageSlug;
use Modules\Pages\Interfaces\HTTP\Actions\PageViewAction;
use Modules\Pages\Interfaces\HTTP\PagesHomepageSurface;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PagesHomepageSurfaceTest — the root as a page the operator edits.
 *
 * The surface answers `/` with `storage/pages/home.md`, keeps the kernel's
 * route and head, and renders no questions block: a CSRF token in the body
 * would make `PageCacheService` refuse to cache the one URL that needs the
 * cache most.
 *
 * The fixtures are the tree's own `storage/pages/` under the one slug the
 * surface reads, so every test backs the real file up and restores it. A
 * checkout with a home page keeps it; a checkout without one gets it back
 * absent.
 */
final class PagesHomepageSurfaceTest extends TestCase
{
    /** @var array<string, string|null> path => original bytes, null when absent */
    private array $backups = [];

    private string $locale = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(PagesHomepageSurface::class)) {
            $this->markTestSkipped('Pages is not installed — the surface ships with this module.');
        }

        $this->locale = ContentLocaleServices::mapper()->defaultLocale();
        HomepageSectionRegistry::reset();
        MarkdownBlockRegistry::reset();

        foreach (ContentLocaleServices::mapper()->locales() as $locale) {
            $path = $this->homePath($locale);
            $this->backups[$path] = is_file($path) ? (string) file_get_contents($path) : null;
        }
    }

    protected function tearDown(): void
    {
        self::deleteSectionFixture();
        HomepageSectionRegistry::reset();

        if (class_exists(MarkdownBlockRegistry::class)) {
            MarkdownBlockRegistry::reset();
        }

        foreach ($this->backups as $path => $content) {
            if (null === $content) {
                @unlink($path);

                continue;
            }

            @mkdir(dirname($path), 0o775, true);
            file_put_contents($path, $content);
        }

        $this->backups = [];

        parent::tearDown();
    }

    #[Test]
    public function aPublishedHomePageAnswersTheRoot(): void
    {
        self::installHeroSection('TempSectionQuietHeroSection', '');
        HomepageSectionRegistry::reset();

        $this->saveHome('Hello from the home page.', [
            'title'           => 'Home',
            'seo_title'       => 'Home SEO',
            'seo_description' => 'Home description',
            'published'       => true,
        ]);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringContainsString('Hello from the home page.', $homepage->content);
        self::assertStringContainsString('Home SEO', (string) $homepage->title);
        self::assertSame('Home description', $homepage->description);
        self::assertStringNotContainsString('_token', $homepage->content, 'A form token would make the root uncacheable.');
        self::assertStringNotContainsString('questions', $homepage->content, 'The root renders the body alone.');
    }

    #[Test]
    public function theLandingHeroFallsBackToThePageTitle(): void
    {
        self::installHeroSection('TempSectionQuietHeroSection', '');
        HomepageSectionRegistry::reset();

        $this->saveHome('Home body.', ['title' => 'Home title', 'published' => true]);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringContainsString('Home title', $homepage->content);
        self::assertStringContainsString('Home body.', $homepage->content);
    }

    #[Test]
    public function aBodyThatOpensWithItsOwnHeroOwnsTheLanding(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Themes/Boson')) {
            $this->markTestSkipped('Boson is not installed — the block-led landing fixture uses its hero block.');
        }

        self::installHeroSection('TempSectionQuietHeroSection', '');
        HomepageSectionRegistry::reset();
        MarkdownBlockRegistry::reset();

        $this->saveHome(
            '{{boson:hero|Test|Own hero|Line two|Description|Napíšte=/kontakt|Pozrite si služby}}',
            ['title' => 'Home title', 'published' => true],
        );

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringStartsWith('<section class="bo-hero">', $homepage->content);
        self::assertStringNotContainsString('bo-section__title', $homepage->content);
        self::assertStringNotContainsString('bo-article__body', $homepage->content);
    }

    #[Test]
    public function aModuleHeroReplacesTheBodyOpeningBand(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Themes/Boson')) {
            $this->markTestSkipped('Boson is not installed — the block-led landing fixture uses its hero block.');
        }

        self::installHeroSection('TempSectionFilledHeroSection', '<section id="hero-fixture">Hero band</section>');
        HomepageSectionRegistry::reset();
        MarkdownBlockRegistry::reset();

        $this->saveHome(
            "{{boson:hero|Test|Own hero|Line two|Description|Napíšte=/kontakt}}\n\n"
            . '{{boson:segment|Služby|Čo postavíme|Text}}',
            ['title' => 'Home title', 'published' => true],
        );

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringStartsWith('<section id="hero-fixture">Hero band</section>', $homepage->content);
        self::assertStringNotContainsString('bo-hero', $homepage->content, 'The landing has one opening band.');
        self::assertStringContainsString('<div id="sluzby"><section class="bo-segment"', $homepage->content);
    }

    #[Test]
    public function aLeadingStylesheetStaysWhenTheModuleHeroReplacesTheOpeningBand(): void
    {
        self::installHeroSection('TempSectionStyledHeroSection', '<section id="hero-fixture">Hero band</section>');
        self::installBlock(
            'TempSectionStyledHeroBlock',
            '<style>.bo-hero{color:red}</style>'
            . '<section class="bo-hero"><h1>Own hero</h1>'
            . '<section class="bo-hero__inner">Inner</section></section>'
            . '<section class="bo-segment"><h2>Next band</h2></section>',
        );
        HomepageSectionRegistry::reset();
        MarkdownBlockRegistry::reset();

        $this->saveHome('{{temp:band}}', ['title' => 'Home title', 'published' => true]);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringStartsWith(
            '<section id="hero-fixture">Hero band</section>'
            . '<div id="sluzby"><style>.bo-hero{color:red}</style><section class="bo-segment">',
            $homepage->content,
        );
        self::assertStringNotContainsString('Own hero', $homepage->content);
        self::assertStringNotContainsString('bo-hero__inner', $homepage->content, 'A nested section closes with its band.');
    }

    #[Test]
    public function aBodyWhoseOpeningSectionHasNoHeadingKeepsThatBand(): void
    {
        self::installHeroSection('TempSectionIntroHeroSection', '<section id="hero-fixture">Hero band</section>');
        self::installBlock(
            'TempSectionPlainIntroBlock',
            '<section class="intro"><h2>Intro</h2></section>'
            . '<section class="later"><h1>Later hero</h1></section>',
        );
        HomepageSectionRegistry::reset();
        MarkdownBlockRegistry::reset();

        $this->saveHome('{{temp:band}}', ['title' => 'Home title', 'published' => true]);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringStartsWith('<section id="hero-fixture">Hero band</section>', $homepage->content);
        self::assertStringContainsString('<section class="intro"><h2>Intro</h2></section>', $homepage->content);
        self::assertStringContainsString('<section class="later"><h1>Later hero</h1></section>', $homepage->content);
    }

    #[Test]
    public function aSectionFillsTheOpeningBand(): void
    {
        self::installHeroSection('TempSectionFilledHeroSection', '<section id="hero-fixture">Hero band</section>');
        HomepageSectionRegistry::reset();

        $this->saveHome('Home body.', ['title' => 'Home title', 'published' => true]);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertStringStartsWith('<section id="hero-fixture">', $homepage->content);
        self::assertStringContainsString('Home body.', $homepage->content);
        self::assertStringNotContainsString(
            'Home title',
            $homepage->content,
            'The section replaces the page title band, not the body.',
        );
    }

    #[Test]
    public function aThrowingSectionDoesNotTakeTheLandingDown(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'pages-homepage-section-');
        // @mago-expect lint:no-ini-set
        $previous = ini_set('error_log', $log);
        $content = '';

        try {
            self::installHeroSection('TempSectionThrowingSection', '', throws: true);
            HomepageSectionRegistry::reset();

            $this->saveHome('Home body.', ['title' => 'Home title', 'published' => true]);

            $content = (new PagesHomepageSurface())->homepage($this->context())->content;
        } finally {
            // @mago-expect lint:no-ini-set
            ini_set('error_log', (string) $previous);
        }

        self::assertStringContainsString('Home title', $content);
        self::assertStringContainsString('Home body.', $content);
        self::assertStringContainsString(
            '[pages] homepage section skipped',
            (string) file_get_contents($log),
            'A skipped section has to leave a line in the log.',
        );
        @unlink($log);
    }

    #[Test]
    public function aMissingHomePageFallsBackToTheTheme(): void
    {
        (new PageCrudService())->delete(HomePageSlug::slug(), $this->locale);

        $homepage = (new PagesHomepageSurface())->homepage($this->context());

        self::assertNotSame('', trim($homepage->content), 'The theme homepage is the floor, not an empty page.');
        self::assertNull($homepage->title, 'A fallback names no page title.');
    }

    #[Test]
    public function theHomeSlugRedirectsToTheRoot(): void
    {
        $this->saveHome('Body.', ['title' => 'Home', 'published' => true]);

        $request = Request::create('GET', '/home');
        $request->setAttribute('locale', $this->locale);
        $request->setRouteParams(['slug' => HomePageSlug::slug()]);

        $response = (new PageViewAction())->handle($request);

        self::assertSame(301, $response->getStatusCode(), '/home is a redirect source, not a second front door.');
        self::assertSame('/', $response->getHeader('Location'));
    }

    #[Test]
    public function theSitemapSkipsTheHomeSlug(): void
    {
        $this->saveHome('Body.', ['title' => 'Home', 'published' => true]);

        $paths = array_map(
            static fn (SitemapEntry $entry): string => $entry->path,
            (new PagesSitemapContributor())->entries(),
        );

        self::assertNotContains('/home', $paths, 'The kernel already lists the root; /home is a 301 source.');
    }

    private function context(): PageContext
    {
        return PageContext::forHomepage(
            Request::create('GET', '/'),
            'boson',
            $this->locale,
            copy: ['title' => 'Test site'],
        );
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function saveHome(string $body, array $meta): void
    {
        (new PageCrudService())->save(HomePageSlug::slug(), $meta, $body, $this->locale);
    }

    private function homePath(string $locale): string
    {
        $dir = ContentLocaleServices::mapper()->directory('pages', $locale);

        return AppPaths::instance()->storage(
            str_replace('/', DIRECTORY_SEPARATOR, $dir) . DIRECTORY_SEPARATOR . HomePageSlug::slug() . '.md',
        );
    }

    /**
     * A fixture section in an installed slice, deleted again by the test. The
     * class name ends in `Section`, the namespace is under `src/Modules`, and
     * the attribute is what makes the registry look at it.
     */
    private static function installHeroSection(string $class, string $html, bool $throws = false): void
    {
        $dir = APP_BASE_PATH . '/src/Modules/TempSection/Interfaces/HTTP';

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the hero-section fixture dir: ' . $dir);
        }

        $body = $throws
            ? "        throw new \\RuntimeException('fixture section failed');"
            : '        return ' . var_export($html, true) . ';';

        file_put_contents($dir . '/' . $class . '.php', <<<PHP
            <?php

            declare(strict_types = 1);

            namespace Modules\\TempSection\\Interfaces\\HTTP;

            use Modules\\Core\\Domain\\Contracts\\HomepageSection;
            use Modules\\Core\\Infrastructure\\Attributes\\AsHomepageSection;
            use Modules\\Core\\Interfaces\\HTTP\\PageContext;

            #[AsHomepageSection(name: 'hero', priority: -100)]
            final class {$class} implements HomepageSection
            {
                public function render(PageContext \$context): ?string
                {
            {$body}
                }
            }

            PHP);
    }

    /**
     * A fixture Markdown block in an installed slice, deleted again by the
     * test. It replaces the `{{temp:band}}` placeholder with the given HTML.
     */
    private static function installBlock(string $class, string $html): void
    {
        $dir = APP_BASE_PATH . '/src/Modules/TempSection/Interfaces/HTTP/Markdown';

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the block fixture dir: ' . $dir);
        }

        $body = var_export($html, true);

        file_put_contents($dir . '/' . $class . '.php', <<<PHP
            <?php

            declare(strict_types = 1);

            namespace Modules\\TempSection\\Interfaces\\HTTP\\Markdown;

            use Modules\\Markdown\\Infrastructure\\Attributes\\AsMarkdownBlock;
            use Modules\\Markdown\\Interfaces\\HTTP\\Markdown\\MarkdownBlockContext;
            use Modules\\Markdown\\Interfaces\\HTTP\\Markdown\\MarkdownBlockInterface;

            #[AsMarkdownBlock(module: 'temp', priority: -100)]
            final class {$class} implements MarkdownBlockInterface
            {
                public function name(): string
                {
                    return 'temp';
                }

                public function expand(string \$html, MarkdownBlockContext \$context): string
                {
                    return str_replace('{{temp:band}}', {$body}, \$html);
                }
            }

            PHP);
    }

    private static function deleteSectionFixture(): void
    {
        $dir = APP_BASE_PATH . '/src/Modules/TempSection';

        if (is_dir($dir)) {
            ModuleInstaller::deleteTree($dir);
        }
    }
}
