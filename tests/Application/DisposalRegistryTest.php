<?php

declare(strict_types = 1);

namespace Tests\Application;

use Modules\Core\Application\Services\DisposalRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\CapturedErrorLog;

/**
 * DisposalRegistryTest: registered callbacks run in order with the triggering
 * error, a throwing callback is logged without stopping the next one, and the
 * registry is empty after disposal.
 */
final class DisposalRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        DisposalRegistry::reset();
    }

    protected function tearDown(): void
    {
        DisposalRegistry::reset();
    }

    #[Test]
    public function registeredDisposersRunInOrderWithTheErrorAndThenClear(): void
    {
        $seen = [];
        DisposalRegistry::register('first', static function (?\Throwable $error) use (&$seen): void {
            $seen[] = ['first', $error];
        });
        DisposalRegistry::register('second', static function (?\Throwable $error) use (&$seen): void {
            $seen[] = ['second', $error];
        });

        self::assertTrue(DisposalRegistry::hasDisposers());
        self::assertSame(2, DisposalRegistry::count());

        $failure = new RuntimeException('probe failure');
        DisposalRegistry::disposeAll($failure);

        self::assertSame([['first', $failure], ['second', $failure]], $seen);
        self::assertFalse(DisposalRegistry::hasDisposers());
        self::assertSame(0, DisposalRegistry::count());
    }

    #[Test]
    public function aThrowingDisposerIsLoggedAndDoesNotStopTheRest(): void
    {
        $ran = false;
        DisposalRegistry::register('broken', static function (?\Throwable $error): void {
            throw new RuntimeException('probe boom');
        });
        DisposalRegistry::register('healthy', static function (?\Throwable $error) use (&$ran): void {
            $ran = true;
        });

        $log = new CapturedErrorLog();

        try {
            DisposalRegistry::disposeAll();
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertTrue($ran);
        self::assertFalse(DisposalRegistry::hasDisposers());

        $failureLines = array_values(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, '[DISPOSAL] broken:'),
        ));

        self::assertCount(1, $failureLines);
        self::assertStringContainsString('probe boom', $failureLines[0]);
    }
}
