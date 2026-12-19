<?php

declare(strict_types = 1);

namespace Modules\Queue\Application\Contracts;

use Modules\Queue\Application\Services\QueuedJob;

/**
 * JobQueue — the queue surface QueueServices and its callers program against.
 *
 * DatabaseQueue is the production implementation on the jobs and failed_jobs
 * tables. The contract exists so a test can swap an in-memory fake through
 * QueueServices::swap() without a database, while the worker, the panel and
 * the producers keep calling the same methods.
 */
interface JobQueue
{
    /**
     * @param array<string, mixed> $args
     */
    public function push(
        string $handler,
        array $args = [],
        string $queue = 'default',
        int $maxAttempts = 3,
        int $delaySeconds = 0,
    ): string;

    public function reserve(?string $queue = null): ?QueuedJob;

    public function delete(string $id): void;

    /**
     * @return list<array{id: string, queue: string, handler: string, attempts: int, max_attempts: int, reserved_at: ?string, available_at: string, created_at: ?string, state: string}>
     */
    public function listJobs(?string $queue = null, int $limit = 100): array;

    /**
     * @return array{id: string, queue: string, handler: string, attempts: int, max_attempts: int, reserved_at: ?string, available_at: string, created_at: ?string, state: string, payload: string}|null
     */
    public function findJob(string $id): ?array;

    public function countFailedOlderThan(string $interval = '30 days'): int;

    public function pruneFailed(string $interval = '30 days'): int;

    /**
     * @return list<array{id: string, queue: string, handler: string, attempts: int, error: ?string, failed_at: ?string, payload: string}>
     */
    public function listFailed(int $limit = 100): array;

    /**
     * @return array{id: string, queue: string, handler: string, attempts: int, error: ?string, failed_at: ?string, payload: string}|null
     */
    public function findFailed(string $id): ?array;

    public function retryFailed(string $id, int $maxAttempts = 3): bool;

    public function deleteFailed(string $id): bool;

    public function release(string $id, int $delaySeconds = 0): void;

    public function fail(QueuedJob $job, string $error): void;

    /**
     * @return array{processed: int, failed: int}
     */
    public function work(?string $queue = null, int $limit = 10): array;
}
