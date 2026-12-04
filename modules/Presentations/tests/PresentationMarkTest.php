<?php

declare(strict_types = 1);

namespace Modules\Presentations\Tests;

use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Presentations\Application\Services\PresentationPageCache;
use Modules\Presentations\Application\Services\PresentationService;
use Modules\Presentations\Infrastructure\Persistence\PresentationsSchema;
use Modules\Presentations\Interfaces\HTTP\Actions\MarkPresentationEditAction;
use Modules\Presentations\Interfaces\HTTP\PresentationMarkUi;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PresentationMarkTest — the panel's four screens and the store behind them.
 *
 * The routes are named in the UI and nowhere else, so a rename that only one
 * side knows is caught here: every name the UI builds a URL for has a route,
 * and every URL it prints points at the resource it labels. The rendering
 * itself is checked for the two things a panel cannot survive without, the
 * CSRF field and escaping, because both are one string concatenation away from
 * disappearing.
 */
final class PresentationMarkTest extends TestCase
{
    private Router $router;

    /** @var list<int> */
    private array $ids = [];

    /** Null until setUp() starts the buffer: a skipped setUp() has none. */
    private ?int $bufferLevel = null;

    protected function setUp(): void
    {
        if (!class_exists(PresentationService::class)) {
            $this->markTestSkipped('Presentations is not installed — these screens live in this module.');
        }

        // The layout asks the CSRF middleware for a token, which starts a
        // session. In CLI PHPUnit no headers are sent yet, but the buffer keeps
        // a warning from turning a render into a failure.
        $this->bufferLevel = ob_get_level();
        ob_start();
        $_SESSION = [];
        $this->router = new Router([APP_BASE_PATH . '/src/Modules']);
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

        if (null === $this->bufferLevel) {
            return;
        }

        while (ob_get_level() > $this->bufferLevel) {
            ob_end_clean();
        }
    }

    #[Test]
    public function everyAdminNameTheUiUsesHasARoute(): void
    {
        $names = [
            'presentations.admin.index',
            'presentations.admin.create',
            'presentations.admin.edit',
            'presentations.admin.delete',
            'presentations.admin.hero',
            'presentations.admin.slides',
            'presentations.admin.slide.create',
            'presentations.admin.slide.edit',
            'presentations.admin.slide.move',
            'presentations.admin.slide.delete',
        ];

        foreach ($names as $name) {
            self::assertTrue($this->router->hasRouteName($name), 'No route is named ' . $name);
        }

        self::assertSame('/mark/presentations', $this->router->url('presentations.admin.index'));
        self::assertSame('/mark/presentations/7', $this->router->url('presentations.admin.edit', ['id' => 7]));
        self::assertSame('/mark/presentations/7/slides', $this->router->url('presentations.admin.slides', ['id' => 7]));
        self::assertSame('/mark/presentations/7/slides/3', $this->router->url('presentations.admin.slide.edit', ['id' => 7, 'slideId' => 3]));
        self::assertSame('/mark/presentations/7/slides/3/move', $this->router->url('presentations.admin.slide.move', ['id' => 7, 'slideId' => 3]));
    }

    #[Test]
    public function theIndexListsTheDeckAndItsActions(): void
    {
        $id = $this->deck('published');

        $html = PresentationMarkUi::index((new PresentationService())->all('sk_SK'), 'sk_SK', $this->router);

        self::assertStringContainsString('/mark/presentations/' . $id, $html, 'The row links to its own edit screen.');
        self::assertStringContainsString('/mark/presentations/' . $id . '/slides', $html);
        self::assertStringContainsString('/mark/presentations/create', $html);
        self::assertStringContainsString(CardboardLayout::csrfField(), $html, 'Every mutating form carries the CSRF field.');
        self::assertStringContainsString('name="direction"', $this->slides($id), 'A slide can be moved with a form that says which way.');

        self::assertContains(
            $id,
            array_column((new PresentationService())->all(), 'id'),
            'The listing without a locale reads every deck, and PostgreSQL types that statement.',
        );

        $heroId = $this->deck('published');
        (new PresentationService())->setHero($heroId, true);
        $flagged = PresentationMarkUi::index((new PresentationService())->all('sk_SK'), 'sk_SK', $this->router);

        self::assertStringContainsString('name="hero" value="0"', $flagged, 'The hero row can clear the flag.');
        self::assertStringContainsString('Turn off hero', $flagged, 'The flagged deck is the one that offers the off button.');
        self::assertSame(1, substr_count($flagged, 'Turn off hero'), 'Only the flagged deck offers the off button.');
    }

    #[Test]
    public function theSlidesScreenNamesItsOrderAndControls(): void
    {
        $id = $this->deck('draft');

        $html = $this->slides($id);

        self::assertStringContainsString('Slide one', $html);
        self::assertStringContainsString('Slide two', $html);
        self::assertStringContainsString('value="up"', $html);
        self::assertStringContainsString('value="down"', $html);
        self::assertStringContainsString('/mark/presentations/' . $id . '/slides/create', $html);
        self::assertStringContainsString('/mark/presentations/' . $id . '/slides/' . (new PresentationService())->slides($id)[0]['id'] . '/delete', $html);
    }

    #[Test]
    public function theDeckFormPrefillsEveryFieldAndEscapesThem(): void
    {
        $service = new PresentationService();
        $id = $service->create([
            'locale' => 'sk_SK',
            'slug' => 'escape-check',
            'title' => 'Deck <script>alert(1)</script>',
            'eyebrow' => 'Eyebrow',
            'summary' => 'Summary',
            'cta_label' => 'Open',
            'hero_media' => '/storage/uploads/hero.jpg',
            'mono_motion' => '1',
            'status' => 'draft',
        ]);
        $this->ids[] = $id;
        $deck = $service->find($id);
        self::assertNotNull($deck);

        $html = PresentationMarkUi::deckForm($deck, [
            'locale' => 'sk_SK',
            'slug' => 'escape-check',
            'title' => 'Deck <script>alert(1)</script>',
            'eyebrow' => 'Eyebrow',
            'summary' => 'Summary',
            'cta_label' => 'Open',
            'hero_media' => '/storage/uploads/hero.jpg',
            'mono_motion' => '1',
            'status' => 'draft',
        ], [], 'sk_SK', $this->router);

        self::assertStringContainsString('Deck &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('name="mono_motion" value="1" checked', $html, 'The deck carries its own motion option.');
        self::assertStringNotContainsString('Deck <script>alert(1)</script>', $html);
        self::assertStringContainsString('value="/storage/uploads/hero.jpg"', $html);
        self::assertStringContainsString('value="published"', $html, 'The status select offers the published word.');
        self::assertStringContainsString(CardboardLayout::csrfField(), $html);
    }

    #[Test]
    public function theSlideFormShowsTheUploadHint(): void
    {
        $id = $this->deck('draft');
        $service = new PresentationService();
        $slides = $service->slides($id);
        $deck = $service->find($id);
        self::assertNotNull($deck);

        $html = PresentationMarkUi::slideForm($deck, $slides[0], [
            'eyebrow' => '',
            'title' => 'Slide one',
            'body' => '',
            'media' => '',
            'media_alt' => '',
            'tone' => 'dark',
            'notes' => '',
        ], [], 'sk_SK', $this->router);

        self::assertStringContainsString('/storage/uploads/', $html, 'The path hint is what stands in for a picker.');
        self::assertStringContainsString('Slide one', $html);
        self::assertStringContainsString('/mark/presentations/' . $id . '/slides/' . $slides[0]['id'], $html);
    }

    #[Test]
    public function theStoreKeepsSlidesNumberedAndMovesThem(): void
    {
        $id = $this->deck('draft');
        $service = new PresentationService();
        $slides = $service->slides($id);

        self::assertSame([1, 2], array_column($slides, 'position'), 'Slides arrive at the end of the list.');

        $service->moveSlide((int) $slides[1]['id'], -1);
        $moved = $service->slides($id);

        self::assertSame([1, 2], array_column($moved, 'position'));
        self::assertSame('Slide two', $moved[0]['title'], 'Moving up swaps the two rows.');
        self::assertSame('Slide one', $moved[1]['title']);

        $service->deleteSlide((int) $moved[0]['id']);

        self::assertSame([1], array_column($service->slides($id), 'position'), 'The rest close the hole.');
    }

    /**
     * A deck write drops the two pages a deck appears on, and nothing else.
     *
     * Deleting the entries is PageCache's own answer, proved against a cache
     * this suite does not own. What belongs to this module is the list and
     * the fact that every write names it: a slide save that forgot
     * `PresentationPageCache::invalidate()` would keep serving a landing band
     * the panel has already changed, and one that called `flush()` would cost
     * every other page its render.
     */
    #[Test]
    public function aWriteInvalidatesThePagesItChanges(): void
    {
        self::assertSame(
            ['/', '/prezentacie'],
            PresentationPageCache::paths(),
            'A deck write changes the landing band and the deck pages, and no other page.',
        );

        $writes = [
            'MarkPresentationCreateAction.php',
            'MarkPresentationEditAction.php',
            'MarkPresentationDeleteAction.php',
            'MarkPresentationHeroAction.php',
            'MarkSlideCreateAction.php',
            'MarkSlideEditAction.php',
            'MarkSlideMoveAction.php',
            'MarkSlideDeleteAction.php',
        ];

        foreach ($writes as $file) {
            $source = (string) file_get_contents(
                APP_BASE_PATH . '/modules/Presentations/Interfaces/HTTP/Actions/' . $file,
            );

            self::assertStringContainsString(
                'PresentationPageCache::invalidate()',
                $source,
                $file . ' changes the deck set without invalidating the pages it changes.',
            );
            self::assertStringNotContainsString(
                'flush()',
                $source,
                $file . ' flushes the whole page cache; a deck write names its two pages.',
            );
        }
    }

    #[Test]
    public function theStoreKeepsTheMonoMotionOption(): void
    {
        $id = $this->deck('draft');
        $service = new PresentationService();
        $deck = $service->find($id);
        self::assertNotNull($deck);
        self::assertFalse($deck['mono_motion'], 'A deck starts without the mono motion.');

        $service->update($id, array_merge(self::deckData($deck), ['mono_motion' => '1']));
        $deck = $service->find($id);
        self::assertNotNull($deck);
        self::assertTrue($deck['mono_motion'], 'The panel can turn the option on.');
    }

    /**
     * A deck's motion and its clock are the panel's to choose, and a value
     * outside either list is refused rather than coerced: a typo that became
     * `none` would be a deck that silently stopped moving.
     */
    #[Test]
    public function theDeckFormSavesItsTransitionAndItsAutoplay(): void
    {
        $service = new PresentationService();
        $slug = 'test-motion-' . bin2hex(random_bytes(5));
        $id = $service->create([
            'locale' => 'sk_SK',
            'slug' => $slug,
            'title' => 'Motion deck ' . $slug,
            'eyebrow' => 'Eyebrow',
            'summary' => 'Summary',
            'cta_label' => 'Open',
            'hero_media' => '',
            'status' => 'draft',
            'transition' => 'fade',
            'autoplay' => '8',
        ]);
        $this->ids[] = $id;

        $deck = $service->find($id);
        self::assertNotNull($deck);
        self::assertSame('fade', $deck['transition'], 'The panel can choose a crossfade.');
        self::assertSame(8, $deck['autoplay'], 'The panel can set a clock.');

        $service->update($id, array_merge(self::deckData($deck), [
            'transition' => 'rise',
            'autoplay' => '12',
        ]));
        $deck = $service->find($id);
        self::assertNotNull($deck);
        self::assertSame('rise', $deck['transition']);
        self::assertSame(12, $deck['autoplay']);

        ['data' => $data, 'errors' => $errors] = PresentationMarkUi::deckRequest(
            Request::create('POST', '/mark/presentations/' . $id, [], [
                'locale' => 'sk_SK',
                'title' => 'Motion deck',
                'transition' => 'none',
                'autoplay' => '0',
            ]),
        );

        self::assertSame([], $errors);
        self::assertSame('none', $data['transition'], 'The form reads the motion it was given.');
        self::assertSame('0', $data['autoplay']);

        foreach (['spin', '2'] as $wrong) {
            ['errors' => $refused] = PresentationMarkUi::deckRequest(
                Request::create('POST', '/mark/presentations/' . $id, [], [
                    'locale' => 'sk_SK',
                    'title' => 'Motion deck',
                    'transition' => $wrong,
                    'autoplay' => $wrong,
                ]),
            );

            self::assertNotSame([], $refused, $wrong . ' is neither a motion nor an interval.');
        }

        $request = Request::create('POST', '/mark/presentations/' . $id, [], [
            'locale' => 'sk_SK',
            'title' => 'Motion deck ' . $slug,
            'slug' => $slug,
            'transition' => 'spin',
        ]);
        $request->setRouteParams(['id' => (string) $id]);
        $response = (new MarkPresentationEditAction($this->router))->handle($request);

        self::assertSame(400, $response->getStatusCode(), 'A refused save answers the form.');
        self::assertStringContainsString('none, fade or rise', (string) $response->getContent());

        $unchanged = $service->find($id);
        self::assertNotNull($unchanged);
        self::assertSame('rise', $unchanged['transition'], 'A refused save changes nothing.');
        self::assertSame(12, $unchanged['autoplay']);

        $html = PresentationMarkUi::deckForm($deck, self::deckData($deck), [], 'sk_SK', $this->router);

        self::assertStringContainsString('name="transition"', $html, 'The deck form offers the motion.');
        self::assertStringContainsString('name="autoplay"', $html, 'The deck form offers the clock.');
        self::assertStringContainsString('<option value="rise" selected>', $html);
        self::assertStringContainsString('value="12"', $html);
    }

    #[Test]
    public function oneDeckIsTheHeroPerLocale(): void
    {
        $first = $this->deck('published');
        $second = $this->deck('published');
        $service = new PresentationService();

        $service->setHero($first, true);
        self::assertSame($first, $service->hero('sk_SK')['presentation']['id'] ?? null);

        $service->setHero($second, true);
        $hero = $service->hero('sk_SK');

        self::assertNotNull($hero);
        self::assertSame($second, $hero['presentation']['id'], 'A second flag clears the first.');
        self::assertSame('Slide one', $hero['slide']['title'], 'The hero reads the first slide of the deck.');

        $service->setHero($second, false);
        self::assertNull($service->hero('sk_SK'), 'Unflagging leaves the locale without a hero.');
    }

    #[Test]
    public function theCopyIsChosenByCanonicalCode(): void
    {
        $slovak = PresentationMarkUi::language('sk_SK');
        $english = PresentationMarkUi::language(ContentLocaleServices::mapper()->locales()[1]);

        self::assertSame($slovak, ContentLocaleServices::mapper()->languageCode('sk_SK'));
        self::assertNotSame($slovak, $english);
    }

    #[Test]
    public function theStoreKeepsTheSplitOption(): void
    {
        $id = $this->deck('draft');
        $service = new PresentationService();
        $deck = $service->find($id);

        self::assertNotNull($deck);
        self::assertTrue($deck['split'], 'A deck starts split.');

        $service->update($id, array_merge(self::deckData($deck), ['split' => '0']));
        $deck = $service->find($id);

        self::assertNotNull($deck);
        self::assertFalse($deck['split'], 'The panel can stack the columns.');

        $form = PresentationMarkUi::deckForm($deck, self::deckData($deck), [], 'sk_SK', $this->router);

        self::assertStringContainsString('Split layout', $form, 'The panel names the setting.');
        self::assertStringContainsString('Off stacks the title over the body.', $form, 'The hint says what off means.');
        self::assertStringContainsString('name="split" value="0"', $form, 'The hidden field posts the stack.');
        self::assertStringNotContainsString('name="split" value="1" checked', $form, 'A stacked deck unchecks the box.');

        $service->update($id, array_merge(self::deckData($deck), ['split' => '1']));
        $deck = $service->find($id);

        self::assertNotNull($deck);
        self::assertTrue($deck['split'], 'The panel can split the columns again.');

        $data = self::deckData($deck);
        unset($data['split']);
        $service->update($id, $data);
        $deck = $service->find($id);

        self::assertNotNull($deck);
        self::assertTrue($deck['split'], 'A missing value reads on, so a row written before the column is split.');

        $checked = PresentationMarkUi::deckForm($deck, self::deckData($deck), [], 'sk_SK', $this->router);

        self::assertStringContainsString('name="split" value="1" checked', $checked, 'The split is the box the form starts checked.');
    }

    #[Test]
    public function theSchemaAddsTheSplitColumnToAnOlderDatabase(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->exec(
            "CREATE TABLE presentations (\n"
            . "    id INTEGER PRIMARY KEY AUTOINCREMENT,\n"
            . "    locale VARCHAR(10) NOT NULL,\n"
            . "    slug VARCHAR(120) NOT NULL,\n"
            . "    title VARCHAR(200) NOT NULL,\n"
            . "    eyebrow VARCHAR(120) NOT NULL DEFAULT '',\n"
            . "    summary VARCHAR(400) NOT NULL DEFAULT '',\n"
            . "    cta_label VARCHAR(80) NOT NULL DEFAULT '',\n"
            . "    hero_media VARCHAR(300) NOT NULL DEFAULT '',\n"
            . "    is_hero INTEGER NOT NULL DEFAULT 0,\n"
            . "    mono_motion INTEGER NOT NULL DEFAULT 0,\n"
            . "    transition VARCHAR(10) NOT NULL DEFAULT 'none',\n"
            . "    autoplay INTEGER NOT NULL DEFAULT 0,\n"
            . "    status VARCHAR(20) NOT NULL DEFAULT 'draft',\n"
            . "    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,\n"
            . "    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,\n"
            . "    UNIQUE (locale, slug)\n"
            . ')'
        );

        PresentationsSchema::install($pdo);
        PresentationsSchema::install($pdo);

        $statement = $pdo->query('PRAGMA table_info(presentations)');
        self::assertNotFalse($statement);
        $columns = array_column($statement->fetchAll(\PDO::FETCH_ASSOC), 'name');

        self::assertContains('split', $columns, 'The conditional ALTER adds the split to an older table.');
    }

    /**
     * @param array<string, mixed> $deck
     *
     * @return array<string, string>
     */
    private static function deckData(array $deck): array
    {
        return [
            'locale' => $deck['locale'],
            'slug' => $deck['slug'],
            'title' => $deck['title'],
            'eyebrow' => $deck['eyebrow'],
            'summary' => $deck['summary'],
            'cta_label' => $deck['cta_label'],
            'hero_media' => $deck['hero_media'],
            'mono_motion' => $deck['mono_motion'] ? '1' : '0',
            'split' => $deck['split'] ? '1' : '0',
            'transition' => (string) $deck['transition'],
            'autoplay' => (string) $deck['autoplay'],
            'status' => $deck['status'],
        ];
    }

    private function deck(string $status): int
    {
        $slug = 'test-admin-' . bin2hex(random_bytes(5));
        $service = new PresentationService();
        $id = $service->create([
            'locale' => 'sk_SK',
            'slug' => $slug,
            'title' => 'Admin deck ' . $slug,
            'eyebrow' => 'Eyebrow',
            'summary' => 'Summary',
            'cta_label' => 'Open',
            'hero_media' => '',
            'status' => $status,
        ]);
        $this->ids[] = $id;

        foreach (['Slide one', 'Slide two'] as $title) {
            $service->addSlide($id, [
                'eyebrow' => '',
                'title' => $title,
                'body' => 'One sentence.',
                'media' => '',
                'media_alt' => '',
                'tone' => 'dark',
                'notes' => '',
            ]);
        }

        return $id;
    }

    private function slides(int $id): string
    {
        $service = new PresentationService();
        $deck = $service->find($id);
        self::assertNotNull($deck);

        return PresentationMarkUi::slides($deck, $service->slides($id), 'sk_SK', $this->router);
    }
}
