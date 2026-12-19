<?php

declare(strict_types = 1);

namespace Tests\Content;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * LandingSentenceFloorTest: the landing's prose is measured, not trusted.
 *
 * The landing copy lives in the operator-editable home pages under
 * `storage/pages/`, not in a module any more: the `Site` module was retired in
 * favour of the Pages home page. The prose bands that carry the site's claim
 * are the Boson blocks, and their values are the paragraphs a visitor reads a
 * phone at a time.
 *
 * A short sentence is not a fault by itself, and a whole page of stubs is.
 * Every sentence in a band's prose is 8 to 45 words, and the median sentence
 * of each locale is at least 11 words, so one long sentence cannot hide five
 * stubs and one rewrite cannot turn a card into a paragraph. Band labels,
 * headings and call-to-action lines are not sentences and are not measured.
 *
 * The test reads the files as text and needs no installed module, so it runs
 * on the catalogue; a checkout without the Slovak home page (the kernel-only
 * export carries an English starter landing only) skips rather than fails.
 *
 * @internal
 *
 * @coversNothing
 */
final class LandingSentenceFloorTest extends TestCase
{
    #[Test]
    public function everyLandingSentenceKeepsAFloor(): void
    {
        $minWords = 8;
        $maxWords = 45;
        $minMedian = 11;
        $locals = ['Slovak' => '/storage/pages/home.md', 'English' => '/storage/pages/en/home.md'];

        foreach ($locals as $locale => $path) {
            $file = APP_BASE_PATH . $path;

            if (!is_file($file)) {
                $this->markTestSkipped('No landing at ' . $path . ' — this checkout carries no site copy.');
            }

            $raw = file_get_contents($file);
            self::assertIsString($raw, $path . ' is unreadable.');

            $sentences = self::proseSentences($raw);
            self::assertNotSame([], $sentences, $locale . ' landing has no prose bands to measure.');

            $counts = [];

            foreach ($sentences as $sentence) {
                $words = count(preg_split('/\s+/u', trim($sentence)) ?: []);
                $counts[] = $words;

                self::assertGreaterThanOrEqual(
                    $minWords,
                    $words,
                    sprintf(
                        '%s sentence has %d words, under the floor of %d: %s',
                        $locale,
                        $words,
                        $minWords,
                        $sentence,
                    ),
                );
                self::assertLessThanOrEqual(
                    $maxWords,
                    $words,
                    sprintf(
                        '%s sentence has %d words, past the ceiling of %d: %s',
                        $locale,
                        $words,
                        $maxWords,
                        $sentence,
                    ),
                );
            }

            sort($counts);
            $middle = intdiv(count($counts), 2);
            $median = 1 === count($counts) % 2
                ? $counts[$middle]
                : ($counts[$middle - 1] + $counts[$middle]) / 2;

            self::assertGreaterThanOrEqual(
                $minMedian,
                $median,
                sprintf(
                    '%s landing median sentence is %s words, under %d; %d sentences measured.',
                    $locale,
                    (string) $median,
                    $minMedian,
                    count($counts),
                ),
            );
        }
    }

    /**
     * The prose values of every Boson landing band, split into sentences.
     *
     * Only the paragraph fields are read, by the shapes `docs/modules.md`
     * records for the Boson block: the hero description, the segment text,
     * the stack step texts, the audience and accordion item texts, the split
     * text and note texts, and the principle texts. The compare band is a table
     * of short phrases and headings, and its cells are not measured. Positional
     * fields keep their empty segments, so a missing value shifts nothing.
     *
     * @return list<string>
     */
    private static function proseSentences(string $body): array
    {
        if (false === preg_match_all('/\{\{boson:([a-z]+)\|([^{}]*)\}\}/u', $body, $blocks, PREG_SET_ORDER)) {
            return [];
        }

        /** @var list<array<int, string>> $blocks */
        $sentences = [];

        foreach ($blocks as $block) {
            $kind = $block[1];
            $segments = explode('|', $block[2]);

            foreach (self::proseValues($kind, $segments) as $value) {
                $parts = preg_split('/(?<=[.!?])\s+/u', trim($value)) ?: [];

                foreach ($parts as $part) {
                    $sentence = trim($part);

                    if ('' !== $sentence) {
                        $sentences[] = $sentence;
                    }
                }
            }
        }

        return $sentences;
    }

    /**
     * @param list<string> $segments
     *
     * @return list<string>
     */
    private static function proseValues(string $kind, array $segments): array
    {
        if ('hero' === $kind) {
            return [$segments[3] ?? ''];
        }

        if ('segment' === $kind) {
            return [$segments[2] ?? ''];
        }

        if ('split' === $kind) {
            $values = [$segments[2] ?? ''];

            foreach (array_slice($segments, 4) as $segment) {
                $fields = explode('=', $segment, 2);
                $values[] = $fields[1] ?? '';
            }

            return $values;
        }

        $values = [];

        foreach (array_slice($segments, 1) as $segment) {
            if ('stacks' === $kind) {
                $fields = explode('=', $segment, 3);
                $values[] = $fields[2] ?? '';

                continue;
            }

            if ('principles' === $kind) {
                $values[] = explode('=', $segment, 2)[0];

                continue;
            }

            if ('columns' === $kind || 'accordion' === $kind) {
                $fields = explode('=', $segment, 2);
                $values[] = $fields[1] ?? '';
            }
        }

        return $values;
    }
}
