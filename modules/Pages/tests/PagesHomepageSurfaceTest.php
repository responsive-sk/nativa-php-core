<?php

declare(strict_types = 1);

namespace Modules\Pages\Tests;

use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Domain\SitemapEntry;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Pages\Application\Services\PageCrudService;
use Modules\Pages\Application\Services\PagesSitemapContributor;
use Modules\Pages\Domain\HomePageSlug;
use Modules\Pages\Interfaces\HTTP\Actions\PageViewAction;
use Modules\Pages\Interfaces\HTTP\PagesHomepageSurface;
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

        foreach (ContentLocaleServices::mapper()->locales() as $locale) {
            $path = $this->homePath($locale);
            $this->backups[$path] = is_file($path) ? (string) file_get_contents($path) : null;
        }
    }

    protected function tearDown(): void
    {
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
}
