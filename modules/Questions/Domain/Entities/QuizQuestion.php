<?php

declare(strict_types = 1);

namespace Modules\Questions\Domain\Entities;

/**
 * QuizQuestion: one generated self-check question about an article.
 *
 * The question blanks one key term from an article sentence and offers four
 * options: the term and three other key terms from the same article. The
 * correct position is the index of the right option AFTER the stable option
 * order is applied, so a reader submission needs only the option index and the
 * page carries no answer key before the submit.
 */
final readonly class QuizQuestion
{
    /**
     * @param list<string> $options   four distinct options, one of them correct
     * @param int          $correctIndex position of the correct option in $options
     * @param string|null  $id        stored row id, null for a generated question
     * @param string|null  $editedAt  manual edit marker, null for a generated row
     */
    public function __construct(
        public string $prompt,
        public array $options,
        public int $correctIndex,
        public ?string $id = null,
        public ?string $editedAt = null,
    ) {
    }

    /**
     * The casefolded prompt and correct option fingerprint: the
     * subject-scoped identity used to remember a manually deleted question
     * across automatic syncs. Several terms can share one sentence, so the
     * prompt alone repeats and the correct option belongs to the identity.
     */
    public function fingerprint(): string
    {
        return hash(
            'sha256',
            mb_strtolower(trim($this->prompt)) . '|' . mb_strtolower(trim($this->correctOption())),
        );
    }

    /**
     * Is the chosen option index the correct one?
     */
    public function isCorrect(int $index): bool
    {
        return $index === $this->correctIndex;
    }

    /**
     * The correct option as text.
     */
    public function correctOption(): string
    {
        return $this->options[$this->correctIndex] ?? '';
    }
}
