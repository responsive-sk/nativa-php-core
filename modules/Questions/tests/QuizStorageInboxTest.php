<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Audit\Interfaces\HTTP\AuditServices;
use Modules\Blog\Application\BlogServices;
use Modules\Blog\Application\Services\BlogCrudService;
use Modules\Cardboard\Infrastructure\Registry\CardboardNavRegistry;
use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Domain\Entities\QuizQuestion;
use Modules\Questions\Interfaces\HTTP\Actions\QuestionsAction;
use Modules\Questions\Interfaces\HTTP\QuestionBlockRenderer;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AuditDatabase;

/**
 * QuizStorageInboxTest: the Article quizzes section on /mark/questions and
 * its actions that sync, regenerate, delete and edit stored quizzes.
 *
 * Each case owns a temporary questions.db, config.db and audit.db, saves its
 * own `test`-tagged fixture article and removes it in tearDown(), so nothing
 * writes the install's own state.
 */
final class QuizStorageInboxTest extends TestCase
{
    use AuditDatabase;

    private string $tmpDir = '';

    private string $slug = '';

    private string $locale = '';

    private ?string $sentinel = null;

    private RouterInterface $router;

    /** @var list<string> */
    private array $slugs = [];

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')
            || !is_dir(APP_BASE_PATH . '/src/Modules/Audit')
            || !is_dir(APP_BASE_PATH . '/src/Modules/Cardboard')) {
            $this->markTestSkipped('Questions, Audit or Cardboard is not installed.');
        }

        if (!class_exists(BlogServices::class) || !class_exists(BlogCrudService::class)) {
            $this->markTestSkipped('Blog is not installed.');
        }

        $this->useAuditDatabase();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-quiz-admin-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_CONFIG=' . $this->tmpDir . '/config.db');
        putenv('DB_QUESTIONS=' . $this->tmpDir . '/questions.db');
        DatabaseConnectionManager::resetInstance();
        SettingsServices::reset();
        QuestionsServices::reset();
        BlogServices::reset();
        AuditServices::reset();
        CardboardNavRegistry::reset();

        if (class_exists(SettingsDatabaseMigrator::class)) {
            (new SettingsDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/config.db')))->run($this->quietOutput());
        }

        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        (new QuestionsDatabaseMigrator($pdo))->run($this->quietOutput());

        $this->locale = ContentLocaleServices::mapper()->defaultLocale();
        $this->slug = 'quiz-admin-' . bin2hex(random_bytes(4));
        $this->router = $this->router();
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/src/Modules/Questions') && '' !== $this->tmpDir && is_dir($this->tmpDir)) {
            foreach ($this->slugs as $slug) {
                BlogServices::crud()->delete($slug, $this->locale);
            }

            QuestionsServices::reset();
            BlogServices::reset();
            SettingsServices::reset();
            AuditServices::reset();
            ContentLocaleServices::reset();
            CardboardNavRegistry::reset();

            putenv('DB_CONFIG');
            putenv('DB_QUESTIONS');
            DatabaseConnectionManager::resetInstance();

            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->tmpDir);
        }

        if (null !== $this->sentinel && is_file($this->sentinel)) {
            @unlink($this->sentinel);
        }

        $this->sentinel = null;
        $this->releaseAuditDatabase();

        parent::tearDown();
    }

    #[Test]
    public function theInboxListsStoredQuizQuestionsWithCorrectAnswer(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);

        $questions = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertNotSame([], $questions);

        $html = $this->page();

        self::assertStringContainsString('id="article-quizzes"', $html);
        self::assertStringContainsString(CardboardLayout::e($this->slug), $html);
        self::assertStringContainsString(CardboardLayout::e($this->locale), $html);
        self::assertStringContainsString(CardboardLayout::e($questions[0]->prompt), $html);
        self::assertStringContainsString(CardboardLayout::e($questions[0]->correctOption()), $html);
        self::assertSame(
            \count($questions),
            substr_count($html, 'm-badge m-badge-success'),
            'Every question carries one correct-answer marker.',
        );
    }

    #[Test]
    public function anEmptyStoreShowsTheEmptyStateAndSyncButton(): void
    {
        $html = $this->page();

        self::assertStringContainsString('No article quizzes stored yet. Sync the test-tagged articles to fill this list.', $html);
        self::assertStringContainsString('action="/mark/questions/quizzes/sync"', $html);
        self::assertStringContainsString('Sync all test articles', $html);
    }

    #[Test]
    public function staleStoredQuizIsMarkedForSync(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        self::assertStringNotContainsString('Needs sync', $this->page());

        $this->save(['test'], self::body('runs inside the pipeline for every request today'));

        self::assertStringContainsString('Needs sync', $this->page(), 'A changed body marks the stored card Needs sync.');
    }

    #[Test]
    public function syncAllStoresTaggedArticlesAndAudits(): void
    {
        $this->save(['test'], self::body());

        $response = (new QuestionsAction($this->router))->syncQuizzes(
            Request::create('POST', '/mark/questions/quizzes/sync'),
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        self::assertNotSame(
            [],
            QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale),
            'Sync all stores the tagged fixture article.',
        );
        self::assertTrue($this->hasAudit('questions.quiz_sync', 'article_quiz:all'));
    }

    #[Test]
    public function regenerateRebuildsTheStoredQuizAndFlushesThePage(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $oldPrompts = $this->prompts();

        $this->save(['test'], self::body('runs inside the pipeline for every request today'));
        $sentinel = $this->seedCacheSentinel();

        $response = (new QuestionsAction($this->router))->regenerateQuiz(
            $this->postRequest('/mark/questions/quizzes/' . $this->slug . '/' . $this->locale . '/regenerate'),
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        $newPrompts = $this->prompts();
        self::assertNotSame($oldPrompts, $newPrompts);
        self::assertContains(
            'The ____ runs inside the pipeline for every request today.',
            $newPrompts,
            'The stored rows match the edited body.',
        );
        self::assertNotContains('The ____ runs before the router in this request pipeline.', $newPrompts);
        self::assertFalse(is_file($sentinel), 'Regenerate flushes the page cache.');
        self::assertTrue($this->hasAudit('questions.quiz_regenerate', 'article_quiz:' . $this->slug . '@' . $this->locale));
    }

    #[Test]
    public function deleteRemovesTheStoredQuizAndHidesItFromTheArticle(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        self::assertStringContainsString('id="article-quiz"', $this->renderArticle());

        $response = (new QuestionsAction($this->router))->deleteQuiz(
            $this->postRequest('/mark/questions/quizzes/' . $this->slug . '/' . $this->locale . '/delete'),
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([], QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale));
        self::assertStringNotContainsString('id="article-quiz"', $this->renderArticle());
        self::assertTrue($this->hasAudit('questions.quiz_delete', 'article_quiz:' . $this->slug . '@' . $this->locale));
    }

    #[Test]
    public function anInvalidSlugOrLocaleChangesNothing(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $before = $this->prompts();
        $auditBefore = AuditServices::audit()->count();
        $action = new QuestionsAction($this->router);

        $badLocale = Request::create('POST', '/mark/questions/quizzes/' . $this->slug . '/xx_XX/regenerate');
        $badLocale->setRouteParams(['slug' => $this->slug, 'locale' => 'xx_XX']);
        $badSlug = Request::create('POST', '/mark/questions/quizzes/bad slug/' . $this->locale . '/delete');
        $badSlug->setRouteParams(['slug' => 'bad slug', 'locale' => $this->locale]);

        foreach ([$action->regenerateQuiz($badLocale), $action->deleteQuiz($badSlug)] as $response) {
            self::assertSame(302, $response->getStatusCode());
            self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        }

        self::assertSame($before, $this->prompts(), 'An invalid slug or locale leaves the stored rows unchanged.');
        self::assertSame($auditBefore, AuditServices::audit()->count(), 'An invalid slug or locale writes no audit row.');
    }

    #[Test]
    public function theInboxShowsEditAndDeleteActionsForEveryQuestion(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $questions = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertNotSame([], $questions);
        $html = $this->page();

        foreach ($questions as $question) {
            self::assertIsString($question->id);
            self::assertStringContainsString(
                '/mark/questions/quizzes/' . rawurlencode($this->slug) . '/' . rawurlencode($this->locale)
                    . '/questions/' . rawurlencode($question->id) . '/edit',
                $html,
            );
            self::assertStringContainsString(
                '/mark/questions/quizzes/' . rawurlencode($this->slug) . '/' . rawurlencode($this->locale)
                    . '/questions/' . rawurlencode($question->id) . '/delete',
                $html,
            );
        }

        self::assertSame(
            \count($questions),
            substr_count($html, 'data-confirm="Delete this stored question? This cannot be undone."'),
            'Every question row carries one Delete form.',
        );
    }

    #[Test]
    public function theEditFormPrefillsPromptOptionsAndCorrectAnswer(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $question = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale)[0];
        self::assertIsString($question->id);

        $response = (new QuestionsAction($this->router))->editQuizQuestion(
            $this->questionRequest('edit', $question->id, method: 'GET'),
        );

        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();
        self::assertStringContainsString(CardboardLayout::e($question->prompt), $html);

        foreach ($question->options as $index => $option) {
            self::assertStringContainsString('value="' . CardboardLayout::e($option) . '"', $html);
            self::assertStringContainsString('name="correct" value="' . $index . '"', $html);
        }

        self::assertStringContainsString(
            'name="correct" value="' . $question->correctIndex . '" checked',
            $html,
            'The stored correct answer is marked.',
        );
    }

    #[Test]
    public function anEditedQuestionIsSavedInPlaceAndAudited(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $before = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        $id = $before[0]->id;
        self::assertIsString($id);
        $hashBefore = QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale);
        $sentinel = $this->seedCacheSentinel();

        $response = (new QuestionsAction($this->router))->updateQuizQuestion(
            $this->questionRequest('edit', $id, body: [
                'prompt'  => 'Updated first ____ prompt.',
                'options' => ['alpha', 'beta', 'gamma', 'delta'],
                'correct' => '0',
            ]),
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        $after = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertCount(\count($before), $after);
        self::assertSame($id, $after[0]->id, 'The row keeps its id and position.');
        self::assertSame('Updated first ____ prompt.', $after[0]->prompt);
        self::assertSame(['alpha', 'beta', 'gamma', 'delta'], $after[0]->options);
        self::assertSame(0, $after[0]->correctIndex);
        self::assertNotNull($after[0]->editedAt);
        self::assertSame($before[1]->id, $after[1]->id);
        self::assertSame($hashBefore, QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale));
        self::assertFalse(is_file($sentinel), 'Saving an edit flushes the page cache.');
        self::assertTrue($this->hasAudit(
            'questions.quiz_update',
            'article_quiz:' . $this->slug . '@' . $this->locale . '#' . $id,
        ));
    }

    #[Test]
    public function anInvalidEditShowsErrorsAndChangesNothing(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $before = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        $id = $before[0]->id;
        self::assertIsString($id);
        $hashBefore = QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale);
        $auditBefore = AuditServices::audit()->count();
        $sentinel = $this->seedCacheSentinel();

        $response = (new QuestionsAction($this->router))->updateQuizQuestion(
            $this->questionRequest('edit', $id, body: [
                'prompt'  => 'A prompt without the blank.',
                'options' => ['cache', 'CACHE', 'router', 'service'],
                'correct' => '9',
            ]),
        );

        self::assertSame(200, $response->getStatusCode());
        $html = $response->getContent();
        self::assertStringContainsString('Prompt must contain ____ exactly once.', $html);
        self::assertStringContainsString('The four options must be distinct.', $html);
        self::assertStringContainsString('Choose the correct option from 0 to 3.', $html);
        $after = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertSame($before[0]->prompt, $after[0]->prompt);
        self::assertSame($before[0]->options, $after[0]->options);
        self::assertSame($before[0]->correctIndex, $after[0]->correctIndex);
        self::assertNull($after[0]->editedAt);
        self::assertSame($hashBefore, QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale));
        self::assertSame($auditBefore, AuditServices::audit()->count());
        self::assertTrue(is_file($sentinel), 'An invalid edit leaves the page cache untouched.');
    }

    #[Test]
    public function anUnknownQuestionIdOrWrongSubjectChangesNothing(): void
    {
        $otherSlug = $this->slug . '-other';
        $this->save(['test'], self::body());
        $this->save(['test'], self::body(), $otherSlug);
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        QuestionsServices::quizStorage()->sync($otherSlug, $this->locale);
        $before = $this->prompts();
        $otherBefore = array_map(
            static fn ($question): string => $question->prompt,
            QuestionsServices::quizRepository()->findBySubject($otherSlug, $this->locale),
        );
        $otherId = QuestionsServices::quizRepository()->findBySubject($otherSlug, $this->locale)[0]->id;
        self::assertIsString($otherId);
        $auditBefore = AuditServices::audit()->count();
        $sentinel = $this->seedCacheSentinel();
        $action = new QuestionsAction($this->router);

        $responses = [
            $action->updateQuizQuestion($this->questionRequest('edit', $otherId, body: [
                'prompt'  => 'Updated foreign ____ prompt.',
                'options' => ['alpha', 'beta', 'gamma', 'delta'],
                'correct' => '0',
            ])),
            $action->updateQuizQuestion($this->questionRequest('edit', str_repeat('a', 32), body: [
                'prompt'  => 'Updated unknown ____ prompt.',
                'options' => ['alpha', 'beta', 'gamma', 'delta'],
                'correct' => '0',
            ])),
            $action->deleteQuizQuestion($this->questionRequest('delete', $otherId)),
            $action->deleteQuizQuestion($this->questionRequest('delete', 'not-an-id')),
        ];

        foreach ($responses as $response) {
            self::assertSame(302, $response->getStatusCode());
            self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        }

        self::assertSame($before, $this->prompts(), 'A foreign or unknown id leaves this article unchanged.');
        self::assertSame(
            $otherBefore,
            array_map(
                static fn ($question): string => $question->prompt,
                QuestionsServices::quizRepository()->findBySubject($otherSlug, $this->locale),
            ),
            'A foreign or unknown id leaves the other article unchanged.',
        );
        self::assertSame($auditBefore, AuditServices::audit()->count());
        self::assertTrue(is_file($sentinel), 'An unknown id leaves the page cache untouched.');
    }

    #[Test]
    public function deletingOneQuestionRenumbersTheRest(): void
    {
        $this->save(['test'], self::body(terms: ['middleware', 'cache', 'router']));
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $before = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertCount(3, $before);
        $middle = $before[1];
        self::assertIsString($middle->id);
        $sentinel = $this->seedCacheSentinel();

        $response = (new QuestionsAction($this->router))->deleteQuizQuestion(
            $this->questionRequest('delete', $middle->id),
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('/mark/questions', (string) $response->getHeader('Location'));
        $after = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertCount(2, $after);
        self::assertSame([$before[0]->id, $before[2]->id], [$after[0]->id, $after[1]->id]);
        self::assertSame([$before[0]->prompt, $before[2]->prompt], [$after[0]->prompt, $after[1]->prompt]);
        self::assertFalse(is_file($sentinel), 'Deleting one question flushes the page cache.');
        self::assertTrue($this->hasAudit(
            'questions.quiz_question_delete',
            'article_quiz:' . $this->slug . '@' . $this->locale . '#' . $middle->id,
        ));
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        $statement = $pdo->query("SELECT position FROM quiz_questions WHERE subject_slug = '"
            . str_replace("'", "''", $this->slug) . "' ORDER BY position ASC");
        self::assertInstanceOf(\PDOStatement::class, $statement);
        self::assertSame([0, 1], array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN)));
    }

    #[Test]
    public function theInboxMarksManuallyEditedQuestions(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $question = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale)[0];
        self::assertIsString($question->id);
        QuestionsServices::quizRepository()->updateQuestionForSubject(
            $this->slug,
            $this->locale,
            $question->id,
            new QuizQuestion(
                'The manually edited ____ prompt.',
                ['one', 'two', 'three', 'four'],
                1,
            ),
        );

        $html = $this->page();

        self::assertStringContainsString('>Edited</span>', $html);
        self::assertSame(1, substr_count($html, '>Edited</span>'));
        self::assertStringContainsString(', 1 edited, synced ', $html);
        self::assertStringContainsString(CardboardLayout::e('The manually edited ____ prompt.'), $html);
    }

    #[Test]
    public function anAutomaticSyncKeepsAManuallyEditedQuestion(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $before = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        $id = $before[0]->id;
        self::assertIsString($id);
        $hashBefore = QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale);
        $editedPrompt = 'The manually edited middleware ____ runs after the cache in this pipeline today.';
        QuestionsServices::quizRepository()->updateQuestionForSubject(
            $this->slug,
            $this->locale,
            $id,
            new QuizQuestion(
                $editedPrompt,
                ['middleware', 'cache', 'router', 'service'],
                0,
            ),
        );
        $editedAt = QuestionsServices::quizRepository()->findQuestionForSubject($this->slug, $this->locale, $id)?->editedAt;
        self::assertNotNull($editedAt);

        $newBody = self::body('runs inside the pipeline for every request today');
        $this->save(['test'], $newBody);
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);

        $after = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        $prompts = array_map(static fn ($question): string => $question->prompt, $after);
        self::assertContains($editedPrompt, $prompts);
        self::assertContains('The ____ runs inside the pipeline for every request today.', $prompts);
        $edited = null;

        foreach ($after as $question) {
            if ($editedPrompt === $question->prompt) {
                $edited = $question;
            }
        }

        self::assertNotNull($edited);
        self::assertSame($id, $edited->id);
        self::assertSame($editedAt, $edited->editedAt);
        $hashAfter = QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale);
        self::assertNotSame($hashBefore, $hashAfter);
        self::assertSame(
            QuestionsServices::quizGenerator()->sourceHash(trim($newBody, "\n")),
            $hashAfter,
            'Automatic sync stores the new generator source hash.',
        );
    }

    #[Test]
    public function regenerateReplacesAManuallyEditedQuestion(): void
    {
        $this->save(['test'], self::body());
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
        $question = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale)[0];
        self::assertIsString($question->id);
        QuestionsServices::quizRepository()->updateQuestionForSubject(
            $this->slug,
            $this->locale,
            $question->id,
            new QuizQuestion(
                'The manually edited ____ prompt.',
                ['one', 'two', 'three', 'four'],
                1,
            ),
        );

        $response = (new QuestionsAction($this->router))->regenerateQuiz(
            $this->postRequest('/mark/questions/quizzes/' . $this->slug . '/' . $this->locale . '/regenerate'),
        );

        self::assertSame(302, $response->getStatusCode());
        $after = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertNotEmpty($after);
        $prompts = array_map(static fn ($row): string => $row->prompt, $after);
        self::assertNotContains('The manually edited ____ prompt.', $prompts);
        self::assertContains('The ____ runs before the router in this request pipeline.', $prompts);

        foreach ($after as $row) {
            self::assertNull($row->editedAt, 'Regenerate clears every edited marker.');
        }
    }

    private function page(): string
    {
        $response = (new QuestionsAction($this->router))->handle(
            Request::create('GET', '/mark/questions'),
        );

        self::assertSame(200, $response->getStatusCode());

        return $response->getContent();
    }

    private function renderArticle(): string
    {
        return QuestionBlockRenderer::render(
            $this->slug,
            Question::SUBJECT_ARTICLE,
            $this->locale,
            [],
            [],
            'st',
        );
    }

    private function postRequest(string $path): Request
    {
        $request = Request::create('POST', $path);
        $request->setRouteParams(['slug' => $this->slug, 'locale' => $this->locale]);

        return $request;
    }

    /**
     * @param 'edit'|'delete' $operation
     * @param array<string, mixed> $body
     */
    private function questionRequest(
        string $operation,
        ?string $id = null,
        array $body = [],
        string $method = 'POST',
    ): Request {
        $id ??= str_repeat('b', 32);
        $path = '/mark/questions/quizzes/' . $this->slug . '/' . $this->locale . '/questions/' . $id
            . ('edit' === $operation ? '/edit' : '/delete');
        $request = 'GET' === $method
            ? Request::create('GET', $path)
            : Request::create('POST', $path, [], $body);
        $request->setRouteParams(['slug' => $this->slug, 'locale' => $this->locale, 'id' => $id]);

        return $request;
    }

    private function hasAudit(string $action, string $target): bool
    {
        foreach (AuditServices::audit()->recent(50) as $entry) {
            if ($entry->action() === $action && $entry->target() === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function prompts(): array
    {
        $prompts = [];

        foreach (QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale) as $question) {
            $prompts[] = $question->prompt;
        }

        return $prompts;
    }

    private function seedCacheSentinel(): string
    {
        $dir = APP_BASE_PATH . '/storage/cache/pages';

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        $file = $dir . '/quiz-test-' . bin2hex(random_bytes(6)) . '.json';
        file_put_contents($file, '{}');
        $this->sentinel = $file;

        return $file;
    }

    /**
     * @param list<string> $tags
     */
    private function save(array $tags, string $body, ?string $slug = null): void
    {
        $slug ??= $this->slug;
        $this->slugs[] = $slug;

        BlogServices::crud()->save(
            $slug,
            [
                'title'       => 'Quiz admin fixture',
                'date'        => '2026-12-28',
                'tags'        => $tags,
                'author'      => 'Fixture Author',
                'excerpt'     => 'A fixture article for the quiz admin tests.',
                'published'   => true,
            ],
            $body,
            $this->locale,
        );
    }

    private function router(): RouterInterface
    {
        return new class () implements RouterInterface {
            public function match(Request $request): ?array
            {
                return null;
            }

            /**
             * @param array<string, string|int> $params
             */
            public function url(string $name, array $params = []): string
            {
                $slug = rawurlencode((string) ($params['slug'] ?? ''));
                $locale = rawurlencode((string) ($params['locale'] ?? ''));

                return match ($name) {
                    'mark.questions'                   => '/mark/questions',
                    'mark.questions.quizzes.sync'      => '/mark/questions/quizzes/sync',
                    'mark.questions.quizzes.regenerate' => '/mark/questions/quizzes/' . $slug . '/' . $locale . '/regenerate',
                    'mark.questions.quizzes.delete'    => '/mark/questions/quizzes/' . $slug . '/' . $locale . '/delete',
                    'mark.questions.quizzes.edit'      => '/mark/questions/quizzes/' . $slug . '/' . $locale . '/questions/' . rawurlencode((string) ($params['id'] ?? '')) . '/edit',
                    'mark.questions.quizzes.update'    => '/mark/questions/quizzes/' . $slug . '/' . $locale . '/questions/' . rawurlencode((string) ($params['id'] ?? '')) . '/edit',
                    'mark.questions.quizzes.question_delete' => '/mark/questions/quizzes/' . $slug . '/' . $locale . '/questions/' . rawurlencode((string) ($params['id'] ?? '')) . '/delete',
                    default                            => '/mark/stub/' . $name,
                };
            }
        };
    }

    /**
     * @param list<string>|null $terms
     */
    private static function body(
        string $sentence = 'runs before the router in this request pipeline',
        ?array $terms = null,
    ): string {
        $body = '';

        foreach ($terms ?? ['middleware', 'cache', 'router', 'service', 'migration', 'template'] as $term) {
            $title = ucfirst($term);
            $body .= "## {$title}\n\n"
                . "The **{$term}** {$sentence}.\n\n"
                . "Read about the {$term} in the next paragraph of this short guide.\n\n";
        }

        return $body;
    }

    private function quietOutput(): CliOutput
    {
        return new class () implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };
    }
}
