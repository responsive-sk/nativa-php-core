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
            'SELECT id, prompt, options_json, correct_index, edited_at FROM quiz_questions'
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
     * One stored question of a subject by its row id, or null when the id
     * does not belong to that subject pair.
     */
    public function findQuestionForSubject(string $slug, string $locale, string $id): ?QuizQuestion
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT id, prompt, options_json, correct_index, edited_at FROM quiz_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale AND id = :id LIMIT 1',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
            'id'     => $id,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    /**
     * Update one stored question in place and set its manual-edit marker.
     * Position, source hash and generation time stay unchanged. The first
     * edit stores the fingerprint of the generated question the row replaced
     * in `origin_fingerprint`, so a later merge skips exactly that generated
     * question and keeps its siblings that share the prompt.
     */
    public function updateQuestionForSubject(
        string $slug,
        string $locale,
        string $id,
        QuizQuestion $question,
    ): bool {
        $updated = false;

        $this->connection->transaction(function () use ($slug, $locale, $id, $question, &$updated): void {
            $existing = $this->findQuestionForSubject($slug, $locale, $id);

            if (null === $existing) {
                return;
            }

            $origin = $this->originFingerprintForSubject($slug, $locale, $id) ?? $existing->fingerprint();

            $stmt = Statement::prepare($this->connection,
                'UPDATE quiz_questions SET prompt = :prompt, options_json = :options,'
                . ' correct_index = :correct, edited_at = CURRENT_TIMESTAMP, origin_fingerprint = :origin'
                . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale AND id = :id',
            );
            $stmt->execute([
                'prompt'  => $question->prompt,
                'options' => self::encodeOptions($question->options),
                'correct' => $question->correctIndex,
                'origin'  => $origin,
                'type'    => Question::SUBJECT_ARTICLE,
                'slug'    => $slug,
                'locale'  => $locale,
                'id'      => $id,
            ]);
            $updated = $stmt->rowCount() > 0;
        });

        return $updated;
    }

    /**
     * Delete one stored question and renumber the remaining positions without
     * a gap. Returns false when the id is not part of that subject pair.
     *
     * The deleted prompt is remembered for the subject so an automatic sync
     * does not generate it again. Deleting the last remaining question clears
     * the memory instead, so a later sync rebuilds the whole quiz.
     */
    public function deleteQuestionForSubject(string $slug, string $locale, string $id): bool
    {
        $deleted = false;

        $this->connection->transaction(function () use ($slug, $locale, $id, &$deleted): void {
            $question = $this->findQuestionForSubject($slug, $locale, $id);

            if (null === $question) {
                return;
            }

            $delete = Statement::prepare($this->connection,
                'DELETE FROM quiz_questions'
                . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale AND id = :id',
            );
            $delete->execute([
                'type'   => Question::SUBJECT_ARTICLE,
                'slug'   => $slug,
                'locale' => $locale,
                'id'     => $id,
            ]);

            if (0 === $delete->rowCount()) {
                return;
            }

            $deleted = true;
            $select = Statement::prepare($this->connection,
                'SELECT id FROM quiz_questions'
                . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale'
                . ' ORDER BY position ASC',
            );
            $select->execute([
                'type'   => Question::SUBJECT_ARTICLE,
                'slug'   => $slug,
                'locale' => $locale,
            ]);
            $remaining = [];

            foreach ($select->fetchAll() as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $rowId = $row['id'] ?? null;

                if (!is_string($rowId)) {
                    continue;
                }

                $remaining[] = $rowId;
            }

            if ([] === $remaining) {
                $this->clearSuppressedFingerprints($slug, $locale);
            } else {
                $this->recordSuppressedQuestion($slug, $locale, $question);
            }

            $update = Statement::prepare($this->connection,
                'UPDATE quiz_questions SET position = :position WHERE id = :id',
            );

            foreach ($remaining as $position => $rowId) {
                $update->execute(['position' => $position, 'id' => $rowId]);
            }
        });

        return $deleted;
    }

    /**
     * Replace the generated rows of one subject while keeping manually edited
     * rows ahead of them. A generated question whose fingerprint matches a
     * kept row's origin or current fingerprint is skipped; generated siblings
     * that share the prompt but differ in the correct option stay. Every row
     * receives the new source hash.
     *
     * @param list<QuizQuestion> $questions
     */
    public function mergeForSubject(string $slug, string $locale, array $questions, string $sourceHash): void
    {
        $this->connection->transaction(function () use ($slug, $locale, $questions, $sourceHash): void {
            $kept = $this->editedRows($slug, $locale);
            $suppressed = $this->suppressedFingerprints($slug, $locale);
            $this->deleteRowsForSubject($slug, $locale);

            $insert = Statement::prepare($this->connection,
                'INSERT INTO quiz_questions'
                . ' (id, subject_type, subject_slug, locale, position, prompt, options_json, correct_index, source_hash, edited_at)'
                . ' VALUES (:id, :type, :slug, :locale, :position, :prompt, :options, :correct, :hash, :edited_at)',
            );
            $position = 0;
            $keptFingerprints = [];

            foreach ($kept as $row) {
                if (is_string($row['fingerprint'])) {
                    $keptFingerprints[$row['fingerprint']] = true;
                }
                $insert->execute([
                    'id'        => $row['id'],
                    'type'      => Question::SUBJECT_ARTICLE,
                    'slug'      => $slug,
                    'locale'    => $locale,
                    'position'  => $position,
                    'prompt'    => $row['prompt'],
                    'options'   => $row['options_json'],
                    'correct'   => $row['correct_index'],
                    'hash'      => $sourceHash,
                    'edited_at' => $row['edited_at'],
                ]);
                $position++;
            }

            foreach ($questions as $question) {
                $fingerprint = $question->fingerprint();

                if (isset($keptFingerprints[$fingerprint])
                    || isset($suppressed[$fingerprint])) {
                    continue;
                }

                $insert->execute([
                    'id'        => bin2hex(random_bytes(16)),
                    'type'      => Question::SUBJECT_ARTICLE,
                    'slug'      => $slug,
                    'locale'    => $locale,
                    'position'  => $position,
                    'prompt'    => $question->prompt,
                    'options'   => self::encodeOptions($question->options),
                    'correct'   => $question->correctIndex,
                    'hash'      => $sourceHash,
                    'edited_at' => null,
                ]);
                $position++;
            }
        });
    }

    /**
     * Replace the stored quiz of one subject inside one transaction.
     *
     * @param list<QuizQuestion> $questions
     */
    public function replaceForSubject(string $slug, string $locale, array $questions, string $sourceHash): void
    {
        $this->connection->transaction(function () use ($slug, $locale, $questions, $sourceHash): void {
            $this->deleteRowsForSubject($slug, $locale);
            $this->clearSuppressedFingerprints($slug, $locale);

            $insert = Statement::prepare($this->connection,
                'INSERT INTO quiz_questions'
                . ' (id, subject_type, subject_slug, locale, position, prompt, options_json, correct_index, source_hash)'
                . ' VALUES (:id, :type, :slug, :locale, :position, :prompt, :options, :correct, :hash)',
            );

            foreach ($questions as $position => $question) {
                $insert->execute([
                    'id'       => bin2hex(random_bytes(16)),
                    'type'     => Question::SUBJECT_ARTICLE,
                    'slug'     => $slug,
                    'locale'   => $locale,
                    'position' => $position,
                    'prompt'   => $question->prompt,
                    'options'  => self::encodeOptions($question->options),
                    'correct'  => $question->correctIndex,
                    'hash'     => $sourceHash,
                ]);
            }
        });
    }

    /**
     * Manually edited rows of one subject in position order, each with the
     * fingerprint of the generated question it replaced or, for a row edited
     * before the origin column existed, its current fingerprint.
     *
     * @return list<array{id: string, prompt: string, options_json: string, correct_index: int, edited_at: string, fingerprint: ?string}>
     */
    private function editedRows(string $slug, string $locale): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT id, prompt, options_json, correct_index, edited_at, origin_fingerprint FROM quiz_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale'
            . ' AND edited_at IS NOT NULL ORDER BY position ASC',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);
        $rows = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            $prompt = $row['prompt'] ?? null;
            $options = $row['options_json'] ?? null;
            $correct = $row['correct_index'] ?? null;
            $editedAt = $row['edited_at'] ?? null;
            $origin = $row['origin_fingerprint'] ?? null;

            if (!is_string($id) || !is_string($prompt) || !is_string($options)
                || !is_numeric($correct) || !is_string($editedAt)) {
                continue;
            }

            $fingerprint = is_string($origin) && '' !== $origin
                ? $origin
                : self::rowFingerprint($prompt, $options, (int) $correct);

            $rows[] = [
                'id'            => $id,
                'prompt'        => $prompt,
                'options_json'  => $options,
                'correct_index' => (int) $correct,
                'edited_at'     => $editedAt,
                'fingerprint'   => $fingerprint,
            ];
        }

        return $rows;
    }

    /**
     * Fingerprint of a stored row from its raw option JSON, or null when the
     * options cannot be decoded.
     */
    private static function rowFingerprint(string $prompt, string $optionsJson, int $correctIndex): ?string
    {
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

        if ($correctIndex < 0 || $correctIndex > 3) {
            return null;
        }

        return (new QuizQuestion($prompt, $options, $correctIndex))->fingerprint();
    }

    /**
     * The stored origin fingerprint of one row, or null when it is absent.
     */
    private function originFingerprintForSubject(string $slug, string $locale, string $id): ?string
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT origin_fingerprint FROM quiz_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale AND id = :id LIMIT 1',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
            'id'     => $id,
        ]);
        $value = $stmt->fetchColumn();

        return is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * Question fingerprints the operator deleted for one subject and that an
     * automatic sync must keep skipping.
     *
     * @return array<string, true>
     */
    public function suppressedFingerprints(string $slug, string $locale): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT question_hash FROM quiz_deleted_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);
        $hashes = [];

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $hash = $row['question_hash'] ?? null;

            if (is_string($hash) && '' !== $hash) {
                $hashes[$hash] = true;
            }
        }

        return $hashes;
    }

    /**
     * Remove every stored quiz question of one subject and its remembered
     * deletions. Returns the removed row count.
     */
    public function deleteForSubject(string $slug, string $locale): int
    {
        $removed = 0;

        $this->connection->transaction(function () use ($slug, $locale, &$removed): void {
            $removed = $this->deleteRowsForSubject($slug, $locale);
            $this->clearSuppressedFingerprints($slug, $locale);
        });

        return $removed;
    }

    /**
     * Remove the subject's quiz rows only. Callers decide whether the
     * remembered deletions stay (automatic merge) or are cleared.
     */
    private function deleteRowsForSubject(string $slug, string $locale): int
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

    private function clearSuppressedFingerprints(string $slug, string $locale): void
    {
        $stmt = Statement::prepare($this->connection,
            'DELETE FROM quiz_deleted_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale',
        );
        $stmt->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
        ]);
    }

    private function recordSuppressedQuestion(string $slug, string $locale, QuizQuestion $question): void
    {
        $hash = $question->fingerprint();

        $delete = Statement::prepare($this->connection,
            'DELETE FROM quiz_deleted_questions'
            . ' WHERE subject_type = :type AND subject_slug = :slug AND locale = :locale AND question_hash = :hash',
        );
        $delete->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
            'hash'   => $hash,
        ]);

        $insert = Statement::prepare($this->connection,
            'INSERT INTO quiz_deleted_questions'
            . ' (subject_type, subject_slug, locale, question_hash)'
            . ' VALUES (:type, :slug, :locale, :hash)',
        );
        $insert->execute([
            'type'   => Question::SUBJECT_ARTICLE,
            'slug'   => $slug,
            'locale' => $locale,
            'hash'   => $hash,
        ]);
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
            . ' SUM(CASE WHEN edited_at IS NOT NULL THEN 1 ELSE 0 END) AS edited_count,'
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
            $editedCount = $row['edited_count'] ?? 0;

            if (!is_string($slug) || !is_string($locale) || !is_numeric($count)
                || !is_string($hash) || !is_string($generatedAt)) {
                continue;
            }

            $groups[] = [
                'slug'         => $slug,
                'locale'       => $locale,
                'count'        => (int) $count,
                'edited_count' => is_numeric($editedCount) ? (int) $editedCount : 0,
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
        $id = $row['id'] ?? null;
        $editedAt = $row['edited_at'] ?? null;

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

        return new QuizQuestion(
            $prompt,
            $options,
            $index,
            is_string($id) ? $id : null,
            is_string($editedAt) ? $editedAt : null,
        );
    }

    /**
     * @param list<string> $options
     */
    private static function encodeOptions(array $options): string
    {
        $encoded = json_encode($options, JSON_UNESCAPED_UNICODE);

        if (!is_string($encoded)) {
            throw new \RuntimeException('The stored quiz options could not be encoded.');
        }

        return $encoded;
    }
}
