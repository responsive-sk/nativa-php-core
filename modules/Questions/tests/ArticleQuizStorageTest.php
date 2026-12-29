<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Blog\Application\BlogServices;
use Modules\Blog\Application\Services\BlogCrudService;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Questions\Application\QuestionsServices;
use Modules\Questions\Domain\Entities\QuizQuestion;
use Modules\Questions\Infrastructure\Persistence\Migrations\QuestionsDatabaseMigrator;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * ArticleQuizStorageTest: syncing, pruning and editing stored article quizzes.
 *
 * Each case saves its own fixture article through the Blog writer, gives
 * Questions a temporary DB_QUESTIONS, and deletes the fixture in tearDown().
 * It drives the INSTALLED copy under src/Modules/Questions.
 */
final class ArticleQuizStorageTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir = '';

    private string $slug = '';

    private string $locale = '';

    /** @var list<string> */
    private array $slugs = [];

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')) {
            $this->markTestSkipped('Questions is not installed.');
        }

        if (!class_exists(BlogServices::class) || !class_exists(BlogCrudService::class)) {
            $this->markTestSkipped('Blog is not installed.');
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-quiz-storage-' . bin2hex(random_bytes(6));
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
        $this->slug = 'quiz-storage-' . bin2hex(random_bytes(4));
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
    public function savingATaggedArticleStoresItsQuiz(): void
    {
        $this->save(['test', 'php'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));

        $count = QuestionsServices::quizStorage()->sync($this->slug, $this->locale);

        self::assertGreaterThan(0, $count);
        $stored = QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale);
        self::assertCount($count, $stored);
        self::assertSame($count, QuestionsServices::quizRepository()->countAll());

        foreach ($stored as $question) {
            self::assertCount(4, $question->options);
            self::assertGreaterThanOrEqual(0, $question->correctIndex);
            self::assertLessThanOrEqual(3, $question->correctIndex);
        }
    }

    #[Test]
    public function anUntaggedArticleStoresNoQuiz(): void
    {
        $this->save(['php'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));

        $count = QuestionsServices::quizStorage()->sync($this->slug, $this->locale);

        self::assertSame(0, $count);
        self::assertSame([], QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale));
        self::assertSame([], QuestionsServices::quizRepository()->groups());
    }

    #[Test]
    public function syncingAnUnchangedArticleKeepsItsRows(): void
    {
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));

        $storage = QuestionsServices::quizStorage();
        $first = $storage->sync($this->slug, $this->locale);
        $idsBefore = $this->storedIds();
        $second = $storage->sync($this->slug, $this->locale);

        self::assertSame($first, $second);
        self::assertSame($idsBefore, $this->storedIds(), 'An unchanged sync keeps the stored row ids.');
        self::assertCount($first, $this->storedIds());
    }

    #[Test]
    public function anUnchangedSyncKeepsAnEditedQuestion(): void
    {
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service']));
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        $before = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(4, $before);
        $id = $before[0]->id;
        self::assertIsString($id);
        $editedPrompt = 'The manually edited ____ runs after any cache in this pipeline.';
        self::assertTrue($repository->updateQuestionForSubject(
            $this->slug,
            $this->locale,
            $id,
            new QuizQuestion($editedPrompt, ['middleware', 'cache', 'router', 'service'], 0),
        ));
        $idsBefore = $this->storedIds();

        $count = $storage->sync($this->slug, $this->locale);

        self::assertSame(4, $count);
        self::assertSame($idsBefore, $this->storedIds(), 'An unchanged sync keeps every stored row id.');
        $after = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(4, $after, 'No original generated question returns beside the edited row.');
        self::assertSame($id, $after[0]->id);
        self::assertSame($editedPrompt, $after[0]->prompt);
        self::assertNotNull($after[0]->editedAt);
    }

    #[Test]
    public function anEditedQuestionStaysWhenTheBodyChanges(): void
    {
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service']));
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        $before = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(4, $before);
        $id = $before[0]->id;
        self::assertIsString($id);
        $oldPrompt = $before[0]->prompt;
        $editedPrompt = 'The manually edited ____ runs after any cache in this pipeline.';
        self::assertTrue($repository->updateQuestionForSubject(
            $this->slug,
            $this->locale,
            $id,
            new QuizQuestion($editedPrompt, ['middleware', 'cache', 'router', 'service'], 0),
        ));

        $this->save(['test'], self::body(['storage', 'parser', 'signals', 'routing']));
        $storage->sync($this->slug, $this->locale);

        $after = $repository->findBySubject($this->slug, $this->locale);
        $prompts = array_map(
            static fn (QuizQuestion $question): string => $question->prompt,
            $after,
        );
        self::assertCount(5, $after, 'The edited row stays ahead of the new generated rows.');
        self::assertSame($id, $after[0]->id);
        self::assertSame($editedPrompt, $after[0]->prompt);
        self::assertNotNull($after[0]->editedAt);
        self::assertNotContains($oldPrompt, $prompts, 'The replaced generated origin stays gone.');
        self::assertContains(
            'The ____ runs inside the pipeline for every request today.',
            $prompts,
            'The new generated questions are stored beside the edited row.',
        );
    }

    #[Test]
    public function editingTheBodyReplacesStoredQuestions(): void
    {
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));
        $storage = QuestionsServices::quizStorage();
        $storage->sync($this->slug, $this->locale);
        $oldPrompts = $this->storedPrompts();

        $this->save(['test'], self::body(['storage', 'parser', 'signals', 'routing', 'lexicon', 'queue']));
        $storage->sync($this->slug, $this->locale);
        $newPrompts = $this->storedPrompts();

        self::assertNotSame($oldPrompts, $newPrompts);
        foreach ($oldPrompts as $old) {
            self::assertNotContains($old, $newPrompts, 'An old prompt is gone after the body changed.');
        }
        self::assertContains(
            'The ____ runs inside the pipeline for every request today.',
            $newPrompts,
            'The stored prompts come from the edited body.',
        );
    }

    #[Test]
    public function deletingTheTagOrArticleRemovesStoredQuestions(): void
    {
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        self::assertNotSame([], $repository->findBySubject($this->slug, $this->locale));

        $this->save(['php'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));
        $storage->sync($this->slug, $this->locale);
        self::assertSame([], $repository->findBySubject($this->slug, $this->locale), 'Removing the test tag prunes the rows.');

        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']));
        $storage->sync($this->slug, $this->locale);
        self::assertNotSame([], $repository->findBySubject($this->slug, $this->locale));

        BlogServices::crud()->delete($this->slug, $this->locale);
        $storage->sync($this->slug, $this->locale);
        self::assertSame([], $repository->findBySubject($this->slug, $this->locale), 'Deleting the article prunes the rows.');
    }

    #[Test]
    public function syncAllStoresEveryTaggedArticleAndPrunesStaleSubjects(): void
    {
        $tagged = $this->slug . '-tagged';
        $untagged = $this->slug . '-untagged';
        $this->save(['test'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']), $tagged);
        $this->save(['php'], self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']), $untagged);

        $repository = QuestionsServices::quizRepository();
        $repository->replaceForSubject('ghost-' . $this->slug, $this->locale, [
            new QuizQuestion('Ghost ____ prompt.', ['a', 'b', 'c', 'd'], 1),
        ], 'ghost-hash');

        $result = QuestionsServices::quizStorage()->syncAll();

        self::assertNotSame([], $repository->findBySubject($tagged, $this->locale));
        self::assertSame([], $repository->findBySubject($untagged, $this->locale));
        self::assertSame([], $repository->findBySubject('ghost-' . $this->slug, $this->locale));
        self::assertSame($repository->countAll(), $result['questions']);
        self::assertSame(\count($repository->groups()), $result['articles']);
    }

    #[Test]
    public function syncStoresTheGeneratorSourceHash(): void
    {
        $body = self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']);
        $this->save(['test'], $body);
        $storedBody = trim($body, "\n");

        QuestionsServices::quizStorage()->sync($this->slug, $this->locale);

        self::assertSame(
            QuestionsServices::quizGenerator()->sourceHash($storedBody),
            QuestionsServices::quizRepository()->sourceHashForSubject($this->slug, $this->locale),
            'Sync stores the generator source hash, not the raw body hash.',
        );
    }

    #[Test]
    public function aRulesVersionChangeMarksStoredRowsStale(): void
    {
        $body = self::body(['middleware', 'cache', 'router', 'service', 'migration', 'template']);
        $this->save(['test'], $body);
        $storedBody = trim($body, "\n");
        $oldHash = hash('sha256', $storedBody);
        $repository = QuestionsServices::quizRepository();
        $repository->replaceForSubject($this->slug, $this->locale, [
            new QuizQuestion('Old ____ prompt.', ['a', 'b', 'c', 'd'], 0),
        ], $oldHash);
        $storage = QuestionsServices::quizStorage();

        self::assertTrue(
            $storage->isStale($this->slug, $this->locale, $oldHash),
            'A body-only hash from older rules is stale.',
        );

        $storage->sync($this->slug, $this->locale);
        $storedHash = $repository->sourceHashForSubject($this->slug, $this->locale);

        self::assertSame(QuestionsServices::quizGenerator()->sourceHash($storedBody), $storedHash);
        self::assertNotContains('Old ____ prompt.', $this->storedPrompts());
        self::assertFalse(
            $storage->isStale($this->slug, $this->locale, (string) $storedHash),
            'After sync the stored hash equals the current generator fingerprint.',
        );
    }

    #[Test]
    public function aDeletedQuestionStaysHiddenAcrossAnAutomaticSync(): void
    {
        $this->save(['test'], self::distinctBody());
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        $before = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(5, $before);
        $deleted = $before[1];
        self::assertIsString($deleted->id);
        self::assertTrue(
            $repository->deleteQuestionForSubject($this->slug, $this->locale, $deleted->id),
            'Deleting one stored question removes its row.',
        );

        $this->save(['test'], self::distinctBody(true));
        $storage->sync($this->slug, $this->locale);
        $prompts = $this->storedPrompts();

        self::assertNotContains(
            $deleted->prompt,
            $prompts,
            'A deleted prompt stays hidden after an automatic sync of an edited body.',
        );
        self::assertContains($before[0]->prompt, $prompts);
        self::assertContains($before[4]->prompt, $prompts);
        self::assertContains('The ____ renders the page inside the active theme of the whole site.', $prompts);
        self::assertCount(5, $prompts, 'Four kept prompts and the new template prompt remain.');

        $ids = $this->storedIds();
        $storage->sync($this->slug, $this->locale);

        self::assertSame($ids, $this->storedIds(), 'An unchanged sync after a deletion keeps its rows.');
        self::assertNotContains($deleted->prompt, $this->storedPrompts());
    }

    #[Test]
    public function regenerateRestoresADeletedQuestion(): void
    {
        $this->save(['test'], self::distinctBody());
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        $before = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(5, $before);
        $deleted = $before[1];
        self::assertIsString($deleted->id);
        self::assertTrue($repository->deleteQuestionForSubject($this->slug, $this->locale, $deleted->id));

        $storage->sync($this->slug, $this->locale, true);
        $prompts = $this->storedPrompts();

        self::assertCount(5, $prompts);
        self::assertContains($deleted->prompt, $prompts, 'Regenerate restores the deleted prompt.');
        self::assertSame([], $repository->suppressedFingerprints($this->slug, $this->locale));
    }

    #[Test]
    public function deletingTheLastQuestionLetsALaterSyncRebuildTheQuiz(): void
    {
        $this->save(['test'], self::distinctBody());
        $storage = QuestionsServices::quizStorage();
        $repository = QuestionsServices::quizRepository();
        $storage->sync($this->slug, $this->locale);
        $before = $repository->findBySubject($this->slug, $this->locale);
        self::assertCount(5, $before);

        foreach ($before as $question) {
            self::assertIsString($question->id);
            self::assertTrue($repository->deleteQuestionForSubject($this->slug, $this->locale, $question->id));
        }

        self::assertSame([], $repository->findBySubject($this->slug, $this->locale));
        $storage->sync($this->slug, $this->locale);
        $prompts = $this->storedPrompts();

        self::assertCount(5, $prompts, 'A later automatic sync rebuilds a fully deleted quiz.');

        foreach ($before as $question) {
            self::assertContains($question->prompt, $prompts);
        }
    }

    private static function distinctBody(bool $includeTemplate = false): string
    {
        $sections = [
            [
                'middleware',
                'The **middleware** runs before the router in this request pipeline.',
                'Read about the middleware in the next paragraph of this short guide.',
            ],
            [
                'cache',
                'The **cache** stores the rendered page for the next reader of this site.',
                'The cache is cleared on every save of an article in the panel.',
            ],
            [
                'router',
                'The **router** maps one path to one action in this small application.',
                'Each router call happens once for every incoming request of the day.',
            ],
            [
                'service',
                'The **service** holds the business rule of one small module in the tree.',
                'The service is called by an action and never by a template in the theme.',
            ],
            [
                'migration',
                'The **migration** creates the table for a module and can run again later.',
                'Each migration stays honest and idempotent on a fresh database file.',
            ],
        ];

        if ($includeTemplate) {
            $sections[] = [
                'template',
                'The **template** renders the page inside the active theme of the whole site.',
                'The template never writes to the database it only reads the stored data.',
            ];
        }

        $body = '';

        foreach ($sections as $section) {
            $body .= '## ' . ucfirst($section[0]) . "\n\n"
                . $section[1] . "\n\n"
                . $section[2] . "\n\n";
        }

        return $body;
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
                'title'       => 'Quiz storage fixture',
                'date'        => '2026-12-28',
                'tags'        => $tags,
                'author'      => 'Fixture Author',
                'excerpt'     => 'A fixture article for the quiz storage tests.',
                'published'   => true,
            ],
            $body,
            $this->locale,
        );
    }

    /**
     * @return list<string>
     */
    private function storedPrompts(): array
    {
        return array_map(
            static fn (QuizQuestion $question): string => $question->prompt,
            QuestionsServices::quizRepository()->findBySubject($this->slug, $this->locale),
        );
    }

    /**
     * @return list<string>
     */
    private function storedIds(): array
    {
        $pdo = new \PDO('sqlite:' . $this->tmpDir . '/questions.db');
        $stmt = $pdo->prepare('SELECT id FROM quiz_questions ORDER BY position');
        self::assertInstanceOf(\PDOStatement::class, $stmt);
        $stmt->execute();
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        return is_array($ids) ? array_values(array_map(static fn (mixed $id): string => (string) $id, $ids)) : [];
    }

    /**
     * @param list<string> $terms
     */
    private static function body(array $terms): string
    {
        $sentence = str_contains($terms[0], 'storage')
            ? 'runs inside the pipeline for every request today'
            : 'runs before the router in this request pipeline';
        $body = '';

        foreach ($terms as $term) {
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
