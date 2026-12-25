<?php

declare(strict_types = 1);

namespace Modules\Themes\Boson\Interfaces\HTTP\Markdown;

use Modules\Markdown\Infrastructure\Attributes\AsMarkdownBlock;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockContext;
use Modules\Markdown\Interfaces\HTTP\Markdown\MarkdownBlockInterface;
use Modules\Themes\Boson\Theme\BosonBands;

/**
 * BosonBlock — the Boson theme's landing bands as Markdown placeholders.
 *
 * The theme owns the `bo-` vocabulary and the home sheet that styles it, so
 * the bands a page can place in its own Markdown body live here rather than
 * in the theme-neutral `Blocks` module. The placeholder is
 * `{{boson:<kind>|...}}`; the kinds are the bands the theme's own homepage
 * composes:
 *
 * - `hero`       `eyebrow|title1|title2|desc|Label=/url|...|discoverLabel`
 * - `segment`    `label|title|text|bullet|...`
 * - `surfaces`   `label|Mark=Name|...`
 * - `stacks`     `label|Number=Title=Text|...`
 * - `columns`    `label|Title=Text|...`
 * - `accordion`  `label|Title=Text|...`
 * - `compare`    `label|title|Question=Ours=Theirs|Label=Ours=Theirs|...`
 * - `split`      `label|title|text|Label=/url|Title=Text|...`
 * - `principles` `label|Text=Label|...`
 * - `cta`        `title|accent|Label=/url|...`
 *
 * Positional kinds keep empty segments so a missing field does not shift the
 * rest. Every value is escaped on output. A link target is kept only when it
 * is a root-relative path without `..` or an absolute http(s) URL with a
 * host. An unknown kind is logged and left byte-identical so a typo stays
 * visible; a known kind with no usable content logs one line and renders
 * nothing.
 *
 * The block brings no stylesheet of its own: the bands are drawn by the
 * theme's home sheet, which `FrontendLayout` inlines on the home surface.
 * The block is therefore for the landing page, where that sheet is present.
 *
 * The class has a zero-argument constructor because the registry constructs
 * blocks with no arguments. The optional logger is the test seam: production
 * passes none, so `error_log()` stays the sink.
 */
#[AsMarkdownBlock(module: 'boson', priority: 85)]
final readonly class BosonBlock implements MarkdownBlockInterface
{
    /**
     * @param (\Closure(string): void)|null $logger
     */
    public function __construct(private ?\Closure $logger = null)
    {
    }

    public function name(): string
    {
        return 'boson';
    }

    public function expand(string $html, MarkdownBlockContext $context): string
    {
        if (!str_contains($html, '{{boson:')) {
            return $html;
        }

        $expanded = preg_replace_callback(
            '/\{\{boson:([a-z][a-z0-9-]*)(?:\|([^{}]*))?\}\}/',
            function (array $match): string {
                $kind = $match[1];
                $payload = html_entity_decode(
                    $match[2] ?? '',
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                );
                $block = $this->render($kind, $payload);

                if (null === $block) {
                    $this->log(sprintf('[boson] unknown block "%s".', $kind));

                    return $match[0];
                }

                return $block;
            },
            $html,
        );

        return is_string($expanded) ? $expanded : $html;
    }

    private function render(string $kind, string $payload): ?string
    {
        return match ($kind) {
            'hero' => $this->hero($payload),
            'segment' => $this->segment($payload),
            'surfaces' => $this->surfaces($payload),
            'stacks' => $this->stacks($payload),
            'columns' => $this->columns($payload),
            'accordion' => $this->accordion($payload),
            'compare' => $this->compare($payload),
            'split' => $this->split($payload),
            'principles' => $this->principles($payload),
            'cta' => $this->cta($payload),
            default => null,
        };
    }

    private function hero(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $eyebrow = $segments[0] ?? '';
        $title1 = $segments[1] ?? '';
        $title2 = $segments[2] ?? '';
        $desc = $segments[3] ?? '';
        $actions = [];
        $discover = '';

        foreach (array_slice($segments, 4) as $segment) {
            if (str_contains($segment, '=')) {
                $action = self::action($segment);

                if (null !== $action) {
                    $actions[] = $action;
                }

                continue;
            }

            if ('' === $discover) {
                $discover = $segment;
            }
        }

        if ('' === $title1 && '' === $title2) {
            $this->log('[boson] a hero block needs at least one title line.');

            return '';
        }

        return BosonBands::hero($eyebrow, $title1, $title2, $desc, $actions, $discover);
    }

    private function segment(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $label = $segments[0] ?? '';
        $title = $segments[1] ?? '';
        $text = $segments[2] ?? '';
        $bullets = array_values(array_filter(
            array_slice($segments, 3),
            static fn (string $segment): bool => '' !== $segment,
        ));

        if ('' === $title && '' === $text && [] === $bullets) {
            $this->log('[boson] a segment block needs a title, text or a bullet.');

            return '';
        }

        return BosonBands::segment($label, $title, $text, $bullets);
    }

    private function surfaces(string $payload): string
    {
        [$label, $items] = self::labelledItems($payload);
        $cells = [];

        foreach ($items as $item) {
            $parts = explode('=', $item, 2);
            $mark = trim($parts[0]);
            $name = trim($parts[1] ?? '');

            if ('' === $mark || '' === $name) {
                continue;
            }

            $cells[] = ['mark' => $mark, 'name' => $name];
        }

        if ([] === $cells) {
            $this->log('[boson] a surfaces block needs at least one Mark=Name cell.');

            return '';
        }

        return BosonBands::surfaces($cells, '' !== $label ? $label : 'Surfaces');
    }

    private function stacks(string $payload): string
    {
        [$label, $items] = self::labelledItems($payload);
        $panels = [];

        foreach ($items as $index => $item) {
            $parts = explode('=', $item, 3);
            $number = '';
            $name = '';
            $text = '';

            if (3 === count($parts)) {
                $number = trim($parts[0]);
                $name = trim($parts[1]);
                $text = trim($parts[2]);
            } else {
                $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $name = trim($parts[0]);
                $text = trim($parts[1] ?? '');
            }

            if ('' === $name) {
                continue;
            }

            $panels[] = ['number' => $number, 'name' => $name, 'text' => $text];
        }

        if ([] === $panels) {
            $this->log('[boson] a stacks block needs at least one Number=Title=Text panel.');

            return '';
        }

        return BosonBands::stacks($panels, '' !== $label ? $label : 'Starting points');
    }

    private function columns(string $payload): string
    {
        [$label, $items] = self::labelledItems($payload);
        $columns = [];

        foreach ($items as $item) {
            $parts = explode('=', $item, 2);
            $title = trim($parts[0]);
            $text = trim($parts[1] ?? '');

            if ('' === $title) {
                continue;
            }

            $columns[] = ['title' => $title, 'text' => $text];
        }

        if ([] === $columns) {
            $this->log('[boson] a columns block needs at least one Title=Text column.');

            return '';
        }

        return BosonBands::columns($columns, '' !== $label ? $label : 'Who it is for');
    }

    private function accordion(string $payload): string
    {
        [$label, $items] = self::labelledItems($payload);
        $rows = [];

        foreach ($items as $item) {
            $parts = explode('=', $item, 2);
            $title = trim($parts[0]);
            $text = trim($parts[1] ?? '');

            if ('' === $title) {
                continue;
            }

            $rows[] = ['title' => $title, 'text' => $text];
        }

        if ([] === $rows) {
            $this->log('[boson] an accordion block needs at least one Title=Text item.');

            return '';
        }

        return BosonBands::accordion($rows, '' !== $label ? $label : 'Under the hood');
    }

    private function compare(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $label = $segments[0] ?? '';
        $title = $segments[1] ?? '';
        $header = $segments[2] ?? '';
        $headerParts = explode('=', $header, 3);

        if (3 !== count($headerParts)) {
            $this->log('[boson] a compare block needs a Question=Ours=Theirs header row.');

            return '';
        }

        $headers = [
            'question' => trim($headerParts[0]),
            'ours' => trim($headerParts[1]),
            'theirs' => trim($headerParts[2]),
        ];
        $rows = [];

        foreach (array_slice($segments, 3) as $segment) {
            $parts = explode('=', $segment, 3);

            if (3 !== count($parts)) {
                continue;
            }

            $rowLabel = trim($parts[0]);

            if ('' === $rowLabel) {
                continue;
            }

            $rows[] = [
                'label' => $rowLabel,
                'ours' => trim($parts[1]),
                'theirs' => trim($parts[2]),
            ];
        }

        if ([] === $rows) {
            $this->log('[boson] a compare block needs at least one Label=Ours=Theirs row.');

            return '';
        }

        $aria = '' !== $label ? $label : 'Comparison';

        return BosonBands::comparison($label, $title, $headers, $rows, $aria, $aria);
    }

    private function split(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $label = $segments[0] ?? '';
        $title = $segments[1] ?? '';
        $text = $segments[2] ?? '';
        $link = null;

        if (isset($segments[3]) && str_contains($segments[3], '=')) {
            $link = self::action($segments[3]);
        }

        $notes = [];

        foreach (array_slice($segments, 4) as $segment) {
            $parts = explode('=', $segment, 2);
            $noteTitle = trim($parts[0]);
            $noteText = trim($parts[1] ?? '');

            if ('' === $noteTitle) {
                continue;
            }

            $notes[] = ['title' => $noteTitle, 'text' => $noteText];
        }

        if ('' === $title || [] === $notes) {
            $this->log('[boson] a split block needs a title and at least one Title=Text note.');

            return '';
        }

        return BosonBands::split($label, $title, $text, $link, $notes);
    }

    private function principles(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $label = $segments[0] ?? '';
        $principles = [];

        foreach (array_slice($segments, 1) as $segment) {
            $parts = explode('=', $segment, 2);
            $text = trim($parts[0]);
            $caption = trim($parts[1] ?? '');

            if ('' === $text) {
                continue;
            }

            $principles[] = ['text' => $text, 'label' => $caption];
        }

        if ([] === $principles) {
            $this->log('[boson] a principles block needs at least one Text=Label item.');

            return '';
        }

        return BosonBands::principles($label, $principles, '' !== $label ? $label : 'Principles');
    }

    private function cta(string $payload): string
    {
        $segments = self::rawSegments($payload);
        $title = $segments[0] ?? '';
        $accent = $segments[1] ?? '';
        $actions = [];

        foreach (array_slice($segments, 2) as $segment) {
            $action = self::action($segment);

            if (null !== $action) {
                $actions[] = $action;
            }
        }

        if ('' === $title || [] === $actions) {
            $this->log('[boson] a cta block needs a title and at least one Label=/url action.');

            return '';
        }

        return BosonBands::cta($title, $accent, $actions);
    }

    /**
     * Split a payload into trimmed segments, keeping empty positions so a
     * missing field does not shift the fields after it.
     *
     * @return list<string>
     */
    private static function rawSegments(string $payload): array
    {
        return array_map(trim(...), explode('|', $payload));
    }

    /**
     * An optional first segment without `=` is the band's label; every
     * segment with `=` is an item.
     *
     * @return array{string, list<string>}
     */
    private static function labelledItems(string $payload): array
    {
        $segments = self::rawSegments($payload);
        $label = '';

        if ([] !== $segments && !str_contains($segments[0], '=')) {
            $label = array_shift($segments);
        }

        $items = array_values(array_filter(
            $segments,
            static fn (string $segment): bool => '' !== $segment && str_contains($segment, '='),
        ));

        return [$label, $items];
    }

    /**
     * @return array{label: string, href: string}|null
     */
    private static function action(string $segment): ?array
    {
        if (!str_contains($segment, '=')) {
            return null;
        }

        $parts = explode('=', $segment, 2);
        $label = trim($parts[0]);
        $href = self::safeHref($parts[1] ?? '');

        if ('' === $label || null === $href) {
            return null;
        }

        return ['label' => $label, 'href' => $href];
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

    private function log(string $message): void
    {
        if (null !== $this->logger) {
            ($this->logger)($message);

            return;
        }

        error_log($message);
    }
}
