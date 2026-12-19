<?php

declare(strict_types = 1);

namespace Modules\Blocks\Tests;

use Modules\Blocks\Interfaces\HTTP\Markdown\DesignBlock;
use Modules\Markdown\Application\Services\MarkdownRenderer;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockContext;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DesignBlockTest — `{{block:<kind>|...}}` through the Markdown seam.
 *
 * The block is exercised directly with already-rendered HTML: the contract is
 * "given content HTML, return safe themed markup", and a test that booted a
 * whole public page would assert the theme at the same time. One test goes
 * through the real renderer and one through the real registry, because a
 * block the renderer wraps in a paragraph or the registry never finds is a
 * block no page can show.
 */
final class DesignBlockTest extends TestCase
{
    private const string MODULE = 'Blocks';

    protected function setUp(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/' . self::MODULE)
            || !is_dir(APP_BASE_PATH . '/src/Modules/Markdown')) {
            $this->markTestSkipped('Blocks or Markdown is not installed.');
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
        return (new DesignBlock())->expand($html, new MarkdownBlockContext('sk', 'bo'));
    }

    /**
     * The markup after the inlined stylesheet: class counts must see the
     * block, not the rules that style it.
     */
    private static function markup(string $html): string
    {
        $end = strpos($html, '</style>');

        return false === $end ? $html : substr($html, $end + strlen('</style>'));
    }

    #[Test]
    public function cardsRenderEscapedItems(): void
    {
        $html = self::expand(
            '{{block:cards|Čo pre vás postavíme|Weby=Prezentačné stránky <script>|'
            . 'Integrácie=Prepojenie systémov=/referencie}}',
        );

        self::assertStringContainsString('class="blk-cards blk-block"', $html);
        self::assertStringContainsString('<h2 class="blk-cards__title">Čo pre vás postavíme</h2>', $html);
        self::assertStringContainsString('<p class="blk-cards__label">Weby</p>', $html);
        self::assertStringContainsString('<a class="blk-cards__label" href="/referencie">Integrácie</a>', $html);
        self::assertStringContainsString('Prezentačné stránky &lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', self::markup($html));
        self::assertSame(2, substr_count(self::markup($html), 'blk-cards__item'));
    }

    #[Test]
    public function stepsRenderAnOrderedPath(): void
    {
        $html = self::expand(
            '{{block:steps|Ako pracujeme|Analýza=Povieme si čo má časť robiť|'
            . 'Nasadenie=Spustíme a zmeriame}}',
        );

        self::assertStringContainsString('class="blk-steps blk-block"', $html);
        self::assertStringContainsString('<ol class="blk-steps__list">', $html);
        self::assertStringContainsString('<p class="blk-steps__label">Analýza</p>', $html);
        self::assertStringContainsString('<p class="blk-steps__text">Spustíme a zmeriame</p>', $html);
        self::assertSame(2, substr_count(self::markup($html), 'blk-steps__item'));
    }

    #[Test]
    public function aQuoteRendersTextAndOptionalAuthor(): void
    {
        $withAuthor = self::expand('{{block:quote|Každý fakt má jedného vlastníka.|Ivan}}');

        self::assertStringContainsString('class="blk-quote blk-block"', $withAuthor);
        self::assertStringContainsString(
            '<blockquote class="blk-quote__text"><p>Každý fakt má jedného vlastníka.</p></blockquote>',
            $withAuthor,
        );
        self::assertStringContainsString(
            '<figcaption class="blk-quote__author">Ivan</figcaption>',
            $withAuthor,
        );

        $withoutAuthor = self::expand('{{block:quote|Len text}}');

        self::assertStringContainsString('<blockquote class="blk-quote__text"><p>Len text</p></blockquote>', $withoutAuthor);
        self::assertStringNotContainsString('blk-quote__author', self::markup($withoutAuthor));
    }

    #[Test]
    public function aCallToActionRendersItsLinks(): void
    {
        $html = self::expand(
            '{{block:cta|Máte projekt?|Napíšte nám.|Napísať=/kontakt|Viac=https://example.com}}',
        );

        self::assertStringContainsString('class="blk-cta blk-block"', $html);
        self::assertStringContainsString('<h2 class="blk-cta__title">Máte projekt?</h2>', $html);
        self::assertStringContainsString('<p class="blk-cta__text">Napíšte nám.</p>', $html);
        self::assertStringContainsString('<a class="blk-cta__button" href="/kontakt">Napísať</a>', $html);
        self::assertStringContainsString(
            '<a class="blk-cta__button blk-cta__button--ghost" href="https://example.com">Viac</a>',
            $html,
        );
    }

    #[Test]
    public function unsafeLinkTargetsAreNotRendered(): void
    {
        $html = self::expand(
            '{{block:cta|Kontakt|Text|Skript=javascript:alert(1)|Protokol=//evil.example|'
            . 'Cesta=/../secret|Bezpečne=/kontakt}}',
        );

        self::assertStringContainsString('href="/kontakt"', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('evil.example', $html);
        self::assertStringNotContainsString('secret', $html);
        self::assertSame(1, substr_count(self::markup($html), 'blk-cta__button'));
    }

    #[Test]
    public function theStyleTravelsOncePerDocument(): void
    {
        $html = self::expand("{{block:quote|A}}\n{{block:quote|B}}");

        self::assertSame(1, substr_count($html, '<style'));
        self::assertStringContainsString('nonce="__CSP_NONCE_PLACEHOLDER__"', $html);
        self::assertStringContainsString('.blk-cards__grid', $html);
        self::assertStringContainsString('.blk-cta__button', $html);
    }

    #[Test]
    public function anUnknownKindIsLeftUntouchedAndLogged(): void
    {
        $lines = [];
        $block = new DesignBlock(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $html = $block->expand('{{block:unknown|a=b}}', new MarkdownBlockContext('sk', 'bo'));

        self::assertSame('{{block:unknown|a=b}}', $html);
        self::assertSame(['[blocks] unknown design block "unknown".'], $lines);
    }

    #[Test]
    public function anEmptyBlockRendersNothingAndLogsOneLine(): void
    {
        $lines = [];
        $block = new DesignBlock(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $html = $block->expand('{{block:cards}}', new MarkdownBlockContext('sk', 'bo'));

        self::assertSame('', $html);
        self::assertCount(1, $lines);
        self::assertStringContainsString('[blocks]', $lines[0]);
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
        $html = (new MarkdownRenderer())->render("Intro.\n\n{{block:quote|Text}}\n");

        self::assertStringContainsString('<figure class="blk-quote blk-block">', $html);
        self::assertStringNotContainsString('<p><figure', $html);
    }

    #[Test]
    public function theRegistryDiscoversTheBlock(): void
    {
        $names = array_map(
            static fn ($block): string => $block->name(),
            MarkdownBlockRegistry::all(),
        );

        self::assertContains('blocks', $names);
    }
}
