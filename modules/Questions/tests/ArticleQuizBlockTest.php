<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Blog\Application\BlogServices;
use Modules\Blog\Application\Services\BlogCrudService;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\Question;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Questions\Interfaces\HTTP\QuestionBlockRenderer;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * ArticleQuizBlockTest: the quiz block on the article page.
 *
 * Drives the INSTALLED copy under src/Modules/Questions. Each case saves its
 * own `test`-tagged fixture article through the Blog writer and deletes it in
 * tearDown(), so the test does not depend on the live published set.
 */
final class ArticleQuizBlockTest extends TestCase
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

        $this->tmpDir = sys_get_temp_dir() . '/nativa-article-quiz-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_CONFIG=' . $this->tmpDir . '/config.db');
        putenv('DB_QUESTIONS=' . $this->tmpDir . '/questions.db');
        DatabaseConnectionManager::resetInstance();
        SettingsServices::reset();
        QuestionsServices::reset();
        BlogServices::reset();

        if (class_exists(SettingsDatabaseMigrator::class)) {
            (new SettingsDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/config.db')))->run($this->quietOutput());
        }

        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        (new QuestionsDatabaseMigrator($pdo))->run($this->quietOutput());

        $this->locale = ContentLocaleServices::mapper()->defaultLocale();
        $this->slug = 'quiz-fixture-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/src/Modules/Questions') && '' !== $this->slug) {
            BlogServices::crud()->delete($this->slug, $this->locale);
            QuestionsServices::reset();
            BlogServices::reset();
            SettingsServices::reset();
            ContentLocaleServices::reset();

            putenv('DB_CONFIG');
            putenv('DB_QUESTIONS');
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
    public function anArticleWithEnoughSectionsShowsItsQuiz(): void
    {
        $this->save(['test', 'php'], self::body());
        $this->sync();

        $html = $this->render();

        self::assertStringContainsString('id="article-quiz"', $html, 'A `test`-tagged article renders the quiz section.');
        $count = substr_count($html, 'name="choice[') / 4;

        self::assertSame(6, $count, 'The six-section quiz lists one question per central term.');
    }

    #[Test]
    public function anArticleWithOneQuestionShowsItsQuiz(): void
    {
        $this->save(['test'], "## Cache\n\n"
            . "The **cache** stores the page and answers the next reader now.\n\n"
            . "The cache changed in versions 1 2 3 4 last year.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n");
        $this->sync();

        $html = $this->render();
        $count = substr_count($html, 'name="choice[') / 4;

        self::assertStringContainsString('id="article-quiz"', $html, 'A `test`-tagged article with one question renders the quiz section.');
        self::assertSame(1, $count, 'The quiz carries the one question the article supplies.');
    }

    #[Test]
    public function anUntaggedArticleRendersNoQuiz(): void
    {
        $this->save(['php'], self::body());
        $this->sync();

        $html = $this->render();

        self::assertStringNotContainsString('id="article-quiz"', $html, 'An article without the `test` tag renders no quiz.');
    }

    #[Test]
    public function aShortArticleRendersNoQuiz(): void
    {
        $this->save(['test'], 'Only one short sentence sits here in this text.');
        $this->sync();

        $html = $this->render();

        self::assertStringNotContainsString('id="article-quiz"', $html, 'A short tagged article renders no quiz.');
    }

    #[Test]
    public function anArticleWithNoStoredQuizRendersNoQuiz(): void
    {
        $this->save(['test'], self::body());

        $html = $this->render();

        self::assertStringNotContainsString('id="article-quiz"', $html, 'A tagged article with no stored rows renders no quiz.');
    }

    #[Test]
    public function anUntaggedArticleWithStoredRowsRendersNoQuiz(): void
    {
        $this->save(['test'], self::body());
        $this->sync();
        self::assertNotSame([], QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale));

        $this->save(['php'], self::body());

        $html = $this->render();

        self::assertStringNotContainsString('id="article-quiz"', $html, 'Stored rows on an untagged article render no quiz.');
    }

    #[Test]
    public function aDraftArticleWithStoredRowsRendersNoQuiz(): void
    {
        $this->save(['test'], self::body(), false);
        $this->sync();
        self::assertNotSame([], QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale));

        $html = $this->render();

        self::assertStringNotContainsString('id="article-quiz"', $html, 'Stored rows on a draft article render no quiz.');
    }

    #[Test]
    public function noCorrectOptionIsMarkedBeforeSubmit(): void
    {
        $this->save(['test'], self::body());
        $this->sync();

        $html = $this->render();
        $quiz = substr($html, (int) strpos($html, 'id="article-quiz"'), (int) strpos($html, 'id="questions"') - (int) strpos($html, 'id="article-quiz"'));

        self::assertStringNotContainsString('correct', strtolower($quiz), 'The unanswered form carries no correct marker.');
        self::assertStringNotContainsString('data-correct', $quiz);
    }

    #[Test]
    public function theQuizEmitsOnlyExistingQuestionsClasses(): void
    {
        $this->save(['test'], self::body());
        $this->sync();

        $html = $this->render();
        $start = (int) strpos($html, 'id="article-quiz"');
        $end = (int) strpos($html, 'id="questions"');
        $quiz = substr($html, $start, $end - $start);

        preg_match_all('/class="([^"]*)"/', $quiz, $matches);

        $classes = [];

        foreach ($matches[1] as $attribute) {
            foreach (explode(' ', $attribute) as $class) {
                if ('' !== $class) {
                    $classes[$class] = true;
                }
            }
        }

        self::assertNotSame([], $classes, 'The quiz markup carries classes.');

        foreach (array_keys($classes) as $class) {
            self::assertStringStartsWith('st-questions', $class, sprintf('The quiz emits only existing questions classes, saw `%s`.', $class));
        }
    }

    #[Test]
    public function aPageRendersNoQuiz(): void
    {
        $html = QuestionBlockRenderer::render('fixture-page', Question::SUBJECT_PAGE, $this->locale, [], [], 'st');

        self::assertStringNotContainsString('id="article-quiz"', $html, 'A page subject renders no quiz.');
    }

    /**
     * @param list<string> $tags
     */
    private function save(array $tags, string $body, bool $published = true): void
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
            $body,
            $this->locale,
        );
    }

    private function sync(): void
    {
        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);
    }

    private function render(): string
    {
        return QuestionBlockRenderer::render($this->slug, Question::SUBJECT_ARTICLE, $this->locale, [], [], 'st');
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
