<?php

declare(strict_types = 1);

namespace Tests\Cli;

use Modules\Core\Interfaces\CLI\CommandOptions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * CommandOptionsTest — the argv rules every kernel command shares.
 *
 * The parser is the one owner of the option forms, so its refusal branches are
 * part of the operator-facing contract: a typo must fail before a command does
 * anything, a flag must not quietly accept a value, and an optional value must
 * keep its bare form.
 */
final class CommandOptionsTest extends TestCase
{
    #[Test]
    public function anUnknownShortOptionIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unknown option "-q".');

        CommandOptions::parse(['-q'], ['probe-value'], [], []);
    }

    #[Test]
    public function aFlagWithAValueIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('option "--probe-flag" takes no value.');

        CommandOptions::parse(['--probe-flag=on'], [], ['probe-flag']);
    }

    #[Test]
    public function aBareOptionalValueOptionAnswersTheEmptyString(): void
    {
        $parsed = CommandOptions::parse(
            ['--probe-format', '--probe-flag', 'tail'],
            [],
            ['probe-flag'],
            [],
            ['probe-format'],
        );

        self::assertSame(
            ['options' => ['probe-format' => '', 'probe-flag' => true], 'positional' => ['tail']],
            $parsed,
        );
    }

    #[Test]
    public function aValueOptionReadsBothSeparateAndInlineForms(): void
    {
        $parsed = CommandOptions::parse(
            ['--probe-value', 'first', '--probe-format=second', '-v', 'third'],
            ['probe-value', 'probe-format', 'probe-verbose'],
            [],
            ['v' => 'probe-verbose'],
        );

        self::assertSame(
            ['options' => ['probe-value' => 'first', 'probe-format' => 'second', 'probe-verbose' => 'third'], 'positional' => []],
            $parsed,
        );
    }

    #[Test]
    public function valueAnswersOnlyForAStringOption(): void
    {
        $options = ['probe-text' => 'value', 'probe-flag' => true];

        self::assertSame('value', CommandOptions::value($options, 'probe-text'));
        self::assertNull(CommandOptions::value($options, 'probe-flag'));
        self::assertNull(CommandOptions::value($options, 'probe-missing'));
    }
}
