<?php

declare(strict_types = 1);

namespace Modules\Blocks\Interfaces\HTTP\Markdown;

use Modules\Core\Application\Services\View\InlineCss;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Markdown\Infrastructure\Attributes\AsMarkdownBlock;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockContext;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockInterface;

/**
 * DesignBlock — owns `{{block:<kind>|...}}` and nothing else.
 *
 * The block is discovered through `#[AsMarkdownBlock]`, so Pages, Blog and
 * the Markdown renderer never import the Blocks module: the placeholder
 * travels as markdown and is expanded here, after the content is already
 * HTML.
 *
 * Five kinds share one placeholder:
 *
 * - `cards`  `{{block:cards|Heading|Label=Text|Label=Text=/url}}`
 * - `steps`  `{{block:steps|Heading|Label=Text|Label=Text=/url}}`
 * - `quote`  `{{block:quote|Text|Author}}`
 * - `cta`    `{{block:cta|Heading|Text|Label=/url|Label=/url}}`
 * - `chart`  `{{block:chart|<type>|<title>|<note>|<label>=<value>|...}}`
 *
 * A segment is an item when it contains `=`. For `cards` and `steps` a first
 * segment without `=` is the optional heading. For `chart` the optional segment
 * after the title is the note that explains the metric and its direction.
 * Placeholder text must not contain `{`, `}` or `|`.
 *
 * Every value is escaped on output. A link target is kept only when it is a
 * root-relative path without `..` or an absolute http(s) URL; anything else
 * is skipped by `cta` and kept as text by `cards` and `steps`. An unknown
 * kind is logged and left byte-identical so a typo stays visible. A known
 * kind with no usable content logs one line and renders nothing.
 *
 * The module's stylesheet is inlined once per rendered document, on the first
 * block that rendered, with the CSP nonce placeholder the middleware fills
 * per response. The sheet is theme-neutral, so every theme carries the same
 * designed block without a rule per theme.
 *
 * The class has a zero-argument constructor because the registry constructs
 * blocks with no arguments. The optional logger is the test seam: production
 * passes none, so `error_log()` stays the sink.
 */
#[AsMarkdownBlock(module: 'blocks', priority: 80)]
final readonly class DesignBlock implements MarkdownBlockInterface
{
    /**
     * @param (\Closure(string): void)|null $logger
     */
    public function __construct(private ?\Closure $logger = null)
    {
    }

    public function name(): string
    {
        return 'blocks';
    }

    public function expand(string $html, MarkdownBlockContext $context): string
    {
        if (!str_contains($html, '{{block:')) {
            return $html;
        }

        $rendered = false;
        $expanded = preg_replace_callback(
            '/\{\{block:([a-z][a-z0-9-]*)(?:\|([^{}]*))?\}\}/',
            function (array $match) use (&$rendered): string {
                $kind = $match[1];
                $payload = html_entity_decode(
                    $match[2] ?? '',
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                );
                $block = $this->render($kind, $payload);

                if (null === $block) {
                    $this->log(sprintf('[blocks] unknown design block "%s".', $kind));

                    return $match[0];
                }

                if ('' !== $block) {
                    $rendered = true;
                }

                return $block;
            },
            $html,
        );

        $output = is_string($expanded) ? $expanded : $html;

        if (!$rendered) {
            return $output;
        }

        $css = InlineCss::file('Modules/Blocks/Interfaces/HTTP/assets/styles/blocks.css');

        if ('' === $css) {
            return $output;
        }

        return '<style nonce="__CSP_NONCE_PLACEHOLDER__">' . "\n" . $css
            . (str_ends_with($css, "\n") ? '' : "\n")
            . '</style>' . "\n" . $output;
    }

    private function render(string $kind, string $payload): ?string
    {
        return match ($kind) {
            'cards' => $this->cards($payload),
            'steps' => $this->steps($payload),
            'quote' => $this->quote($payload),
            'cta' => $this->cta($payload),
            'chart' => $this->chart($payload),
            default => null,
        };
    }

    private function cards(string $payload): string
    {
        [$heading, $items] = self::items($payload);

        if ([] === $items) {
            $this->log('[blocks] a cards block needs at least one item written as Label=Text.');

            return '';
        }

        $html = '<section class="blk-cards blk-block">';

        if ('' !== $heading) {
            $html .= '<h2 class="blk-cards__title">' . self::e($heading) . '</h2>';
        }

        $html .= '<ul class="blk-cards__grid">';

        foreach ($items as $item) {
            $html .= '<li class="blk-cards__item">'
                . self::label('blk-cards__label', $item['label'], $item['href'])
                . ('' === $item['text']
                    ? ''
                    : '<p class="blk-cards__text">' . self::e($item['text']) . '</p>')
                . '</li>';
        }

        return $html . '</ul></section>';
    }

    private function steps(string $payload): string
    {
        [$heading, $items] = self::items($payload);

        if ([] === $items) {
            $this->log('[blocks] a steps block needs at least one item written as Label=Text.');

            return '';
        }

        $html = '<section class="blk-steps blk-block">';

        if ('' !== $heading) {
            $html .= '<h2 class="blk-steps__title">' . self::e($heading) . '</h2>';
        }

        $html .= '<ol class="blk-steps__list">';

        foreach ($items as $item) {
            $html .= '<li class="blk-steps__item">'
                . self::label('blk-steps__label', $item['label'], $item['href'])
                . ('' === $item['text']
                    ? ''
                    : '<p class="blk-steps__text">' . self::e($item['text']) . '</p>')
                . '</li>';
        }

        return $html . '</ol></section>';
    }

    private function quote(string $payload): string
    {
        $segments = self::segments($payload);
        $text = $segments[0] ?? '';
        $author = $segments[1] ?? '';

        if ('' === $text) {
            $this->log('[blocks] a quote block needs its text.');

            return '';
        }

        return '<figure class="blk-quote blk-block">'
            . '<blockquote class="blk-quote__text"><p>' . self::e($text) . '</p></blockquote>'
            . ('' === $author
                ? ''
                : '<figcaption class="blk-quote__author">' . self::e($author) . '</figcaption>')
            . '</figure>';
    }

    private function cta(string $payload): string
    {
        $segments = self::segments($payload);
        $heading = $segments[0] ?? '';
        $text = '';
        $links = [];
        $first = true;

        foreach ($segments as $segment) {
            if ($first) {
                $first = false;

                continue;
            }

            if (str_contains($segment, '=')) {
                $parts = explode('=', $segment, 2);
                $label = trim($parts[0]);
                $href = self::safeHref($parts[1] ?? '');

                if ('' !== $label && null !== $href) {
                    $links[] = ['label' => $label, 'href' => $href];
                }

                continue;
            }

            if ('' === $text) {
                $text = $segment;
            }
        }

        if ('' === $heading || [] === $links) {
            $this->log('[blocks] a cta block needs a heading and at least one Label=/url link.');

            return '';
        }

        $html = '<section class="blk-cta blk-block">'
            . '<h2 class="blk-cta__title">' . self::e($heading) . '</h2>';

        if ('' !== $text) {
            $html .= '<p class="blk-cta__text">' . self::e($text) . '</p>';
        }

        $html .= '<p class="blk-cta__actions">';

        foreach ($links as $index => $link) {
            $class = 0 === $index ? 'blk-cta__button' : 'blk-cta__button blk-cta__button--ghost';

            $html .= '<a class="' . $class . '" href="' . self::e($link['href']) . '">'
                . self::e($link['label']) . '</a>';
        }

        return $html . '</p></section>';
    }

    private function chart(string $payload): string
    {
        $segments = explode('|', $payload);
        $type = strtolower(trim($segments[0] ?? ''));
        $title = trim($segments[1] ?? '');

        $knownType = match ($type) {
            'bar', 'line', 'donut' => true,
            default => false,
        };

        if (!$knownType) {
            $this->log(sprintf('[blocks] a chart block needs type bar, line or donut; got "%s".', $type));

            return '';
        }

        if ('' === $title) {
            $this->log('[blocks] a chart block needs a title.');

            return '';
        }

        $items = [];
        $note = '';

        foreach (array_slice($segments, 2) as $segment) {
            $segment = trim($segment);

            if ('' === $segment) {
                continue;
            }

            if (!str_contains($segment, '=')) {
                if ('' !== $note) {
                    $this->log('[blocks] a chart item needs the shape Label=Value.');

                    return '';
                }

                if ([] !== $items) {
                    $this->log('[blocks] a chart note must come before the items.');

                    return '';
                }

                $note = $segment;

                continue;
            }

            $parts = explode('=', $segment, 2);
            $label = trim($parts[0]);
            $display = trim($parts[1] ?? '');
            $value = self::chartNumber($display);

            if ('' === $label || null === $value) {
                $this->log('[blocks] a chart item needs a label and a non-negative number.');

                return '';
            }

            $items[] = ['label' => $label, 'value' => $value, 'display' => $display];
        }

        if ([] === $items) {
            $this->log('[blocks] a chart block needs at least one Label=Value item.');

            return '';
        }

        if ('line' === $type && count($items) < 2) {
            $this->log('[blocks] a line chart needs at least two items.');

            return '';
        }

        if ('donut' === $type && self::chartTotal($items) <= 0.0) {
            $this->log('[blocks] a donut chart needs a positive total.');

            return '';
        }

        $aria = self::chartAriaLabel($title, $items);
        $svg = match ($type) {
            'bar' => self::barChartSvg($items, $aria),
            'line' => self::lineChartSvg($items, $aria),
            default => self::donutChartSvg($items, $aria),
        };

        return self::chartFigure($title, $note, $svg);
    }

    /**
     * @param list<array{label: string, value: float, display: string}> $items
     */
    private static function barChartSvg(array $items, string $aria): string
    {
        $width = 480.0;
        $height = 212.0;
        $top = 34.0;
        $baseline = 168.0;
        $plotHeight = $baseline - $top;
        $count = count($items);
        $max = 0.0;

        foreach ($items as $item) {
            if ($item['value'] > $max) {
                $max = $item['value'];
            }
        }

        $gap = 18.0;
        $available = $width - ($gap * ($count + 1));
        $barWidth = min(96.0, max(4.0, $available / $count));
        $totalWidth = ($count * $barWidth) + (($count - 1) * $gap);
        $startX = ($width - $totalWidth) / 2;
        $bars = '';
        $labels = '';

        foreach ($items as $index => $item) {
            $barHeight = $max > 0.0 ? ($item['value'] / $max) * $plotHeight : 0.0;
            $x = $startX + ($index * ($barWidth + $gap));
            $y = $baseline - $barHeight;
            $center = $x + ($barWidth / 2);
            $bars .= '<rect class="blk-chart__bar" x="' . self::number($x) . '" y="' . self::number($y)
                . '" width="' . self::number($barWidth) . '" height="' . self::number($barHeight)
                . '" rx="2"/>';
            $labels .= '<text class="blk-chart__value-label" x="' . self::number($center)
                . '" y="' . self::number($y - 8) . '" text-anchor="middle">'
                . self::e($item['display']) . '</text>'
                . '<text class="blk-chart__axis-label" x="' . self::number($center)
                . '" y="' . self::number($baseline + 22) . '" text-anchor="middle">'
                . self::e($item['label']) . '</text>';
        }

        return '<svg class="blk-chart__plot blk-chart__plot--bar" viewBox="0 0 '
            . self::number($width) . ' ' . self::number($height) . '" role="img" aria-label="'
            . self::e($aria) . '">'
            . '<line class="blk-chart__axis" x1="0" y1="' . self::number($baseline)
            . '" x2="' . self::number($width) . '" y2="' . self::number($baseline) . '"/>'
            . $bars
            . $labels
            . '</svg>';
    }

    /**
     * @param list<array{label: string, value: float, display: string}> $items
     */
    private static function lineChartSvg(array $items, string $aria): string
    {
        $width = 480.0;
        $height = 212.0;
        $left = 60.0;
        $right = 420.0;
        $top = 34.0;
        $bottom = 168.0;
        $plotWidth = $right - $left;
        $plotHeight = $bottom - $top;
        $count = count($items);
        $first = $items[0] ?? ['label' => '', 'value' => 0.0, 'display' => ''];
        $min = $first['value'];
        $max = $first['value'];

        foreach ($items as $item) {
            $min = min($min, $item['value']);
            $max = max($max, $item['value']);
        }

        $range = $max - $min;
        $points = [];
        $dots = '';
        $labels = '';

        foreach ($items as $index => $item) {
            $x = $count > 1 ? $left + (($index / ($count - 1)) * $plotWidth) : $left;
            $y = 0.0 === $range
                ? $top + ($plotHeight / 2)
                : $top + ((($max - $item['value']) / $range) * $plotHeight);
            $points[] = self::number($x) . ',' . self::number($y);
            $dots .= '<circle class="blk-chart__point" cx="' . self::number($x)
                . '" cy="' . self::number($y) . '" r="4"/>';
            $labels .= '<text class="blk-chart__value-label" x="' . self::number($x)
                . '" y="' . self::number($y - 10) . '" text-anchor="middle">'
                . self::e($item['display']) . '</text>'
                . '<text class="blk-chart__axis-label" x="' . self::number($x)
                . '" y="' . self::number($bottom + 22) . '" text-anchor="middle">'
                . self::e($item['label']) . '</text>';
        }

        return '<svg class="blk-chart__plot blk-chart__plot--line" viewBox="0 0 '
            . self::number($width) . ' ' . self::number($height) . '" role="img" aria-label="'
            . self::e($aria) . '">'
            . '<line class="blk-chart__axis" x1="' . self::number($left) . '" y1="'
            . self::number($bottom) . '" x2="' . self::number($right) . '" y2="'
            . self::number($bottom) . '"/>'
            . '<polyline class="blk-chart__line" points="' . implode(' ', $points) . '"/>'
            . $dots
            . $labels
            . '</svg>';
    }

    /**
     * @param list<array{label: string, value: float, display: string}> $items
     */
    private static function donutChartSvg(array $items, string $aria): string
    {
        $width = 420.0;
        $height = max(180.0, 48.0 + (count($items) * 28.0));
        $size = 160.0;
        $stroke = 20.0;
        $centerX = 10.0 + ($size / 2);
        $centerY = $height / 2;
        $radius = ($size - $stroke) / 2;
        $circumference = 2 * M_PI * $radius;
        $total = self::chartTotal($items);
        $positive = [];
        $sliceClasses = [];

        foreach ($items as $index => $item) {
            if ($item['value'] > 0.0) {
                $positive[] = $item;
                $sliceClasses[$index] = count($positive) - 1;
            }
        }

        $gap = count($positive) > 1 ? 2.0 : 0.0;
        $offset = 0.0;
        $circles = '';
        $sliceIndex = 0;

        foreach ($positive as $item) {
            $arc = ($item['value'] / $total) * $circumference;
            $dash = max(0.0, $arc - $gap);
            $remainder = max(0.0, $circumference - $dash);
            $circles .= '<circle class="blk-chart__slice blk-chart__slice--' . $sliceIndex % 4
                . '" cx="' . self::number($centerX) . '" cy="' . self::number($centerY)
                . '" r="' . self::number($radius) . '" fill="none" stroke-width="'
                . self::number($stroke) . '" stroke-dasharray="' . self::number($dash)
                . ' ' . self::number($remainder) . '" stroke-dashoffset="' . self::number(-$offset)
                . '" transform="rotate(-90 ' . self::number($centerX) . ' ' . self::number($centerY) . ')"/>';
            $offset += $arc;
            $sliceIndex++;
        }

        $legend = '';
        $rowStep = 28.0;
        $legendX = 194.0;
        $startY = ($height - (count($items) * $rowStep)) / 2 + ($rowStep / 2);

        foreach ($items as $index => $item) {
            $rowY = $startY + ($index * $rowStep);
            $swatchClass = isset($sliceClasses[$index])
                ? 'blk-chart__swatch--' . $sliceClasses[$index] % 4
                : 'blk-chart__swatch--empty';
            $legend .= '<circle class="blk-chart__swatch ' . $swatchClass
                . '" cx="' . self::number($legendX) . '" cy="' . self::number($rowY - 5)
                . '" r="6"/>'
                . '<text class="blk-chart__legend-label" x="' . self::number($legendX + 16)
                . '" y="' . self::number($rowY) . '">' . self::e($item['label']) . '</text>'
                . '<text class="blk-chart__legend-value" x="' . self::number($width - 16)
                . '" y="' . self::number($rowY) . '" text-anchor="end">'
                . self::e($item['display']) . '</text>';
        }

        return '<svg class="blk-chart__plot blk-chart__plot--donut" viewBox="0 0 '
            . self::number($width) . ' ' . self::number($height) . '" role="img" aria-label="'
            . self::e($aria) . '">' . $circles . $legend . '</svg>';
    }

    private static function chartFigure(string $title, string $note, string $svg): string
    {
        return '<figure class="blk-chart blk-block">'
            . '<figcaption class="blk-chart__caption">'
            . '<span class="blk-chart__title">' . self::e($title) . '</span>'
            . ('' === $note
                ? ''
                : '<p class="blk-chart__note">' . self::e($note) . '</p>')
            . '</figcaption>'
            . $svg
            . '</figure>';
    }

    /**
     * @param list<array{label: string, value: float, display: string}> $items
     */
    private static function chartAriaLabel(string $title, array $items): string
    {
        $parts = [];

        foreach ($items as $item) {
            $parts[] = $item['label'] . ' ' . $item['display'];
        }

        return $title . ': ' . implode(', ', $parts);
    }

    /**
     * @param list<array{label: string, value: float, display: string}> $items
     */
    private static function chartTotal(array $items): float
    {
        $total = 0.0;

        foreach ($items as $item) {
            $total += $item['value'];
        }

        return $total;
    }

    private static function chartNumber(string $raw): ?float
    {
        $compact = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $raw);

        if (!is_string($compact) || 1 !== preg_match('/^\d+(?:[.,]\d+)?$/', $compact)) {
            return null;
        }

        $value = (float) str_replace(',', '.', $compact);

        return is_finite($value) ? $value : null;
    }

    private static function number(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return '' === $formatted ? '0' : $formatted;
    }

    /**
     * Split a block payload into trimmed, non-empty pipe segments.
     *
     * @return list<string>
     */
    private static function segments(string $payload): array
    {
        $segments = [];

        foreach (explode('|', $payload) as $segment) {
            $segment = trim($segment);

            if ('' !== $segment) {
                $segments[] = $segment;
            }
        }

        return $segments;
    }

    /**
     * The optional heading followed by every item segment written as
     * `Label=Text` or `Label=Text=/url`.
     *
     * @return array{string, list<array{label: string, text: string, href: ?string}>}
     */
    private static function items(string $payload): array
    {
        $segments = self::segments($payload);
        $heading = '';

        if ([] !== $segments && !str_contains($segments[0], '=')) {
            $heading = array_shift($segments);
        }

        $items = [];

        foreach ($segments as $segment) {
            if (!str_contains($segment, '=')) {
                continue;
            }

            $parts = explode('=', $segment, 3);
            $label = trim($parts[0]);
            $text = trim($parts[1] ?? '');
            $href = null;

            if (isset($parts[2])) {
                $target = self::safeHref($parts[2]);

                if (null !== $target) {
                    $href = $target;
                } else {
                    $text = '' === $text ? $parts[2] : $text . '=' . $parts[2];
                }
            }

            if ('' === $label) {
                continue;
            }

            $items[] = ['label' => $label, 'text' => $text, 'href' => $href];
        }

        return [$heading, $items];
    }

    private static function label(string $class, string $text, ?string $href): string
    {
        if (null !== $href) {
            return '<a class="' . $class . '" href="' . self::e($href) . '">'
                . self::e($text) . '</a>';
        }

        return '<p class="' . $class . '">' . self::e($text) . '</p>';
    }

    /**
     * Root-relative path without a traversal segment, or an absolute http(s)
     * URL with a host. Everything else is not a link this block may emit.
     */
    private static function safeHref(string $url): ?string
    {
        $url = trim($url);

        if ('' === $url) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//')
                || str_contains($url, '..')
                || str_contains(rawurldecode($url), '..')
                ? null
                : $url;
        }

        $parts = parse_url($url);

        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        return in_array($scheme, ['http', 'https'], true) && '' !== $host
            ? $url
            : null;
    }

    private static function e(string $value): string
    {
        return FrontendLayout::e($value);
    }

    private function log(string $message): void
    {
        if (null !== $this->logger) {
            ($this->logger)($message);

            return;
        }

        error_log($message);
    }
}
