<?php

declare(strict_types = 1);

namespace Modules\Blog\Tests;

use Modules\Blog\Application\Services\BlogArticleHelper;
use Modules\Blog\Application\Services\BlogArticlesService;
use Modules\Blog\Infrastructure\Persistence\Migrations\BlogDatabaseMigrator;
use Modules\Blog\Interfaces\HTTP\Actions\BlogArticleAction;
use Modules\Blog\Interfaces\HTTP\BlogRelatedLayoutSlot;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Application\Services\LayoutSlotRegistry;
use Modules\Core\Domain\PageSurface;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Locales\Interfaces\HTTP\LocalesServices;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * BlogRelatedLayoutSlotTest: the Blog module fills the content-after slot.
 *
 * The layout slots shipped with tests that proved the shell places a provider,
 * but no real module used one. This file pins the first consumer end to end:
 * an article page rendered through `BlogArticleAction` carries the related
 * block after the article body and before the close of the main element, and
 * a page with no shared tag or a listing carries neither the block nor its
 * sheet.
 *
 * Five fixture articles are written into the tree's own blog storage under
 * unique slugs and removed in tearDown. Every database the action touches is
 * temporary, so the test never counts a real view or reads operator settings.
 */
final class BlogRelatedLayoutSlotTest extends TestCase
{
    use SqliteDatabase;

    private string $locale = '';

    private string $currentSlug = '';

    private string $newerSlug = '';

    private string $olderSlug = '';

    private string $unrelatedSlug = '';

    private string $soloSlug = '';

    /** @var list<string> files and directories this test created */
    private array $created = [];

    /** @var array<string, string> env name to the value it had */
    private array $previousEnv = [];

    /** True only after a non-skipped setUp, so tearDown never touches a missing module class. */
    private bool $started = false;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!class_exists(BlogRelatedLayoutSlot::class)) {
            $this->markTestSkipped('Blog is not installed.');
        }

        $this->started = true;

        foreach (['settings', 'config', 'blog'] as $module) {
            $this->useTemporaryDatabase($module);
        }

        $quiet = $this->quietOutput();
        (new SettingsDatabaseMigrator(DatabaseConnectionManager::instance()->connection('settings')))->run($quiet);
        (new SettingsDatabaseMigrator(DatabaseConnectionManager::instance()->connection('config')))->run($quiet);
        (new BlogDatabaseMigrator(DatabaseConnectionManager::instance()->connection('blog')))->run($quiet);

        ContentLocaleServices::reset();
        LocalesServices::reset();
        LayoutSlotRegistry::reset();

        $this->locale = ContentLocaleServices::mapper()->defaultLocale();

        $suffix = bin2hex(random_bytes(4));
        $sharedTag = 'zz-shared-' . $suffix;
        $loneTag = 'zz-lone-' . $suffix;
        $otherTag = 'zz-other-' . $suffix;

        $this->currentSlug = 'zz-test-related-current-' . $suffix;
        $this->newerSlug = 'zz-test-related-newer-' . $suffix;
        $this->olderSlug = 'zz-test-related-older-' . $suffix;
        $this->unrelatedSlug = 'zz-test-related-unrelated-' . $suffix;
        $this->soloSlug = 'zz-test-related-solo-' . $suffix;

        $this->writeArticle($this->currentSlug, 'Current fixture ' . $suffix, '2026-12-10', [$sharedTag], 'Body of the current fixture.');
        $this->writeArticle($this->newerSlug, 'Newer fixture ' . $suffix, '2026-12-09', [$sharedTag], 'Body of the newer fixture.');
        $this->writeArticle($this->olderSlug, 'Older fixture ' . $suffix, '2026-11-01', [$sharedTag], 'Body of the older fixture.');
        $this->writeArticle($this->unrelatedSlug, 'Unrelated fixture ' . $suffix, '2026-12-12', [$otherTag], 'Body of the unrelated fixture.');
        $this->writeArticle($this->soloSlug, 'Solo fixture ' . $suffix, '2026-12-08', [$loneTag], 'Body of the solo fixture.');
    }

    protected function tearDown(): void
    {
        if (!$this->started) {
            $this->restoreDatabaseEnvironment();

            parent::tearDown();

            return;
        }

        foreach (array_reverse($this->created) as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                @rmdir($path);
            }
        }

        $this->created = [];

        ContentLocaleServices::reset();
        LocalesServices::reset();
        LayoutSlotRegistry::reset();

        foreach (array_reverse($this->previousEnv, true) as $name => $value) {
            if ('' === $value) {
                putenv($name);
            } else {
                putenv($name . '=' . $value);
            }
        }

        $this->previousEnv = [];
        $this->started = false;

        AppPaths::resetInstance();
        DatabaseConnectionManager::resetInstance();

        $this->restoreDatabaseEnvironment();

        parent::tearDown();
    }

    #[Test]
    public function theRelatedArticlesFillTheContentAfterSlot(): void
    {
        $html = $this->renderArticle($this->currentSlug);

        self::assertSame(
            1,
            substr_count($html, 'class="blog-related"'),
            'The article page must carry exactly one related block.',
        );

        $matched = preg_match('#<section class="blog-related".*?</section>#s', $html, $section);
        self::assertSame(1, $matched, 'The related block must render as one section.');
        $block = $section[0];

        $base = BlogArticleHelper::blogPath($this->locale);
        self::assertStringContainsString('href="' . $base . '/' . $this->newerSlug . '"', $block, 'The newer related article must be linked in the active locale.');
        self::assertStringContainsString('href="' . $base . '/' . $this->olderSlug . '"', $block, 'The older related article must be linked in the active locale.');
        self::assertStringContainsString('Newer fixture', $block, 'The related block must name the newer article.');
        self::assertStringContainsString('Older fixture', $block, 'The related block must name the older article.');
        self::assertStringNotContainsString($this->currentSlug, $block, 'The current article must not be related to itself.');
        self::assertStringNotContainsString($this->unrelatedSlug, $block, 'An article sharing no tag must stay out of the block.');

        $newerPosition = strpos($block, $this->newerSlug);
        $olderPosition = strpos($block, $this->olderSlug);
        self::assertTrue(is_int($newerPosition) && is_int($olderPosition), 'Both related slugs must be found in the block.');
        self::assertLessThan($olderPosition, $newerPosition, 'Related articles must stay in date order, newest first.');

        self::assertSame(
            2,
            substr_count($block, 'class="blog-related__card"'),
            'Each related article must render as one card.',
        );
        self::assertSame(
            2,
            substr_count($block, 'class="blog-related__cover"'),
            'Each related card must carry its cover image.',
        );
        self::assertStringContainsString(
            'src="/storage/blog-images/pages/test/cover.svg"',
            $block,
            'The related card must use the article cover resolved by the service.',
        );
        self::assertStringContainsString('class="blog-related__meta"', $block, 'The related card must carry its meta line.');
        self::assertStringContainsString('class="blog-related__more"', $block, 'The related card must carry its read link.');

        $blockPosition = strpos($html, '<section class="blog-related"');
        $bodyPosition = strpos($html, 'Body of the current fixture.');
        $mainEnd = strpos($html, '</main>');

        self::assertTrue(is_int($blockPosition) && is_int($bodyPosition) && is_int($mainEnd), 'The page must carry the body, the block and the main close.');
        self::assertGreaterThan($bodyPosition, $blockPosition, 'The related block must follow the article content.');
        self::assertLessThan($mainEnd, $blockPosition, 'The related block must stay inside the main element.');

        self::assertStringContainsString(
            '<style nonce="__CSP_NONCE_PLACEHOLDER__">',
            $html,
            'The related stylesheet must carry the CSP nonce placeholder.',
        );
        self::assertStringContainsString('.blog-related {', $html, 'The related stylesheet must be inlined from its file.');
    }

    #[Test]
    public function anArticleWithoutASharedTagCarriesNoRelatedBlock(): void
    {
        $html = $this->renderArticle($this->soloSlug);

        self::assertStringNotContainsString('blog-related', $html, 'An article sharing no tag must add no related markup.');
        self::assertStringNotContainsString('Súvisiace články', $html, 'An article sharing no tag must add no related heading.');
        self::assertStringNotContainsString('Related articles', $html, 'An article sharing no tag must add no related heading.');
    }

    #[Test]
    public function aListingCarriesNoRelatedBlock(): void
    {
        LayoutSlotRegistry::reset();

        $html = FrontendLayout::render(
            'Blog listing fixture',
            '<p>Listing content.</p>',
            currentPath: '/blog',
            theme: ThemeResolver::KERNEL_THEME,
            surface: PageSurface::LISTING,
        );

        self::assertStringNotContainsString('blog-related', $html, 'The listing surface must carry no related block.');
        self::assertStringContainsString('Listing content.', $html, 'The listing fixture must render its content.');
    }

    private function renderArticle(string $slug): string
    {
        $request = Request::create('GET', '/blog/' . $slug);
        $request->setRouteParams(['slug' => $slug]);

        $response = (new BlogArticleAction())->handle($request);

        self::assertSame(200, $response->getStatusCode(), 'The fixture article must render, not 404.');

        return $response->getContent();
    }

    /**
     * @param list<string> $tags
     */
    private function writeArticle(string $slug, string $title, string $date, array $tags, string $body): void
    {
        $dir = AppPaths::instance()->storage(BlogArticlesService::directoryFor($this->locale));

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
            $this->created[] = $dir;
        }

        $quotedTags = implode(', ', array_map(static fn (string $tag): string => '"' . $tag . '"', $tags));
        $front = [
            '---',
            'title: "' . $title . '"',
            'date: ' . $date,
            'tags: [' . $quotedTags . ']',
            'published: true',
            'image: "/storage/blog-images/pages/test/cover.svg"',
            '---',
        ];

        $file = $dir . DIRECTORY_SEPARATOR . $slug . '.md';
        file_put_contents($file, implode("\n", $front) . "\n\n" . $body . "\n");

        if (!in_array($file, $this->created, true)) {
            $this->created[] = $file;
        }
    }

    private function useTemporaryDatabase(string $name): void
    {
        $this->previousEnv['DB_' . strtoupper($name)] = getenv('DB_' . strtoupper($name)) ?: '';
        putenv('DB_' . strtoupper($name) . '=' . sys_get_temp_dir() . '/nativa-blog-related-' . $name . '-' . bin2hex(random_bytes(4)) . '.db');
        AppPaths::resetInstance();
        DatabaseConnectionManager::resetInstance();
    }

    private function quietOutput(): CliOutput
    {
        return new class () implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };
    }
}
