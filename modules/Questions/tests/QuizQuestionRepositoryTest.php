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
        self::assertIsString($read[0]->id);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $read[0]->id);
        self::assertNull($read[0]->editedAt);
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
        self::assertSame(0, $groups[0]['edited_count']);
        self::assertSame('hash-alpha', $groups[0]['source_hash']);
        self::assertNotSame('', $groups[0]['generated_at']);
        self::assertSame('beta', $groups[1]['slug']);
        self::assertSame('en_US', $groups[1]['locale']);
        self::assertSame(3, $groups[1]['count']);
        self::assertSame('hash-beta', $groups[1]['source_hash']);
    }

    #[Test]
    public function theMigratorAddsTheEditedAtColumnToAnOldQuizTable(): void
    {
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/old.db');
        $pdo->exec('CREATE TABLE quiz_questions ('
            . ' id VARCHAR(32) PRIMARY KEY, subject_type VARCHAR(12) NOT NULL,'
            . ' subject_slug VARCHAR(200) NOT NULL, locale VARCHAR(10) NOT NULL,'
            . ' position INTEGER NOT NULL, prompt TEXT NOT NULL, options_json TEXT NOT NULL,'
            . ' correct_index INTEGER NOT NULL, source_hash VARCHAR(64) NOT NULL,'
            . ' generated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec("INSERT INTO quiz_questions (id, subject_type, subject_slug, locale, position, prompt, options_json, correct_index, source_hash) VALUES ('abcdef0123456789abcdef0123456789', 'article', 'old-article', 'sk_SK', 0, 'Old ____ prompt.', '[\"a\",\"b\",\"c\",\"d\"]', 0, 'old-hash')");
        $migrator = new QuestionsDatabaseMigrator($pdo);

        $migrator->run($this->quietOutput());
        $migrator->run($this->quietOutput());

        $columns = $pdo->query('PRAGMA table_info(quiz_questions)');
        self::assertInstanceOf(\PDOStatement::class, $columns);
        $names = array_column($columns->fetchAll(\PDO::FETCH_ASSOC), 'name');
        self::assertSame(1, \count(array_keys($names, 'edited_at', true)), 'edited_at exists once after two runs.');
        self::assertSame(1, \count(array_keys($names, 'origin_fingerprint', true)), 'origin_fingerprint exists once after two runs.');
        $row = $pdo->query("SELECT prompt, edited_at, origin_fingerprint FROM quiz_questions WHERE id = 'abcdef0123456789abcdef0123456789'");
        self::assertInstanceOf(\PDOStatement::class, $row);
        $data = $row->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($data);
        self::assertSame('Old ____ prompt.', $data['prompt']);
        self::assertNull($data['edited_at'], 'Old rows keep NULL in the new column.');
        self::assertNull($data['origin_fingerprint'], 'Old rows keep NULL in the origin column.');
    }

    #[Test]
    public function updatingAQuestionKeepsItsPositionAndSetsEditedAt(): void
    {
        $repository = $this->repository();
        $repository->replaceForSubject('article-update', 'sk_SK', [
            new QuizQuestion('First prompt ____ here.', ['one', 'two', 'three', 'four'], 2),
            new QuizQuestion('Second prompt ____ there.', ['five', 'six', 'seven', 'eight'], 0),
        ], 'hash-update');
        $before = $repository->findBySubject('article-update', 'sk_SK');
        $id = $before[0]->id;
        self::assertIsString($id);
        self::assertNotNull($repository->findQuestionForSubject('article-update', 'sk_SK', $id));
        self::assertNull($repository->findQuestionForSubject('other-article', 'sk_SK', $id));

        $updated = $repository->updateQuestionForSubject(
            'article-update',
            'sk_SK',
            $id,
            new QuizQuestion('Updated first ____ prompt.', ['alpha', 'beta', 'gamma', 'delta'], 3),
        );

        self::assertTrue($updated);
        self::assertFalse($repository->updateQuestionForSubject(
            'other-article',
            'sk_SK',
            $id,
            new QuizQuestion('Foreign ____ prompt.', ['a', 'b', 'c', 'd'], 0),
        ));
        $after = $repository->findBySubject('article-update', 'sk_SK');
        self::assertSame($id, $after[0]->id);
        self::assertSame('Updated first ____ prompt.', $after[0]->prompt);
        self::assertSame(['alpha', 'beta', 'gamma', 'delta'], $after[0]->options);
        self::assertSame(3, $after[0]->correctIndex);
        self::assertNotNull($after[0]->editedAt);
        self::assertSame($before[1]->id, $after[1]->id);
        self::assertSame('Second prompt ____ there.', $after[1]->prompt);
        self::assertNull($after[1]->editedAt);
        self::assertSame('hash-update', $repository->sourceHashForSubject('article-update', 'sk_SK'));
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        $positions = $pdo->query("SELECT id, position FROM quiz_questions WHERE subject_slug = 'article-update' ORDER BY position ASC");
        self::assertInstanceOf(\PDOStatement::class, $positions);
        $rows = $positions->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame($id, $rows[0]['id']);
        self::assertSame(0, (int) $rows[0]['position']);
    }

    #[Test]
    public function mergeForSubjectKeepsEditedRowsAheadAndRewritesTheHash(): void
    {
        $repository = $this->repository();
        $repository->replaceForSubject('article-merge', 'sk_SK', [
            new QuizQuestion('Generated one ____ here.', ['a', 'b', 'c', 'd'], 0),
            new QuizQuestion('Generated two ____ there.', ['e', 'f', 'g', 'h'], 1),
        ], 'hash-old');
        $before = $repository->findBySubject('article-merge', 'sk_SK');
        $id = $before[0]->id;
        self::assertIsString($id);
        $repository->updateQuestionForSubject(
            'article-merge',
            'sk_SK',
            $id,
            new QuizQuestion('Edited one ____ prompt.', ['i', 'j', 'k', 'l'], 2),
        );
        $edited = $repository->findBySubject('article-merge', 'sk_SK');
        $editedAt = $edited[0]->editedAt;
        self::assertNotNull($editedAt);
        self::assertSame(1, $repository->groups()[0]['edited_count']);

        $repository->mergeForSubject('article-merge', 'sk_SK', [
            new QuizQuestion('Generated one ____ here.', ['a', 'b', 'c', 'd'], 0),
            new QuizQuestion('Fresh generated ____ prompt.', ['q', 'r', 's', 't'], 3),
        ], 'hash-new');

        $after = $repository->findBySubject('article-merge', 'sk_SK');
        self::assertCount(2, $after);
        self::assertSame($id, $after[0]->id);
        self::assertSame('Edited one ____ prompt.', $after[0]->prompt);
        self::assertSame(['i', 'j', 'k', 'l'], $after[0]->options);
        self::assertSame(2, $after[0]->correctIndex);
        self::assertSame($editedAt, $after[0]->editedAt);
        self::assertSame('Fresh generated ____ prompt.', $after[1]->prompt);
        self::assertNull($after[1]->editedAt);
        self::assertSame('hash-new', $repository->sourceHashForSubject('article-merge', 'sk_SK'));
        self::assertSame(1, $repository->groups()[0]['edited_count']);

        $repository->replaceForSubject('article-merge', 'sk_SK', [
            new QuizQuestion('Regenerated ____ prompt.', ['u', 'v', 'w', 'x'], 0),
        ], 'hash-regenerated');
        self::assertSame(0, $repository->groups()[0]['edited_count']);
    }

    #[Test]
    public function mergeForSubjectKeepsSharedPromptSiblingsAndSkipsTheOriginOnly(): void
    {
        $repository = $this->repository();
        $shared = 'The ____ runs in this pipeline today.';
        $options = ['alpha', 'beta', 'gamma', 'delta'];
        $repository->replaceForSubject('article-siblings', 'sk_SK', [
            new QuizQuestion($shared, $options, 0),
            new QuizQuestion($shared, $options, 1),
            new QuizQuestion($shared, $options, 2),
        ], 'hash-siblings');
        $before = $repository->findBySubject('article-siblings', 'sk_SK');
        $id = $before[0]->id;
        self::assertIsString($id);
        self::assertTrue($repository->updateQuestionForSubject(
            'article-siblings',
            'sk_SK',
            $id,
            new QuizQuestion($shared, ['omega', 'sigma', 'kappa', 'lambda'], 0),
        ));
        self::assertTrue($repository->updateQuestionForSubject(
            'article-siblings',
            'sk_SK',
            $id,
            new QuizQuestion('Edited sibling ____ prompt.', ['omega', 'sigma', 'kappa', 'lambda'], 0),
        ), 'A second edit keeps the original fingerprint of the replaced question.');

        $repository->mergeForSubject('article-siblings', 'sk_SK', [
            new QuizQuestion($shared, $options, 0),
            new QuizQuestion($shared, $options, 1),
            new QuizQuestion($shared, $options, 2),
        ], 'hash-new');

        $after = $repository->findBySubject('article-siblings', 'sk_SK');
        self::assertCount(3, $after, 'Only the replaced origin question is skipped; its siblings stay.');
        self::assertSame($id, $after[0]->id);
        self::assertSame('Edited sibling ____ prompt.', $after[0]->prompt);
        self::assertSame(['omega', 'sigma', 'kappa', 'lambda'], $after[0]->options);
        self::assertSame(1, $after[1]->correctIndex);
        self::assertSame(2, $after[2]->correctIndex);
    }

    #[Test]
    public function deletionMemoryStaysScopedToItsSubjectAndLocale(): void
    {
        $repository = $this->repository();
        $first = new QuizQuestion('Scoped one ____ prompt.', ['alpha', 'beta', 'gamma', 'delta'], 0);
        $second = new QuizQuestion('Scoped two ____ prompt.', ['one', 'two', 'three', 'four'], 2);
        $subjects = [
            ['scope-a', 'sk_SK'],
            ['scope-a', 'en_US'],
            ['scope-b', 'sk_SK'],
        ];

        foreach ($subjects as [$slug, $locale]) {
            $repository->replaceForSubject($slug, $locale, [$first, $second], 'hash-scope');
        }

        $aSk = $repository->findBySubject('scope-a', 'sk_SK');
        self::assertIsString($aSk[0]->id);
        self::assertTrue($repository->deleteQuestionForSubject('scope-a', 'sk_SK', $aSk[0]->id));

        $bSk = $repository->findBySubject('scope-b', 'sk_SK');
        self::assertIsString($bSk[0]->id);
        self::assertTrue($repository->deleteQuestionForSubject('scope-b', 'sk_SK', $bSk[0]->id));

        self::assertSame([$first->fingerprint() => true], $repository->suppressedFingerprints('scope-a', 'sk_SK'));
        self::assertSame([$first->fingerprint() => true], $repository->suppressedFingerprints('scope-b', 'sk_SK'));
        self::assertSame([], $repository->suppressedFingerprints('scope-a', 'en_US'), 'Deletion memory stays in its own locale.');

        $remaining = $repository->findBySubject('scope-a', 'sk_SK');
        self::assertIsString($remaining[0]->id);
        self::assertTrue($repository->deleteQuestionForSubject('scope-a', 'sk_SK', $remaining[0]->id));

        self::assertSame([], $repository->suppressedFingerprints('scope-a', 'sk_SK'), 'Deleting the last question clears only its subject memory.');
        self::assertSame([$first->fingerprint() => true], $repository->suppressedFingerprints('scope-b', 'sk_SK'), 'Another subject keeps its deletion memory.');
        self::assertSame([], $repository->suppressedFingerprints('scope-a', 'en_US'));
    }

    #[Test]
    public function editedOriginFingerprintStaysScopedToItsSubjectAndLocale(): void
    {
        $repository = $this->repository();
        $first = new QuizQuestion('Scoped origin ____ prompt.', ['alpha', 'beta', 'gamma', 'delta'], 0);
        $second = new QuizQuestion('Scoped sibling ____ prompt.', ['one', 'two', 'three', 'four'], 2);
        $subjects = [
            ['origin-a', 'sk_SK'],
            ['origin-a', 'en_US'],
            ['origin-b', 'sk_SK'],
        ];

        foreach ($subjects as [$slug, $locale]) {
            $repository->replaceForSubject($slug, $locale, [$first, $second], 'hash-origin');
        }

        $row = $repository->findBySubject('origin-a', 'sk_SK')[0];
        $id = $row->id;
        self::assertIsString($id);
        $edited = new QuizQuestion('Edited origin ____ prompt.', ['omega', 'sigma', 'kappa', 'lambda'], 1);

        self::assertFalse($repository->updateQuestionForSubject('origin-a', 'en_US', $id, $edited));
        self::assertFalse($repository->updateQuestionForSubject('origin-b', 'sk_SK', $id, $edited));
        self::assertTrue($repository->updateQuestionForSubject('origin-a', 'sk_SK', $id, $edited));

        foreach ($subjects as [$slug, $locale]) {
            $repository->mergeForSubject($slug, $locale, [$first, $second], 'hash-next');
        }

        $aSk = $repository->findBySubject('origin-a', 'sk_SK');
        self::assertCount(2, $aSk);
        self::assertSame($id, $aSk[0]->id);
        self::assertSame('Edited origin ____ prompt.', $aSk[0]->prompt);
        self::assertNotNull($aSk[0]->editedAt);
        self::assertSame($second->prompt, $aSk[1]->prompt);
        self::assertNull($aSk[1]->editedAt);

        foreach ([['origin-a', 'en_US'], ['origin-b', 'sk_SK']] as [$slug, $locale]) {
            $rows = $repository->findBySubject($slug, $locale);
            self::assertSame([$first->prompt, $second->prompt], array_map(
                static fn (QuizQuestion $question): string => $question->prompt,
                $rows,
            ), 'Another subject keeps its generated origin question.');
            self::assertNull($rows[0]->editedAt, 'A wrong subject or locale update changes nothing.');
        }
    }

    #[Test]
    public function theMigratorCreatesTheDeletionMemoryTableOnce(): void
    {
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/memory.db');
        $migrator = new QuestionsDatabaseMigrator($pdo);

        $migrator->run($this->quietOutput());
        $migrator->run($this->quietOutput());

        $table = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :name");
        self::assertInstanceOf(\PDOStatement::class, $table);
        $table->execute(['name' => 'quiz_deleted_questions']);
        self::assertSame(1, (int) $table->fetchColumn(), 'The deletion memory table exists once after two runs.');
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
