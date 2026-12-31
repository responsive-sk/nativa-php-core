<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Persistence\DatabaseTargetProbe;
use Modules\Database\Infrastructure\Persistence\Driver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DatabaseTargetProbeTest — SQLite refuses a server probe, and an unreachable
 * server target raises before any query runs.
 */
final class DatabaseTargetProbeTest extends TestCase
{
    #[Test]
    public function sqliteHasNoServerTargetToProbe(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no server target to probe');

        DatabaseTargetProbe::tables(Driver::Sqlite, '/tmp/probe.db', 'nativa_');
    }

    #[Test]
    public function anUnreachablePostgresTargetRaisesAPdoException(): void
    {
        $this->expectException(\PDOException::class);

        DatabaseTargetProbe::tables(Driver::Pgsql, 'host=127.0.0.1;port=1', 'nativa_');
    }

    #[Test]
    public function anUnreachableMariaDbTargetRaisesAPdoException(): void
    {
        $this->expectException(\PDOException::class);

        DatabaseTargetProbe::tables(Driver::MariaDb, 'host=127.0.0.1;port=1', 'nativa_');
    }
}
