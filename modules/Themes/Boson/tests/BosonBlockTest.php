<?php

declare(strict_types = 1);

namespace Modules\Themes\Boson\Tests;

use Modules\Markdown\Application\Services\MarkdownRenderer;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockContext;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockRegistry;
use Modules\Themes\Boson\Interfaces\HTTP\Markdown\BosonBlock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BosonBlockTest — the Boson landing bands through the Markdown seam.
 *
 * The block is exercised directly with already-rendered HTML: the contract is
 * "given a placeholder, return the theme's band markup", and a test that
 * booted a whole public page would assert the theme at the same time. One
 * test goes through the real renderer and one through the real registry,
 * because a block the renderer wraps in a paragraph or the registry never
 * finds is a block no page can show.
 */
final class BosonBlockTest extends TestCase
{
    protected function setUp(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Themes/Boson')
            || !is_dir(APP_BASE_PATH . '/src/Modules/Markdown')) {
            $this->markTestSkipped('Boson or Markdown is not installed.');
        }

        MarkdownBlockRegistry::reset();
    }

    protected function tearDown(): void
    {
        if (class_exists(MarkdownBlockRegistry::class)) {
            MarkdownBlockRegistry::reset();
        }
    }

    private static function expand(string $html): string
    {
        return (new BosonBlock())->expand($html, new MarkdownBlockContext('sk', 'bo'));
    }

    #[Test]
    public function theHeroRendersTheBandAndEscapesItsCopy(): void
    {
        $html = self::expand(
            '{{boson:hero|responsive.sk|Weby <script>|ktoré rastú|Staviame weby.|'
            . 'Napíšte nám=/kontakt|Referencie=/referencie|Pozrite si služby}}',
        );

        self::assertStringContainsString('class="bo-hero"', $html);
        self::assertStringContainsString('<p class="bo-hero__eyebrow">responsive.sk</p>', $html);
        self::assertStringContainsString('Weby &lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('<a class="bo-btn bo-btn--primary" href="/kontakt">Napíšte nám</a>', $html);
        self::assertStringContainsString('<a class="bo-btn bo-btn--ghost" href="/referencie">Referencie</a>', $html);
        self::assertStringContainsString('class="bo-discover" href="#bo-surfaces"', $html);
        self::assertStringContainsString('Pozrite si služby', $html);
    }

    #[Test]
    public function theSegmentRendersTextAndBullets(): void
    {
        $html = self::expand('{{boson:segment|Služby|Čo pre vás postavíme|Text|Prvý bod|Druhý bod}}');

        self::assertStringContainsString('class="bo-segment"', $html);
        self::assertStringContainsString('<p class="bo-segment__label">Služby</p>', $html);
        self::assertStringContainsString('<h2 class="bo-segment__title">Čo pre vás postavíme</h2>', $html);
        self::assertStringContainsString('<p>Text</p>', $html);
        self::assertSame(2, substr_count($html, 'bo-bullets__item'));
    }

    #[Test]
    public function theSurfacesBandLightsTheFirstCell(): void
    {
        $html = self::expand('{{boson:surfaces|Služby|WEB=Weby|API=Integrácie}}');

        self::assertStringContainsString('class="bo-surfaces" id="bo-surfaces" aria-label="Služby"', $html);
        self::assertSame(1, substr_count($html, 'bo-surface--active'));
        self::assertSame(2, substr_count($html, 'bo-surface__mark'));
        self::assertStringContainsString('<span class="bo-surface__name">Weby</span>', $html);
        self::assertStringContainsString('<span class="bo-surface__name">Integrácie</span>', $html);
    }

    #[Test]
    public function theStacksBandNumbersItsPanels(): void
    {
        $html = self::expand('{{boson:stacks|Ako pracujeme|01=Analýza=Text|Návrh=Vývoj}}');

        self::assertStringContainsString('class="bo-stacks" aria-label="Ako pracujeme"', $html);
        self::assertStringContainsString('<span class="bo-stack__badge">01</span>', $html);
        self::assertStringContainsString('<span class="bo-stack__badge">02</span>', $html);
        self::assertStringContainsString('<h3 class="bo-stack__name">Analýza</h3>', $html);
        self::assertStringContainsString('<p class="bo-stack__text">Text</p>', $html);
    }

    #[Test]
    public function theColumnsBandRendersEachColumn(): void
    {
        $html = self::expand('{{boson:columns|Pre koho|Malé firmy=Text|Interné tímy=Text}}');

        self::assertStringContainsString('class="bo-columns" aria-label="Pre koho"', $html);
        self::assertSame(2, substr_count($html, 'class="bo-column"'));
        self::assertStringContainsString('<h3 class="bo-column__title">Malé firmy</h3>', $html);
        self::assertStringContainsString('<p class="bo-column__text">Text</p>', $html);
    }

    #[Test]
    public function theAccordionOpensTheFirstItem(): void
    {
        $html = self::expand('{{boson:accordion|Služby|Weby=Text|Integrácie=Text}}');

        self::assertStringContainsString('class="bo-accordion" data-bo-accordion', $html);
        self::assertSame(2, substr_count($html, 'data-bo-accordion-item'));
        self::assertSame(1, substr_count($html, 'bo-accordion__item--open'));
        self::assertStringContainsString('aria-expanded="true"', $html);
        self::assertStringContainsString('aria-expanded="false"', $html);
        self::assertStringContainsString('id="bo-works-1"', $html);
        self::assertStringContainsString('id="bo-works-2"', $html);
    }

    #[Test]
    public function theCompareBandRendersARuledTable(): void
    {
        $html = self::expand(
            '{{boson:compare|Prečo my|Menej strojov.|Otázka=My=Iní|Vlastníctvo=Jeden vlastník=Kópia}}',
        );

        self::assertStringContainsString('class="bo-compare"', $html);
        self::assertStringContainsString('role="table"', $html);
        self::assertStringContainsString('role="row"', $html);
        self::assertStringContainsString('role="cell"', $html);
        self::assertStringContainsString('role="columnheader"', $html);
        self::assertStringContainsString('bo-compare__cell--yes', $html);
        self::assertStringContainsString('bo-compare__cell--no', $html);
        self::assertStringContainsString('Vlastníctvo', $html);
        self::assertStringContainsString('Jeden vlastník', $html);
        self::assertStringContainsString('Kópia', $html);
    }

    #[Test]
    public function theSplitBandRendersItsNotesAndLink(): void
    {
        $html = self::expand(
            '{{boson:split|Ako pracujeme|Staviame po častiach|Text|Napíšte nám=/kontakt|'
            . 'Analýza=Text|Návrh=Text}}',
        );

        self::assertStringContainsString('class="bo-split"', $html);
        self::assertStringContainsString('class="bo-split__sticky"', $html);
        self::assertSame(2, substr_count($html, 'class="bo-split__item"'));
        self::assertStringContainsString('<a class="bo-btn bo-btn--ghost" href="/kontakt">Napíšte nám</a>', $html);
    }

    #[Test]
    public function thePrinciplesBandRendersQuotes(): void
    {
        $html = self::expand('{{boson:principles|Naše zásady|Každý fakt má jedného vlastníka.=Vlastníctvo|Hranice.=Hranice}}');

        self::assertStringContainsString('class="bo-principles"', $html);
        self::assertSame(2, substr_count($html, 'class="bo-quote"'));
        self::assertStringContainsString('&ldquo;Každý fakt má jedného vlastníka.&rdquo;', $html);
        self::assertStringContainsString('<p class="bo-quote__label">Vlastníctvo</p>', $html);
    }

    #[Test]
    public function theCtaBandRendersItsActions(): void
    {
        $html = self::expand('{{boson:cta|Máte projekt?|Napíšte nám.|Napíšte nám=/kontakt|Referencie=/referencie}}');

        self::assertStringContainsString('class="bo-cta"', $html);
        self::assertStringContainsString('<h3 class="bo-cta__title">Máte projekt?</h3>', $html);
        self::assertStringContainsString('<p class="bo-cta__accent">Napíšte nám.</p>', $html);
        self::assertStringContainsString('<a class="bo-btn bo-btn--primary" href="/kontakt">Napíšte nám</a>', $html);
        self::assertStringContainsString('<a class="bo-btn bo-btn--ghost" href="/referencie">Referencie</a>', $html);
    }

    #[Test]
    public function unsafeLinkTargetsAreNotRendered(): void
    {
        $html = self::expand(
            '{{boson:cta|Kontakt|Text|Skript=javascript:alert(1)|Protokol=//evil.example|'
            . 'Cesta=/../secret|Bezpečne=/kontakt}}',
        );

        self::assertStringContainsString('href="/kontakt"', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('evil.example', $html);
        self::assertStringNotContainsString('secret', $html);
        self::assertSame(1, substr_count($html, 'bo-btn--primary'));
    }

    #[Test]
    public function anUnknownKindIsLeftUntouchedAndLogged(): void
    {
        $lines = [];
        $block = new BosonBlock(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $html = $block->expand('{{boson:unknown|a=b}}', new MarkdownBlockContext('sk', 'bo'));

        self::assertSame('{{boson:unknown|a=b}}', $html);
        self::assertSame(['[boson] unknown block "unknown".'], $lines);
    }

    #[Test]
    public function anEmptyBlockRendersNothingAndLogsOneLine(): void
    {
        $lines = [];
        $block = new BosonBlock(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $html = $block->expand('{{boson:hero}}', new MarkdownBlockContext('sk', 'bo'));

        self::assertSame('', $html);
        self::assertCount(1, $lines);
        self::assertStringContainsString('[boson]', $lines[0]);
    }

    #[Test]
    public function htmlWithoutThePlaceholderIsUntouched(): void
    {
        $html = '<p>No block here.</p>';

        self::assertSame($html, self::expand($html));
    }

    #[Test]
    public function theRendererLeavesABlockPlaceholderBare(): void
    {
        $html = (new MarkdownRenderer())->render(
            "Intro.\n\n{{boson:cta|Kontakt|Text|Napíšte nám=/kontakt}}\n",
        );

        self::assertStringContainsString('<section class="bo-cta">', $html);
        self::assertStringNotContainsString('<p><section', $html);
    }

    #[Test]
    public function theRegistryDiscoversTheBlock(): void
    {
        $names = array_map(
            static fn ($block): string => $block->name(),
            MarkdownBlockRegistry::all(),
        );

        self::assertContains('boson', $names);
    }
}
