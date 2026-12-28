<?php

declare(strict_types = 1);

namespace Modules\Questions\Interfaces\HTTP\Actions;

use Modules\Audit\Interfaces\HTTP\AuditServices;
use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\PageCache\Application\Services\CacheInvalidator;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Domain\Entities\QuizQuestion;

/**
 * GET /mark/questions — the author inbox: reader questions grouped by subject.
 *
 * The inbox is grouped by the DISCRIMINATED SUBJECT (type + slug + locale) and
 * not listed flat, because the whole product is "where did readers stall":
 * a flat list ordered by date answers "what arrived most recently", which is a
 * different question. Counts per group are what an author actually acts on —
 * four questions on one article is a different signal from one question on
 * four articles.
 *
 * Each row exposes approve / reject / delete as inline POST forms carrying the
 * CSRF token. Every one of them is audited (`questions.*`, mirroring
 * `comments.*`) and flushes the page cache, because approving a question
 * publishes it onto the article — a cached article would keep showing the old
 * answer set until the cache happened to expire.
 *
 * There is NO bulk endpoint here. Moderation is per question, deliberately:
 * approving is a judgement about one reader's words, and a bulk path would be
 * an unclassified entity in `MarkRoutePolicy::permissionForEntity()`.
 *
 * The same page carries the Article quizzes section and its actions: Sync all
 * (`mark.questions.quizzes.sync`), Regenerate and Delete
 * (`mark.questions.quizzes.regenerate` / `.delete`) plus per-question Edit and
 * Delete (`mark.questions.quizzes.edit` / `.update` / `.question_delete`).
 * Each action is audited, flushes the page cache and redirects back to the
 * inbox; an invalid slug, locale or question id changes nothing and writes no
 * audit row. The edit form validates one `____`, four distinct options and a
 * correct index from 0 to 3; a manual edit sets `edited_at`, survives an
 * automatic sync and is replaced only by a forced Regenerate.
 */
#[Route(path: '/mark/questions', method: 'GET', name: 'mark.questions')]
#[Route(path: '/mark/questions/{id}/approve', method: 'POST', name: 'mark.questions.approve', handlerMethod: 'approve')]
#[Route(path: '/mark/questions/{id}/reject', method: 'POST', name: 'mark.questions.reject', handlerMethod: 'reject')]
#[Route(path: '/mark/questions/{id}/delete', method: 'POST', name: 'mark.questions.delete', handlerMethod: 'delete')]
#[Route(path: '/mark/questions/quizzes/sync', method: 'POST', name: 'mark.questions.quizzes.sync', handlerMethod: 'syncQuizzes')]
#[Route(path: '/mark/questions/quizzes/{slug}/{locale}/regenerate', method: 'POST', name: 'mark.questions.quizzes.regenerate', handlerMethod: 'regenerateQuiz')]
#[Route(path: '/mark/questions/quizzes/{slug}/{locale}/delete', method: 'POST', name: 'mark.questions.quizzes.delete', handlerMethod: 'deleteQuiz')]
#[Route(path: '/mark/questions/quizzes/{slug}/{locale}/questions/{id}/edit', method: 'GET', name: 'mark.questions.quizzes.edit', handlerMethod: 'editQuizQuestion')]
#[Route(path: '/mark/questions/quizzes/{slug}/{locale}/questions/{id}/edit', method: 'POST', name: 'mark.questions.quizzes.update', handlerMethod: 'updateQuizQuestion')]
#[Route(path: '/mark/questions/quizzes/{slug}/{locale}/questions/{id}/delete', method: 'POST', name: 'mark.questions.quizzes.question_delete', handlerMethod: 'deleteQuizQuestion')]
final class QuestionsAction
{
    use ResolvesRouteUrls;

    /** @var list<string> The statuses the `?status=` filter accepts. */
    private const array STATUSES = [
        Question::STATUS_PENDING,
        Question::STATUS_APPROVED,
        Question::STATUS_REJECTED,
    ];

    public function handle(Request $request): Response
    {
        return Response::html($this->page($request));
    }

    public function approve(Request $request): Response
    {
        $this->moderate($request, 'questions.approve', 'Approved question', static function (string $id): void {
            QuestionsServices::repository()->setStatus($id, Question::STATUS_APPROVED);
        });

        return Response::redirect($this->url('mark.questions'));
    }

    public function reject(Request $request): Response
    {
        $this->moderate($request, 'questions.reject', 'Rejected question', static function (string $id): void {
            QuestionsServices::repository()->setStatus($id, Question::STATUS_REJECTED);
        });

        return Response::redirect($this->url('mark.questions'));
    }

    public function delete(Request $request): Response
    {
        $this->moderate($request, 'questions.delete', 'Deleted question', static function (string $id): void {
            QuestionsServices::repository()->delete($id);
        });

        return Response::redirect($this->url('mark.questions'));
    }

    public function syncQuizzes(Request $request): Response
    {
        $counts = QuestionsServices::quizStorage()->syncAll();

        CacheInvalidator::flush();
        AuditServices::log(
            'questions.quiz_sync',
            'article_quiz:all',
            'Synced article quizzes: ' . $counts['articles'] . ' subjects, ' . $counts['questions'] . ' questions',
            $request->getClientIp(),
        );

        return Response::redirect($this->url('mark.questions'));
    }

    public function regenerateQuiz(Request $request): Response
    {
        $subject = $this->validQuizSubject($request);

        if (null === $subject) {
            return Response::redirect($this->url('mark.questions'));
        }

        $count = QuestionsServices::quizStorage()->sync($subject['slug'], $subject['locale'], true);

        CacheInvalidator::flush();
        AuditServices::log(
            'questions.quiz_regenerate',
            'article_quiz:' . $subject['slug'] . '@' . $subject['locale'],
            'Regenerated article quiz: ' . $count . ' questions',
            $request->getClientIp(),
        );

        return Response::redirect($this->url('mark.questions'));
    }

    public function deleteQuiz(Request $request): Response
    {
        $subject = $this->validQuizSubject($request);

        if (null === $subject) {
            return Response::redirect($this->url('mark.questions'));
        }

        $removed = QuestionsServices::quizStorage()->delete($subject['slug'], $subject['locale']);

        CacheInvalidator::flush();
        AuditServices::log(
            'questions.quiz_delete',
            'article_quiz:' . $subject['slug'] . '@' . $subject['locale'],
            'Deleted article quiz: ' . $removed . ' questions',
            $request->getClientIp(),
        );

        return Response::redirect($this->url('mark.questions'));
    }

    public function editQuizQuestion(Request $request): Response
    {
        $subject = $this->validQuizQuestion($request);

        if (null === $subject) {
            return Response::redirect($this->url('mark.questions'));
        }

        $question = $this->findStoredQuestion($subject);

        if (null === $question) {
            return Response::redirect($this->url('mark.questions'));
        }

        $values = [
            'prompt'  => $question->prompt,
            'options' => $question->options,
            'correct' => (string) $question->correctIndex,
        ];

        return Response::html($this->quizQuestionEditPage($subject, $values, []));
    }

    public function updateQuizQuestion(Request $request): Response
    {
        $subject = $this->validQuizQuestion($request);

        if (null === $subject) {
            return Response::redirect($this->url('mark.questions'));
        }

        if (null === $this->findStoredQuestion($subject)) {
            return Response::redirect($this->url('mark.questions'));
        }

        $input = $this->quizQuestionInput($request);
        $errors = $this->quizQuestionErrors($input);

        if ([] !== $errors) {
            return Response::html($this->quizQuestionEditPage($subject, $input, $errors));
        }

        try {
            $updated = QuestionsServices::quizRepository()->updateQuestionForSubject(
                $subject['slug'],
                $subject['locale'],
                $subject['id'],
                new QuizQuestion($input['prompt'], $input['options'], (int) $input['correct']),
            );
        } catch (\Throwable $e) {
            error_log('[questions] quiz question update failed: ' . $e->getMessage());

            return Response::redirect($this->url('mark.questions'));
        }

        if (!$updated) {
            return Response::redirect($this->url('mark.questions'));
        }

        CacheInvalidator::flush();
        AuditServices::log(
            'questions.quiz_update',
            $this->quizTarget($subject),
            'Updated article quiz question: ' . $subject['id'],
            $request->getClientIp(),
        );

        return Response::redirect($this->url('mark.questions'));
    }

    public function deleteQuizQuestion(Request $request): Response
    {
        $subject = $this->validQuizQuestion($request);

        if (null === $subject) {
            return Response::redirect($this->url('mark.questions'));
        }

        try {
            $deleted = QuestionsServices::quizRepository()->deleteQuestionForSubject(
                $subject['slug'],
                $subject['locale'],
                $subject['id'],
            );
        } catch (\Throwable $e) {
            error_log('[questions] quiz question delete failed: ' . $e->getMessage());

            return Response::redirect($this->url('mark.questions'));
        }

        if (!$deleted) {
            return Response::redirect($this->url('mark.questions'));
        }

        CacheInvalidator::flush();
        AuditServices::log(
            'questions.quiz_question_delete',
            $this->quizTarget($subject),
            'Deleted article quiz question: ' . $subject['id'],
            $request->getClientIp(),
        );

        return Response::redirect($this->url('mark.questions'));
    }

    /**
     * The route's slug and locale pair, or null when either is invalid.
     *
     * @return array{slug: string, locale: string}|null
     */
    private function validQuizSubject(Request $request): ?array
    {
        $slug = $request->routeParam('slug');
        $locale = $request->routeParam('locale');

        if (!\is_string($slug) || 1 !== preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $slug)) {
            return null;
        }

        if (!\is_string($locale) || !\in_array($locale, ContentLocaleServices::mapper()->locales(), true)) {
            return null;
        }

        return ['slug' => $slug, 'locale' => $locale];
    }

    /**
     * The route's slug, locale and stored-question id, or null when any part
     * is invalid.
     *
     * @return array{slug: string, locale: string, id: string}|null
     */
    private function validQuizQuestion(Request $request): ?array
    {
        $subject = $this->validQuizSubject($request);

        if (null === $subject) {
            return null;
        }

        $id = $request->routeParam('id');

        if (!\is_string($id) || 1 !== preg_match('/^[a-f0-9]{32}$/i', $id)) {
            return null;
        }

        return ['slug' => $subject['slug'], 'locale' => $subject['locale'], 'id' => $id];
    }

    /**
     * @param array{slug: string, locale: string, id: string} $subject
     */
    private function findStoredQuestion(array $subject): ?QuizQuestion
    {
        try {
            return QuestionsServices::quizRepository()->findQuestionForSubject(
                $subject['slug'],
                $subject['locale'],
                $subject['id'],
            );
        } catch (\Throwable $e) {
            error_log('[questions] quiz question read failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @param array{slug: string, locale: string, id: string} $subject
     */
    private function quizTarget(array $subject): string
    {
        return 'article_quiz:' . $subject['slug'] . '@' . $subject['locale'] . '#' . $subject['id'];
    }

    /**
     * The posted edit fields, trimmed and normalised without trusting types.
     *
     * @return array{prompt: string, options: list<string>, correct: string}
     */
    private function quizQuestionInput(Request $request): array
    {
        $rawOptions = $request->body('options');
        $options = [];

        if (is_array($rawOptions)) {
            foreach ($rawOptions as $value) {
                $options[] = is_scalar($value) ? trim((string) $value) : '';
            }
        }

        $rawCorrect = $request->body('correct');
        $correct = is_string($rawCorrect)
            ? trim($rawCorrect)
            : (is_int($rawCorrect) ? (string) $rawCorrect : '');

        return [
            'prompt'  => trim($request->bodyString('prompt')),
            'options' => $options,
            'correct' => $correct,
        ];
    }

    /**
     * One validation owner for the edit form and its save handler.
     *
     * @param array{prompt: string, options: list<string>, correct: string} $input
     *
     * @return list<string>
     */
    private function quizQuestionErrors(array $input): array
    {
        $errors = [];
        $promptLength = mb_strlen($input['prompt']);

        if ($promptLength < 10 || $promptLength > 300) {
            $errors[] = 'Prompt must be 10 to 300 characters long.';
        }

        if (1 !== substr_count($input['prompt'], '____')) {
            $errors[] = 'Prompt must contain ____ exactly once.';
        }

        if (4 !== \count($input['options'])) {
            $errors[] = 'Provide exactly four options.';
        } else {
            $invalidOption = false;

            foreach ($input['options'] as $option) {
                $length = mb_strlen($option);

                if ($length < 1 || $length > 80) {
                    $invalidOption = true;
                }
            }

            if ($invalidOption) {
                $errors[] = 'Each option must be 1 to 80 characters long.';
            }

            $folded = array_map(mb_strtolower(...), $input['options']);

            if (4 !== \count(array_unique($folded))) {
                $errors[] = 'The four options must be distinct.';
            }
        }

        if (!\in_array($input['correct'], ['0', '1', '2', '3'], true)) {
            $errors[] = 'Choose the correct option from 0 to 3.';
        }

        return $errors;
    }

    /**
     * @param array{slug: string, locale: string, id: string} $subject
     * @param array{prompt: string, options: array<int|string, mixed>, correct: string} $values
     * @param list<string> $errors
     */
    private function quizQuestionEditPage(array $subject, array $values, array $errors): string
    {
        $csrf = CardboardLayout::csrfField();
        $action = $this->url('mark.questions.quizzes.update', [
            'slug'   => rawurlencode($subject['slug']),
            'locale' => rawurlencode($subject['locale']),
            'id'     => rawurlencode($subject['id']),
        ]);
        $cancel = $this->url('mark.questions') . '#article-quizzes';
        $errorHtml = '';

        foreach ($errors as $error) {
            $errorHtml .= '<p class="m-muted" role="alert">' . CardboardLayout::e($error) . '</p>';
        }

        $optionsHtml = '';

        for ($index = 0; $index < 4; $index++) {
            $option = $values['options'][$index] ?? '';
            $option = is_scalar($option) ? (string) $option : '';
            $optionsHtml .= '<label class="m-label" for="quiz-option-' . $index . '">Option ' . ($index + 1) . '</label>'
                . '<input class="m-input" id="quiz-option-' . $index . '" type="text" name="options[' . $index . ']"'
                . ' value="' . CardboardLayout::e($option) . '" maxlength="80" required>'
                . '<label class="m-inline-form"><input type="radio" name="correct" value="' . $index . '"'
                . ($values['correct'] === (string) $index ? ' checked' : '') . '> Correct answer</label>';
        }

        $content = '<div class="m-card">'
            . '<h2 class="m-heading">Edit quiz question</h2>'
            . '<p class="m-muted">' . CardboardLayout::e($subject['slug'] . ' · ' . $subject['locale']) . '</p>'
            . $errorHtml
            . '<form method="POST" action="' . CardboardLayout::e($action) . '">' . $csrf
            . '<label class="m-label" for="quiz-prompt">Prompt</label>'
            . '<textarea class="m-textarea" id="quiz-prompt" name="prompt" rows="3" maxlength="300" required>'
            . CardboardLayout::e($values['prompt']) . '</textarea>'
            . $optionsHtml
            . '<div class="m-btn-group">'
            . '<button class="m-btn m-btn-primary" type="submit">Save question</button>'
            . '<a class="m-btn m-btn-ghost" href="' . CardboardLayout::e($cancel) . '">Cancel</a>'
            . '</div></form></div>';

        return CardboardLayout::render('Edit quiz question', $content, 'questions', router: $this->router());
    }

    /**
     * Run a moderation operation on the route id and record an audit entry.
     * No-op (no audit row) when the id is missing.
     *
     * @param \Closure(string): void $operation
     */
    private function moderate(Request $request, string $action, string $detail, \Closure $operation): void
    {
        $id = $request->routeParam('id');

        if (null === $id || '' === $id) {
            return;
        }

        $operation($id);
        CacheInvalidator::flush();
        AuditServices::log($action, 'question:' . $id, $detail . ' ' . $id, $request->getClientIp());
    }

    private function page(Request $request): string
    {
        $status = $this->statusFilter($request);
        $all = QuestionsServices::repository()->all();
        $shown = null === $status
            ? $all
            : array_values(array_filter($all, static fn (Question $q): bool => $status === $q->status()));

        $csrf = CardboardLayout::csrfField();
        $body = [] === $shown
            ? '<p class="m-muted">No questions' . (null === $status ? ' yet.' : ' with that status.') . '</p>'
            : $this->groups($shown, $csrf);

        return CardboardLayout::render(
            'Questions',
            $this->summary($all, $status) . $this->filterBar($status) . $body . $this->quizSection(),
            'questions',
        router: $this->router());
    }

    /**
     * One card per subject, in the order the questions arrive (pending first).
     *
     * @param list<Question> $questions
     */
    private function groups(array $questions, string $csrf): string
    {
        $groups = [];

        foreach ($questions as $question) {
            $key = $question->subjectKey();
            $groups[$key['type'] . '/' . $key['slug'] . '@' . $key['locale']][] = $question;
        }

        $html = '';

        foreach ($groups as $group) {
            $html .= $this->groupCard($group, $csrf);
        }

        return $html;
    }

    /**
     * A group header naming the subject, its locale and the counts per status —
     * then the rows themselves.
     *
     * @param list<Question> $questions
     */
    private function groupCard(array $questions, string $csrf): string
    {
        $first = $questions[0];
        $key = $first->subjectKey();
        $counts = self::emptyStatusCounts();

        foreach ($questions as $question) {
            $counts[$question->status()] = ($counts[$question->status()] ?? 0) + 1;
        }

        $rows = '';

        foreach ($questions as $question) {
            $rows .= $this->row($question, $csrf);
        }

        return '<div class="m-card">'
            . '<div class="m-card-header">'
            . '<h2 class="m-card-title">' . CardboardLayout::e($key['type']) . ' / ' . CardboardLayout::e($key['slug']) . '</h2>'
            . '<span class="m-badge m-badge-gray">' . CardboardLayout::e($key['locale']) . '</span>'
            . '</div>'
            . '<p class="m-muted">' . $this->counts($counts) . '</p>'
            . $this->articleEditLink($key['type'], $key['slug'], $key['locale'])
            . $this->table($rows)
            . '</div>';
    }

    private function articleEditLink(string $type, string $slug, string $locale): string
    {
        if (Question::SUBJECT_ARTICLE !== $type) {
            return '';
        }

        $language = ContentLocaleServices::mapper()->languageCode($locale);
        $href = $this->url('articles.edit', ['slug' => rawurlencode($slug)]) . '?locale=' . rawurlencode($language);

        return '<p><a class="m-btn m-btn-ghost" href="' . CardboardLayout::e($href) . '">Review article</a></p>';
    }

    private function table(string $rows): string
    {
        return '<table class="m-table"><thead><tr>'
            . '<th>Reader</th><th>Question</th><th>What they tried</th><th>Status</th><th></th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * The zeroed counters both headers start from, keyed by the OWNER of the
     * status vocabulary. A hand-written key here is how a renamed status
     * becomes a silently empty counter, and how a status added to `Question`
     * disappears from the inbox without a failing test.
     *
     * @return array<string, int>
     */
    private static function emptyStatusCounts(): array
    {
        return [
            Question::STATUS_PENDING => 0,
            Question::STATUS_APPROVED => 0,
            Question::STATUS_REJECTED => 0,
        ];
    }

    /**
     * @param array<string, int> $counts
     */
    private function counts(array $counts): string
    {
        $parts = [];

        foreach (self::STATUSES as $status) {
            $parts[] = $counts[$status] . ' ' . $status;
        }

        return implode(' · ', $parts);
    }

    private function row(Question $question, string $csrf): string
    {
        $id = CardboardLayout::e($question->id());
        $name = CardboardLayout::e($question->displayName());
        $text = CardboardLayout::e($question->text());
        $answer = CardboardLayout::e($question->attemptedAnswer());

        return '<tr>'
            . '<td>' . $name . '<br><span class="m-muted">'
            . CardboardLayout::e($question->createdAt()->format('Y-m-d H:i')) . '</span></td>'
            . '<td>' . $text . '</td>'
            . '<td>' . $answer . '</td>'
            . '<td><span class="m-badge ' . $this->badgeClass($question->status()) . '">'
            . CardboardLayout::e($question->status()) . '</span></td>'
            . '<td>' . $this->actions($id, $csrf, $question->status()) . '</td>'
            . '</tr>';
    }

    private function badgeClass(string $status): string
    {
        return match ($status) {
            Question::STATUS_APPROVED => 'm-badge-success',
            Question::STATUS_REJECTED => 'm-badge-error',
            default                  => 'm-badge-warning',
        };
    }

    /**
     * Approve/reject/delete POST forms — an approved question is offered only
     * reject + delete, a rejected one only approve + delete.
     */
    private function actions(string $id, string $csrf, string $status): string
    {
        $approve = Question::STATUS_APPROVED === $status ? '' : $this->form($id, $csrf, 'approve', 'Approve');
        $reject = Question::STATUS_REJECTED === $status ? '' : $this->form($id, $csrf, 'reject', 'Reject');

        return '<div class="m-btn-group">' . $approve . $reject . $this->form($id, $csrf, 'delete', 'Delete') . '</div>';
    }

    private function form(string $id, string $csrf, string $action, string $label): string
    {
        // Only the irreversible one asks: approve/reject re-moderate in place.
        $confirm = 'delete' === $action ? ' data-confirm="Delete this question? This cannot be undone."' : '';
        $icon = match ($action) {
            'approve' => CardboardLayout::iconApprove(),
            'reject'  => CardboardLayout::iconReject(),
            default   => CardboardLayout::iconDelete(),
        };

        return '<form method="POST" action="' . CardboardLayout::e($this->url('mark.questions.' . $action, ['id' => $id]))
            . '" class="m-inline-form"' . $confirm . '>' . $csrf
            . '<button class="m-btn m-btn-sm m-btn-icon ' . ('delete' === $action ? 'm-btn-error' : 'm-btn-ghost')
            . '" data-tooltip="' . $label . '" title="' . $label . '">' . $icon . '</button></form>';
    }

    /**
     * @param list<Question> $all
     */
    private function summary(array $all, ?string $status): string
    {
        $counts = self::emptyStatusCounts();

        foreach ($all as $question) {
            $counts[$question->status()] = ($counts[$question->status()] ?? 0) + 1;
        }

        return '<p class="m-muted">' . $this->counts($counts) . ' · showing '
            . ($status ?? 'all') . '</p>';
    }

    /**
     * The status filter. An unknown value is IGNORED rather than refused: a
     * stale bookmark or a hand-edited query must not turn the inbox into an
     * error page, and ignoring it shows every question, which is the honest
     * default for "I did not understand that filter".
     */
    /**
     * The Article quizzes section: every stored quiz group and its questions.
     * A repository failure degrades to the empty state instead of breaking
     * the reader inbox page.
     */
    private function quizSection(): string
    {
        try {
            $repository = QuestionsServices::quizRepository();
            $groups = $repository->groups();
            $total = $repository->countAll();
        } catch (\Throwable $e) {
            error_log('[questions] quiz section failed: ' . $e->getMessage());
            $groups = [];
            $total = 0;
        }

        $csrf = CardboardLayout::csrfField();
        $sync = '<form method="POST" action="'
            . CardboardLayout::e($this->url('mark.questions.quizzes.sync'))
            . '" class="m-inline-form">' . $csrf
            . '<button class="m-btn m-btn-ghost" type="submit">Sync all test articles</button></form>';

        $html = '<section id="article-quizzes">'
            . '<h2 class="m-card-title">Article quizzes</h2>'
            . '<p class="m-muted">Stored quizzes: ' . \count($groups) . ' · questions: ' . $total . '</p>'
            . $sync;

        if ([] === $groups) {
            $html .= '<p class="m-muted">No article quizzes stored yet. Sync the test-tagged articles to fill this list.</p>';
        } else {
            foreach ($groups as $group) {
                $html .= $this->quizCard($group, $csrf);
            }
        }

        return $html . '</section>';
    }

    /**
     * @param array{slug: string, locale: string, count: int, source_hash: string, generated_at: string} $group
     */
    private function quizCard(array $group, string $csrf): string
    {
        $slug = $group['slug'];
        $locale = $group['locale'];
        $stale = QuestionsServices::quizStorage()->isStale($slug, $locale, $group['source_hash']);

        try {
            $questions = QuestionsServices::quizRepository()->findBySubject($slug, $locale);
        } catch (\Throwable $e) {
            error_log('[questions] quiz card failed: ' . $e->getMessage());
            $questions = [];
        }

        $rows = '';

        foreach ($questions as $ordinal => $question) {
            $controls = '';

            if (null !== $question->id) {
                $editUrl = $this->url('mark.questions.quizzes.edit', [
                    'slug'   => rawurlencode($slug),
                    'locale' => rawurlencode($locale),
                    'id'     => rawurlencode($question->id),
                ]);
                $controls = '<a class="m-btn m-btn-sm m-btn-ghost" href="' . CardboardLayout::e($editUrl) . '">Edit</a>'
                    . $this->quizQuestionDeleteButton($slug, $locale, $question->id, $csrf);
            }

            $edited = null !== $question->editedAt
                ? ' <span class="m-badge m-badge-warning">Edited</span>'
                : '';

            $rows .= '<tr><td>' . ($ordinal + 1) . '</td><td>'
                . CardboardLayout::e($question->prompt) . $edited . '</td><td>'
                . $this->quizOptions($question) . '</td><td>' . $controls . '</td></tr>';
        }

        $editedCount = $group['edited_count'] ?? 0;

        return '<div class="m-card">'
            . '<div class="m-card-header">'
            . '<h2 class="m-card-title">' . CardboardLayout::e(Question::SUBJECT_ARTICLE) . ' / ' . CardboardLayout::e($slug) . '</h2>'
            . '<span class="m-badge m-badge-gray">' . CardboardLayout::e($locale) . '</span>'
            . ($stale ? '<span class="m-badge m-badge-warning">Needs sync</span>' : '')
            . '</div>'
            . '<p class="m-muted">' . $group['count'] . ' questions'
            . ($editedCount > 0 ? ', ' . $editedCount . ' edited' : '')
            . ', synced ' . CardboardLayout::e($group['generated_at']) . '</p>'
            . '<div class="m-btn-group">'
            . $this->quizButton($slug, $locale, $csrf, 'regenerate', 'Regenerate')
            . $this->quizButton($slug, $locale, $csrf, 'delete', 'Delete')
            . '</div>'
            . '<table class="m-table"><thead><tr><th>#</th><th>Question</th><th>Options</th><th></th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '</div>';
    }

    private function quizOptions(QuizQuestion $question): string
    {
        $options = '';

        foreach ($question->options as $index => $option) {
            if ('' !== $options) {
                $options .= '<br>';
            }

            $options .= CardboardLayout::e($option);

            if ($index === $question->correctIndex) {
                $options .= ' <span class="m-badge m-badge-success">Correct</span>';
            }
        }

        return $options;
    }

    private function quizButton(string $slug, string $locale, string $csrf, string $action, string $label): string
    {
        $url = $this->url('mark.questions.quizzes.' . $action, [
            'slug'   => rawurlencode($slug),
            'locale' => rawurlencode($locale),
        ]);
        $confirm = 'delete' === $action
            ? ' data-confirm="Delete this stored article quiz? This cannot be undone."'
            : ' data-confirm="Regenerate replaces every stored question, including manual edits. Continue?"';

        return '<form method="POST" action="' . CardboardLayout::e($url) . '" class="m-inline-form"' . $confirm . '>'
            . $csrf
            . '<button class="m-btn m-btn-sm ' . ('delete' === $action ? 'm-btn-error' : 'm-btn-ghost')
            . '" type="submit">' . CardboardLayout::e($label) . '</button></form>';
    }

    private function quizQuestionDeleteButton(string $slug, string $locale, string $id, string $csrf): string
    {
        $url = $this->url('mark.questions.quizzes.question_delete', [
            'slug'   => rawurlencode($slug),
            'locale' => rawurlencode($locale),
            'id'     => rawurlencode($id),
        ]);

        return '<form method="POST" action="' . CardboardLayout::e($url) . '" class="m-inline-form"'
            . ' data-confirm="Delete this stored question? This cannot be undone.">' . $csrf
            . '<button class="m-btn m-btn-sm m-btn-error" type="submit">Delete</button></form>';
    }

    private function statusFilter(Request $request): ?string
    {
        $status = $request->query('status');

        return \is_string($status) && \in_array($status, self::STATUSES, true) ? $status : null;
    }

    private function filterBar(?string $status): string
    {
        // NOT `static fn`: the pill's href comes from `$this->url()`, and a
        // static closure has no `$this` to reach. PHP only says so when the
        // line runs, so the panel answered 500 on the first request that
        // rendered it while every static gate, and the smoke's own list of
        // pages, passed. `mark-smoke.sh` opens this page now.
        $pill = fn (string $label, ?string $value): string => '<a class="m-pill'
            . ($value === $status ? ' m-pill-active' : '') . '" href="'
            . CardboardLayout::e(null === $value ? $this->url('mark.questions') : $this->url('mark.questions') . '?status=' . rawurlencode($value))
            . '">' . $label . '</a>';

        $bar = $pill('All', null);

        foreach (self::STATUSES as $candidate) {
            $bar .= $pill($candidate, $candidate);
        }

        return '<div class="m-filter-bar">' . $bar . '</div>';
    }
}
