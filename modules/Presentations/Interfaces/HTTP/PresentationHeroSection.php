<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP;

use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Application\Services\View\InlineCss;
use Modules\Core\Domain\Contracts\HomepageSection;
use Modules\Core\Infrastructure\Attributes\AsHomepageSection;
use Modules\Core\Interfaces\HTTP\PageContext;
use Modules\Presentations\Application\PresentationsCopy;
use Modules\Presentations\Application\Services\DeckRenderer;
use Modules\Presentations\Application\Services\PresentationService;

/**
 * PresentationHeroSection — the landing's opening band, filled by a deck.
 *
 * The section claims one name, `hero`, the name the landing owns. The Site
 * surface keeps its own band when this returns null: no published deck is
 * flagged, the deck has no slides, or the module is removed. A flag is one
 * explicit click in the panel, not a behaviour of the site.
 *
 * The band carries its own sheet, so it looks the same under Boson, Griffe or
 * the kernel's theme, and it never inherits a theme's hero rules.
 */
#[AsHomepageSection(name: 'hero')]
final readonly class PresentationHeroSection implements HomepageSection
{
    public function render(PageContext $context): ?string
    {
        // The homepage context carries the language (`sk`, `en`); a deck row
        // stores the canonical code (`sk_SK`, `en_US`). The mapper owns the
        // mapping, so this is the only place the hero asks for it.
        $locale = ContentLocaleServices::mapper()->code($context->locale);
        $hero = (new PresentationService())->hero($locale);

        if (null === $hero) {
            return null;
        }

        $presentation = $hero['presentation'];
        $slide = $hero['slide'];
        $copy = PresentationsCopy::for($locale);
        $media = DeckRenderer::mediaPath(
            '' !== $presentation['hero_media'] ? $presentation['hero_media'] : $slide['media'],
        );
        $href = $context->request->absoluteUrl(self::deckPath($locale, $presentation['slug']));
        $cta = '' !== $presentation['cta_label']
            ? $presentation['cta_label']
            : PresentationsCopy::text($copy, 'open');
        $eyebrow = '' !== $slide['eyebrow'] ? $slide['eyebrow'] : $presentation['eyebrow'];
        $alt = '' !== $slide['media_alt'] ? $slide['media_alt'] : $presentation['title'];

        return '<style nonce="__CSP_NONCE_PLACEHOLDER__">'
            . InlineCss::file('Modules/Presentations/Interfaces/HTTP/assets/styles/hero.css')
            . '</style>'
            . '<section class="pr-hero" id="prezentacia">'
            . ('' === $media
                ? '<span class="pr-hero__fallback" aria-hidden="true"></span>'
                : '<img class="pr-hero__media" src="' . self::e($media) . '" alt="' . self::e($alt) . '" loading="eager" fetchpriority="high">')
            . '<span class="pr-hero__scrim" aria-hidden="true"></span>'
            . '<div class="pr-hero__inner">'
            . ('' === $eyebrow ? '' : '<p class="pr-hero__eyebrow">' . self::e($eyebrow) . '</p>')
            . '<h1 class="pr-hero__title">' . self::e($slide['title']) . '</h1>'
            . ('' === $presentation['summary'] ? '' : '<p class="pr-hero__text">' . self::e($presentation['summary']) . '</p>')
            . '<p class="pr-hero__actions">'
            . '<a class="pr-hero__button" href="' . self::e($href) . '">' . self::e($cta) . '</a>'
            . '<span class="pr-hero__meta">' . self::e(PresentationsCopy::slideCount($copy, $presentation['slide_count'])) . '</span>'
            . '</p></div></section>';
    }

    private static function deckPath(string $locale, string $slug): string
    {
        return ContentLocaleServices::mapper()->urlPrefix($locale) . '/prezentacie/' . rawurlencode($slug);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
