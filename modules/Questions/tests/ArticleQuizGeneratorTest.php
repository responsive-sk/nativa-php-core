<?php

declare(strict_types = 1);

namespace Modules\Questions\Tests;

use Modules\Questions\Application\Services\ArticleQuizGenerator;
use Modules\Questions\Domain\Entities\QuizQuestion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ArticleQuizGeneratorTest: the deterministic article quiz generator.
 *
 * Drives the INSTALLED copy under src/Modules/Questions and skips on a
 * kernel-only tree.
 */
final class ArticleQuizGeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')) {
            $this->markTestSkipped('Questions is not installed.');
        }
    }

    protected function tearDown(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Questions')) {
            $this->markTestSkipped('Questions is not installed.');
        }

        parent::tearDown();
    }

    #[Test]
    public function theGeneratorNeedsOnlyTheBody(): void
    {
        $questions = (new ArticleQuizGenerator())->generate(self::body(), 'fixture', 'sk_SK');

        self::assertGreaterThanOrEqual(5, \count($questions), 'A rich fixture body yields at least five questions.');
        self::assertLessThanOrEqual(6, \count($questions), 'The generator caps an article at six questions.');

        foreach ($questions as $question) {
            self::assertStringContainsString('____', $question->prompt, 'Every prompt blanks its key term.');
            self::assertCount(4, $question->options, 'Every question carries four options.');
            self::assertGreaterThanOrEqual(0, $question->correctIndex);
            self::assertLessThan(4, $question->correctIndex);
        }
    }

    #[Test]
    public function theSameArticleAlwaysYieldsTheSameQuiz(): void
    {
        $generator = new ArticleQuizGenerator();
        $first = $generator->generate(self::body(), 'fixture', 'sk_SK');
        $second = $generator->generate(self::body(), 'fixture', 'sk_SK');

        self::assertSame(self::shape($first), self::shape($second), 'The same body, slug and locale give the same quiz.');
    }

    #[Test]
    public function theOptionsAreFourDistinctStrings(): void
    {
        $questions = (new ArticleQuizGenerator())->generate(self::body(), 'fixture', 'sk_SK');

        foreach ($questions as $question) {
            $lower = array_map(mb_strtolower(...), $question->options);

            self::assertCount(4, array_unique($lower), 'Options are distinct even after case folding.');
            self::assertSame($question->options[$question->correctIndex], $question->correctOption());
        }
    }

    #[Test]
    public function aBodyWithEllipsisClausesKeepsCleanPrompts(): void
    {
        $body = "## Middleware\n\n"
            . "The **middleware** runs before the router ... and can stop a request here.\n\n"
            . "Read about the middleware in the next short paragraph of this small guide.\n\n"
            . "## Cache\n\n"
            . "A **cache** stores the rendered page ... and answers the next reader now.\n\n"
            . "The cache is cleared on every save of an article inside the panel today.\n\n"
            . "## Router\n\n"
            . "The **router** maps one path ... to one action in this small application.\n\n"
            . "Each router call happens once for every incoming request of the day.\n\n"
            . "## Service\n\n"
            . "A **service** holds the rule ... of one small module in this tree now.\n\n"
            . "A service is called by an action and never by a template in the theme.\n";

        $questions = (new ArticleQuizGenerator())->generate($body, 'ellipsis', 'sk_SK');

        self::assertGreaterThanOrEqual(3, \count($questions), 'The ellipsis fixture still yields a quiz.');

        foreach ($questions as $question) {
            self::assertStringNotContainsString('..', $question->prompt, 'A run of dots must not leave a stray dot pair.');
            self::assertStringNotContainsString('…', $question->prompt, 'The ellipsis terminator is dropped from the prompt.');
        }
    }

    #[Test]
    public function theTagGateAcceptsOnlyTheTestTag(): void
    {
        $generator = new ArticleQuizGenerator();

        self::assertTrue($generator->appliesTo(['php', 'test']), 'A tags list carrying `test` turns the quiz on.');
        self::assertFalse($generator->appliesTo(['php', 'testing']), 'A different tag is not the gate.');
        self::assertFalse($generator->appliesTo(['php']), 'An untagged article keeps its quiz off.');
        self::assertFalse($generator->appliesTo([]), 'No tags means no quiz.');
    }

    #[Test]
    public function aShortBodyYieldsNoQuiz(): void
    {
        $generator = new ArticleQuizGenerator();

        $questions = $generator->generate('Only one short sentence sits here in this text.', 'short', 'sk_SK');

        self::assertFalse($generator->isQuiz($questions), 'A short body is not a quiz a reader can submit.');
    }

    /**
     * @param list<QuizQuestion> $questions
     *
     * @return list<array{prompt: string, options: list<string>, correct: int}>
     */
    private static function shape(array $questions): array
    {
        return array_map(
            static fn (QuizQuestion $question): array => [
                'prompt' => $question->prompt,
                'options' => $question->options,
                'correct' => $question->correctIndex,
            ],
            $questions,
        );
    }

    private static function body(): string
    {
        return "## Middleware\n\n"
            . "The **middleware** runs before the router in this request pipeline.\n\n"
            . "Read about the middleware in the next paragraph of this short guide.\n\n"
            . "## Cache\n\n"
            . "A **cache** stores the rendered page for the next reader of this site.\n\n"
            . "The cache is cleared on every save of an article in the panel.\n\n"
            . "## Router\n\n"
            . "The **router** maps one path to one action in this small application.\n\n"
            . "Each router call happens once for every incoming request of the day.\n\n"
            . "## Service\n\n"
            . "A **service** holds the business rule of one small module in the tree.\n\n"
            . "A service is called by an action and never by a template in the theme.\n\n"
            . "## Migration\n\n"
            . "A **migration** creates the table for a module and can run again later.\n\n"
            . "Each migration stays honest and idempotent on a fresh database file.\n\n"
            . "## Template\n\n"
            . "A **template** renders the page inside the active theme of the whole site.\n\n"
            . "A template never writes to the database it only reads the stored data.\n";
    }
}
