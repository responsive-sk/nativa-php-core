<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use Modules\Auth\Domain\AuthIdentity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * FakesTest — the shared test doubles answer the ports they implement.
 *
 * Each test names the optional module it needs and skips when that module is
 * not installed, so the kernel suite stays runnable on a kernel-only tree.
 */
final class FakesTest extends TestCase
{
    #[Test]
    public function recordingMailerKeepsEveryMessageAndHonoursTheAnswer(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Users')) {
            self::markTestSkipped('Users is not installed.');
        }

        $mailer = new RecordingMailer();

        self::assertTrue($mailer->send('reader@example.test', 'Subject', 'Body'));
        self::assertSame(1, $mailer->count());
        self::assertSame(
            ['to' => 'reader@example.test', 'subject' => 'Subject', 'text' => 'Body'],
            $mailer->last(),
        );

        $refusing = new RecordingMailer(false);

        self::assertFalse($refusing->send('reader@example.test', 'Subject', 'Body'));
        self::assertSame(1, $refusing->count());
    }

    #[Test]
    public function recordingPasswordResetMailerKeepsLinks(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Users')) {
            self::markTestSkipped('Users is not installed.');
        }

        $mailer = new RecordingPasswordResetMailer();
        $probe = 'probe-token';
        $mailer->sendResetLink('reader@example.test', $probe, 24);

        self::assertSame(
            ['email' => 'reader@example.test', 'token' => $probe, 'ttl' => 24],
            $mailer->last(),
        );
    }

    #[Test]
    public function inMemorySessionHandlerReadsWritesDestroysAndCollectsGarbage(): void
    {
        $now = 1_700_000_000;
        $handler = new InMemorySessionHandler(static function () use (&$now): int {
            return $now;
        });

        self::assertTrue($handler->open('/tmp', 'probe'));
        self::assertSame('', $handler->read('session-one'));

        self::assertTrue($handler->write('session-one', 'first'));
        $now += 100;
        self::assertTrue($handler->write('session-two', 'second'));
        self::assertSame('first', $handler->read('session-one'));

        $now += 200;
        self::assertSame(1, $handler->gc(250));
        self::assertFalse($handler->has('session-one'));
        self::assertTrue($handler->has('session-two'));

        self::assertTrue($handler->destroy('session-two'));
        self::assertFalse($handler->has('session-two'));
        self::assertSame(['session-two'], $handler->destroys());
        self::assertSame(['session-one', 'session-two'], $handler->writes());
        self::assertSame(['session-one', 'session-one'], $handler->reads());
        self::assertTrue($handler->close());
    }

    #[Test]
    public function capturedErrorLogCollectsLinesAndRestoresTheTarget(): void
    {
        $log = new CapturedErrorLog();

        try {
            error_log('fakes probe line');
            self::assertTrue($log->contains('fakes probe line'));

            $log->clear();
            self::assertSame([], $log->messages());
        } finally {
            $log->restore();
        }
    }

    #[Test]
    public function recordingSecurityEventSinkKeepsDenialsAndTrips(): void
    {
        $sink = new RecordingSecurityEventSink();
        $sink->authorizationDenied('/admin-area/edit', 'demo.edit', 'u-1', ['editor'], '192.0.2.1');
        $sink->rateLimitTripped('192.0.2.1', '/submit', '192.0.2.1');

        self::assertCount(1, $sink->denials());
        self::assertSame('demo.edit', $sink->denials()[0]['required']);
        self::assertCount(1, $sink->trips());
        self::assertSame('/submit', $sink->trips()[0]['scope']);

        $sink->clear();
        self::assertSame([], $sink->denials());
        self::assertSame([], $sink->trips());
    }

    #[Test]
    public function fakeAuthProviderAnswersFromItsConfiguration(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Auth')) {
            self::markTestSkipped('Auth is not installed.');
        }

        $identity = new AuthIdentity('u-1', true, ['demo.edit']);
        $provider = new FakeAuthProvider(
            $identity,
            ['/admin-area'],
            ['/admin-area' => 'demo.edit'],
            ['/signin'],
        );

        self::assertSame($identity->id, $provider->identity(\Modules\Core\Infrastructure\Http\Request::create('GET', '/'))?->id);
        self::assertTrue($provider->isProtectedPath('/admin-area/edit'));
        self::assertFalse($provider->isProtectedPath('/public-page'));
        self::assertSame('demo.edit', $provider->requiredPermission('/admin-area/edit'));
        self::assertNull($provider->requiredPermission('/public-page'));
        self::assertSame(['/signin'], $provider->guestOnlyPaths());

        $provider->noteEvent('demo.event', ['path' => '/admin-area/edit']);
        self::assertCount(1, $provider->events());
        self::assertSame('demo.event', $provider->events()[0]['event']);

        $provider->setIdentity(null);
        self::assertNull($provider->identity(\Modules\Core\Infrastructure\Http\Request::create('GET', '/')));
    }

    #[Test]
    public function inMemoryQueuePushesWorksAndParksAFailingJob(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Queue')) {
            self::markTestSkipped('Queue is not installed.');
        }

        $now = 1_700_000_000;
        $seen = [];
        $clock = static function () use (&$now): int {
            return $now;
        };

        $queue = new InMemoryQueue(
            static function (string $handler, array $args) use (&$seen): void {
                $seen[] = [$handler, $args];
            },
            $clock,
        );

        $id = $queue->push('fakes.handler', ['n' => 1]);

        self::assertSame(32, strlen($id));
        $pushed = $queue->findJob($id);
        self::assertIsArray($pushed);
        self::assertSame('pending', $pushed['state']);
        self::assertSame(['processed' => 1, 'failed' => 0], $queue->work());
        self::assertSame([['fakes.handler', ['n' => 1]]], $seen);
        self::assertNull($queue->findJob($id));

        $failing = new InMemoryQueue(
            static function (): void {
                throw new \RuntimeException('handler failed');
            },
            $clock,
        );
        $failedId = $failing->push('fakes.handler', [], maxAttempts: 1);
        self::assertSame(['processed' => 0, 'failed' => 1], $failing->work());
        self::assertNull($failing->findJob($failedId));
        $failed = $failing->findFailed($failedId);
        self::assertIsArray($failed);
        self::assertSame('handler failed', $failed['error']);

        $now += 3600;
        self::assertTrue($failing->retryFailed($failedId, 1));
        $jobs = $failing->listJobs();
        self::assertCount(1, $jobs);
        self::assertSame('pending', $jobs[0]['state']);
    }
}
