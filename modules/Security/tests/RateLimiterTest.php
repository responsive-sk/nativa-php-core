<?php

declare(strict_types = 1);

namespace Modules\Security\Tests;

use Modules\Database\Infrastructure\Persistence\PdoConnection;
use Modules\Security\Application\Services\RateLimiter;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RateLimiterTest — the counter's housekeeping and its per-request write cost.
 *
 * `isAllowed()` issues one atomic upsert per request. It used to call
 * `pruneExpired()` (a DELETE) before that upsert, so every anonymous request
 * took two write transactions. The sweep now runs only for keys its hash
 * selects; an explicit `pruneExpired()` still sweeps on demand.
 *
 * Like every module test it skips when the module is not installed.
 */
final class RateLimiterTest extends TestCase
{
    protected function setUp(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Security')) {
            $this->markTestSkipped('Security is not installed.');
        }
    }

    protected function tearDown(): void
    {
        if (!is_dir(APP_BASE_PATH . '/src/Modules/Security')) {
            return;
        }
    }

    /**
     * A key not selected for the sweep must not delete another key's expired
     * row; a selected key runs the sweep. This is the difference between one
     * write transaction and two on the common request path.
     */
    #[Test]
    public function theExpiredRowSweepRunsOnlyForSelectedKeys(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $limiter = new RateLimiter(new PdoConnection($pdo, 'users'));

        $this->insertRow($pdo, 'stale:key', 7, time() - 60);

        $limiter->isAllowed($this->keyWithRemainder(1), 60, 60);

        self::assertSame(
            1,
            $this->staleRowCount($pdo),
            'a key not selected for the sweep must leave expired rows for the sweep key',
        );

        $limiter->isAllowed($this->keyWithRemainder(0), 60, 60);

        self::assertSame(
            0,
            $this->staleRowCount($pdo),
            'a selected key must sweep expired rows before counting its own request',
        );
    }

    /**
     * The explicit sweep keeps its contract: it removes expired rows and
     * leaves rows whose window is still open.
     */
    #[Test]
    public function pruneExpiredRemovesOnlyExpiredRows(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $limiter = new RateLimiter(new PdoConnection($pdo, 'users'));

        $this->insertRow($pdo, 'stale:key', 1, time() - 60);
        $this->insertRow($pdo, 'live:key', 1, time() + 60);

        self::assertSame(1, $limiter->pruneExpired());
        self::assertSame(0, $this->staleRowCount($pdo));
        self::assertSame(
            1,
            (int) $pdo->query("SELECT COUNT(*) FROM rate_limits WHERE \"key\" = 'live:key'")->fetchColumn(),
            'an explicit sweep must keep rows whose window has not expired',
        );
    }

    private function insertRow(PDO $pdo, string $key, int $count, int $expires): void
    {
        $stmt = $pdo->prepare('INSERT INTO rate_limits ("key", count, expires) VALUES (:key, :count, :expires)');
        $stmt->execute(['key' => $key, 'count' => $count, 'expires' => $expires]);
    }

    private function staleRowCount(PDO $pdo): int
    {
        return (int) $pdo->query("SELECT COUNT(*) FROM rate_limits WHERE \"key\" = 'stale:key'")->fetchColumn();
    }

    private function keyWithRemainder(int $remainder): string
    {
        for ($i = 0; ; $i++) {
            $key = 'rate_limit:203.0.113.' . $i;

            if ($remainder === crc32($key) % RateLimiter::PRUNE_KEY_MODULUS) {
                return $key;
            }
        }
    }
}
