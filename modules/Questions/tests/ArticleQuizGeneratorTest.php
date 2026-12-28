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

        self::assertSame(6, \count($questions), 'Every central term of the six-section body yields one question.');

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
            . "The **cache** stores the rendered page ... and answers the next reader now.\n\n"
            . "The cache is cleared on every save of an article inside the panel today.\n\n"
            . "## Router\n\n"
            . "The **router** maps one path ... to one action in this small application.\n\n"
            . "Each router call happens once for every incoming request of the day.\n\n"
            . "## Service\n\n"
            . "The **service** holds the rule ... of one small module in this tree now.\n\n"
            . "The service is called by an action and never by a template in the theme.\n";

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

    #[Test]
    public function aSingleQuestionIsAQuiz(): void
    {
        $generator = new ArticleQuizGenerator();
        $questions = $generator->generate(self::oneQuestionBody(), 'one', 'sk_SK');

        self::assertSame(1, \count($questions), 'An article with one good sentence yields one question.');
        self::assertTrue($generator->isQuiz($questions), 'One question is enough for a reader to submit.');
    }

    #[Test]
    public function anArticleWithNothingCentralYieldsNoQuiz(): void
    {
        $generator = new ArticleQuizGenerator();
        $questions = $generator->generate(self::flatBody(), 'flat', 'sk_SK');

        self::assertSame([], $questions, 'A body whose repeated words never become central yields no question.');
        self::assertFalse($generator->isQuiz($questions), 'No central question means no quiz.');
    }

    #[Test]
    public function aLowercaseFragmentMakesNoQuestion(): void
    {
        $body = self::qualityBody('the cache stores the page and answers the next reader now.');
        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'quality', 'sk_SK'));

        self::assertContains('The ____ stores the rendered page for the next reader of this site.', $prompts);
        self::assertNotContains('the ____ stores the page and answers the next reader now.', $prompts);
    }

    #[Test]
    public function aContinuationOpenerMakesNoQuestion(): void
    {
        $body = self::qualityBody('Na cache sa ukladá stránka pre ďalšieho čitateľa dnes.');
        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'quality', 'sk_SK'));

        self::assertContains('The ____ stores the rendered page for the next reader of this site.', $prompts);
        self::assertNotContains('Na ____ sa ukladá stránka pre ďalšieho čitateľa dnes.', $prompts);
    }

    #[Test]
    public function aQuestionSentenceMakesNoQuestion(): void
    {
        $body = self::qualityBody('Why does the cache store the rendered page for every reader?');
        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'quality', 'sk_SK'));

        self::assertContains('The ____ stores the rendered page for the next reader of this site.', $prompts);
        self::assertNotContains('Why does the ____ store the rendered page for every reader?', $prompts);
    }

    #[Test]
    public function aShortSentenceMakesNoQuestion(): void
    {
        $body = self::qualityBody('The interconnected cache stores everything.');
        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'quality', 'sk_SK'));

        self::assertContains('The ____ stores the rendered page for the next reader of this site.', $prompts);
        self::assertNotContains('The interconnected ____ stores everything.', $prompts);
    }

    #[Test]
    public function aMixedParagraphAndNumberedListKeepsListItemsWhole(): void
    {
        $body = "## Middleware\n\n"
            . "To wrap the request the middleware does the following:\n"
            . "1. The middleware checks the session token before the next handler runs.\n"
            . "2. The middleware logs the response time for every request today.\n\n"
            . "## Cache\n\n"
            . "To store the page the cache does the following:\n"
            . "1. The cache reads the stored copy for the next reader today.\n"
            . "2. The cache clears the old entry after every article save.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n";

        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'list', 'sk_SK'));

        self::assertContains('The ____ checks the session token before the next handler runs.', $prompts);
        self::assertContains('The ____ reads the stored copy for the next reader today.', $prompts);

        foreach ($prompts as $prompt) {
            self::assertStringNotContainsString('does the following', $prompt);
            self::assertDoesNotMatchRegularExpression('/\b\d+[.)]?\s*$/u', $prompt);
        }
    }

    #[Test]
    public function anEllipsisPauseKeepsOneSentence(): void
    {
        $body = "## Cache\n\n"
            . "The **cache** stores the page ... and answers the next reader now.\n\n"
            . "The cache is cleared on every save of an article inside the panel today.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n";

        $prompts = self::prompts((new ArticleQuizGenerator())->generate($body, 'ellipsis', 'sk_SK'));

        self::assertContains('The ____ stores the page and answers the next reader now.', $prompts);

        foreach ($prompts as $prompt) {
            self::assertStringNotContainsString('...', $prompt);
            self::assertStringNotContainsString('…', $prompt);
        }
    }

    #[Test]
    public function distractorsPreferCentralTermsInTheSameWordForm(): void
    {
        $body = "## Storage\n\n"
            . "The **storage** keeps the records for every request in this pipeline.\n\n"
            . "The storage keeps the files safely in this panel.\n\n"
            . "## Network\n\n"
            . "The **network** moves the packets for every request in this pipeline.\n\n"
            . "The network moves the answers safely in this panel.\n\n"
            . "## Runtime\n\n"
            . "The **runtime** starts the workers for every request in this pipeline.\n\n"
            . "The runtime starts the process safely in this panel.\n\n"
            . "## Cache\n\n"
            . "The **cache** answers the calls for every request in this pipeline.\n\n"
            . "The cache answers the pages safely in this panel.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n";

        $generator = new ArticleQuizGenerator();
        $questions = $generator->generate($body, 'distractors', 'sk_SK');
        $central = ['storage', 'network', 'runtime', 'cache'];

        self::assertCount(4, $questions);

        foreach ($questions as $question) {
            $options = array_map(mb_strtolower(...), $question->options);

            self::assertCount(4, $options);
            self::assertSame($question->options[$question->correctIndex], $question->correctOption());

            foreach ($options as $option) {
                self::assertContains($option, $central, 'A distractor comes from a central term.');
            }

            foreach (['alpha', 'beta', 'gamma', 'delta'] as $weak) {
                self::assertNotContains($weak, $options, 'A weak repeated word is not offered.');
            }
        }
    }

    /**
     * @param list<QuizQuestion> $questions
     *
     * @return list<string>
     */
    private static function prompts(array $questions): array
    {
        return array_map(static fn (QuizQuestion $question): string => $question->prompt, $questions);
    }

    private static function qualityBody(string $sentence): string
    {
        return "## Cache\n\n"
            . "The **cache** stores the rendered page for the next reader of this site.\n\n"
            . $sentence . "\n\n"
            . "The cache is cleared on every save of an article inside the panel today.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n";
    }

    private static function flatBody(): string
    {
        return "## Overview\n\n"
            . "The alpha value changes in this short note about alpha values.\n\n"
            . "Beta appears here once and beta again in this other note line.\n\n"
            . "Gamma shows up in one line and gamma returns in another line.\n\n"
            . "Delta sits in this sentence and delta waits in the final line.\n";
    }

    private static function oneQuestionBody(): string
    {
        return "## Cache\n\n"
            . "The **cache** stores the page and answers the next reader now.\n\n"
            . "The cache changed in versions 1 2 3 4 last year.\n\n"
            . "Alpha beta gamma delta alpha beta gamma delta alpha beta gamma delta.\n";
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
