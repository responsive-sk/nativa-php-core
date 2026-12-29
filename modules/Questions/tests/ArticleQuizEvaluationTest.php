<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Blog\Application\BlogServices;
use Modules\Blog\Application\Services\BlogCrudService;
use Modules\Blog\Application\Services\ViewCounter;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Questions\Interfaces\HTTP\Actions\ArticleQuizCheckAction;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use Modules\Users\Infrastructure\Persistence\Migrations\UsersDatabaseMigrator;
use Modules\Users\Interfaces\HTTP\AuthServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * ArticleQuizEvaluationTest: the check route scores submitted choices.
 *
 * Drives the INSTALLED copy under src/Modules/Questions. Each case saves its
 * own fixture article through the Blog writer and deletes it in tearDown().
 */
final class ArticleQuizEvaluationTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir = '';

    private string $slug = '';

    private string $locale = '';

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')) {
            $this->markTestSkipped('Questions is not installed.');
        }

        if (!class_exists(BlogServices::class) || !class_exists(BlogCrudService::class)) {
            $this->markTestSkipped('Blog is not installed.');
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-quiz-eval-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_CONFIG=' . $this->tmpDir . '/config.db');
        putenv('DB_QUESTIONS=' . $this->tmpDir . '/questions.db');
        putenv('DB_BLOG=' . $this->tmpDir . '/blog.db');
        putenv('DB_USERS=' . $this->tmpDir . '/users.db');
        DatabaseConnectionManager::resetInstance();
        SettingsServices::reset();
        QuestionsServices::reset();
        BlogServices::reset();
        ViewCounter::reset();

        if (class_exists(AuthServices::class)) {
            AuthServices::reset();
        }

        if (class_exists(UsersDatabaseMigrator::class)) {
            (new UsersDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/users.db')))->run($this->quietOutput());
        }

        if (class_exists(SettingsDatabaseMigrator::class)) {
            (new SettingsDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/config.db')))->run($this->quietOutput());
        }

        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        (new QuestionsDatabaseMigrator($pdo))->run($this->quietOutput());

        $this->locale = ContentLocaleServices::mapper()->defaultLocale();
        $this->slug = 'quiz-eval-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/src/Modules/Questions') && '' !== $this->slug) {
            BlogServices::crud()->delete($this->slug, $this->locale);
            QuestionsServices::reset();
            BlogServices::reset();
            ViewCounter::reset();
            SettingsServices::reset();
            ContentLocaleServices::reset();

            if (class_exists(AuthServices::class)) {
                AuthServices::reset();
            }

            putenv('DB_CONFIG');
            putenv('DB_QUESTIONS');
            putenv('DB_BLOG');
            putenv('DB_USERS');
            DatabaseConnectionManager::resetInstance();

            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->tmpDir);
        }

        $this->restoreDatabaseEnvironment();

        parent::tearDown();
    }

    #[Test]
    public function everyCorrectChoiceScoresTheFullCount(): void
    {
        $this->save(['test'], true);
        $this->sync();
        $questions = $this->questions();
        $total = \count($questions);

        $response = $this->post($this->correctChoices($questions), $this->locale);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(
            'Score: ' . $total . ' of ' . $total . ' correct.',
            $response->getContent(),
            'Every correct choice scores the full count.',
        );
        self::assertStringNotContainsString('Not correct', $response->getContent());
    }

    #[Test]
    public function aMissingChoiceCountsAsWrong(): void
    {
        $this->save(['test'], true);
        $this->sync();
        $questions = $this->questions();
        $total = \count($questions);
        $choices = $this->correctChoices($questions);
        unset($choices[$total - 1]);

        $response = $this->post($choices, $this->locale);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Score: ' . ($total - 1) . ' of ' . $total . ' correct.', $response->getContent());
        self::assertStringContainsString('Not correct', $response->getContent(), 'A missing choice is marked wrong.');
        self::assertStringContainsString('Correct answer: ' . $questions[$total - 1]->correctOption() . '.', $response->getContent());
    }

    #[Test]
    public function anUntaggedArticleIsRefused(): void
    {
        $this->save(['php'], true);
        $this->sync();

        $response = $this->post([], $this->locale);

        self::assertSame(404, $response->getStatusCode(), 'An untagged article has no quiz to check.');
        self::assertNull($response->getHeader('Location'), 'A refusal carries no Location header.');
        self::assertStringNotContainsString('Quiz fixture article', $response->getContent());
    }

    #[Test]
    public function aDraftArticleIsRefused(): void
    {
        $this->save(['test'], false);
        $this->sync();
        self::assertNotSame(
            [],
            QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale),
            'A draft tagged article carries stored rows so the refusal proves the published gate.',
        );

        $response = $this->post([], $this->locale);

        self::assertSame(404, $response->getStatusCode(), 'A draft article has no public quiz.');
        self::assertNull($response->getHeader('Location'));
    }

    #[Test]
    public function anArticleWithNoStoredQuizIsRefused(): void
    {
        $this->save(['test'], true);

        $response = $this->post([], $this->locale);

        self::assertSame(404, $response->getStatusCode(), 'A tagged article with no stored rows has no quiz.');
        self::assertNull($response->getHeader('Location'), 'A refusal carries no Location header.');
        self::assertStringNotContainsString('Quiz fixture article', $response->getContent());
    }

    #[Test]
    public function aPageSubjectIsRefused(): void
    {
        $request = Request::create('POST', '/questions/quiz/page/' . $this->slug, [], ['choice' => []]);
        $request->setRouteParams(['subjectType' => Question::SUBJECT_PAGE, 'subjectSlug' => $this->slug]);
        $request->setAttribute('locale', $this->locale);

        $response = (new ArticleQuizCheckAction())->handle($request);

        self::assertSame(400, $response->getStatusCode(), 'Only an article subject is checked.');
        self::assertNull($response->getHeader('Location'));
    }

    #[Test]
    public function anArticleResolvedFromTheDefaultLocaleIsCheckable(): void
    {
        $this->save(['test'], true);
        $this->sync();
        $questions = $this->questions();
        $other = ContentLocaleServices::mapper()->locales()[1] ?? $this->locale;

        $response = $this->post($this->correctChoices($questions), $other);

        self::assertSame(200, $response->getStatusCode(), 'A default-locale article stays checkable through the fallback.');
        self::assertStringContainsString('correct.', $response->getContent());
    }

    #[Test]
    public function aSignedInOwnerCheckRendersWithTheEditLink(): void
    {
        if (!class_exists(AuthServices::class) || !is_dir(APP_BASE_PATH . '/src/Modules/Users')) {
            $this->markTestSkipped('Users is not installed.');
        }

        $this->save(['test'], true);
        $this->sync();
        $questions = $this->questions();

        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/users.db');
        $pdo->exec("INSERT INTO roles (id, name) VALUES ('role-operator', 'operator')");
        $pdo->exec("INSERT INTO users (id, name, email, password, is_active) VALUES ('router-owner', 'Owner', 'owner@example.test', 'x', 1)");
        $pdo->exec("INSERT INTO user_roles (user_id, role_id) VALUES ('router-owner', 'role-operator')");

        $router = new class () implements RouterInterface {
            /** @var list<string> */
            public array $resolved = [];

            public function match(Request $request): ?array
            {
                return null;
            }

            /**
             * @param array<string, string|int> $params
             */
            public function url(string $name, array $params = []): string
            {
                $this->resolved[] = $name . ' ' . (string) ($params['slug'] ?? '');

                return 'articles.edit' === $name
                    ? '/mark/articles/' . (string) ($params['slug'] ?? '') . '/edit'
                    : '/mark/stub/' . $name;
            }
        };

        if (PHP_SESSION_NONE === session_status()) {
            session_start();
        }

        $_SESSION = ['auth' => ['user_id' => 'router-owner', 'last_activity' => time(), 'db_written_at' => time()]];
        $sessionName = session_name();
        $_COOKIE[$sessionName] = session_id();

        try {
            $request = Request::create('POST', '/questions/quiz/article/' . $this->slug, [], ['choice' => $this->correctChoices($questions)]);
            $request->setRouteParams(['subjectType' => Question::SUBJECT_ARTICLE, 'subjectSlug' => $this->slug]);
            $request->setAttribute('locale', $this->locale);

            $response = (new ArticleQuizCheckAction($router))->handle($request);
        } finally {
            unset($_COOKIE[$sessionName]);
            $_SESSION = [];
        }

        self::assertSame(200, $response->getStatusCode(), 'A signed-in owner check re-renders the article, not an error page.');
        self::assertContains(
            'articles.edit ' . $this->slug,
            $router->resolved,
            'The re-rendered article resolves its owner edit link through the Router the Kernel injected into the hand-off.',
        );
    }

    /**
     * @param list<\Modules\Questions\Domain\Entities\QuizQuestion> $questions
     *
     * @return array<int, int>
     */
    private function correctChoices(array $questions): array
    {
        $choices = [];

        foreach ($questions as $ordinal => $question) {
            $choices[$ordinal] = $question->correctIndex;
        }

        return $choices;
    }

    /**
     * @param array<int, int> $choices
     */
    private function post(array $choices, string $locale): \Modules\Core\Infrastructure\Http\Response
    {
        $request = Request::create('POST', '/questions/quiz/article/' . $this->slug, [], ['choice' => $choices]);
        $request->setRouteParams(['subjectType' => Question::SUBJECT_ARTICLE, 'subjectSlug' => $this->slug]);
        $request->setAttribute('locale', $locale);

        return (new ArticleQuizCheckAction())->handle($request);
    }

    /**
     * @return list<\Modules\Questions\Domain\Entities\QuizQuestion>
     */
    private function questions(): array
    {
        return QuestionsServices::quizStorage()->questionsForDisplay($this->slug, $this->locale);
    }

    private function sync(): void
    {
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
    }

    /**
     * @param list<string> $tags
     */
    private function save(array $tags, bool $published): void
    {
        BlogServices::crud()->save(
            $this->slug,
            [
                'title' => 'Quiz fixture article',
                'date' => '2026-12-28',
                'tags' => $tags,
                'author' => 'Fixture Author',
                'excerpt' => 'A fixture article for the quiz tests.',
                'published' => $published,
            ],
            self::body(),
            $this->locale,
        );
    }

    private function quietOutput(): \Modules\Core\Interfaces\CLI\CliOutput
    {
        return new class () implements \Modules\Core\Interfaces\CLI\CliOutput {
            public function writeln(string $message): void
            {
            }
        };
    }

    private static function body(): string
    {
        return "## Middleware\n\n"
            . "The **middleware** runs before the router in this request pipeline.\n\n"
            . "Read about the middleware in the next paragraph of this short guide.\n\n"
            . "## Cache\n\n"
            . "The **cache** stores the rendered page for the next reader of this site.\n\n"
            . "The cache is cleared on every save of an article in the panel.\n\n"
            . "## Router\n\n"
            . "The **router** maps one path to one action in this small application.\n\n"
            . "Each router call happens once for every incoming request of the day.\n\n"
            . "## Service\n\n"
            . "The **service** holds the business rule of one small module in the tree.\n\n"
            . "The service is called by an action and never by a template in the theme.\n\n"
            . "## Migration\n\n"
            . "The **migration** creates the table for a module and can run again later.\n\n"
            . "Each migration stays honest and idempotent on a fresh database file.\n\n"
            . "## Template\n\n"
            . "The **template** renders the page inside the active theme of the whole site.\n\n"
            . "The template never writes to the database it only reads the stored data.\n";
    }
}
