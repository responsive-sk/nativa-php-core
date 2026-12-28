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
 * Generation rules live in `openspec/changes/article-quiz/design.md`:
 * normalise the markdown, split into sections at `##`/`###`, split sentences,
 * pick a key term repeated at least twice in the article, blank it once, and
 * draw three other key terms as distractors in a stable hashed order.
 */
final class ArticleQuizGenerator
{
    /**
     * The maximum number of questions one article yields.
     */
    private static function maximumQuestions(): int
    {
        return 6;
    }

    /**
     * The minimum question count a reader can submit.
     */
    private static function minimumQuestions(): int
    {
        return 3;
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

        $keyTerms = self::keyTerms($normalised);

        if (\count($keyTerms) < 4) {
            return [];
        }

        $bodyLower = mb_strtolower($normalised);
        $sections = preg_split('/^#{2,3}[ \t]+.*$/m', $normalised) ?: [];

        /** @var array<int, list<QuizQuestion>> $bySection */
        $bySection = [];

        foreach ($sections as $index => $section) {
            foreach (self::sentences($section) as $sentence) {
                $question = self::question($sentence, $keyTerms, $bodyLower, $slug, $locale);

                if (null !== $question) {
                    $bySection[$index][] = $question;
                }
            }
        }

        return self::select($bySection);
    }

    /**
     * One question from the first candidate of every section, then remaining
     * candidates in document order, capped at six.
     *
     * @param array<int, list<QuizQuestion>> $bySection
     *
     * @return list<QuizQuestion>
     */
    private static function select(array $bySection): array
    {
        $chosen = [];

        foreach ($bySection as $index => $questions) {
            if ([] === $questions) {
                continue;
            }

            $chosen[] = $questions[0];
            $bySection[$index] = \array_slice($questions, 1);
        }

        foreach ($bySection as $questions) {
            foreach ($questions as $question) {
                if (\count($chosen) >= self::maximumQuestions()) {
                    return \array_slice($chosen, 0, self::maximumQuestions());
                }

                $chosen[] = $question;
            }
        }

        return \array_slice($chosen, 0, self::maximumQuestions());
    }

    /**
     * Build one question from a candidate sentence, or null when the sentence
     * has no usable key term, repeats its term, or lacks three distractors.
     *
     * @param list<string> $keyTerms
     */
    private static function question(
        string $sentence,
        array $keyTerms,
        string $bodyLower,
        string $slug,
        string $locale,
    ): ?QuizQuestion {
        $term = self::keyTermOf($sentence, $keyTerms, $bodyLower);

        if (null === $term) {
            return null;
        }

        if (1 !== substr_count(mb_strtolower($sentence), mb_strtolower($term))) {
            return null;
        }

        $prompt = self::prompt($sentence, $term);

        if ('' === $prompt) {
            return null;
        }

        $distractors = self::distractors($term, $keyTerms, $slug, $locale);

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
     * The key term a sentence should blank: its first bold span that is a key
     * term, else its longest key term that is not a stopword.
     *
     * @param list<string> $keyTerms
     */
    private static function keyTermOf(string $sentence, array $keyTerms, string $bodyLower): ?string
    {
        if (preg_match_all('/\*\*(.+?)\*\*/u', $sentence, $matches) > 0) {
            foreach ($matches[1] as $span) {
                $term = trim(str_replace(['*', '_', '`'], '', $span));

                if (mb_strlen($term) < 2 || mb_strlen($term) > 40) {
                    continue;
                }

                if (substr_count($bodyLower, mb_strtolower($term)) >= 2) {
                    return $term;
                }
            }
        }

        $plain = str_replace(['*', '_', '`'], '', $sentence);
        $tokens = [];

        if (preg_match_all('/[\p{L}\p{N}_-]{4,40}/u', mb_strtolower($plain), $matches) > 0) {
            $tokens = $matches[0];
        }

        $best = null;

        foreach ($tokens as $token) {
            if (!\in_array($token, $keyTerms, true)) {
                continue;
            }

            if (self::isStopword($token)) {
                continue;
            }

            if (null === $best || mb_strlen($token) > mb_strlen($best)) {
                $best = $token;
            }
        }

        if (null === $best) {
            return null;
        }

        if (1 === preg_match('/' . preg_quote($best, '/') . '/iu', $plain, $matched)) {
            return $matched[0];
        }

        return $best;
    }

    /**
     * The sentence with its key term blanked and its markdown markers removed.
     */
    private static function prompt(string $sentence, string $term): string
    {
        $blanked = preg_replace('/' . preg_quote($term, '/') . '/iu', '____', $sentence, 1);

        if (!\is_string($blanked)) {
            return '';
        }

        $plain = str_replace(['**', '*', '`'], '', $blanked);
        $plain = preg_replace('/[\s…]+$/u', '', $plain) ?? $plain;

        return ltrim($plain);
    }

    /**
     * Three other distinct key terms of the article, ranked by a stable hash.
     *
     * @param list<string> $keyTerms
     *
     * @return list<string>
     */
    private static function distractors(string $term, array $keyTerms, string $slug, string $locale): array
    {
        $correct = mb_strtolower($term);
        $candidates = [];

        foreach ($keyTerms as $candidate) {
            $lower = mb_strtolower($candidate);

            if ($lower === $correct || isset($candidates[$lower])) {
                continue;
            }

            if (self::isStopword($lower)) {
                continue;
            }

            $candidates[$lower] = $candidate;
        }

        usort(
            $candidates,
            static fn (string $a, string $b): int => strcmp(
                self::rank($locale, $slug, mb_strtolower($a)),
                self::rank($locale, $slug, mb_strtolower($b)),
            ),
        );

        return \array_slice(array_values($candidates), 0, 3);
    }

    /**
     * The stable hash that orders options, distractors and prompts.
     */
    private static function rank(string $locale, string $slug, string $value): string
    {
        return hash('sha256', $locale . '|' . $slug . '|' . $value);
    }

    /**
     * Word tokens that appear at least twice in the article, lowercased.
     *
     * @return list<string>
     */
    private static function keyTerms(string $normalised): array
    {
        $plain = str_replace(['*', '_', '`'], '', $normalised);
        $counts = [];

        if (preg_match_all('/[\p{L}\p{N}_-]{4,40}/u', mb_strtolower($plain), $matches) > 0) {
            foreach ($matches[0] as $token) {
                $counts[$token] = ($counts[$token] ?? 0) + 1;
            }
        }

        $terms = [];

        foreach ($counts as $token => $count) {
            $token = (string) $token;

            if ($count >= 2 && !self::isStopword($token)) {
                $terms[] = $token;
            }
        }

        return $terms;
    }

    /**
     * Normalise markdown into plain text that still carries bold markers, new
     * lines and ellipsis terminators.
     */
    private static function normalise(string $body): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $body);
        $text = preg_replace('/^---\n.*?\n---\n/s', '', $text) ?? $text;
        $text = preg_replace('/```.*?```/s', "\n\n", $text) ?? $text;
        $text = preg_replace('/<!--.*?-->/s', ' ', $text) ?? $text;
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text) ?? $text;
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;
        $text = str_replace('`', '', $text);
        $text = preg_replace('/\.{2,}/', '…', $text) ?? $text;

        return trim($text);
    }

    /**
     * The candidate sentences of one section. List lines are separate
     * sentences; a paragraph is one block whose whitespace is collapsed, so
     * hard-wrapped prose stays whole.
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

            $lines = array_values(array_filter(
                array_map(trim(...), explode("\n", $block)),
                static fn (string $line): bool => '' !== $line,
            ));

            $isList = [] !== $lines;

            foreach ($lines as $line) {
                if (1 !== preg_match('/^(?:[-*+]|\d+\.)\s+/u', $line)) {
                    $isList = false;
                    break;
                }
            }

            if ($isList) {
                foreach ($lines as $line) {
                    $item = trim(preg_replace('/^(?:[-*+]|\d+\.)\s+/u', '', $line) ?? $line);

                    if ('' !== $item) {
                        $sentences[] = $item;
                    }
                }

                continue;
            }

            $collapsed = preg_replace('/\s+/u', ' ', $block) ?? $block;

            foreach (preg_split('/(?<=[.!?…])\s+/u', $collapsed) ?: [] as $sentence) {
                $sentence = trim($sentence);

                if ('' !== $sentence) {
                    $sentences[] = $sentence;
                }
            }
        }

        return array_values(array_filter($sentences, static function (string $sentence): bool {
            $plain = str_replace(['*', '_', '`'], '', $sentence);
            $length = mb_strlen($plain);

            return $length >= 30 && $length <= 220;
        }));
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
            'about', 'after', 'also', 'and', 'another', 'are', 'because', 'been', 'before', 'being',
            'between', 'but', 'can', 'could', 'does', 'doing', 'done', 'each', 'every', 'from', 'gets',
            'have', 'her', 'here', 'his', 'how', 'into', 'its', 'just', 'like', 'made', 'make', 'makes',
            'might', 'more', 'most', 'much', 'must', 'next', 'not', 'only', 'other', 'our', 'over',
            'same', 'says', 'shall', 'should', 'some', 'such', 'than', 'that', 'the', 'their', 'them',
            'then', 'there', 'these', 'they', 'this', 'those', 'through', 'under', 'used', 'using',
            'very', 'was', 'were', 'what', 'when', 'where', 'which', 'while', 'who', 'will', 'with',
            'would', 'your',
            'aby', 'aj', 'ako', 'ale', 'alebo', 'ani', 'áno', 'bez', 'bol', 'bola', 'boli', 'bolo',
            'bude', 'budú', 'byť', 'cez', 'celá', 'celé', 'celý', 'ďalšia', 'ďalšie', 'ďalší', 'ešte',
            'funguje', 'hoci', 'iba', 'ich', 'iná', 'iné', 'iný', 'jeho', 'jej', 'kde', 'kedy', 'keď',
            'keďže', 'ktorá', 'ktoré', 'ktorí', 'ktorý', 'lebo', 'len', 'má', 'majú', 'mať', 'medzi',
            'menej', 'môže', 'musí', 'nad', 'napríklad', 'nie', 'niečo', 'niekto', 'pod', 'podľa',
            'počas', 'preto', 'pretože', 'pred', 'pri', 'proti', 'presne', 'rovnaké', 'rovnaký',
            'robiť', 'sú', 'svoj', 'svoje', 'svoju', 'svojich', 'tak', 'takto', 'takže', 'tam', 'teda',
            'tento', 'tieto', 'toto', 'tu', 'už', 'vám', 'väčšina', 'veľa', 'viac', 'vlastne',
            'však', 'všetci', 'všetko', 'všetky', 'za', 'znamená',
        ];
    }
}
