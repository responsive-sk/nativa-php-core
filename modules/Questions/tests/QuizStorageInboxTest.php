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
use Modules\Questions\Interfaces\HTTP\Actions\QuestionsAction;
use Modules\Questions\Interfaces\HTTP\QuestionBlockRenderer;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AuditDatabase;

/**
 * QuizStorageInboxTest: the Article quizzes section on /mark/questions and the
 * three POST actions that sync, regenerate and delete stored quizzes.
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
                    default                            => '/mark/stub/' . $name,
                };
            }
        };
    }

    private static function body(string $sentence = 'runs before the router in this request pipeline'): string
    {
        $body = '';

        foreach (['middleware', 'cache', 'router', 'service', 'migration', 'template'] as $term) {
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
