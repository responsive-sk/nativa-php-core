<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Questions\Domain\Entities\QuizQuestion;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Questions\Infrastructure\Persistence\Repositories\QuizQuestionRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * QuizQuestionRepositoryTest: the quiz_questions table and its repository.
 *
 * Each case runs against a temporary questions.db, so nothing touches the
 * install's own database. Like every module test it drives the INSTALLED copy
 * under src/Modules/Questions and skips when the module is absent.
 */
final class QuizQuestionRepositoryTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir = '';

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')) {
            $this->markTestSkipped('Questions is not installed.');
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-quiz-repo-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_QUESTIONS=' . $this->tmpDir . '/questions.db');
        DatabaseConnectionManager::resetInstance();

        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        (new QuestionsDatabaseMigrator($pdo))->run($this->quietOutput());
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/src/Modules/Questions') && '' !== $this->tmpDir && is_dir($this->tmpDir)) {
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
    public function theMigratorIsIdempotentWithTheQuizTable(): void
    {
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/fresh.db');
        $migrator = new QuestionsDatabaseMigrator($pdo);

        $migrator->run($this->quietOutput());
        $migrator->run($this->quietOutput());

        $table = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");
        self::assertInstanceOf(\PDOStatement::class, $table);
        $table->execute(['name' => 'quiz_questions']);
        self::assertSame(1, (int) $table->fetchColumn(), 'The quiz_questions table exists once after two runs.');

        $index = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = :name");
        self::assertInstanceOf(\PDOStatement::class, $index);
        $index->execute(['name' => 'idx_quiz_questions_subject']);
        self::assertSame(1, (int) $index->fetchColumn(), 'The unique quiz index exists once after two runs.');
    }

    #[Test]
    public function aSavedQuizReadsBackInPositionOrder(): void
    {
        $repository = $this->repository();
        $questions = [
            new QuizQuestion('First prompt ____ here.', ['one', 'two', 'three', 'four'], 2),
            new QuizQuestion('Second prompt ____ there.', ['five', 'six', 'seven', 'eight'], 0),
        ];

        $repository->replaceForSubject('article-one', 'sk_SK', $questions, 'hash-a');

        $read = $repository->findBySubject('article-one', 'sk_SK');

        self::assertCount(2, $read);
        self::assertSame('First prompt ____ here.', $read[0]->prompt);
        self::assertSame(['one', 'two', 'three', 'four'], $read[0]->options);
        self::assertSame(2, $read[0]->correctIndex);
        self::assertSame('Second prompt ____ there.', $read[1]->prompt);
        self::assertSame(0, $read[1]->correctIndex);
        self::assertSame('hash-a', $repository->sourceHashForSubject('article-one', 'sk_SK'));
        self::assertSame(2, $repository->countAll());
    }

    #[Test]
    public function replacingAQuizDoesNotDuplicateRows(): void
    {
        $repository = $this->repository();
        $first = [
            new QuizQuestion('Old prompt one ____.', ['a', 'b', 'c', 'd'], 1),
            new QuizQuestion('Old prompt two ____.', ['e', 'f', 'g', 'h'], 0),
        ];
        $second = [
            new QuizQuestion('New prompt one ____.', ['i', 'j', 'k', 'l'], 3),
            new QuizQuestion('New prompt two ____.', ['m', 'n', 'o', 'p'], 2),
        ];

        $repository->replaceForSubject('article-two', 'sk_SK', $first, 'hash-old');
        $repository->replaceForSubject('article-two', 'sk_SK', $second, 'hash-new');

        $read = $repository->findBySubject('article-two', 'sk_SK');

        self::assertCount(2, $read);
        self::assertSame(['New prompt one ____.', 'New prompt two ____.'], array_map(
            static fn (QuizQuestion $question): string => $question->prompt,
            $read,
        ));
        self::assertSame(2, $repository->countAll());
        self::assertSame('hash-new', $repository->sourceHashForSubject('article-two', 'sk_SK'));
    }

    #[Test]
    public function deletingAQuizRemovesItsRowsOnly(): void
    {
        $repository = $this->repository();
        $repository->replaceForSubject('article-three', 'sk_SK', [
            new QuizQuestion('First ____.', ['a', 'b', 'c', 'd'], 0),
            new QuizQuestion('Second ____.', ['e', 'f', 'g', 'h'], 1),
        ], 'hash-three');
        $repository->replaceForSubject('article-four', 'sk_SK', [
            new QuizQuestion('Other ____.', ['i', 'j', 'k', 'l'], 2),
        ], 'hash-four');

        $removed = $repository->deleteForSubject('article-three', 'sk_SK');

        self::assertSame(2, $removed);
        self::assertSame([], $repository->findBySubject('article-three', 'sk_SK'));
        self::assertCount(1, $repository->findBySubject('article-four', 'sk_SK'));
        self::assertSame(1, $repository->countAll());
    }

    #[Test]
    public function groupsListStoredQuizzesWithCounts(): void
    {
        $repository = $this->repository();
        $repository->replaceForSubject('alpha', 'sk_SK', [
            new QuizQuestion('Alpha one ____.', ['a', 'b', 'c', 'd'], 0),
            new QuizQuestion('Alpha two ____.', ['e', 'f', 'g', 'h'], 1),
        ], 'hash-alpha');
        $repository->replaceForSubject('beta', 'en_US', [
            new QuizQuestion('Beta one ____.', ['i', 'j', 'k', 'l'], 2),
            new QuizQuestion('Beta two ____.', ['m', 'n', 'o', 'p'], 3),
            new QuizQuestion('Beta three ____.', ['q', 'r', 's', 't'], 0),
        ], 'hash-beta');

        $groups = $repository->groups();

        self::assertCount(2, $groups);
        self::assertSame('alpha', $groups[0]['slug']);
        self::assertSame('sk_SK', $groups[0]['locale']);
        self::assertSame(2, $groups[0]['count']);
        self::assertSame('hash-alpha', $groups[0]['source_hash']);
        self::assertNotSame('', $groups[0]['generated_at']);
        self::assertSame('beta', $groups[1]['slug']);
        self::assertSame('en_US', $groups[1]['locale']);
        self::assertSame(3, $groups[1]['count']);
        self::assertSame('hash-beta', $groups[1]['source_hash']);
    }

    private function repository(): QuizQuestionRepository
    {
        return new QuizQuestionRepository(
            DatabaseConnectionManager::instance()->connect('questions'),
        );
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
