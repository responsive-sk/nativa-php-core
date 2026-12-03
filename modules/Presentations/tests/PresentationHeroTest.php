<?php

declare(strict_types = 1);

namespace Modules\Presentations\Tests;

use Modules\Core\Application\Services\HomepageSectionRegistry;
use Modules\Core\Infrastructure\Env;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Kernel;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Presentations\Application\Services\PresentationPageCache;
use Modules\Presentations\Application\Services\PresentationService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PresentationHeroTest — the landing opens with a deck only when one is flagged.
 *
 * The hero is the site's most visible band, so the flag is off until the
 * operator turns it on: no flag, a draft flag or an empty deck all leave the
 * site's own hero in place, which is the fallback the landing keeps.
 *
 * Every fixture deck is deleted in tearDown, including its flag, so the Site
 * tests that assert the site's own hero are not content-dependent in CI. A dev
 * install that flagged its own deck exercises the same code path; the tests
 * that need the fallback install a fixture section in `SiteHomepageTest`.
 */
final class PresentationHeroTest extends TestCase
{
    /** @var list<int> */
    private array $ids = [];

    protected function setUp(): void
    {
        if (!class_exists(PresentationService::class)) {
            $this->markTestSkipped('Presentations is not installed — the hero lives in this module.');
        }

        HomepageSectionRegistry::reset();
    }

    protected function tearDown(): void
    {
        if (class_exists(PresentationService::class)) {
            $service = new PresentationService();

            foreach ($this->ids as $id) {
                $service->delete($id);
            }
        }

        $this->ids = [];
        HomepageSectionRegistry::reset();
    }

    #[Test]
    public function theHeroComesFromTheFlaggedDeck(): void
    {
        $slug = $this->deck('published', hero: true);

        $html = $this->page('/');

        self::assertStringContainsString('class="pr-hero"', $html, 'A flagged deck opens the landing.');
        self::assertStringContainsString('Hero slide one', $html, 'The band carries the deck’s first slide.');
        self::assertStringContainsString('/prezentacie/' . $slug, $html, 'The call opens the deck.');
        self::assertStringContainsString('pr-hero__scrim', $html, 'The media needs its scrim to stay readable.');
    }

    #[Test]
    public function aDraftDeckIsNotAHero(): void
    {
        $slug = $this->deck('draft', hero: true);

        $html = $this->page('/');

        self::assertStringNotContainsString('class="pr-hero"', $html, 'A draft deck cannot open the landing.');
        self::assertStringNotContainsString('Hero slide one', $html);
        self::assertStringContainsString('Každý fakt má jedného vlastníka', $html, 'The site keeps its own hero.');
        self::assertStringNotContainsString('/prezentacie/' . $slug, $html);
    }

    #[Test]
    public function theHeroIsEscapedAndLocal(): void
    {
        $slug = $this->deck('published', hero: true, title: 'Hero <script>alert(1)</script>', media: '/etc/passwd');

        $html = $this->page('/');

        self::assertStringContainsString('Hero &lt;script&gt;alert(1)&lt;/script&gt;', $html, 'The title is text, not an element.');
        self::assertStringNotContainsString('Hero <script>alert(1)</script>', $html);
        self::assertStringNotContainsString('/etc/passwd', $html, 'A path outside the uploads directory is not rendered.');
        self::assertStringContainsString('class="pr-hero"', $html);
        self::assertStringContainsString('/prezentacie/' . $slug, $html);
    }

    #[Test]
    public function theHeroNamesTheDeckCount(): void
    {
        $this->deck('published', hero: true);

        $html = $this->page('/');

        self::assertStringContainsString('pr-hero__meta', $html);
        self::assertStringContainsString('2 slidov', $html, 'The band is honest about what the link opens.');
    }

    #[Test]
    public function aMultiSlideHeroCarriesItsRotationAndAPause(): void
    {
        $this->deck('published', hero: true);

        $html = $this->page('/');

        self::assertStringContainsString('data-hero data-hero-interval="7000"', $html);
        self::assertStringContainsString('data-hero-pause', $html, 'Motion needs a control that stops it.');
        self::assertStringContainsString('aria-pressed="false"', $html);
        self::assertStringContainsString('data-hero-media', $html);
        self::assertStringContainsString('data-hero-title', $html);
        self::assertStringContainsString('Pozastaviť', $html, 'The control speaks the page’s language.');
        self::assertStringContainsString('prefers-reduced-motion', $html, 'The script honours the preference.');
        self::assertStringContainsString('data-hero-dots hidden', $html, 'The dots wait for the script that makes them work.');
        self::assertSame(2, substr_count($html, 'data-hero-dot="'), 'One dot per slide.');
        self::assertStringContainsString('aria-label="Slide 2"', $html);
        self::assertStringContainsString('aria-current="true"', $html, 'The first dot starts as the current slide.');
        self::assertStringContainsString('pr-hero__dot-track', $html, 'The indicator is the mono pill, not a dot.');
        self::assertStringContainsString('pr-hero__dot-fill', $html);

        $payload = $this->payload($html);

        self::assertSame(['Hero slide one', 'Hero slide two'], array_column($payload, 'title'));
        self::assertSame(['01', '02'], array_column($payload, 'eyebrow'));
    }

    #[Test]
    public function theMonoMotionStaysOptIn(): void
    {
        $this->deck('published', hero: true);

        self::assertStringNotContainsString(
            'class="pr-hero pr-hero--mono-motion"',
            $this->page('/'),
            'A deployment keeps the quiet fade until it asks for the mono motion.',
        );
    }

    #[Test]
    public function theMonoMotionOptionTurnsItOn(): void
    {
        $this->deck('published', hero: true);
        putenv('PRESENTATIONS_HERO_MOTION=true');
        Env::reset();
        PresentationPageCache::invalidate();

        try {
            $html = $this->page('/');
        } finally {
            putenv('PRESENTATIONS_HERO_MOTION');
            Env::reset();
        }

        self::assertStringContainsString('class="pr-hero pr-hero--mono-motion"', $html);
    }

    #[Test]
    public function aOneSlideHeroDoesNotRotate(): void
    {
        $this->deck('published', hero: true);
        $id = (int) end($this->ids);
        $service = new PresentationService();
        $slides = $service->slides($id);
        $service->deleteSlide((int) $slides[1]['id']);

        $html = $this->page('/');

        self::assertStringContainsString('class="pr-hero"', $html);
        self::assertStringNotContainsString('data-hero-slides', $html, 'One slide has nothing to rotate to.');
        self::assertStringNotContainsString('data-hero-pause', $html, 'A control that pauses nothing is not shipped.');
        self::assertStringNotContainsString('data-hero-dots', $html);
        self::assertStringNotContainsString('Modules/Presentations/Interfaces/HTTP/assets/scripts/hero.js', $html);
    }

    /**
     * @return list<array{media: string, alt: string, eyebrow: string, title: string}>
     */
    private function payload(string $html): array
    {
        self::assertSame(1, preg_match('/data-hero-slides="([^"]*)"/', $html, $match), 'The rotation payload is one attribute.');
        $decoded = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        self::assertIsArray($decoded);

        /** @var list<array{media: string, alt: string, eyebrow: string, title: string}> $decoded */
        return $decoded;
    }

    private function deck(string $status, bool $hero, string $title = 'Hero slide one', string $media = ''): string
    {
        $slug = 'test-' . bin2hex(random_bytes(5));
        $service = new PresentationService();
        $id = $service->create([
            'locale' => 'sk_SK',
            'slug' => $slug,
            'title' => 'Test landing deck ' . $slug,
            'eyebrow' => 'Prezentácia',
            'summary' => 'A deck that opens the landing for the test suite.',
            'cta_label' => 'Otvoriť prezentáciu',
            'hero_media' => $media,
            'status' => $status,
        ]);

        $this->ids[] = $id;

        $service->addSlide($id, [
            'eyebrow' => '01',
            'title' => $title,
            'body' => 'One sentence.',
            'media' => '',
            'media_alt' => '',
            'tone' => 'dark',
            'notes' => '',
        ]);
        $service->addSlide($id, [
            'eyebrow' => '02',
            'title' => 'Hero slide two',
            'body' => 'One sentence.',
            'media' => '',
            'media_alt' => '',
            'tone' => 'accent',
            'notes' => '',
        ]);

        if ($hero) {
            $service->setHero($id, true);
        }

        return $slug;
    }

    private function page(string $path): string
    {
        $kernel = new Kernel(new Router([APP_BASE_PATH . '/src/Modules']));
        $response = $kernel->handle(Request::create('GET', $path));

        self::assertSame(200, $response->getStatusCode(), $path . ' must render.');

        return $response->getContent();
    }
}
