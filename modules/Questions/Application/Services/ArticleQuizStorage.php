<?php

declare(strict_types = 1);

namespace Modules\Questions\Application\Services;

use Modules\Blog\Application\BlogServices;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Questions\Domain\Entities\QuizQuestion;
use Modules\Questions\Infrastructure\Persistence\Repositories\QuizQuestionRepository;

/**
 * ArticleQuizStorage — owns the stored article quiz rows.
 *
 * The generator stays a pure function of the article body. This service runs
 * it during an explicit sync and writes the result through the module's
 * repository into questions.db. The public renderer and the check action
 * read the stored rows, so the database and the Mark inbox show exactly the
 * quiz a reader sees.
 *
 * The tag gate (`test`) is owned by ArticleQuizGenerator::appliesTo(), and
 * the published gate is owned by BlogCrudService::isPublished(); this service
 * asks both instead of copying their rules. A repository failure (for example
 * a missing quiz_questions table before the migration ran) is caught on the
 * display path and yields no quiz instead of a 500.
 */
final readonly class ArticleQuizStorage
{
    public function __construct(
        private ArticleQuizGenerator $generator,
        private QuizQuestionRepository $repository,
    ) {
    }

    /**
     * Store the quiz of one article and locale. Returns the stored count.
     *
     * A missing article, a tags list that fails the quiz gate, or a body with
     * no question removes the subject's rows. When not forced, an unchanged
     * source hash and count keep the stored rows untouched.
     */
    public function sync(string $slug, string $locale, bool $force = false): int
    {
        $article = BlogServices::crud()->find($slug, $locale);

        if (null === $article) {
            $this->repository->deleteForSubject($slug, $locale);

            return 0;
        }

        $tags = $article['meta']['tags'] ?? [];

        if (!\is_array($tags) || !$this->generator->appliesTo($tags)) {
            $this->repository->deleteForSubject($slug, $locale);

            return 0;
        }

        $body = $article['body'];
        $questions = $this->generator->generate($body, $slug, $locale);

        if ([] === $questions) {
            $this->repository->deleteForSubject($slug, $locale);

            return 0;
        }

        $sourceHash = $this->generator->sourceHash($body);
        $stored = $this->repository->findBySubject($slug, $locale);

        if (!$force
            && $this->repository->sourceHashForSubject($slug, $locale) === $sourceHash
            && \count($stored) === $this->mergedCount(
                $stored,
                $questions,
                $this->repository->suppressedFingerprints($slug, $locale),
            )) {
            return \count($stored);
        }

        if ($force) {
            $this->repository->replaceForSubject($slug, $locale, $questions, $sourceHash);
        } else {
            $this->repository->mergeForSubject($slug, $locale, $questions, $sourceHash);
        }

        return \count($this->repository->findBySubject($slug, $locale));
    }

    /**
     * The row count a non-forced merge would leave: kept edited rows plus
     * generated questions that are neither kept duplicates nor remembered
     * deletions.
     *
     * @param list<QuizQuestion> $stored
     * @param list<QuizQuestion> $questions
     * @param array<string, true> $suppressed
     */
    private function mergedCount(array $stored, array $questions, array $suppressed): int
    {
        $keptPrompts = [];
        $kept = 0;

        foreach ($stored as $row) {
            if (null === $row->editedAt) {
                continue;
            }

            $kept++;
            $keptPrompts[mb_strtolower(trim($row->prompt))] = true;
        }

        $generated = 0;

        foreach ($questions as $question) {
            if (isset($keptPrompts[mb_strtolower(trim($question->prompt))])
                || isset($suppressed[$question->fingerprint()])) {
                continue;
            }

            $generated++;
        }

        return $kept + $generated;
    }

    /**
     * Sync every article in every locale and prune stored subjects that no
     * longer answer a quiz.
     *
     * @return array{articles: int, questions: int}
     */
    public function syncAll(): array
    {
        $articles = 0;
        $questions = 0;
        $visited = [];

        foreach (ContentLocaleServices::mapper()->locales() as $locale) {
            foreach (BlogServices::crud()->list($locale) as $row) {
                $slug = $row['slug'];
                $visited[$slug . "\0" . $locale] = true;

                $count = $this->sync($slug, $locale);

                if ($count > 0) {
                    $articles++;
                    $questions += $count;
                }
            }
        }

        foreach ($this->repository->subjects() as $subject) {
            if (isset($visited[$subject['slug'] . "\0" . $subject['locale']])) {
                continue;
            }

            $this->repository->deleteForSubject($subject['slug'], $subject['locale']);
        }

        return ['articles' => $articles, 'questions' => $questions];
    }

    /**
     * Delete the stored quiz of one subject.
     */
    public function delete(string $slug, string $locale): int
    {
        return $this->repository->deleteForSubject($slug, $locale);
    }

    /**
     * The stored quiz a reader may see: only a published article tagged `test`
     * with stored rows. A missing table or repository failure yields no quiz.
     *
     * @return list<QuizQuestion>
     */
    public function questionsForDisplay(string $slug, string $locale): array
    {
        try {
            $crud = BlogServices::crud();

            if (!$crud->isPublished($slug, $locale)) {
                return [];
            }

            $article = $crud->find($slug, $locale);

            if (null === $article) {
                return [];
            }

            $tags = $article['meta']['tags'] ?? [];

            if (!\is_array($tags) || !$this->generator->appliesTo($tags)) {
                return [];
            }

            return $this->repository->findBySubject($slug, $locale);
        } catch (\Throwable $e) {
            error_log('[questions] quiz display failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Is the stored quiz stale against the article's current body or tags?
     * A missing or untagged article is stale; so is a changed body hash.
     */
    public function isStale(string $slug, string $locale, string $sourceHash): bool
    {
        try {
            $article = BlogServices::crud()->find($slug, $locale);

            if (null === $article) {
                return true;
            }

            $tags = $article['meta']['tags'] ?? [];

            if (!\is_array($tags) || !$this->generator->appliesTo($tags)) {
                return true;
            }

            return $this->generator->sourceHash($article['body']) !== $sourceHash;
        } catch (\Throwable $e) {
            error_log('[questions] quiz stale check failed: ' . $e->getMessage());

            return true;
        }
    }
}
