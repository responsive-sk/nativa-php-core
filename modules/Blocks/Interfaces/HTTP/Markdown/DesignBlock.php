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
 * Four kinds share one placeholder:
 *
 * - `cards`  `{{block:cards|Heading|Label=Text|Label=Text=/url}}`
 * - `steps`  `{{block:steps|Heading|Label=Text|Label=Text=/url}}`
 * - `quote`  `{{block:quote|Text|Author}}`
 * - `cta`    `{{block:cta|Heading|Text|Label=/url|Label=/url}}`
 *
 * A segment is an item when it contains `=`. For `cards` and `steps` a first
 * segment without `=` is the optional heading. Placeholder text must not
 * contain `{`, `}` or `|`.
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
