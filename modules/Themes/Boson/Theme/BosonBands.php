<?php

declare(strict_types = 1);

namespace Modules\Themes\Boson\Theme;

use Modules\Core\Interfaces\HTTP\FrontendLayout;

/**
 * BosonBands — the landing bands' markup, owned once.
 *
 * The theme's own `homepage()` and the `{{boson:<kind>|...}}` Markdown block
 * both compose the same bands. Keeping the markup here means the theme's
 * default landing and a page written in Markdown cannot drift into two
 * versions of the same section: the block passes the page's copy, the theme
 * passes its default copy, and both get the same `bo-` markup and the same
 * stylesheet.
 *
 * Every value is escaped here. The callers own link safety: a caller that
 * accepts a link from content validates it before it reaches this class.
 */
final class BosonBands
{
    /**
     * @param list<array{label: string, href: string}> $actions
     */
    public static function hero(
        string $eyebrow,
        string $title1,
        string $title2,
        string $desc,
        array $actions,
        string $discoverLabel = '',
        string $discoverHref = '#bo-surfaces',
        string $logo = '/favicon.svg',
    ): string {
        $actionsHtml = '';

        foreach ($actions as $index => $action) {
            $class = 0 === $index ? 'bo-btn bo-btn--primary' : 'bo-btn bo-btn--ghost';
            $actionsHtml .= '<a class="' . $class . '" href="' . self::e($action['href']) . '">'
                . self::e($action['label']) . '</a>';
        }

        return '<section class="bo-hero">'
            . '<div class="bo-hero__inner">'
            . '<div class="bo-hero__copy">'
            . '<p class="bo-hero__eyebrow">' . self::e($eyebrow) . '</p>'
            . '<h1 class="bo-hero__title">'
            . '<span class="bo-hero__title--brand">' . self::e($title1) . '</span> '
            . '<span class="bo-hero__title--line">' . self::e($title2) . '</span>'
            . '</h1>'
            . '<p class="bo-hero__desc">' . self::e($desc) . '</p>'
            . ('' === $actionsHtml ? '' : '<div class="bo-hero__actions">' . $actionsHtml . '</div>')
            . '</div>'
            . '<div class="bo-hero__visual" aria-hidden="true">'
            . '<div class="bo-orbit">'
            . '<span class="bo-orbit__ring"></span>'
            . '<span class="bo-orbit__ring bo-orbit__ring--inner"></span>'
            . '<span class="bo-orbit__core"><img class="bo-orbit__mark" src="' . self::e($logo) . '" alt="" width="72" height="72"></span>'
            . '<span class="bo-orbit__dot"></span>'
            . '<span class="bo-orbit__dot bo-orbit__dot--tail"></span>'
            . '</div>'
            . '</div>'
            . '</div>'
            . ('' === $discoverLabel
                ? ''
                : '<a class="bo-discover" href="' . self::e($discoverHref) . '">'
                    . '<span class="bo-discover__inner">'
                    . '<span class="bo-discover__text">' . self::e($discoverLabel) . '</span>'
                    . '<span class="bo-discover__arrow" aria-hidden="true">&darr;</span>'
                    . '</span></a>')
            . '</section>';
    }

    /**
     * @param list<string> $bullets
     */
    public static function segment(
        string $label,
        string $title,
        string $text,
        array $bullets = [],
        string $type = '',
    ): string {
        $modifier = '' === $type ? '' : ' bo-segment--' . $type;
        $body = '';

        if ('' !== $text) {
            $body .= '<p>' . self::e($text) . '</p>';
        }

        if ([] !== $bullets) {
            $body .= self::bullets($bullets);
        }

        return '<section class="bo-segment' . $modifier . '">'
            . '<div class="bo-segment__head">'
            . '<p class="bo-segment__label">' . self::e($label) . '</p>'
            . '<h2 class="bo-segment__title">' . self::e($title) . '</h2>'
            . '</div>'
            . '<div class="bo-segment__body">' . $body . '</div>'
            . '</section>';
    }

    /**
     * @param list<array{mark: string, name: string}> $cells
     */
    public static function surfaces(array $cells, string $label = 'Surfaces'): string
    {
        $html = '';

        foreach ($cells as $index => $cell) {
            $html .= '<div class="bo-surface' . (0 === $index ? ' bo-surface--active' : '') . '">'
                . '<span class="bo-surface__mark" aria-hidden="true">' . self::e($cell['mark']) . '</span>'
                . '<span class="bo-surface__name">' . self::e($cell['name']) . '</span>'
                . '</div>';
        }

        return '<section class="bo-surfaces" id="bo-surfaces" aria-label="' . self::e($label) . '">'
            . '<span class="bo-dots bo-dots--left" aria-hidden="true"></span>'
            . '<div class="bo-surfaces__row">' . $html . '</div>'
            . '<span class="bo-dots bo-dots--right" aria-hidden="true"></span>'
            . '</section>';
    }

    /**
     * @param list<array{number: string, name: string, text: string}> $panels
     */
    public static function stacks(array $panels, string $label = 'Starting points'): string
    {
        $html = '';

        foreach ($panels as $panel) {
            $html .= '<article class="bo-stack">'
                . '<span class="bo-stack__badge">' . self::e($panel['number']) . '</span>'
                . '<h3 class="bo-stack__name">' . self::e($panel['name']) . '</h3>'
                . '<p class="bo-stack__text">' . self::e($panel['text']) . '</p>'
                . '</article>';
        }

        return '<section class="bo-stacks" aria-label="' . self::e($label) . '">' . $html . '</section>';
    }

    /**
     * @param list<array{title: string, text: string}> $columns
     */
    public static function columns(array $columns, string $label = 'Who it is for'): string
    {
        $html = '';

        foreach ($columns as $column) {
            $html .= '<article class="bo-column">'
                . '<span class="bo-column__mark" aria-hidden="true"></span>'
                . '<h3 class="bo-column__title">' . self::e($column['title']) . '</h3>'
                . '<p class="bo-column__text">' . self::e($column['text']) . '</p>'
                . '</article>';
        }

        return '<section class="bo-columns" aria-label="' . self::e($label) . '">' . $html . '</section>';
    }

    /**
     * @param list<array{title: string, text: string}> $items
     */
    public static function accordion(array $items, string $label = 'Under the hood'): string
    {
        $html = '';

        foreach ($items as $index => $item) {
            $open = 0 === $index;
            $number = $index + 1;
            $id = 'bo-works-' . $number;

            $html .= '<div class="bo-accordion__item' . ($open ? ' bo-accordion__item--open' : '') . '"'
                . ' data-bo-accordion-item>'
                . '<button class="bo-accordion__trigger" type="button"'
                . ' aria-expanded="' . ($open ? 'true' : 'false') . '"'
                . ' aria-controls="' . $id . '" id="' . $id . '-trigger">'
                . '<span class="bo-accordion__num">' . str_pad((string) $number, 2, '0', STR_PAD_LEFT) . '</span>'
                . '<span class="bo-accordion__title">' . self::e($item['title']) . '</span>'
                . '<span class="bo-accordion__plus" aria-hidden="true"></span>'
                . '</button>'
                . '<div class="bo-accordion__panel" id="' . $id . '" role="region"'
                . ' aria-labelledby="' . $id . '-trigger">'
                . '<p class="bo-accordion__text">' . self::e($item['text']) . '</p>'
                . '</div>'
                . '</div>';
        }

        return '<section class="bo-works" aria-label="' . self::e($label) . '">'
            . '<div class="bo-accordion" data-bo-accordion>' . $html . '</div>'
            . '</section>';
    }

    /**
     * @param array{question: string, ours: string, theirs: string} $headers
     * @param list<array{label: string, ours: string, theirs: string}> $rows
     */
    public static function comparison(
        string $label,
        string $title,
        array $headers,
        array $rows,
        string $sectionLabel = 'Comparison',
        string $tableLabel = '',
    ): string {
        $body = '';

        foreach ($rows as $row) {
            $body .= '<div class="bo-compare__row" role="row">'
                . '<span class="bo-compare__label" role="cell">' . self::e($row['label']) . '</span>'
                . '<span class="bo-compare__cell bo-compare__cell--yes" role="cell">'
                . '<span class="bo-compare__mark" aria-hidden="true">+</span>' . self::e($row['ours']) . '</span>'
                . '<span class="bo-compare__cell bo-compare__cell--no" role="cell">'
                . '<span class="bo-compare__mark" aria-hidden="true">&minus;</span>' . self::e($row['theirs']) . '</span>'
                . '</div>';
        }

        $titleHtml = implode('<br>', array_map(self::e(...), explode("\n", $title)));
        $table = '' !== $tableLabel ? $tableLabel : ('' !== $label ? $label : 'Comparison');

        return '<section class="bo-compare" aria-label="' . self::e($sectionLabel) . '">'
            . '<div class="bo-compare__head">'
            . '<p class="bo-segment__label">' . self::e($label) . '</p>'
            . '<h2 class="bo-segment__title">' . $titleHtml . '</h2>'
            . '</div>'
            . '<div class="bo-compare__table" role="table" aria-label="' . self::e($table) . '">'
            . '<div role="rowgroup">'
            . '<div class="bo-compare__row bo-compare__row--head" role="row">'
            . '<span class="bo-compare__label" role="columnheader">' . self::e($headers['question']) . '</span>'
            . '<span class="bo-compare__cell bo-compare__cell--yes" role="columnheader">' . self::e($headers['ours']) . '</span>'
            . '<span class="bo-compare__cell bo-compare__cell--no" role="columnheader">' . self::e($headers['theirs']) . '</span>'
            . '</div>'
            . '</div>'
            . '<div role="rowgroup">' . $body . '</div>'
            . '</div>'
            . '</section>';
    }

    /**
     * @param array{label: string, href: string}|null $link
     * @param list<array{title: string, text: string}> $notes
     */
    public static function split(
        string $label,
        string $title,
        string $text,
        ?array $link,
        array $notes,
    ): string {
        $html = '';

        foreach ($notes as $note) {
            $html .= '<article class="bo-split__item">'
                . '<span class="bo-split__badge" aria-hidden="true"></span>'
                . '<div class="bo-split__body">'
                . '<h3 class="bo-split__title">' . self::e($note['title']) . '</h3>'
                . '<p class="bo-split__text">' . self::e($note['text']) . '</p>'
                . '</div></article>';
        }

        $linkHtml = null === $link
            ? ''
            : '<p><a class="bo-btn bo-btn--ghost" href="' . self::e($link['href']) . '">'
                . self::e($link['label']) . '</a></p>';

        return '<section class="bo-split">'
            . '<div class="bo-split__left">'
            . '<div class="bo-split__sticky">'
            . '<p class="bo-segment__label">' . self::e($label) . '</p>'
            . '<h2 class="bo-segment__title">' . self::e($title) . '</h2>'
            . '<p class="bo-split__text">' . self::e($text) . '</p>'
            . $linkHtml
            . '</div></div>'
            . '<div class="bo-split__right">' . $html . '</div>'
            . '</section>';
    }

    /**
     * @param list<array{text: string, label: string}> $principles
     */
    public static function principles(string $label, array $principles, string $ariaLabel = 'Principles'): string
    {
        $html = '';

        foreach ($principles as $principle) {
            $html .= '<article class="bo-quote">'
                . '<p class="bo-quote__text">&ldquo;' . self::e($principle['text']) . '&rdquo;</p>'
                . '<p class="bo-quote__label">' . self::e($principle['label']) . '</p>'
                . '</article>';
        }

        return '<section class="bo-principles" aria-label="' . self::e($ariaLabel) . '">'
            . '<p class="bo-segment__label">' . self::e($label) . '</p>'
            . '<div class="bo-quotes">' . $html . '</div>'
            . '</section>';
    }

    /**
     * @param list<array{label: string, href: string}> $actions
     */
    public static function cta(string $title, string $accent, array $actions): string
    {
        $actionsHtml = '';

        foreach ($actions as $index => $action) {
            $class = 0 === $index ? 'bo-btn bo-btn--primary' : 'bo-btn bo-btn--ghost';
            $actionsHtml .= '<a class="' . $class . '" href="' . self::e($action['href']) . '">'
                . self::e($action['label']) . '</a>';
        }

        return '<section class="bo-cta">'
            . '<div class="bo-cta__inner">'
            . '<h3 class="bo-cta__title">' . self::e($title) . '</h3>'
            . '<p class="bo-cta__accent">' . self::e($accent) . '</p>'
            . '<div class="bo-cta__actions">' . $actionsHtml . '</div>'
            . '</div>'
            . '</section>';
    }

    /**
     * @param list<string> $items
     */
    private static function bullets(array $items): string
    {
        $html = '';

        foreach ($items as $item) {
            $html .= '<li class="bo-bullets__item">' . self::e($item) . '</li>';
        }

        return '<ul class="bo-bullets">' . $html . '</ul>';
    }

    private static function e(string $value): string
    {
        return FrontendLayout::e($value);
    }
}
