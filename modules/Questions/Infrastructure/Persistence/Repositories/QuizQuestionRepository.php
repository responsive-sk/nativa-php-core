<?php

declare(strict_types = 1);

namespace Modules\Questions\Infrastructure\Persistence\Repositories;

use Modules\Database\Contracts\ConnectionInterface;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Domain\Entities\QuizQuestion;
use Modules\Questions\Infrastructure\Persistence\Statement;

/**
 * QuizQuestionRepository — SQLite persistence for stored article quizzes.
 *
 * One row per generated question of an article and locale, ordered by
 * `position` (the same 0-based ordinal the quiz form posts as
 * `choice[<ordinal>]`). The subject is the article slug plus the canonical
 * locale; only articles carry a quiz, so the subject type is fixed to
 * `Question::SUBJECT_ARTICLE`.
 *
 * All queries use prepared statements — no string-concatenated SQL. A
 * replacement deletes the subject's rows and inserts the new set inside one
 * transaction, so a render never sees a half-written quiz.
 */
final readonly class QuizQuestionRepository
{
    public function __construct(private ConnectionInterface $connection)
    {
    }

    /**
     * Stored quiz questions for one article and locale, in position order.
     *
     * A row whose options do not decode to four distinct strings, or whose
     * correct index is out of range, is skipped rather than breaking the
     * whole quiz.
     *
     * @return list<QuizQuestion>
     */
    public function findBySubject(string $slug, string $locale): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT prompt, options_json, correct_index FROM quiz_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale'
            . ' ORDER BY position ASC',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);

        $questions = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $question = self::hydrate($row);

            if (null !== $question) {
                $questions[] = $question;
            }
        }

        return $questions;
    }

    /**
     * Replace the stored quiz of one subject inside one transaction.
     *
     * @param list<QuizQuestion> $questions
     */
    public function replaceForSubject(string $slug, string $locale, array $questions, string $sourceHash): void
    {
        $this->connection->transaction(function () use ($slug, $locale, $questions, $sourceHash): void {
            $this->deleteForSubject($slug, $locale);

            $insert = Statement::prepare($this->connection,
                'INSERT INTO quiz_questions'
                . ' (id, subject_type, subject_slug, locale, position, prompt, options_json, correct_index, source_hash)'
                . ' VALUES (:id, :type, :slug, :locale, :position, :prompt, :options, :correct, :hash)',
            );

            foreach ($questions as $position => $question) {
                $encoded = json_encode($question->options, JSON_UNESCAPED_UNICODE);

                if (!is_string($encoded)) {
                    throw new \RuntimeException('The stored quiz options could not be encoded.');
                }

                $insert->execute([
                    'id'       => bin2hex(random_bytes(16)),
                    'type'     => Question::SUBJECT_ARTICLE,
                    'slug'     => $slug,
                    'locale'   => $locale,
                    'position' => $position,
                    'prompt'   => $question->prompt,
                    'options'  => $encoded,
                    'correct'  => $question->correctIndex,
                    'hash'     => $sourceHash,
                ]);
            }
        });
    }

    /**
     * Remove every stored quiz question of one subject. Returns the count.
     */
    public function deleteForSubject(string $slug, string $locale): int
    {
        $stmt = Statement::prepare($this->connection,
            'DELETE FROM quiz_questions WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);

        return $stmt->rowCount();
    }

    /**
     * The stored source hash for one subject, or null when it has no rows.
     */
    public function sourceHashForSubject(string $slug, string $locale): ?string
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT source_hash FROM quiz_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale LIMIT 1',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);
        $value = $stmt->fetchColumn();

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * Stored quizzes grouped by subject with their counts and metadata.
     *
     * @return list<array{slug: string, locale: string, count: int, source_hash: string, generated_at: string}>
     */
    public function groups(): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT subject_slug, locale, COUNT(*) AS question_count,'
            . ' MAX(source_hash) AS source_hash, MAX(generated_at) AS generated_at'
            . ' FROM quiz_questions WHERE subject_type = :type'
            . ' GROUP BY subject_slug, locale ORDER BY subject_slug ASC, locale ASC',
        );
        $stmt->execute(['type' => Question::SUBJECT_ARTICLE]);

        $groups = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $slug = $row['subject_slug'] ?? null;
            $locale = $row['locale'] ?? null;
            $count = $row['question_count'] ?? null;
            $hash = $row['source_hash'] ?? null;
            $generatedAt = $row['generated_at'] ?? null;

            if (!is_string($slug) || !is_string($locale) || !is_numeric($count)
                || !is_string($hash) || !is_string($generatedAt)) {
                continue;
            }

            $groups[] = [
                'slug'         => $slug,
                'locale'       => $locale,
                'count'        => (int) $count,
                'source_hash'  => $hash,
                'generated_at' => $generatedAt,
            ];
        }

        return $groups;
    }

    /**
     * Every stored subject pair, for pruning.
     *
     * @return list<array{slug: string, locale: string}>
     */
    public function subjects(): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT DISTINCT subject_slug, locale FROM quiz_questions'
            . ' WHERE subject_type = :type ORDER BY subject_slug ASC, locale ASC',
        );
        $stmt->execute(['type' => Question::SUBJECT_ARTICLE]);

        $subjects = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $slug = $row['subject_slug'] ?? null;
            $locale = $row['locale'] ?? null;

            if (!is_string($slug) || !is_string($locale)) {
                continue;
            }

            $subjects[] = ['slug' => $slug, 'locale' => $locale];
        }

        return $subjects;
    }

    /**
     * How many stored quiz questions exist across every subject.
     */
    public function countAll(): int
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT COUNT(*) FROM quiz_questions WHERE subject_type = :type',
        );
        $stmt->execute(['type' => Question::SUBJECT_ARTICLE]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<mixed> $row
     */
    private static function hydrate(array $row): ?QuizQuestion
    {
        $prompt = $row['prompt'] ?? null;
        $optionsJson = $row['options_json'] ?? null;
        $correctIndex = $row['correct_index'] ?? null;

        if (!is_string($prompt) || !is_string($optionsJson) || !is_numeric($correctIndex)) {
            return null;
        }

        try {
            $decoded = json_decode($optionsJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!is_array($decoded) || !array_is_list($decoded) || 4 !== \count($decoded)) {
            return null;
        }

        $options = [];

        foreach ($decoded as $option) {
            if (!is_string($option)) {
                return null;
            }

            $options[] = $option;
        }

        if (array_unique($options) !== $options) {
            return null;
        }

        $index = (int) $correctIndex;

        if ($index < 0 || $index > 3) {
            return null;
        }

        return new QuizQuestion($prompt, $options, $index);
    }
}
