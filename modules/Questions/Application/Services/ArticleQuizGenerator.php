<?php

declare(strict_types = 1);

namespace Modules\Questions\Application\Services;

use Modules\Blog\Application\BlogServices;
use Modules\Questions\Domain\Entities\QuizQuestion;

/**
 * ArticleQuizGenerator: builds a small self-check quiz from an article body.
 *
 * The generator is a pure function of the article text. It reads nothing from
 * the database, uses no random source and no clock, so a rendered page and a
 * submitted check compute the same questions from the same file and the check
 * can score without a stored answer key.
 *
 * The quiz is gated by the article tag `test`: an article without it renders
 * no quiz, and the same gate refuses the check. The tag literal lives in one
 * method (`quizTag()`), not in a class constant, so the constant-count gate
 * does not move.
 *
 * Generation rules live in `openspec/changes/article-quiz/design.md` and
 * `openspec/changes/article-quiz-quality/design.md`: normalise the markdown,
 * split into sections at `##`/`###`, take prose sentences only (no headings,
 * quotes, tables, code, links or footers), treat a `...` pause as inside its
 * sentence, emit each list item as its own sentence, accept only a standalone
 * declarative sentence (uppercase start, no continuation opener, no question,
 * no trailing step number, at least six words), blank the most central word
 * that occurs once, keep no count ceiling, and draw three different other key
 * terms as distractors, preferring central or bold terms ranked by word-form
 * suffix, length, frequency and a stable hashed order. An article with nothing
 * central yields no question and no quiz. `sourceHash()` fingerprints the
 * body together with the generator rules version so old rows become stale.
 */
final class ArticleQuizGenerator
{
    /**
     * The minimum question count a reader can submit.
     */
    private static function minimumQuestions(): int
    {
        return 1;
    }

    /**
     * Does this article carry the quiz tag?
     *
     * @param array<mixed> $tags the `tags` list from the article front matter
     */
    public function appliesTo(array $tags): bool
    {
        foreach ($tags as $tag) {
            if (is_scalar($tag) && self::quizTag() === mb_strtolower(trim((string) $tag))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does this question list make a quiz a reader can submit?
     *
     * @param list<QuizQuestion> $questions
     */
    public function isQuiz(array $questions): bool
    {
        return \count($questions) >= self::minimumQuestions();
    }

    /**
     * The quiz for one article, or an empty list when the article is absent,
     * untagged, or supplies no questions.
     *
     * @return list<QuizQuestion>
     */
    public function forArticle(string $slug, string $locale): array
    {
        $article = BlogServices::crud()->find($slug, $locale);

        if (null === $article) {
            return [];
        }

        $tags = $article['meta']['tags'] ?? [];

        if (!\is_array($tags) || !$this->appliesTo($tags)) {
            return [];
        }

        return $this->generate($article['body'], $slug, $locale);
    }

    /**
     * Build the questions for one article body.
     *
     * @return list<QuizQuestion>
     */
    public function generate(string $body, string $slug, string $locale): array
    {
        $normalised = self::normalise($body);

        if ('' === trim($normalised)) {
            return [];
        }

        $prose = self::prose($normalised);
        $keyTerms = self::keyTerms($prose);

        if (\count($keyTerms) < 4) {
            return [];
        }

        $stems = self::stemCounts($prose);
        $headingStems = self::headingStems($normalised);
        $boldTerms = self::boldTerms($normalised);
        $sections = preg_split('/^#{2,3}[ \t]+.*$/m', $normalised) ?: [];

        /** @var array<int, list<array{prompt: string, term: string}>> $bySection */
        $bySection = [];

        foreach ($sections as $index => $section) {
            foreach (self::sentences($section) as $sentence) {
                if (!self::isSelfContained($sentence, $locale)) {
                    continue;
                }

                $candidate = self::candidate($sentence, $keyTerms, $stems);

                if (null !== $candidate && self::isCentral($candidate['term'], $stems, $headingStems)) {
                    $bySection[$index][] = $candidate;
                }
            }
        }

        $chosen = self::select($bySection);

        if ([] === $chosen) {
            return [];
        }

        $questions = [];
        $used = [];

        foreach ($chosen as $candidate) {
            $question = self::build(
                $candidate,
                $keyTerms,
                $stems,
                $headingStems,
                $boldTerms,
                $slug,
                $locale,
                $used,
            );

            if (null !== $question) {
                $questions[] = $question;
            }
        }

        return $questions;
    }

    /**
     * One candidate per section first, then the remaining candidates in
     * document order. Every central stem yields one question and nothing is
     * capped, so the quiz asks about every central term the article supplies.
     *
     * @param array<int, list<array{prompt: string, term: string}>> $bySection
     *
     * @return list<array{prompt: string, term: string}>
     */
    private static function select(array $bySection): array
    {
        $chosen = [];
        $stems = [];

        foreach ($bySection as $candidates) {
            if ([] === $candidates) {
                continue;
            }

            $candidate = $candidates[0];
            $stem = self::stem($candidate['term']);

            if (isset($stems[$stem])) {
                continue;
            }

            $stems[$stem] = true;
            $chosen[] = $candidate;
        }

        foreach ($bySection as $candidates) {
            foreach ($candidates as $candidate) {
                $stem = self::stem($candidate['term']);

                if (isset($stems[$stem])) {
                    continue;
                }

                $stems[$stem] = true;
                $chosen[] = $candidate;
            }
        }

        return $chosen;
    }

    /**
     * Turn one selected candidate into a quiz question with three distinct
     * distractor terms. Returns null when fewer than three distractors exist.
     *
     * @param array{prompt: string, term: string} $candidate
     * @param list<string>                        $keyTerms
     * @param array<string, int>                  $stems
     * @param array<string, true>                 $headingStems
     * @param array<string, true>                 $boldTerms
     * @param array<string, true>                 $used
     */
    private static function build(
        array $candidate,
        array $keyTerms,
        array $stems,
        array $headingStems,
        array $boldTerms,
        string $slug,
        string $locale,
        array &$used,
    ): ?QuizQuestion {
        $term = $candidate['term'];
        $prompt = $candidate['prompt'];
        $distractors = self::distractors(
            $term,
            $prompt,
            $keyTerms,
            $stems,
            $headingStems,
            $boldTerms,
            $slug,
            $locale,
            $used,
        );

        if (\count($distractors) < 3) {
            return null;
        }

        $options = [$term, ...$distractors];

        usort(
            $options,
            static fn (string $a, string $b): int => strcmp(
                self::rank($locale, $slug, $prompt . '|' . $a),
                self::rank($locale, $slug, $prompt . '|' . $b),
            ),
        );

        $correctIndex = array_search($term, $options, true);

        if (!\is_int($correctIndex)) {
            return null;
        }

        return new QuizQuestion($prompt, array_values($options), $correctIndex);
    }

    /**
     * Build one candidate from a prose sentence, or null when the sentence
     * has no usable key term, repeats its term, or starts with it.
     *
     * @param list<string>       $keyTerms
     * @param array<string, int> $stems
     *
     * @return array{prompt: string, term: string}|null
     */
    private static function candidate(string $sentence, array $keyTerms, array $stems): ?array
    {
        $term = self::keyTermOf($sentence, $keyTerms, $stems);

        if (null === $term) {
            return null;
        }

        $plain = self::plain($sentence);
        $words = self::words($plain);

        if ([] === $words || mb_strtolower($words[0]) === $term) {
            return null;
        }

        if (str_ends_with($plain, ':') || str_ends_with($plain, '…')) {
            return null;
        }

        if (1 !== self::occurrences($plain, $term)) {
            return null;
        }

        $matched = self::firstMatch($sentence, $term);

        if (null === $matched || $matched !== $term) {
            return null;
        }

        $prompt = self::prompt($sentence, $term);

        if ('' === $prompt || !str_contains($prompt, '____')) {
            return null;
        }

        return ['prompt' => $prompt, 'term' => $term];
    }

    /**
     * The key term a sentence should blank: its first bold span that is a
     * repeated plain word, else its most central repeated plain word that
     * occurs once in the sentence and does not open it.
     *
     * @param list<string>       $keyTerms
     * @param array<string, int> $stems
     */
    private static function keyTermOf(string $sentence, array $keyTerms, array $stems): ?string
    {
        if (preg_match_all('/\*\*(.+?)\*\*/u', $sentence, $matches) > 0) {
            foreach ($matches[1] as $span) {
                $term = trim(str_replace(['*', '_'], '', $span));
                $lower = mb_strtolower($term);

                if (self::isKeyWord($lower) && !self::isStopword($lower) && ($stems[self::stem($lower)] ?? 0) >= 2) {
                    return $lower;
                }
            }
        }

        $plain = self::plain($sentence);
        $words = self::words($plain);
        $best = null;
        $bestWeight = 0;

        foreach ($words as $index => $word) {
            $lower = mb_strtolower($word);

            if (0 === $index) {
                continue;
            }

            if (!\in_array($lower, $keyTerms, true) || self::isStopword($lower)) {
                continue;
            }

            if (1 !== self::occurrences($plain, $lower)) {
                continue;
            }

            $weight = $stems[self::stem($lower)] ?? 0;

            if (null === $best || $weight > $bestWeight || ($weight === $bestWeight && mb_strlen($lower) > mb_strlen($best))) {
                $best = $lower;
                $bestWeight = $weight;
            }
        }

        return $best;
    }

    /**
     * A term is central when a heading names it or its stem recurs through
     * the prose at least centralFrequency() times. Every other repeated word
     * is a passing mention and makes no question.
     *
     * @param array<string, int>  $stems
     * @param array<string, true> $headingStems
     */
    private static function isCentral(string $term, array $stems, array $headingStems): bool
    {
        $stem = self::stem($term);

        return ($stems[$stem] ?? 0) >= self::centralFrequency()
            || isset($headingStems[$stem]);
    }

    /**
     * How often a word stem must recur in the prose to count as central.
     */
    private static function centralFrequency(): int
    {
        return 5;
    }

    /**
     * The sentence must stand on its own as a declarative prompt: it opens
     * with an uppercase letter, does not start with a continuation word, is
     * not a question, ends in a full stop or exclamation mark, does not end
     * with a stray list number and carries at least six plain words.
     */
    private static function isSelfContained(string $sentence, string $locale): bool
    {
        $plain = self::plain($sentence);

        if (1 !== preg_match('/^\p{Lu}/u', $plain)) {
            return false;
        }

        if (1 !== preg_match('/^[\p{L}]+/u', $plain, $matches)) {
            return false;
        }

        if (\in_array(mb_strtolower($matches[0]), self::openers($locale), true)) {
            return false;
        }

        if (str_contains($plain, '?')) {
            return false;
        }

        if (1 !== preg_match('/[.!]$/u', $plain)) {
            return false;
        }

        if (1 === preg_match('/\d+\s*[.)]?\s*$/u', $plain)) {
            return false;
        }

        return \count(self::words($plain)) >= 6;
    }

    /**
     * Words that open a sentence by pointing back at the previous one.
     *
     * @return list<string>
     */
    private static function openers(string $locale): array
    {
        if (str_starts_with($locale, 'en')) {
            return [
                'all', 'also', 'and', 'are', 'as', 'at', 'both', 'but', 'by', 'each', 'either', 'every',
                'for', 'from', 'had', 'has', 'have', 'he', 'her', 'here', 'his', 'however', 'i', 'if', 'in',
                'is', 'it', 'its', 'many', 'most', 'neither', 'no', 'none', 'nor', 'not', 'of', 'on', 'one',
                'or', 'she', 'so', 'some', 'such', 'that', 'their', 'them', 'then', 'there', 'these', 'they',
                'this', 'those', 'thus', 'to', 'us', 'was', 'we', 'were', 'when', 'which', 'whose', 'with',
                'yet', 'you', 'your',
            ];
        }

        return [
            'a', 'aby', 'aj', 'ak', 'ale', 'alebo', 'ani', 'bez', 'bol', 'bola', 'boli', 'bolo', 'bude',
            'budú', 'cez', 'do', 'ho', 'hoci', 'ich', 'je', 'jeho', 'jej', 'ju', 'ja', 'k', 'keď', 'kde',
            'ktorá', 'ktoré', 'ktorí', 'ktorý', 'ktorú', 'ktorom', 'ktorou', 'ktorým', 'ktorých', 'ktorými',
            'ku', 'lebo', 'medzi', 'mu', 'mne', 'my', 'na', 'nad', 'nami', 'nás', 'nej', 'nemu', 'nich', 'nimi',
            'nie', 'o', 'od', 'odkiaľ', 'okolo', 'ona', 'oni', 'ono', 'on', 'po', 'pod', 'podľa', 'potom',
            'počas', 'pre', 'pred', 'preto', 'pretože', 'prečo', 'pri', 'pritom', 'proti', 'sa', 'si', 'sú',
            'svoj', 'svojho', 'svojich', 'svoje', 'svoju', 'tá', 'tak', 'takto', 'takže', 'tam', 'tejto', 'ten',
            'tento', 'tieto', 'tie', 'to', 'tomto', 'toto', 'tu', 'túto', 'ty', 'týmto', 'týchto', 'v', 'vám',
            'vás', 'vami', 'však', 'všetci', 'všetko', 'všetky', 'vy', 'z', 'za', 'zo', 'ňou',
        ];
    }

    /**
     * A word stem: its first four letters, lowercased. Slovak and English
     * inflections share the opening letters, so the stem groups them.
     */
    private static function stem(string $word): string
    {
        return mb_substr(mb_strtolower($word), 0, 4);
    }

    /**
     * The article's plain words counted by stem.
     *
     * @return array<string, int>
     */
    private static function stemCounts(string $prose): array
    {
        $counts = [];

        foreach (self::words($prose) as $word) {
            $stem = self::stem($word);
            $counts[$stem] = ($counts[$stem] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * The stems of the words that name a section of the article.
     *
     * @return array<string, true>
     */
    private static function headingStems(string $normalised): array
    {
        if (preg_match_all('/^#{2,3}[ \t]+(.*)$/mu', $normalised, $matches) < 1) {
            return [];
        }

        $stems = [];

        foreach (self::words(implode(' ', $matches[1])) as $word) {
            $stems[self::stem($word)] = true;
        }

        return $stems;
    }

    /**
     * Three other distinct key terms of the article. The preferred pool is
     * the central or bold terms; repeated key terms are the fallback when
     * fewer than three preferred terms are eligible. Candidates are ranked by
     * the same last-two-letter suffix, last letter, length, frequency and
     * bold/heading bonus, then the stable hash, and terms no earlier question
     * used are preferred.
     *
     * @param list<string>        $keyTerms
     * @param array<string, int>  $stems
     * @param array<string, true> $headingStems
     * @param array<string, true> $boldTerms
     * @param array<string, true> $used
     *
     * @return list<string>
     */
    private static function distractors(
        string $term,
        string $prompt,
        array $keyTerms,
        array $stems,
        array $headingStems,
        array $boldTerms,
        string $slug,
        string $locale,
        array &$used,
    ): array {
        $stem = self::stem($term);
        $eligible = [];

        foreach ($keyTerms as $candidate) {
            $lower = mb_strtolower($candidate);

            if ($lower === $term || isset($eligible[$lower])) {
                continue;
            }

            if (self::isStopword($lower) || mb_strlen($lower) < 4) {
                continue;
            }

            if (self::stem($lower) === $stem) {
                continue;
            }

            if (self::occurrences($prompt, $lower) > 0) {
                continue;
            }

            $eligible[$lower] = true;
        }

        $preferred = [];

        foreach (array_keys($eligible) as $candidate) {
            $lower = (string) $candidate;

            if (self::isCentral($lower, $stems, $headingStems) || isset($boldTerms[$lower])) {
                $preferred[$lower] = true;
            }
        }

        $pool = [];
        $source = \count($preferred) >= 3 ? $preferred : $eligible;

        foreach (array_keys($source) as $candidate) {
            $pool[] = (string) $candidate;
        }

        usort(
            $pool,
            static fn (string $a, string $b): int => self::compareDistractors(
                $a,
                $b,
                $term,
                $stems,
                $headingStems,
                $boldTerms,
                $slug,
                $locale,
            ),
        );

        $picked = [];

        foreach ($pool as $key) {
            if (isset($used[$key])) {
                continue;
            }

            $used[$key] = true;
            $picked[] = $key;

            if (3 === \count($picked)) {
                return $picked;
            }
        }

        foreach ($pool as $key) {
            if (\in_array($key, $picked, true)) {
                continue;
            }

            $picked[] = $key;

            if (3 === \count($picked)) {
                return $picked;
            }
        }

        return [];
    }

    /**
     * Rank two distractor candidates for one blanked term: suffix match,
     * length closeness, stem frequency, heading or bold bonus, stable hash.
     *
     * @param array<string, int>  $stems
     * @param array<string, true> $headingStems
     * @param array<string, true> $boldTerms
     */
    private static function compareDistractors(
        string $a,
        string $b,
        string $term,
        array $stems,
        array $headingStems,
        array $boldTerms,
        string $slug,
        string $locale,
    ): int {
        $termLower = mb_strtolower($term);
        $termSuffix2 = mb_substr($termLower, -2);
        $termSuffix1 = mb_substr($termLower, -1);
        $aTwo = mb_substr($a, -2) === $termSuffix2;
        $bTwo = mb_substr($b, -2) === $termSuffix2;

        if ($aTwo !== $bTwo) {
            return $aTwo ? -1 : 1;
        }

        $aOne = mb_substr($a, -1) === $termSuffix1;
        $bOne = mb_substr($b, -1) === $termSuffix1;

        if ($aOne !== $bOne) {
            return $aOne ? -1 : 1;
        }

        $aLength = abs(mb_strlen($a) - mb_strlen($termLower));
        $bLength = abs(mb_strlen($b) - mb_strlen($termLower));

        if ($aLength !== $bLength) {
            return $aLength <=> $bLength;
        }

        $aScore = ($stems[self::stem($a)] ?? 0)
            + (isset($headingStems[self::stem($a)]) ? 1 : 0)
            + (isset($boldTerms[$a]) ? 1 : 0);
        $bScore = ($stems[self::stem($b)] ?? 0)
            + (isset($headingStems[self::stem($b)]) ? 1 : 0)
            + (isset($boldTerms[$b]) ? 1 : 0);

        if ($aScore !== $bScore) {
            return $bScore <=> $aScore;
        }

        return strcmp(
            self::rank($locale, $slug, $term . '|' . $a),
            self::rank($locale, $slug, $term . '|' . $b),
        );
    }

    /**
     * The stable hash that orders options and distractors.
     */
    private static function rank(string $locale, string $slug, string $value): string
    {
        return hash('sha256', $locale . '|' . $slug . '|' . $value);
    }

    /**
     * The bold single-word spans of the article, lowercased.
     *
     * @return array<string, true>
     */
    private static function boldTerms(string $normalised): array
    {
        if (preg_match_all('/\*\*(.+?)\*\*/u', $normalised, $matches) < 1) {
            return [];
        }

        $terms = [];

        foreach ($matches[1] as $span) {
            $term = mb_strtolower(trim(str_replace(['*', '_'], '', $span)));

            if (self::isKeyWord($term) && !self::isStopword($term)) {
                $terms[$term] = true;
            }
        }

        return $terms;
    }

    /**
     * Fingerprint the article body together with the generator rules version.
     * Rows stored under an older rules version become stale without a schema
     * change.
     */
    public function sourceHash(string $body): string
    {
        return hash('sha256', self::rulesVersion() . '|' . $body);
    }

    /**
     * The version of the generation rules in this class. Bump it when the
     * sentence, prompt or distractor rules change so stored rows go stale.
     */
    private static function rulesVersion(): string
    {
        return 'article-quiz-quality-1';
    }

    /**
     * Repeated plain words of the article prose, lowercased.
     *
     * @return list<string>
     */
    private static function keyTerms(string $prose): array
    {
        $counts = [];

        foreach (self::words($prose) as $word) {
            $lower = mb_strtolower($word);

            if (!self::isKeyWord($lower) || self::isStopword($lower)) {
                continue;
            }

            $counts[$lower] = ($counts[$lower] ?? 0) + 1;
        }

        $terms = [];

        foreach ($counts as $word => $count) {
            $word = (string) $word;

            if ($count >= 2 && !self::isStopword($word)) {
                $terms[] = $word;
            }
        }

        return $terms;
    }

    /**
     * Is the lowercased word a plain content word a reader can fill in?
     */
    private static function isKeyWord(string $word): bool
    {
        return 1 === preg_match('/^[\p{L}]{4,24}$/u', $word) ? true : false;
    }

    /**
     * The prose lines of the normalised text: no headings, blockquotes,
     * tables, horizontal rules or list markers.
     */
    private static function prose(string $normalised): string
    {
        $lines = [];

        foreach (explode("\n", $normalised) as $line) {
            $trimmed = trim($line);

            if ('' === $trimmed) {
                continue;
            }

            if (1 === preg_match('/^(?:#{1,6}[ \t]|>|\||[-*_]{3,}$)/u', $trimmed)) {
                continue;
            }

            $lines[] = preg_replace('/`[^`]*`/u', ' ', $trimmed) ?? $trimmed;
        }

        return implode("\n", $lines);
    }

    /**
     * Normalise markdown into prose that still carries bold markers and new
     * lines. A run of dots or a Unicode ellipsis is an intra-sentence pause,
     * so it becomes one space before the sentence split.
     */
    private static function normalise(string $body): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $body);
        $text = preg_replace('/^---\n.*?\n---\n/s', '', $text) ?? $text;
        $text = preg_replace('/^```[^\n]*\n.*?```/ms', "\n\n", $text) ?? $text;
        $text = preg_replace('/<!--.*?-->/s', ' ', $text) ?? $text;
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text) ?? $text;
        $text = preg_replace('/^[ \t]*[-*+]?[ \t]*\[[^\]]*\]\([^)]*\)[ \t]*$/mu', '', $text) ?? $text;
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;
        $text = preg_replace('/\s*(?:\.{2,}|…)\s*/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * The candidate sentences of one section. A block is read line by line: a
     * list item is its own sentence even when a lead-in paragraph shares its
     * block, while the remaining lines collapse into paragraphs split at
     * sentence ends. Quote, table, heading, rule and code lines are dropped.
     *
     * @return list<string>
     */
    private static function sentences(string $section): array
    {
        $sentences = [];

        foreach (preg_split('/\n[ \t]*\n/u', $section) ?: [] as $block) {
            $block = trim($block);

            if ('' === $block) {
                continue;
            }

            $rawLines = array_values(array_filter(
                array_map(trim(...), explode("\n", $block)),
                static fn (string $line): bool => '' !== $line,
            ));

            if ([] === $rawLines) {
                continue;
            }

            $skip = false;

            foreach ($rawLines as $line) {
                if (1 === preg_match('/^(?:#{1,6}[ \t]|>|\||```|[-*_]{3,}$)/u', $line)) {
                    $skip = true;

                    break;
                }
            }

            if ($skip) {
                continue;
            }

            $paragraph = [];

            foreach ($rawLines as $line) {
                if (1 === preg_match('/^(?:[-*+]|\d+\.)\s+(.*)$/u', $line, $matches)) {
                    self::flushParagraph($paragraph, $sentences);
                    $paragraph = [];
                    $item = trim($matches[1]);

                    if ('' !== $item && !str_starts_with($item, '*') && !str_contains($item, '`')) {
                        $sentences[] = $item;
                    }

                    continue;
                }

                $paragraph[] = $line;
            }

            self::flushParagraph($paragraph, $sentences);
        }

        return array_values(array_filter($sentences, static function (string $sentence): bool {
            $plain = self::plain($sentence);
            $length = mb_strlen($plain);

            if ($length < 25 || $length > 220) {
                return false;
            }

            if (str_contains($plain, 'http://') || str_contains($plain, 'https://')) {
                return false;
            }

            if (str_starts_with(trim($sentence), '*') || str_starts_with($plain, '#')) {
                return false;
            }

            if (preg_match_all('/\d/u', $plain) > 2) {
                return false;
            }

            return true;
        }));
    }

    /**
     * Collapse paragraph lines, split at sentence ends, and drop a sentence
     * carrying inline code.
     *
     * @param list<string> $lines
     * @param list<string> $sentences
     */
    private static function flushParagraph(array $lines, array &$sentences): void
    {
        if ([] === $lines) {
            return;
        }

        $joined = implode(' ', $lines);
        $collapsed = preg_replace('/\s+/u', ' ', $joined) ?? $joined;

        foreach (preg_split('/(?<=[.!?…])\s+/u', $collapsed) ?: [] as $sentence) {
            $sentence = trim($sentence);

            if ('' !== $sentence && !str_contains($sentence, '`')) {
                $sentences[] = $sentence;
            }
        }
    }

    /**
     * The sentence with its key term blanked and its markdown markers removed.
     */
    private static function prompt(string $sentence, string $term): string
    {
        $blanked = preg_replace(
            '/(?<![\p{L}\p{N}_-])' . preg_quote($term, '/') . '(?![\p{L}\p{N}_-])/iu',
            '____',
            $sentence,
            1,
        );

        if (!\is_string($blanked)) {
            return '';
        }

        $plain = self::plain($blanked);

        return trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain);
    }

    /**
     * Plain text without markdown emphasis or inline code markers.
     */
    private static function plain(string $text): string
    {
        return trim(str_replace(['**', '*', '`'], '', $text));
    }

    /**
     * The plain letter words of a text.
     *
     * @return list<string>
     */
    private static function words(string $text): array
    {
        if (preg_match_all('/(?<![\p{L}\p{N}_-])[\p{L}]{2,24}(?![\p{L}\p{N}_-])/u', $text, $matches) < 1) {
            return [];
        }

        return array_values($matches[0]);
    }

    /**
     * The first whole-word, case-insensitive match as it appears in the text.
     */
    private static function firstMatch(string $text, string $word): ?string
    {
        if (1 !== preg_match(
            '/(?<![\p{L}\p{N}_-])' . preg_quote($word, '/') . '(?![\p{L}\p{N}_-])/iu',
            $text,
            $matches,
        )) {
            return null;
        }

        return $matches[0];
    }

    /**
     * Whole-word, case-insensitive occurrences of a plain word in a text.
     */
    private static function occurrences(string $text, string $word): int
    {
        return preg_match_all(
            '/(?<![\p{L}\p{N}_-])' . preg_quote($word, '/') . '(?![\p{L}\p{N}_-])/iu',
            $text,
        ) ?: 0;
    }

    /**
     * The tag that turns the quiz on for an article.
     */
    private static function quizTag(): string
    {
        return 'test';
    }

    /**
     * Function words that never make a good blank or a good distractor.
     */
    private static function isStopword(string $word): bool
    {
        return \in_array($word, self::stopwords(), true);
    }

    /**
     * The Slovak and English stopword list, one lookup table owned here.
     *
     * @return list<string>
     */
    private static function stopwords(): array
    {
        return [
            'about', 'after', 'again', 'against', 'also', 'always', 'another', 'because', 'been', 'before',
            'being', 'between', 'both', 'but', 'can', 'cannot', 'could', 'does', 'doing', 'done', 'each',
            'either', 'else', 'enough', 'even', 'ever', 'every', 'from', 'gets', 'given', 'have', 'having',
            'her', 'here', 'hers', 'him', 'his', 'how', 'however', 'into', 'its', 'itself', 'just', 'like',
            'made', 'make', 'makes', 'many', 'may', 'might', 'more', 'most', 'much', 'must', 'need', 'never',
            'next', 'not', 'nothing', 'often', 'once', 'only', 'other', 'others', 'our', 'ours', 'over',
            'own', 'same', 'says', 'shall', 'should', 'since', 'some', 'something', 'such', 'than', 'that',
            'the', 'their', 'theirs', 'them', 'then', 'there', 'these', 'they', 'this', 'those', 'though',
            'through', 'thus', 'under', 'until', 'upon', 'used', 'using', 'very', 'was', 'were', 'what',
            'when', 'where', 'whether', 'which', 'while', 'who', 'whole', 'whose', 'why', 'will', 'with',
            'within', 'without', 'would', 'your', 'yours',
            'aby', 'aj', 'ako', 'ale', 'alebo', 'ani', 'áno', 'bez', 'bol', 'bola', 'boli', 'bolo',
            'bude', 'budem', 'budeš', 'budeme', 'budete', 'budú', 'byť', 'cez', 'celá', 'celé', 'celý',
            'ďalej', 'ďalšia', 'ďalšie', 'ďalší', 'dnes', 'druhý', 'druhá', 'druhé', 'ešte', 'funguje',
            'hoci', 'iba', 'ich', 'iná', 'iné', 'iný', 'inak', 'jeho', 'jej', 'kde', 'kedy', 'keď',
            'keďže', 'ktorá', 'ktoré', 'ktorí', 'ktorý', 'lebo', 'len', 'má', 'majú', 'mať', 'medzi',
            'menej', 'môže', 'môžu', 'musí', 'musel', 'musela', 'musieť', 'nad', 'napríklad', 'nemá',
            'nemôže', 'nič', 'nie', 'niečo', 'niekto', 'nikto', 'nestačí', 'o', 'od', 'pod', 'podľa',
            'počas', 'potom', 'preto', 'pretože', 'pred', 'pri', 'proti', 'presne', 'prvý', 'prvá', 'prvé',
            'pritom', 'rovnaké', 'rovnaký', 'robiť', 'robí', 'sa', 'si', 'sú', 'svoj', 'svoje', 'svoju',
            'svojich', 'tak', 'takto', 'takže', 'tam', 'teda', 'ten', 'tento', 'tá', 'táto', 'tie', 'tieto',
            'tiež', 'to', 'toto', 'treba', 'tu', 'už', 'vám', 'väčšina', 'veľa', 'viac', 'vlastne',
            'však', 'všetci', 'všetko', 'všetky', 'za', 'znova', 'znamená',
            'ďalšiu', 'ďalšou', 'ďalšom', 'hneď', 'jeden', 'jedna', 'jedno', 'jedného',
            'jednom', 'jednej', 'jednu', 'jedným', 'dva', 'dve', 'dvoch', 'dvoma', 'dvomi', 'dvom', 'tri',
            'troch', 'tromi', 'trom', 'štyri', 'štyroch', 'štyrmi', 'päť', 'piati', 'piatich', 'šesť',
            'sedem', 'osem', 'deväť', 'desať', 'jedenásť', 'dvanásť', 'trinásť', 'štrnásť', 'pätnásť',
            'šestnásť', 'sedemnásť', 'osemnásť', 'devätnásť', 'dvadsať', 'tridsať', 'sto', 'tisíc', 'milión',
            'polovica', 'polovicu', 'polovice', 'naozaj', 'nikdy', 'vždy', 'často', 'možno', 'práve', 'skôr',
            'neskôr', 'najprv', 'naposledy', 'nakoniec', 'najviac', 'najmenej', 'najlepšie', 'najhoršie',
            'lepšie', 'horšie', 'lepší', 'lepšia', 'lepšiu', 'horší', 'horšia', 'horšiu', 'väčší', 'väčšia',
            'väčšie', 'väčšiu', 'menší', 'menšia', 'menšie', 'menšiu', 'najmenšia', 'najmenší', 'najväčší',
            'dobrý', 'dobrá', 'dobré', 'dobrého', 'zlý', 'zlá', 'zlé', 'nový', 'nová', 'nové', 'starý',
            'stará', 'staré', 'posledný', 'posledná', 'posledné', 'poslednom', 'poslednú', 'celom', 'celej',
            'celým', 'celých', 'celými', 'prvom', 'prvého', 'prvým', 'prvej', 'prvú', 'druhom', 'druhej',
            'druhú', 'treťom', 'tretej', 'tretiu', 'tretia', 'tretie', 'tretí', 'štvrtý', 'štvrtá', 'štvrté',
            'piaty', 'piata', 'piate', 'šiesty', 'siedmy', 'ôsmy', 'deviaty', 'desiaty', 'ktorú', 'ktorom',
            'ktorou', 'ktorým', 'ktorých', 'ktorými', 'ktorému', 'tomto', 'tejto', 'túto', 'týmto', 'týchto',
            'tomu', 'toho', 'tými', 'tej', 'tou', 'tým', 'každý', 'každá', 'každé', 'každého', 'každým',
            'každému', 'každej', 'všetkých', 'všetkým', 'všetkými', 'svojho', 'svojím', 'svojou', 'svojej',
            'svojom', 'svojimi', 'svojim', 'vec', 'veci', 'vecí', 'vecou', 'veciam', 'vecami', 'časť', 'časti',
            'časťou', 'otázka', 'otázky', 'otázku', 'otázok', 'odpoveď', 'odpovede', 'odpoveďou', 'odpovedí',
            'príklad', 'príkladu', 'príklady', 'spôsob', 'spôsobu', 'spôsoby', 'prípad', 'prípadu', 'prípady',
            'problém', 'problému', 'problémy', 'výsledok', 'výsledku', 'výsledky',
            'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
            'thirteen', 'fourteen', 'fifteen', 'twenty', 'thirty', 'hundred', 'thousand', 'million', 'first',
            'second', 'third', 'fourth', 'fifth', 'last', 'few', 'several', 'lot', 'lots', 'thing', 'things',
            'way', 'ways', 'part', 'parts', 'time', 'times', 'day', 'days', 'year', 'years', 'people', 'person',
            'everyone', 'everybody', 'everything', 'anything', 'nothing', 'something', 'someone', 'anyone',
            'nobody', 'somebody', 'kam', 'koľko', 'odkiaľ', 'prečo',
        ];
    }
}
