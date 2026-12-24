<?php

declare(strict_types = 1);

namespace Tests\Domain;

use InvalidArgumentException;
use Modules\Core\Domain\SubmitResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SubmitResultTest — success and failure cannot disagree about their shape.
 *
 * The class exists so a result cannot say `ok` beside an error and a failure
 * cannot be built without a reason. The tests pin both halves and the first
 * message `error()` returns for the callers that render one line.
 */
final class SubmitResultTest extends TestCase
{
    #[Test]
    public function successCarriesContextAndNoErrors(): void
    {
        $result = SubmitResult::success(['count' => 2]);

        self::assertTrue($result->ok);
        self::assertSame([], $result->errors);
        self::assertSame(['count' => 2], $result->context);
        self::assertSame('', $result->error());
    }

    #[Test]
    public function failureTakesOneMessageOrAListAndErrorReturnsTheFirst(): void
    {
        $single = SubmitResult::failure('probe failure', ['path' => '/probe']);
        $list = SubmitResult::failure(['first reason', 'second reason']);

        self::assertFalse($single->ok);
        self::assertSame(['probe failure'], $single->errors);
        self::assertSame(['path' => '/probe'], $single->context);
        self::assertSame('probe failure', $single->error());

        self::assertFalse($list->ok);
        self::assertSame(['first reason', 'second reason'], $list->errors);
        self::assertSame([], $list->context);
        self::assertSame('first reason', $list->error());
    }

    #[Test]
    public function aFailureWithoutAMessageIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SubmitResult::failure([]);
    }
}
