<?php

declare(strict_types = 1);

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * TaxonomyLinkContractTest — a taxonomy segment is the kernel's slug.
 *
 * A tag or category URL is `/blog/tags/<slug>`, and the route matches the path
 * against a folded slug. A caller that encodes the DISPLAY value instead
 * (`rawurlencode('architektúra')` → `architekt%C3%BAra`) builds a link no route
 * answers: every Slovak tag became a 404 that way, and `schema.org` folded to
 * `schema-org` while the link said `schema.org`.
 *
 * The encoder is `Modules\Core\Domain\Slug::segment()`. It lives in the kernel
 * because the three surfaces that build the link cannot share a module: Blog
 * owns the path shape, and Themes and Site render the same cloud but may not
 * import Blog (a theme that named a module would be removable only after it).
 * So `Slug` is the one owner of the segment, and this test is what keeps a
 * surface from hand-building it again — the fix that was applied to six call
 * sites would otherwise be one `rawurlencode()` away from being undone.
 *
 * This is a SOURCE test, not a rendered one, and deliberately dumb like
 * `KernelShapeTest` beside it: comments are blanked with the tokeniser (this
 * tree documents its URL shapes at length, and a docblock must not fail the
 * rule), then each remaining code line that builds a child taxonomy URL must
 * name `Slug::segment(` and must not call an encoder itself.
 *
 * The surface list is the tracked catalogue (`modules/Themes`, `modules/Site`),
 * never `src/Modules`: the installed copy is operator state, so a result must
 * not depend on which modules this checkout happens to have installed. A
 * kernel-only export has no `modules/` at all and skips rather than fails.
 *
 * @internal
 *
 * @coversNothing
 */
final class TaxonomyLinkContractTest extends TestCase
{
    /**
     * The surfaces that build a taxonomy link but may not import Blog.
     *
     * @var list<string>
     */
    private const array SURFACES = ['modules/Themes', 'modules/Site'];

    /**
     * The calls that encode a display value instead of folding it. Each one
     * shipped here at least once: `urlencode(strtolower($tag))` in the blog,
     * `rawurlencode($tag)` in the homepage and the themes.
     *
     * @var list<string>
     */
    private const array HAND_ENCODINGS = ['rawurlencode(', 'urlencode(', 'MarkdownRenderer::slugify('];

    #[Test]
    public function aTaxonomySegmentIsBuiltByTheKernelSlug(): void
    {
        $offenders = [];

        foreach ($this->taxonomyLines() as $where => $code) {
            if (!str_contains($code, 'Slug::segment(')) {
                $offenders[] = $where . ': ' . trim($code);
            }
        }

        self::assertSame(
            [],
            $offenders,
            "A taxonomy link builds its own segment. Use Modules\\Core\\Domain\\Slug::segment(\$term):"
            . "\n  " . implode("\n  ", $offenders),
        );
    }

    #[Test]
    public function aTaxonomyLinkDoesNotEncodeTheDisplayValue(): void
    {
        $offenders = [];

        foreach ($this->taxonomyLines() as $where => $code) {
            foreach (self::HAND_ENCODINGS as $call) {
                if (str_contains($code, $call)) {
                    $offenders[] = $where . ': ' . $call . ' in ' . trim($code);

                    break;
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            'A taxonomy link encoded the display value instead of folding it; that path is a 404:'
            . "\n  " . implode("\n  ", $offenders),
        );
    }

    /**
     * Every code line in a surface that builds a CHILD taxonomy URL, keyed
     * `file:line`. The index link (`/blog/tags` with no trailing slash) is not
     * a taxonomy term URL and is left out; neither is an article URL
     * (`/blog/<slug>`), which is a different route.
     *
     * @return array<string, string>
     */
    private function taxonomyLines(): array
    {
        $lines = [];
        $root = dirname(__DIR__, 2);

        foreach (self::SURFACES as $surface) {
            $directory = $root . '/' . $surface;

            if (!is_dir($directory)) {
                self::markTestSkipped('The module catalogue is absent — a kernel-only export has no ' . $surface . '.');
            }

            foreach ($this->phpFiles($directory) as $file) {
                $relative = str_replace($root . '/', '', $file);

                foreach (explode("\n", $this->withoutComments($file)) as $index => $code) {
                    if ($this->buildsATaxonomyUrl($code)) {
                        $lines[$relative . ':' . ($index + 1)] = $code;
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * A child taxonomy URL, in any of the shapes the surfaces use:
     *
     * - the literal prefix, `'/blog/tags/'` or `/blog/categories/`;
     * - a base plus the suffix, `$blog . '/tags/'`;
     * - a kind-driven path, `'/blog/' . $kind . '/'`, which the blog index
     *   renders for both tags and categories.
     */
    private function buildsATaxonomyUrl(string $code): bool
    {
        if (str_contains($code, 'blog/tags/') || str_contains($code, 'blog/categories/')) {
            return true;
        }

        if (str_contains($code, '/tags/') || str_contains($code, '/categories/')) {
            return true;
        }

        return str_contains($code, 'blog/') && str_contains($code, '$kind');
    }

    /**
     * The file with every comment token blanked, newlines kept, so line
     * numbers still point at the source a reader will open.
     */
    private function withoutComments(string $file): string
    {
        $code = '';

        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (!is_array($token)) {
                $code .= $token;

                continue;
            }

            $code .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
                ? (string) preg_replace('/[^\n]/', ' ', $token[1])
                : $token[1];
        }

        return $code;
    }

    /**
     * @return list<string>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];

        /** @var RecursiveIteratorIterator<RecursiveDirectoryIterator> $iterator */
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }

            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }

            if (str_contains($file->getPathname(), '/tests/')) {
                continue;
            }

            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }
}
