<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use InvalidArgumentException;
use Modules\Queue\Application\Contracts\JobQueue;
use Modules\Queue\Application\Services\QueuedJob;
use RuntimeException;
use Throwable;

/**
 * InMemoryQueue — a JobQueue that keeps jobs and failures in arrays.
 *
 * Swap it through QueueServices::swap() to test a producer, the panel or the
 * worker without a database. It mirrors DatabaseQueue's public behaviour:
 * attempts increment on reserve, retries wait the same doubling backoff and a
 * failing handler parks in failed_jobs once max_attempts is reached.
 */
final class InMemoryQueue implements JobQueue
{
    /**
     * @var array<string, array{id: string, queue: string, handler: string, args: array<string, mixed>, attempts: int, max_attempts: int, reserved_at: ?int, available_at: int, created_at: int, sequence: int}>
     */
    private array $jobs = [];

    /**
     * @var array<string, array{id: string, queue: string, handler: string, args: array<string, mixed>, attempts: int, error: string, failed_at: int, sequence: int}>
     */
    private array $failed = [];

    private int $sequence = 0;

    /** @var \Closure(): int */
    private readonly \Closure $now;

    /** @var \Closure(string, array<string, mixed>): mixed */
    private readonly \Closure $run;

    /**
     * @param (callable(string, array<string, mixed>): mixed)|null $run
     * @param (callable(): int)|null                               $now
     */
    public function __construct(?callable $run = null, ?callable $now = null)
    {
        $this->run = null === $run
            ? static function (string $handler, array $args): mixed {
                throw new RuntimeException('InMemoryQueue has no handler runner configured.');
            }
        : \Closure::fromCallable($run);
        $this->now = null === $now ? time(...) : \Closure::fromCallable($now);
    }

    public function push(
        string $handler,
        array $args = [],
        string $queue = 'default',
        int $maxAttempts = 3,
        int $delaySeconds = 0,
    ): string {
        $id = bin2hex(random_bytes(16));
        $now = ($this->now)();
        $this->sequence++;

        $this->jobs[$id] = [
            'id' => $id,
            'queue' => $queue,
            'handler' => $handler,
            'args' => $args,
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'reserved_at' => null,
            'available_at' => $now + $delaySeconds,
            'created_at' => $now,
            'sequence' => $this->sequence,
        ];

        return $id;
    }

    public function reserve(?string $queue = null): ?QueuedJob
    {
        $now = ($this->now)();

        $candidates = array_values(array_filter(
            $this->jobs,
            static fn (array $job): bool => null === $job['reserved_at']
                && $job['available_at'] <= $now
                && (null === $queue || $job['queue'] === $queue),
        ));

        if ([] === $candidates) {
            return null;
        }

        usort(
            $candidates,
            static fn (array $a, array $b): int => [$a['available_at'], $a['sequence']] <=> [$b['available_at'], $b['sequence']],
        );

        $job = $candidates[0];
        $job['attempts']++;
        $job['reserved_at'] = $now;
        $this->jobs[$job['id']] = $job;

        return new QueuedJob(
            id: $job['id'],
            queue: $job['queue'],
            handler: $job['handler'],
            args: $job['args'],
            attempts: $job['attempts'],
            maxAttempts: $job['max_attempts'],
        );
    }

    public function delete(string $id): void
    {
        unset($this->jobs[$id]);
    }

    public function listJobs(?string $queue = null, int $limit = 100): array
    {
        $jobs = array_values(array_filter(
            $this->jobs,
            static fn (array $job): bool => null === $queue || $job['queue'] === $queue,
        ));

        usort(
            $jobs,
            static fn (array $a, array $b): int => [$b['created_at'], $b['sequence']] <=> [$a['created_at'], $a['sequence']],
        );

        return array_map(
            fn (array $job): array => $this->presentJobRow($job),
            array_slice($jobs, 0, max(1, $limit)),
        );
    }

    public function findJob(string $id): ?array
    {
        $job = $this->jobs[$id] ?? null;

        if (null === $job) {
            return null;
        }

        return $this->presentJobRow($job)
            + ['payload' => (string) json_encode($job['args'], flags: JSON_THROW_ON_ERROR)];
    }

    public function countFailedOlderThan(string $interval = '30 days'): int
    {
        $cutoff = ($this->now)() - $this->secondsFromInterval($interval);
        $count = 0;

        foreach ($this->failed as $failed) {
            if ($failed['failed_at'] < $cutoff) {
                $count++;
            }
        }

        return $count;
    }

    public function pruneFailed(string $interval = '30 days'): int
    {
        $cutoff = ($this->now)() - $this->secondsFromInterval($interval);
        $removed = 0;

        foreach ($this->failed as $id => $failed) {
            if ($failed['failed_at'] < $cutoff) {
                unset($this->failed[$id]);
                $removed++;
            }
        }

        return $removed;
    }

    public function listFailed(int $limit = 100): array
    {
        $failed = array_values($this->failed);

        usort(
            $failed,
            static fn (array $a, array $b): int => [$b['failed_at'], $b['sequence']] <=> [$a['failed_at'], $a['sequence']],
        );

        return array_map(
            fn (array $row): array => $this->presentFailedRow($row),
            array_slice($failed, 0, max(1, $limit)),
        );
    }

    public function findFailed(string $id): ?array
    {
        $failed = $this->failed[$id] ?? null;

        if (null === $failed) {
            return null;
        }

        return $this->presentFailedRow($failed);
    }

    public function retryFailed(string $id, int $maxAttempts = 3): bool
    {
        $failed = $this->failed[$id] ?? null;

        if (null === $failed) {
            return false;
        }

        unset($this->failed[$id]);
        $now = ($this->now)();
        $this->sequence++;

        $this->jobs[$id] = [
            'id' => $id,
            'queue' => $failed['queue'],
            'handler' => $failed['handler'],
            'args' => $failed['args'],
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'reserved_at' => null,
            'available_at' => $now,
            'created_at' => $now,
            'sequence' => $this->sequence,
        ];

        return true;
    }

    public function deleteFailed(string $id): bool
    {
        if (!isset($this->failed[$id])) {
            return false;
        }

        unset($this->failed[$id]);

        return true;
    }

    public function release(string $id, int $delaySeconds = 0): void
    {
        if (!isset($this->jobs[$id])) {
            return;
        }

        $this->jobs[$id]['reserved_at'] = null;
        $this->jobs[$id]['available_at'] = ($this->now)() + $delaySeconds;
    }

    public function fail(QueuedJob $job, string $error): void
    {
        $this->sequence++;
        $this->failed[$job->id] = [
            'id' => $job->id,
            'queue' => $job->queue,
            'handler' => $job->handler,
            'args' => $job->args,
            'attempts' => $job->attempts,
            'error' => $error,
            'failed_at' => ($this->now)(),
            'sequence' => $this->sequence,
        ];

        unset($this->jobs[$job->id]);
    }

    public function work(?string $queue = null, int $limit = 10): array
    {
        $processed = 0;
        $failed = 0;

        for ($i = 0; $i < $limit; $i++) {
            $job = $this->reserve($queue);

            if (null === $job) {
                break;
            }

            try {
                ($this->run)($job->handler, $job->args);
                $this->delete($job->id);
                $processed++;
            } catch (Throwable $e) {
                if ($job->attempts >= $job->maxAttempts) {
                    $this->fail($job, $e->getMessage());
                    $failed++;
                } else {
                    $this->release($job->id, min(3600, 30 * (2 ** max(0, $job->attempts - 1))));
                }
            }
        }

        return ['processed' => $processed, 'failed' => $failed];
    }

    /**
     * @param array{id: string, queue: string, handler: string, args: array<string, mixed>, attempts: int, max_attempts: int, reserved_at: ?int, available_at: int, created_at: int, sequence: int} $job
     *
     * @return array{id: string, queue: string, handler: string, attempts: int, max_attempts: int, reserved_at: ?string, available_at: string, created_at: ?string, state: string}
     */
    private function presentJobRow(array $job): array
    {
        if (null !== $job['reserved_at']) {
            $state = 'reserved';
        } elseif ($job['available_at'] > ($this->now)()) {
            $state = 'delayed';
        } else {
            $state = 'pending';
        }

        return [
            'id' => $job['id'],
            'queue' => $job['queue'],
            'handler' => $job['handler'],
            'attempts' => $job['attempts'],
            'max_attempts' => $job['max_attempts'],
            'reserved_at' => null === $job['reserved_at'] ? null : gmdate('Y-m-d H:i:s', $job['reserved_at']),
            'available_at' => gmdate('Y-m-d H:i:s', $job['available_at']),
            'created_at' => gmdate('Y-m-d H:i:s', $job['created_at']),
            'state' => $state,
        ];
    }

    /**
     * @param array{id: string, queue: string, handler: string, args: array<string, mixed>, attempts: int, error: string, failed_at: int, sequence: int} $failed
     *
     * @return array{id: string, queue: string, handler: string, attempts: int, error: ?string, failed_at: ?string, payload: string}
     */
    private function presentFailedRow(array $failed): array
    {
        return [
            'id' => $failed['id'],
            'queue' => $failed['queue'],
            'handler' => $failed['handler'],
            'attempts' => $failed['attempts'],
            'error' => $failed['error'],
            'failed_at' => gmdate('Y-m-d H:i:s', $failed['failed_at']),
            'payload' => (string) json_encode($failed['args'], flags: JSON_THROW_ON_ERROR),
        ];
    }

    private function secondsFromInterval(string $interval): int
    {
        if (1 !== preg_match('/^\s*(\d+)\s+(day|days|hour|hours|minute|minutes|second|seconds)\s*$/', $interval, $match)) {
            throw new InvalidArgumentException('Unsupported interval: ' . $interval);
        }

        $unit = rtrim($match[2], 's');

        $seconds = match ($unit) {
            'day' => 86_400,
            'hour' => 3600,
            'minute' => 60,
            default => 1,
        };

        return (int) $match[1] * $seconds;
    }
}
