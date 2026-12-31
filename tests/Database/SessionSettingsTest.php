<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\SessionSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\CapturedErrorLog;
use Tests\Support\Fakes\FakePdo;

/**
 * SessionSettingsTest — what a fresh handle is told about its session, per
 * driver, recorded by a fake handle instead of a live server.
 */
final class SessionSettingsTest extends TestCase
{
    #[Test]
    public function mariaDbSessionsArePinnedToUtcAndSerializable(): void
    {
        $readWrite = new FakePdo();
        SessionSettings::apply($readWrite, Driver::MariaDb, false, 'probe');

        self::assertSame([
            "SET SESSION time_zone = '+00:00'",
            'SET SESSION TRANSACTION ISOLATION LEVEL SERIALIZABLE',
            'SET SESSION TRANSACTION READ WRITE',
        ], $readWrite->executed);

        $readOnly = new FakePdo();
        SessionSettings::apply($readOnly, Driver::MariaDb, true, 'probe');

        self::assertSame([
            "SET SESSION time_zone = '+00:00'",
            'SET SESSION TRANSACTION ISOLATION LEVEL SERIALIZABLE',
            'SET SESSION TRANSACTION READ ONLY',
        ], $readOnly->executed);
    }

    #[Test]
    public function postgresSetsReadOnlyAndTheModuleSchemaWhenGiven(): void
    {
        $readOnly = new FakePdo();
        SessionSettings::apply($readOnly, Driver::Pgsql, true, 'probe', 'probe');

        self::assertSame([
            'SET default_transaction_read_only = on',
            'SET search_path TO "probe"',
        ], $readOnly->executed);

        $primary = new FakePdo();
        SessionSettings::apply($primary, Driver::Pgsql, false, 'probe');

        self::assertSame([], $primary->executed);
    }

    #[Test]
    public function sqliteReadOnlySetsQueryOnly(): void
    {
        $pdo = new FakePdo();
        SessionSettings::apply($pdo, Driver::Sqlite, true, 'probe.db');

        self::assertSame([
            'PRAGMA busy_timeout = 5000',
            'PRAGMA foreign_keys = ON',
            'PRAGMA journal_mode = WAL',
            'PRAGMA query_only = 1',
        ], $pdo->executed);
    }

    #[Test]
    public function aRefusedWalModeIsLoggedAndIgnored(): void
    {
        $log = new CapturedErrorLog();

        try {
            $pdo = new FakePdo(execThrowNeedle: 'journal_mode');
            SessionSettings::apply($pdo, Driver::Sqlite, false, '/tmp/probe.db');

            self::assertTrue($log->contains('journal_mode WAL unavailable'));
            self::assertSame([
                'PRAGMA busy_timeout = 5000',
                'PRAGMA foreign_keys = ON',
                'PRAGMA journal_mode = WAL',
            ], $pdo->executed);
        } finally {
            $log->restore();
        }
    }
}
