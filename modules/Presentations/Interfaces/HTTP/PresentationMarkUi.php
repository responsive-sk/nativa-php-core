<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP;

use Modules\Cardboard\Application\Services\CardboardLocale;
use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Application\Services\View\InlineJs;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Media\Interfaces\HTTP\MediaEditorHelper;
use Modules\Presentations\Application\Services\PresentationService;

/**
 * PresentationMarkUi — the panel's deck and slide screens, one owner.
 *
 * The actions are thin on purpose: the validation, the fields and the tables
 * live here, so the create and the edit screen cannot disagree about what a
 * deck needs. Every value is escaped, and every POST form carries the panel's
 * CSRF field.
 *
 * @phpstan-import-type Presentation from PresentationService
 * @phpstan-import-type Slide from PresentationService
 */
final class PresentationMarkUi
{
    /**
     * @return array{data: array<string, string>, errors: list<string>}
     */
    public static function deckRequest(Request $request): array
    {
        $data = [
            'locale' => CardboardLocale::canonical($request->bodyString('locale', 'sk')),
            'slug' => $request->bodyString('slug'),
            'title' => $request->bodyString('title'),
            'eyebrow' => $request->bodyString('eyebrow'),
            'summary' => $request->bodyString('summary'),
            'cta_label' => $request->bodyString('cta_label'),
            'hero_media' => $request->bodyString('hero_media'),
            'mono_motion' => '1' === $request->bodyString('mono_motion') ? '1' : '0',
            'split' => '0' === $request->bodyString('split', '1') ? '0' : '1',
            'transition' => $request->bodyString('transition', 'none'),
            'autoplay' => $request->bodyString('autoplay', '0'),
            'status' => $request->bodyString('status', 'draft'),
        ];
        $locales = ContentLocaleServices::mapper()->locales();
        $errors = [];

        if (!in_array($data['locale'], $locales, true)) {
            $errors[] = 'Choose one of the site languages.';
        }

        if ('' === trim($data['title'])) {
            $errors[] = 'The deck needs a title.';
        }

        // `summary` is optional: the hero band reads the slide body, and the
        // index line and the meta description render it only when it is set.

        if ('' !== $data['slug'] && 1 !== preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $data['slug'])) {
            $errors[] = 'The slug may use letters, digits, dashes and underscores only.';
        }

        if (!in_array($data['status'], ['draft', 'published'], true)) {
            $errors[] = 'The status is draft or published.';
        }

        // A value outside either list is refused rather than coerced: a typo
        // that became `none` would be a deck that silently stopped moving.
        if (!in_array($data['transition'], ['none', 'fade', 'rise'], true)) {
            $errors[] = 'The slide transition is none, fade or rise.';
        }

        $autoplay = (int) $data['autoplay'];

        if (1 !== preg_match('/^[0-9]{1,2}$/', $data['autoplay'])
            || (0 !== $autoplay && ($autoplay < 4 || $autoplay > 30))
        ) {
            $errors[] = 'The autoplay interval is 0 (off) or 4 to 30 seconds.';
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /**
     * @return array{data: array<string, string>, errors: list<string>}
     */
    public static function slideRequest(Request $request): array
    {
        $data = [
            'eyebrow' => $request->bodyString('eyebrow'),
            'title' => $request->bodyString('title'),
            'body' => $request->bodyString('body'),
            'media' => $request->bodyString('media'),
            'media_alt' => $request->bodyString('media_alt'),
            'tone' => $request->bodyString('tone', 'dark'),
            'notes' => $request->bodyString('notes'),
        ];
        $errors = [];

        if ('' === trim($data['title'])) {
            $errors[] = 'The slide needs a title.';
        }

        if (!in_array($data['tone'], ['dark', 'light', 'accent'], true)) {
            $errors[] = 'The tone is dark, light or accent.';
        }

        if ('' !== $data['media'] && '' === trim($data['media_alt'])) {
            $errors[] = 'A slide with an image needs alternative text.';
        }

        return ['data' => $data, 'errors' => $errors];
    }

    public static function requestLocale(Request $request): string
    {
        return CardboardLocale::canonical($request->queryString('locale', 'sk'));
    }

    /**
     * @param array<string, string> $data
     * @param list<string>          $errors
     */
    public static function deckForm(
        ?array $deck,
        array $data,
        array $errors,
        string $locale,
        RouterInterface $router,
    ): string {
        $action = null === $deck
            ? $router->url('presentations.admin.create')
            : $router->url('presentations.admin.edit', ['id' => $deck['id']]);
        $back = $router->url('presentations.admin.index') . '?locale=' . self::language($locale);
        $locales = ContentLocaleServices::mapper()->locales();
        $options = '';

        foreach ($locales as $code) {
            $selected = CardboardLocale::canonical($data['locale'] ?? $locale) === $code ? ' selected' : '';
            $options .= '<option value="' . self::e($code) . '"' . $selected . '>' . self::e($code) . '</option>';
        }

        $status = $data['status'] ?? 'draft';
        $content = '<form method="POST" action="' . self::e($action) . '" class="pra-form">'
            . CardboardLayout::csrfField()
            . CardboardLayout::messages($errors, 'err')
            . '<div class="pra-form__grid">'
            . self::select('locale', 'Language', $options)
            . self::field('title', 'Title', $data['title'] ?? '')
            . self::field('slug', 'Slug', $data['slug'] ?? '')
            . self::field('eyebrow', 'Eyebrow', $data['eyebrow'] ?? '')
            . self::field('cta_label', 'Call label', $data['cta_label'] ?? '')
            . self::select('status', 'Status', self::statusOptions($status))
            . self::field('hero_media', 'Hero image path', $data['hero_media'] ?? '', '/storage/uploads/... or https://...')
            . self::checkbox('mono_motion', 'Mono motion', '1' === ($data['mono_motion'] ?? '0'))
            . self::checkbox('split', 'Split layout', '1' === ($data['split'] ?? '1'))
            . '<p class="m-hint">Off stacks the title over the body.</p>'
            . self::select('transition', 'Slide transition', self::transitionOptions($data['transition'] ?? 'none'))
            . self::number(
                'autoplay',
                'Autoplay (seconds)',
                $data['autoplay'] ?? '0',
                '0 turns the clock off. 4 to 30 seconds advances the deck by itself.',
            )
            . self::field('summary', 'Summary (optional)', $data['summary'] ?? '')
            . '</div>'
            . '<div class="m-filter-bar">'
            . '<button class="m-btn m-btn-primary" type="submit">Save deck</button>'
            . '<a class="m-btn m-btn-ghost" href="' . self::e($back) . '">Cancel</a>'
            . '</div>'
            . '</form>';

        return CardboardLayout::render(
            null === $deck ? 'New presentation' : 'Edit presentation',
            $content,
            'presentations',
            router: $router,
        );
    }

    /**
     * @param list<Presentation> $decks
     */
    public static function index(array $decks, string $locale, RouterInterface $router): string
    {
        $rows = '';

        foreach ($decks as $deck) {
            $slidesHref = $router->url('presentations.admin.slides', ['id' => $deck['id']])
                . '?locale=' . self::language($locale);
            $editHref = $router->url('presentations.admin.edit', ['id' => $deck['id']])
                . '?locale=' . self::language($locale);
            $heroHref = $router->url('presentations.admin.hero', ['id' => $deck['id']]);
            $deleteHref = $router->url('presentations.admin.delete', ['id' => $deck['id']]);

            // The flag is set and cleared from this cell, so a deck that is
            // already the hero still carries a button rather than a badge only.
            $hero = ($deck['is_hero']
                ? '<span class="m-badge m-badge-ok">hero</span>'
                    . '<form method="POST" action="' . self::e($heroHref) . '" class="pra-inline">'
                    . '<input type="hidden" name="hero" value="0">'
                : '<form method="POST" action="' . self::e($heroHref) . '" class="pra-inline">')
                . CardboardLayout::csrfField()
                . '<input type="hidden" name="locale" value="' . self::e($locale) . '">'
                . '<button class="m-btn m-btn-ghost m-btn-sm" type="submit">'
                . ($deck['is_hero'] ? 'Turn off hero' : 'Use as hero') . '</button></form>';

            $rows .= '<tr>'
                . '<td><strong>' . self::e($deck['title']) . '</strong><br><span class="m-text-muted">/prezentacie/' . self::e($deck['slug']) . '</span></td>'
                . '<td>' . self::e($deck['status']) . '</td>'
                . '<td>' . $hero . '</td>'
                . '<td><a class="m-btn m-btn-ghost m-btn-sm" href="' . self::e($slidesHref) . '">' . $deck['slide_count'] . ' slides</a></td>'
                . '<td><a class="m-btn m-btn-ghost m-btn-sm" href="' . self::e($editHref) . '">' . CardboardLayout::iconEdit() . '</a>'
                . '<form method="POST" action="' . self::e($deleteHref) . '" class="pra-inline">'
                . CardboardLayout::csrfField()
                . '<input type="hidden" name="locale" value="' . self::e($locale) . '">'
                . '<button class="m-btn m-btn-ghost m-btn-sm" type="submit" aria-label="Delete">' . CardboardLayout::iconDelete() . '</button>'
                . '</form></td></tr>';
        }

        $mapper = ContentLocaleServices::mapper();
        $current = $mapper->code($locale);
        $codes = $mapper->locales();
        $next = $codes[0] === $current ? ($codes[1] ?? $codes[0]) : $codes[0];
        $create = $router->url('presentations.admin.create') . '?locale=' . self::language($locale);
        $toggle = $router->url('presentations.admin.index') . '?locale=' . self::language($next);
        $content = '<div class="m-filter-bar">'
            . '<a class="m-btn m-btn-primary" href="' . self::e($create) . '">New presentation</a>'
            . '<a class="m-btn m-btn-ghost" href="' . self::e($toggle) . '">' . self::e($mapper->isDefault($current) ? 'English' : 'Slovak') . '</a>'
            . '</div>'
            . ('' === $rows
                ? CardboardLayout::emptyState('No presentation yet', 'Create the first deck.')
                : '<table class="m-table"><thead><tr><th>Deck</th><th>Status</th><th>Hero</th><th>Slides</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>');

        return CardboardLayout::render('Presentations', $content, 'presentations', router: $router);
    }

    /**
     * The deck's slides, in stored order, with the order route it posts to.
     *
     * The table and the rows carry the ids and the route; the handle and its
     * `draggable` attribute are the script's, so a page whose script did not
     * run offers the buttons and nothing it cannot honour. The status region
     * is where the script prints a refusal, because this screen has no other
     * place for a message that arrives without a reload.
     *
     * @param Presentation $presentation
     * @param list<Slide>  $slides
     * @param list<string> $errors
     */
    public static function slides(
        array $presentation,
        array $slides,
        string $locale,
        RouterInterface $router,
        array $errors = [],
    ): string {
        $rows = '';
        $total = count($slides);
        $orderHref = $router->url('presentations.admin.slide.order', ['id' => $presentation['id']]);

        foreach ($slides as $index => $slide) {
            $editHref = $router->url('presentations.admin.slide.edit', ['id' => $presentation['id'], 'slideId' => $slide['id']])
                . '?locale=' . self::language($locale);
            $moveHref = $router->url('presentations.admin.slide.move', ['id' => $presentation['id'], 'slideId' => $slide['id']]);
            $deleteHref = $router->url('presentations.admin.slide.delete', ['id' => $presentation['id'], 'slideId' => $slide['id']]);

            $rows .= '<tr data-slide-id="' . $slide['id'] . '"'
                . ' data-slide-title="' . self::e($slide['title']) . '">'
                . '<td>' . $slide['position'] . '</td>'
                . '<td><strong>' . self::e($slide['title']) . '</strong><br><span class="m-text-muted">' . self::e($slide['tone']) . '</span></td>'
                . '<td><a class="m-btn m-btn-ghost m-btn-sm" href="' . self::e($editHref) . '">' . CardboardLayout::iconEdit() . '</a>'
                . '<form method="POST" action="' . self::e($moveHref) . '" class="pra-inline">'
                . CardboardLayout::csrfField()
                . '<input type="hidden" name="direction" value="up">'
                . '<button class="m-btn m-btn-ghost m-btn-sm" type="submit"' . (0 === $index ? ' disabled' : '') . ' aria-label="Move up">&uarr;</button></form>'
                . '<form method="POST" action="' . self::e($moveHref) . '" class="pra-inline">'
                . CardboardLayout::csrfField()
                . '<input type="hidden" name="direction" value="down">'
                . '<button class="m-btn m-btn-ghost m-btn-sm" type="submit"' . ($index + 1 === $total ? ' disabled' : '') . ' aria-label="Move down">&darr;</button></form>'
                . '<form method="POST" action="' . self::e($deleteHref) . '" class="pra-inline">'
                . CardboardLayout::csrfField()
                . '<button class="m-btn m-btn-ghost m-btn-sm" type="submit" aria-label="Delete">' . CardboardLayout::iconDelete() . '</button>'
                . '</form></td></tr>';
        }

        $create = $router->url('presentations.admin.slide.create', ['id' => $presentation['id']])
            . '?locale=' . self::language($locale);
        $back = $router->url('presentations.admin.index') . '?locale=' . self::language($locale);
        $content = '<p class="m-text-muted">' . self::e($presentation['title']) . '</p>'
            . CardboardLayout::messages($errors, 'err')
            . '<div class="m-filter-bar">'
            . '<a class="m-btn m-btn-primary" href="' . self::e($create) . '">New slide</a>'
            . '<a class="m-btn m-btn-ghost" href="' . self::e($back) . '">Back to decks</a>'
            . '</div>'
            . '<div data-slide-order-status role="status" aria-live="polite" class="m-text-muted"></div>'
            . ('' === $rows
                ? CardboardLayout::emptyState('No slide yet', 'A deck without slides has no hero.')
                : '<table class="m-table" data-slide-order data-order-url="' . self::e($orderHref) . '"><thead><tr><th>#</th><th>Slide</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>')
            . CardboardLayout::script(InlineJs::file('Modules/Presentations/Interfaces/HTTP/assets/scripts/slide-order.js'));

        return CardboardLayout::render('Slides', $content, 'presentations', router: $router);
    }

    /**
     * @param Presentation         $presentation
     * @param array<string, string> $data
     * @param list<string>          $errors
     */
    public static function slideForm(
        array $presentation,
        ?array $slide,
        array $data,
        array $errors,
        string $locale,
        RouterInterface $router,
    ): string {
        $action = null === $slide
            ? $router->url('presentations.admin.slide.create', ['id' => $presentation['id']])
            : $router->url('presentations.admin.slide.edit', ['id' => $presentation['id'], 'slideId' => $slide['id']]);
        $back = $router->url('presentations.admin.slides', ['id' => $presentation['id']])
            . '?locale=' . self::language($locale);
        $tone = $data['tone'] ?? 'dark';
        $options = '';

        foreach (['dark' => 'Dark', 'light' => 'Light', 'accent' => 'Accent'] as $value => $label) {
            $options .= '<option value="' . $value . '"' . ($tone === $value ? ' selected' : '') . '>' . $label . '</option>';
        }

        $content = '<form method="POST" action="' . self::e($action) . '" class="pra-form">'
            . CardboardLayout::csrfField()
            . CardboardLayout::messages($errors, 'err')
            . '<div class="pra-form__grid">'
            . self::field('eyebrow', 'Eyebrow', $data['eyebrow'] ?? '')
            . self::field('title', 'Title', $data['title'] ?? '')
            . self::select('tone', 'Tone', $options)
            . self::field('media', 'Image or video path', $data['media'] ?? '', '/storage/uploads/... or https://...')
            . '<button type="button" class="m-btn m-btn-ghost" data-action="open-media-picker" data-target="media" style="white-space:nowrap;font-size:12px;">Pick from Media</button>'
            . self::field('media_alt', 'Image alternative', $data['media_alt'] ?? '')
            . self::textarea('body', 'Body (Markdown)', $data['body'] ?? '')
            . self::textarea('notes', 'Speaker notes', $data['notes'] ?? '')
            . '</div>'
            . '<div class="m-filter-bar">'
            . '<button class="m-btn m-btn-primary" type="submit">Save slide</button>'
            . '<a class="m-btn m-btn-ghost" href="' . self::e($back) . '">Cancel</a>'
            . '</div>'
            . '</form>'
            . MediaEditorHelper::editorScript($router, null);

        return CardboardLayout::render(
            null === $slide ? 'New slide' : 'Edit slide',
            $content,
            'presentations',
            router: $router,
        );
    }

    public static function language(string $locale): string
    {
        return ContentLocaleServices::mapper()->languageCode($locale);
    }

    private static function statusOptions(string $current): string
    {
        $options = '';

        foreach (['draft' => 'Draft', 'published' => 'Published'] as $value => $label) {
            $options .= '<option value="' . $value . '"' . ($current === $value ? ' selected' : '') . '>' . $label . '</option>';
        }

        return $options;
    }

    private static function transitionOptions(string $current): string
    {
        $options = '';

        foreach (['none' => 'None', 'fade' => 'Crossfade', 'rise' => 'Rise'] as $value => $label) {
            $options .= '<option value="' . $value . '"' . ($current === $value ? ' selected' : '') . '>' . $label . '</option>';
        }

        return $options;
    }

    private static function number(string $name, string $label, string $value, string $hint): string
    {
        return '<label class="m-field"><span class="m-field-label">' . self::e($label) . '</span>'
            . '<input class="m-input" type="number" min="0" max="30" step="1" id="' . self::e($name) . '"'
            . ' name="' . self::e($name) . '" value="' . self::e($value) . '">'
            . '<span class="m-hint">' . self::e($hint) . '</span></label>';
    }

    private static function field(string $name, string $label, string $value, string $placeholder = ''): string
    {
        return '<label class="m-field"><span class="m-field-label">' . self::e($label) . '</span>'
            . '<input class="m-input" type="text" id="' . self::e($name) . '" name="' . self::e($name) . '"'
            . ' value="' . self::e($value) . '"'
            . ('' === $placeholder ? '' : ' placeholder="' . self::e($placeholder) . '"')
            . '></label>';
    }

    private static function checkbox(string $name, string $label, bool $checked): string
    {
        return '<div class="m-check">'
            . '<input type="hidden" name="' . self::e($name) . '" value="0">'
            . '<input type="checkbox" id="' . self::e($name) . '" name="' . self::e($name) . '" value="1"'
            . ($checked ? ' checked' : '') . '>'
            . '<label for="' . self::e($name) . '">' . self::e($label) . '</label></div>';
    }

    private static function select(string $name, string $label, string $options): string
    {
        return '<label class="m-field"><span class="m-field-label">' . self::e($label) . '</span>'
            . '<select class="m-input" id="' . self::e($name) . '" name="' . self::e($name) . '">'
            . $options . '</select></label>';
    }

    private static function textarea(string $name, string $label, string $value): string
    {
        return '<label class="m-field"><span class="m-field-label">' . self::e($label) . '</span>'
            . '<textarea class="m-input" id="' . self::e($name) . '" name="' . self::e($name) . '" rows="6">'
            . self::e($value) . '</textarea></label>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
