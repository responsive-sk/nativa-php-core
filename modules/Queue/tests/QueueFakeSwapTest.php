<?php

declare(strict_types = 1);

namespace Modules\Queue\Tests;

use Modules\Queue\Interfaces\HTTP\QueueServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\InMemoryQueue;

/**
 * QueueFakeSwapTest — QueueServices routes through an in-memory fake.
 *
 * The shared InMemoryQueue needs no database, so a test can assert a push,
 * a successful work() run and a parked failure through the same QueueServices
 * seam the producers and the worker use.
 */
final class QueueFakeSwapTest extends TestCase
{
    private bool $installed = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Queue')) {
            $this->markTestSkipped('Queue is not installed.');
        }

        $this->installed = true;
        QueueServices::reset();
    }

    protected function tearDown(): void
    {
        if ($this->installed) {
            QueueServices::reset();
        }

        parent::tearDown();
    }

    #[Test]
    public function swapRoutesQueueServicesToTheInMemoryFake(): void
    {
        $handlers = QueueServices::handlers();
        $seen = [];

        $handlers->register('fakes.handler', static function (array $args) use (&$seen): void {
            $seen[] = $args['n'] ?? null;
        });

        QueueServices::swap(new InMemoryQueue(
            static fn (string $name, array $args): mixed => $handlers->run($name, $args),
        ));

        $id = QueueServices::queue()->push('fakes.handler', ['n' => 7]);

        self::assertNotNull(QueueServices::queue()->findJob($id));
        self::assertSame(['processed' => 1, 'failed' => 0], QueueServices::work());
        self::assertSame([7], $seen);
        self::assertNull(QueueServices::queue()->findJob($id));
    }

    #[Test]
    public function aFailingHandlerIsParkedInTheFake(): void
    {
        $handlers = QueueServices::handlers();
        $handlers->register('fakes.failing', static function (): void {
            throw new \RuntimeException('nope');
        });

        QueueServices::swap(new InMemoryQueue(
            static fn (string $name, array $args): mixed => $handlers->run($name, $args),
        ));

        QueueServices::queue()->push('fakes.failing', [], maxAttempts: 1);

        self::assertSame(['processed' => 0, 'failed' => 1], QueueServices::work());
        self::assertCount(1, QueueServices::queue()->listFailed());
    }
}
