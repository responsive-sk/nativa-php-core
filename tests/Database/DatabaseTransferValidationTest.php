<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Infrastructure\Export\DatabaseTransfer;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Database\Infrastructure\Persistence\SqlDialect;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\FakePdo;
use Tests\Support\SqliteDatabase;

/**
 * DatabaseTransferValidationTest — the refusals on both sides of a transfer.
 *
 * A snapshot is the only artifact an operator moves between engines, so every
 * malformed manifest, missing file, hash mismatch and mismatched target shape
 * is refused with a message that names the cause. These cases build the files
 * by hand instead of through export() so each branch is reached directly.
 */
final class DatabaseTransferValidationTest extends TestCase
{
    use SqliteDatabase;

    private string $directory = '';

    private string $database = '';

    /** @var array<string, string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        $this->directory = sys_get_temp_dir() . '/nativa-transfer-validation-' . bin2hex(random_bytes(5));
        mkdir($this->directory, 0o775, true);
        $this->database = $this->directory . '/alpha.db';

        $pdo = new \PDO('sqlite:' . $this->database);
        $pdo->exec(
            'CREATE TABLE t (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                amount REAL NOT NULL DEFAULT 0,
                flag BOOLEAN NOT NULL DEFAULT 0
            )',
        );
        $pdo->exec("INSERT INTO t (id, name, flag) VALUES (1, 'seed', 0)");

        putenv('DB_ALPHA=' . $this->database);
        DatabaseConnectionManager::resetInstance();
    }

    protected function tearDown(): void
    {
        DatabaseConnectionManager::resetInstance();
        $this->restoreDatabaseEnvironment();
        self::removeTree($this->directory);
    }

    #[Test]
    public function exportRefusesAnEmptyOrInvalidDatabaseList(): void
    {
        $this->assertRefuses(
            fn () => $this->transfer()->export([], $this->directory . '/empty-list'),
            'No module databases were found to transfer.',
        );
        $this->assertRefuses(
            fn () => $this->transfer()->export(['Bad-Name'], $this->directory . '/bad-name'),
            'Invalid database name "Bad-Name" in the transfer.',
        );
    }

    #[Test]
    public function exportRefusesANonEmptyOrNonDirectoryTarget(): void
    {
        $file = $this->directory . '/not-a-directory';
        file_put_contents($file, 'x');

        $this->assertRefuses(
            fn () => $this->transfer()->export(['alpha'], $file),
            'exists and is not a directory.',
        );

        $nonEmpty = $this->directory . '/non-empty';
        mkdir($nonEmpty);
        file_put_contents($nonEmpty . '/existing', 'x');

        $this->assertRefuses(
            fn () => $this->transfer()->export(['alpha'], $nonEmpty),
            'is not empty; choose a new directory.',
        );

        $empty = $this->directory . '/already-there';
        mkdir($empty);

        $result = $this->transfer()->export(['alpha'], $empty);
        self::assertSame(1, $result['databases']);
        self::assertFileExists($empty . '/manifest.json');
    }

    #[Test]
    public function exportReadsBooleanSpellingsTimestampFractionsAndCyclicTables(): void
    {
        $pdo = new \PDO('sqlite:' . $this->database);
        $pdo->exec("INSERT INTO t (id, name, flag) VALUES (2, 'strue', 'yes'), (3, 'sfalse', 'off')");
        $pdo->exec('CREATE TABLE stamps (id INTEGER PRIMARY KEY, created_at DATETIME, amount REAL)');
        $pdo->exec("INSERT INTO stamps (id, created_at, amount) VALUES (1, '2026-11-19 08:41:02.123+01:00', 1.5), (2, 'not-a-timestamp', 0)");
        $pdo->exec('CREATE TABLE cycle_a (id INTEGER PRIMARY KEY, b_id INTEGER REFERENCES cycle_b(id))');
        $pdo->exec('CREATE TABLE cycle_b (id INTEGER PRIMARY KEY, a_id INTEGER REFERENCES cycle_a(id))');

        $export = $this->directory . '/export-conversions';
        $result = $this->transfer()->export(['alpha'], $export);

        self::assertSame(1, $result['databases']);
        self::assertSame(4, $result['tables']);
        self::assertSame(5, $result['rows']);

        $lines = file($export . '/alpha.ndjson', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($lines);
        $snapshot = implode("\n", $lines);
        self::assertStringContainsString('2026-11-19 07:41:02.123', $snapshot);
        self::assertStringContainsString('not-a-timestamp', $snapshot);
    }

    #[Test]
    public function importConvertsBooleansAndFloatsAndRejectsNestedValues(): void
    {
        $snapshot = $this->directory . '/snapshot-types';
        mkdir($snapshot);
        $contents = "{\"id\":1,\"name\":true,\"amount\":1.5,\"flag\":\"off\"}\n"
            . "{\"id\":2,\"name\":\"two\",\"amount\":0.0,\"flag\":\"yes\"}\n";
        $this->files['alpha.ndjson'] = $contents;
        file_put_contents($snapshot . '/alpha.ndjson', $contents);
        file_put_contents($snapshot . '/manifest.json', json_encode([
            'format' => 1,
            'databases' => [[
                'name' => 'alpha',
                'file' => 'alpha.ndjson',
                'sha256' => hash('sha256', $contents),
                'tables' => [[
                    'name' => 't',
                    'columns' => ['id', 'name', 'amount', 'flag'],
                    'rows' => 2,
                ]],
            ]],
        ], JSON_THROW_ON_ERROR));

        $result = $this->transfer()->import(['alpha'], $snapshot, true);

        self::assertSame(2, $result['rows']);
        $pdo = new \PDO('sqlite:' . $this->database);
        $rows = $pdo->query('SELECT id, name, amount, flag FROM t ORDER BY id');
        self::assertNotFalse($rows);
        $stored = $rows->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame(1, $stored[0]['id']);
        self::assertSame('1', (string) $stored[0]['name']);
        self::assertSame(1.5, (float) $stored[0]['amount']);
        self::assertSame(0, (int) $stored[0]['flag']);
        self::assertSame(1, (int) $stored[1]['flag']);

        $entry = $this->entry('nested.ndjson', '{"id":1,"name":["x"],"amount":1,"flag":false}', [
            ['name' => 't', 'columns' => ['id', 'name', 'amount', 'flag'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'Cannot bind a array');

        $entry = $this->entry('array-flag.ndjson', '{"id":1,"name":"x","amount":1,"flag":[]}', [
            ['name' => 't', 'columns' => ['id', 'name', 'amount', 'flag'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'Cannot read a array as a boolean');
    }

    #[Test]
    public function importRefusesAFolderWithoutAUsableManifest(): void
    {
        $missing = $this->directory . '/no-manifest';
        mkdir($missing);

        $this->assertRefuses(
            fn () => $this->transfer()->import(['alpha'], $missing, false),
            'No snapshot manifest at',
        );

        $unsupported = $this->directory . '/unsupported';
        mkdir($unsupported);
        file_put_contents($unsupported . '/manifest.json', '{"format":2,"databases":[]}');

        $this->assertRefuses(
            fn () => $this->transfer()->import(['alpha'], $unsupported, true),
            'has an unsupported format.',
        );

        $noList = $this->directory . '/no-list';
        mkdir($noList);
        file_put_contents($noList . '/manifest.json', '{"format":1}');

        $this->assertRefuses(
            fn () => $this->transfer()->import(['alpha'], $noList, true),
            'has no database list.',
        );
    }

    #[Test]
    public function exportRefusesAnUnreadableReadOnlyOrUncreatableDirectory(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $readonly = $this->directory . '/readonly-export';
        mkdir($readonly);
        chmod($readonly, 0o555);

        try {
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], $readonly),
                'Cannot write the snapshot file',
            ));
        } finally {
            chmod($readonly, 0o775);
        }

        $unreadable = $this->directory . '/unreadable-export';
        mkdir($unreadable);
        chmod($unreadable, 0o000);

        try {
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], $unreadable),
                'Cannot read the export directory',
            ));
        } finally {
            chmod($unreadable, 0o775);
        }

        $parent = $this->directory . '/locked-parent';
        mkdir($parent);
        chmod($parent, 0o555);

        try {
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], $parent . '/new-export'),
                'Cannot create the export directory',
            ));
        } finally {
            chmod($parent, 0o775);
        }
    }

    #[Test]
    public function importRefusesAnUnreadableManifest(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $snapshot = $this->directory . '/unreadable-manifest';
        mkdir($snapshot);
        $manifest = $snapshot . '/manifest.json';
        file_put_contents($manifest, '{"format":1,"databases":[]}');
        chmod($manifest, 0o000);

        try {
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->import(['alpha'], $snapshot, true),
                'Cannot read the snapshot manifest',
            ));
        } finally {
            chmod($manifest, 0o600);
        }
    }

    #[Test]
    public function importRefusesMalformedDatabaseEntries(): void
    {
        $this->assertSnapshotRefuses(
            ['databases' => [['file' => 'alpha.ndjson', 'sha256' => 'x', 'tables' => []]]],
            'without a name',
        );

        $this->assertSnapshotRefuses(
            ['databases' => [['name' => 'ghost', 'file' => 'ghost.ndjson', 'sha256' => 'x', 'tables' => []]]],
            'which this tree does not install',
        );

        $this->assertSnapshotRefuses(
            ['databases' => [['name' => 'alpha']]],
            'is incomplete',
        );

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', []);
        $entry['file'] = 'missing.ndjson';
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'is missing');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', []);
        $entry['sha256'] = str_repeat('0', 64);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'does not match its hash');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', []);
        $entry['tables'] = ['not-a-table'];
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'has an invalid table');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', []);
        $entry['tables'] = [['name' => 't', 'columns' => ['id']]];
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'has an invalid table');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', []);
        $entry['tables'] = [['name' => 't', 'columns' => ['id', ''], 'rows' => 1]];
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'has an invalid column');
    }

    #[Test]
    public function importRefusesATargetWithoutTheTableOrColumn(): void
    {
        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', [
            ['name' => 'missing', 'columns' => ['id'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'has no table missing');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', [
            ['name' => 't', 'columns' => ['id', 'nope'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'has no column nope');
    }

    #[Test]
    public function importRejectsASnapshotFileThatEndsEarlyOrIsNotAnObject(): void
    {
        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":false}', [
            ['name' => 't', 'columns' => ['id', 'name', 'flag'], 'rows' => 2],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'ended after 1 row(s), expected 2');

        $entry = $this->entry('alpha.ndjson', '5', [
            ['name' => 't', 'columns' => ['id', 'name', 'flag'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'is not an object');
    }

    #[Test]
    public function importWrapsAConstraintFailureAndRollsBack(): void
    {
        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":null,"flag":false}', [
            ['name' => 't', 'columns' => ['id', 'name', 'flag'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'Import of alpha failed');

        $entry = $this->entry('alpha.ndjson', '{"id":1,"name":"x","flag":"maybe"}', [
            ['name' => 't', 'columns' => ['id', 'name', 'flag'], 'rows' => 1],
        ]);
        $this->assertSnapshotRefuses(['databases' => [$entry]], 'Cannot read "maybe" as a boolean');

        $pdo = new \PDO('sqlite:' . $this->database);
        $count = $pdo->query('SELECT COUNT(*) FROM t');
        self::assertNotFalse($count);
        self::assertSame(1, (int) $count->fetchColumn(), 'a failed import leaves the target rows');
    }

    #[Test]
    public function importValueAddsAUtcOffsetForPostgresZonedTimestamps(): void
    {
        $transfer = $this->transfer();
        $dialect = SqlDialect::forPdo(new FakePdo(driverName: 'pgsql'));
        $importValue = new \ReflectionMethod($transfer, 'importValue');

        self::assertSame(
            '2026-11-19 08:41:02+00:00',
            $importValue->invoke($transfer, '2026-11-19 08:41:02', 'timestamp with time zone', $dialect),
        );
        self::assertSame(
            '2026-11-19 08:41:02+01:00',
            $importValue->invoke($transfer, '2026-11-19 08:41:02+01:00', 'timestamp with time zone', $dialect),
        );
        self::assertSame(
            'not-a-timestamp',
            $importValue->invoke($transfer, 'not-a-timestamp', 'timestamptz', $dialect),
        );
    }

    #[Test]
    public function exportReportsColumnAndSelectQueryFailures(): void
    {
        $columns = new FakePdo(rows: [['name' => 't']], failingQueries: ['PRAGMA table_info']);
        $this->assertRefuses(
            fn () => $this->transferWithPdo($columns)->export(['alpha'], $this->directory . '/fake-columns'),
            'Cannot read the columns of alpha.t.',
        );

        $select = new FakePdo(
            rows: [['name' => 'id', 'type' => 'INTEGER']],
            failingQueries: ['SELECT "id" FROM "id"'],
        );
        $this->assertRefuses(
            fn () => $this->transferWithPdo($select)->export(['alpha'], $this->directory . '/fake-select'),
            'Cannot read alpha.id.',
        );
    }

    #[Test]
    public function importReportsCountAndPrepareFailures(): void
    {
        $entry = $this->entry('count.ndjson', '{"id":1}', [
            ['name' => 't', 'columns' => ['id'], 'rows' => 1],
        ]);
        $snapshot = $this->snapshotFor($entry);
        $count = new FakePdo(
            rows: [['name' => 't'], ['name' => 'id']],
            failingQueries: ['SELECT COUNT(*) FROM "t"'],
        );
        $this->assertRefuses(
            fn () => $this->transferWithPdo($count)->import(['alpha'], $snapshot, false),
            'Cannot count the rows of alpha.t.',
        );

        $entry = $this->entry('prepare.ndjson', '{"id":1}', [
            ['name' => 't', 'columns' => ['id'], 'rows' => 1],
        ]);
        $snapshot = $this->snapshotFor($entry);
        $prepare = new FakePdo(rows: [['name' => 't'], ['name' => 'id']], prepareFails: true);
        $this->assertRefuses(
            fn () => $this->transferWithPdo($prepare)->import(['alpha'], $snapshot, false),
            'Import of alpha failed: Cannot prepare the insert for alpha.t.',
        );
    }

    #[Test]
    public function importRejectsANegativeRowCountAfterWritingNothing(): void
    {
        $entry = $this->entry('negative.ndjson', '', [
            ['name' => 't', 'columns' => ['id'], 'rows' => -1],
        ]);
        $this->assertSnapshotRefuses(
            ['databases' => [$entry]],
            'The snapshot says alpha.t has -1 row(s), but the file contains 0.',
        );
    }

    #[Test]
    public function importResetsPostgresIdentitySequencesAfterTheTableLoop(): void
    {
        $entry = $this->entry('pgsql.ndjson', '', [
            ['name' => 't', 'columns' => ['id'], 'rows' => 0],
        ]);
        $snapshot = $this->snapshotFor($entry);
        $pdo = new FakePdo(
            rows: [['name' => 't'], ['name' => 'id', 'type' => 'bigint']],
            driverName: 'pgsql',
        );

        $result = $this->transferWithPdo($pdo)->import(['alpha'], $snapshot, false);

        self::assertSame(1, $result['tables']);
        self::assertSame(0, $result['rows']);
        self::assertNotSame(
            [],
            array_filter($pdo->executed, static fn (string $sql): bool => str_contains($sql, 'setval(')),
        );
    }

    #[Test]
    public function exportReportsWriteHashAndManifestFailures(): void
    {
        if (!stream_wrapper_register('nativatransferfail', FailingTransferStream::class)) {
            self::markTestSkipped('The test stream wrapper could not be registered.');
        }

        try {
            FailingTransferStream::begin('write-fail');
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], 'nativatransferfail://export'),
                'Cannot write a row of alpha.t.',
            ));

            FailingTransferStream::begin('hash-fail');
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], 'nativatransferfail://export'),
                'Cannot hash the snapshot file',
            ));

            FailingTransferStream::begin('manifest-fail');
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->export(['alpha'], 'nativatransferfail://export'),
                'Cannot write the snapshot manifest',
            ));
        } finally {
            stream_wrapper_unregister('nativatransferfail');
        }
    }

    #[Test]
    public function importReportsAMissingSnapshotFileAfterValidation(): void
    {
        if (!stream_wrapper_register('nativatransferfail', FailingTransferStream::class)) {
            self::markTestSkipped('The test stream wrapper could not be registered.');
        }

        $contents = "{\"id\":1,\"name\":\"x\",\"amount\":1,\"flag\":false}\n";
        $base = 'nativatransferfail://snapshot';

        FailingTransferStream::begin('import-read-fail');
        FailingTransferStream::seed(
            $base . '/manifest.json',
            json_encode([
                'format' => 1,
                'databases' => [[
                    'name' => 'alpha',
                    'file' => 'alpha.ndjson',
                    'sha256' => hash('sha256', $contents),
                    'tables' => [[
                        'name' => 't',
                        'columns' => ['id', 'name', 'amount', 'flag'],
                        'rows' => 1,
                    ]],
                ]],
            ], JSON_THROW_ON_ERROR),
        );
        FailingTransferStream::seed($base . '/alpha.ndjson', $contents);

        try {
            $this->quietly(fn () => $this->assertRefuses(
                fn () => $this->transfer()->import(['alpha'], $base, true),
                'Cannot read the snapshot file for alpha',
            ));
        } finally {
            stream_wrapper_unregister('nativatransferfail');
        }
    }

    /**
     * @param list<array<string, mixed>> $tables
     *
     * @return array{name: string, file: string, sha256: string, tables: list<array<string, mixed>>}
     */
    private function entry(string $file, string $contents, array $tables): array
    {
        $this->files[$file] = $contents . "\n";

        return [
            'name'   => 'alpha',
            'file'   => $file,
            'sha256' => hash('sha256', $this->files[$file]),
            'tables' => $tables,
        ];
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function assertSnapshotRefuses(array $manifest, string $message): void
    {
        $snapshot = $this->directory . '/snapshot-' . bin2hex(random_bytes(4));
        mkdir($snapshot);

        foreach ($this->files as $file => $contents) {
            file_put_contents($snapshot . '/' . $file, $contents);
        }

        file_put_contents(
            $snapshot . '/manifest.json',
            json_encode(['format' => 1] + $manifest, JSON_THROW_ON_ERROR),
        );

        $this->assertRefuses(
            fn () => $this->transfer()->import(['alpha'], $snapshot, true),
            $message,
        );
    }

    private function transfer(): DatabaseTransfer
    {
        return new DatabaseTransfer(DatabaseConnectionManager::instance());
    }

    private function transferWithPdo(FakePdo $pdo): DatabaseTransfer
    {
        $reflection = new \ReflectionClass(DatabaseConnectionManager::class);
        $manager = $reflection->newInstanceWithoutConstructor();
        $connections = $reflection->getProperty('connections');
        $connections->setValue($manager, ['alpha' => $pdo]);

        return new DatabaseTransfer($manager);
    }

    /**
     * @param array{name: string, file: string, sha256: string, tables: list<array<string, mixed>>} $entry
     */
    private function snapshotFor(array $entry): string
    {
        $snapshot = $this->directory . '/snapshot-' . bin2hex(random_bytes(4));
        mkdir($snapshot);

        foreach ($this->files as $file => $contents) {
            file_put_contents($snapshot . '/' . $file, $contents);
        }

        file_put_contents(
            $snapshot . '/manifest.json',
            json_encode(['format' => 1, 'databases' => [$entry]], JSON_THROW_ON_ERROR),
        );

        return $snapshot;
    }

    private function quietly(callable $operation): void
    {
        set_error_handler(static fn (): bool => true);

        try {
            $operation();
        } finally {
            restore_error_handler();
        }
    }

    private function assertRefuses(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException containing: ' . $message);
        } catch (RuntimeException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isDir() && !$entry->isLink()
                ? @rmdir($entry->getPathname())
                : @unlink($entry->getPathname());
        }

        @rmdir($path);
    }
}

/**
 * FailingTransferStream — an in-memory stream wrapper for transfer I/O faults.
 *
 * Each mode makes one filesystem call fail at a chosen stage so the transfer's
 * refusal message can be tested without a race or a broken disk.
 */
final class FailingTransferStream
{
    /** @var resource|null */
    public $context;

    private static string $mode = 'ok';

    /** @var array<string, string> */
    private static array $files = [];

    private static int $reads = 0;

    private string $path = '';

    private int $position = 0;

    public static function begin(string $mode): void
    {
        self::$mode = $mode;
        self::$files = [];
        self::$reads = 0;
    }

    public static function seed(string $path, string $contents): void
    {
        self::$files[$path] = $contents;
    }

    /**
     * @return array<int|string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if (!isset(self::$files[$path])) {
            return false;
        }

        $size = strlen(self::$files[$path]);
        $time = time();

        return [
            0 => 0, 1 => 0, 2 => 0o100_644, 3 => 1, 4 => 0, 5 => 0, 6 => 0, 7 => $size,
            8 => $time, 9 => $time, 10 => $time, 11 => -1, 12 => -1,
            'dev' => 0, 'ino' => 0, 'mode' => 0o100_644, 'nlink' => 1, 'uid' => 0, 'gid' => 0,
            'rdev' => 0, 'size' => $size, 'atime' => $time, 'mtime' => $time, 'ctime' => $time,
            'blksize' => -1, 'blocks' => -1,
        ];
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        return true;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $this->path = $path;
        $this->position = 0;
        $writing = str_contains($mode, 'w')
            || str_contains($mode, 'a')
            || str_contains($mode, 'c')
            || str_contains($mode, 'x');

        if ($writing) {
            if ('manifest-fail' === self::$mode && str_ends_with($path, 'manifest.json')) {
                return false;
            }

            self::$files[$path] = '';

            return true;
        }

        if ('hash-fail' === self::$mode) {
            return false;
        }

        if ('import-read-fail' === self::$mode && str_ends_with($path, 'alpha.ndjson')) {
            self::$reads++;

            if (self::$reads > 1) {
                return false;
            }
        }

        return isset(self::$files[$path]);
    }

    public function stream_write(string $data): int
    {
        if ('write-fail' === self::$mode) {
            return 0;
        }

        self::$files[$this->path] = (self::$files[$this->path] ?? '') . $data;

        return strlen($data);
    }

    public function stream_read(int $count): string
    {
        $chunk = substr(self::$files[$this->path] ?? '', $this->position, $count);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$files[$this->path] ?? '');
    }

    public function stream_tell(): int
    {
        return $this->position;
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        $this->position = $offset;

        return true;
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_close(): void
    {
    }

    /**
     * @return array<int|string, int>|false
     */
    public function stream_stat(): array|false
    {
        return $this->url_stat($this->path, 0);
    }
}
