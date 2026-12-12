<?php

declare(strict_types = 1);

namespace Tests\Export;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SampleInstallerTest: the shell installer refuses rather than guesses.
 *
 * The prompts need a TTY and the export needs a commit, so this test drives
 * the modes that do not export: the non-interactive refusal, the conflicting
 * flags, `--print-profile` and `--print-command`. The decisions themselves
 * live in `bin/ops/sample-profile.php`, which
 * `SampleProfileContractTest` drives directly.
 *
 * The script is source-only (the kernel export prunes it), so the test skips
 * where the tree does not carry it.
 *
 * @internal
 *
 * @coversNothing
 */
final class SampleInstallerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!is_file(self::root() . '/bin/build/install-sample.sh')) {
            self::markTestSkipped('The installer is source-only: this tree does not carry it.');
        }

        if (!file_exists(self::root() . '/.git')) {
            self::markTestSkipped('The installer exports a commit, and this tree carries no git history.');
        }

        $catalogue = json_decode((string) @file_get_contents(self::root() . '/modules/catalogue.json'), true);
        $modules = is_array($catalogue) && isset($catalogue['modules']) && is_array($catalogue['modules'])
            ? $catalogue['modules']
            : null;

        if (null === $modules || !array_key_exists('Health', $modules)) {
            self::markTestSkipped('The catalogue is pruned to another profile and does not carry the measured module.');
        }
    }

    #[Test]
    public function aNonInteractiveRunRefusesWithoutAChoice(): void
    {
        $result = self::execute([]);

        self::assertSame(2, $result['status'], 'A silent pipe is not a module choice.');
        self::assertStringContainsString('--modules', $result['stderr']);
        self::assertStringContainsString('--all', $result['stderr']);
        self::assertStringContainsString('--none', $result['stderr']);
    }

    #[Test]
    public function checkAndToAreRefused(): void
    {
        $result = self::execute(['--modules=Health', '--check', '--to=' . sys_get_temp_dir() . '/nativa-install-check']);

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('--check', $result['stderr']);
        self::assertStringContainsString('--to', $result['stderr']);
    }

    #[Test]
    public function printProfileStopsBeforeTheExport(): void
    {
        $target = sys_get_temp_dir() . '/nativa-install-print-' . bin2hex(random_bytes(4));

        $result = self::execute(['--modules=Health', '--print-profile', '--to=' . $target]);

        self::assertSame(0, $result['status'], $result['stderr']);

        $decoded = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
        self::assertTrue($decoded['install_modules'] ?? null);
        self::assertIsArray($decoded['modules']);
        self::assertContains('Health', $decoded['modules']);
        self::assertDirectoryDoesNotExist($target, '--print-profile must not export.');
    }

    #[Test]
    public function theThemeSelectionReachesTheOverlay(): void
    {
        $catalogue = json_decode((string) file_get_contents(self::root() . '/modules/catalogue.json'), true);
        $modules = is_array($catalogue) ? ($catalogue['modules'] ?? []) : [];

        if (!array_key_exists('Boson', $modules) || !array_key_exists('Griffe', $modules)) {
            self::markTestSkipped('This catalogue does not carry both measured themes.');
        }

        $result = self::execute(['--modules=Health', '--themes=boson,griffe', '--theme=griffe', '--print-profile']);

        self::assertSame(0, $result['status'], $result['stderr']);

        $decoded = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
        self::assertContains('Boson', $decoded['modules']);
        self::assertContains('Griffe', $decoded['modules']);
        self::assertSame('griffe', $decoded['deploy']['theme'] ?? null);
    }

    #[Test]
    public function theExporterReceivesTheOverlay(): void
    {
        $result = self::execute(['--modules=Health', '--print-command']);

        self::assertSame(0, $result['status'], $result['stderr']);
        self::assertStringContainsString('bin/build/export-core.sh', $result['stdout']);
        self::assertStringContainsString('--profile-overlay', $result['stdout']);
    }

    #[Test]
    public function aServerEngineWithoutADsnIsRefused(): void
    {
        $result = self::execute(['--modules=Health', '--db=pgsql', '--print-command']);

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('--db-dsn', $result['stderr']);
    }

    #[Test]
    public function anUnknownEngineIsRefused(): void
    {
        $result = self::execute(['--modules=Health', '--db=postgres', '--print-command']);

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('sqlite', $result['stderr']);
        self::assertStringContainsString('mariadb', $result['stderr']);
    }

    #[Test]
    public function sqliteRefusesADsn(): void
    {
        $result = self::execute([
            '--modules=Health',
            '--db=sqlite',
            '--db-dsn=host=127.0.0.1;port=5432;dbname=nativa',
            '--print-command',
        ]);

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('sqlite', $result['stderr']);
        self::assertStringContainsString('storage/data', $result['stderr']);
    }

    #[Test]
    public function theMysqlAliasNamesMariaDb(): void
    {
        // PDO reports MariaDB as `mysql`, and `Driver::fromName` accepts that
        // spelling. The installer must land on the canonical one, so the alias
        // inherits MariaDB's rules instead of being refused as unknown.
        $result = self::execute(['--modules=Health', '--db=mysql', '--print-command']);

        self::assertSame(2, $result['status'], 'The alias is MariaDB, so it needs a DSN like MariaDB.');
        self::assertStringContainsString('--db-dsn', $result['stderr']);
        self::assertStringNotContainsString('unknown --db', $result['stderr']);

        $accepted = self::execute([
            '--modules=Health',
            '--db=mysql',
            '--db-dsn=host=127.0.0.1;port=3306;dbname=nativa',
            '--print-command',
        ]);

        self::assertSame(0, $accepted['status'], $accepted['stderr']);
    }

    #[Test]
    public function anInvalidPrefixIsRefused(): void
    {
        // The same rule `DatabaseConfigFile` applies at boot: MariaDB names one
        // database per module from this prefix, so a value it cannot spell must
        // fail here rather than in the new tree's first connection.
        foreach (['Nativa', 'nativa-db', '1nativa', 'nativa db'] as $prefix) {
            $result = self::execute([
                '--modules=Health',
                '--db=mariadb',
                '--db-dsn=host=127.0.0.1;port=3306;dbname=nativa',
                '--db-prefix=' . $prefix,
                '--print-command',
            ]);

            self::assertSame(2, $result['status'], sprintf('A prefix of "%s" must be refused.', $prefix));
            self::assertStringContainsString('--db-prefix', $result['stderr']);
            self::assertStringContainsString('lowercase', $result['stderr']);
        }

        $accepted = self::execute([
            '--modules=Health',
            '--db=mariadb',
            '--db-dsn=host=127.0.0.1;port=3306;dbname=nativa',
            '--db-prefix=nativa_2',
            '--print-command',
        ]);

        self::assertSame(0, $accepted['status'], $accepted['stderr']);
    }

    #[Test]
    public function checkRefusesAServerEngine(): void
    {
        $result = self::execute([
            '--modules=Health',
            '--db=pgsql',
            '--db-dsn=host=127.0.0.1;port=5432;dbname=nativa',
            '--check',
        ]);

        self::assertSame(2, $result['status']);
        self::assertStringContainsString('--check', $result['stderr']);
    }

    #[Test]
    public function theChosenEngineIsWrittenIntoTheNewTree(): void
    {
        $tree = sys_get_temp_dir() . '/nativa-install-engine-' . bin2hex(random_bytes(4));
        mkdir($tree, 0o750, true);

        try {
            $written = self::php([
                self::root() . '/bin/ops/sample-database.php',
                '--root=' . $tree,
                '--driver=pgsql',
                '--dsn=host=127.0.0.1;port=5432;dbname=nativa',
                '--prefix=nativa_test',
            ]);

            self::assertSame(0, $written['status'], $written['stderr']);
            self::assertSame('storage/config/database.json', trim($written['stdout']));

            $path = $tree . '/storage/config/database.json';

            self::assertFileExists($path);

            $config = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            self::assertSame('pgsql', $config['driver'] ?? null);
            self::assertSame('host=127.0.0.1;port=5432;dbname=nativa', $config['dsn'] ?? null);
            self::assertSame('nativa_test', $config['prefix'] ?? null);
            self::assertSame(0o600, ((int) fileperms($path)) & 0o777);
        } finally {
            self::removeTree($tree);
        }
    }

    #[Test]
    public function sqliteIsWrittenWithoutADsn(): void
    {
        $tree = sys_get_temp_dir() . '/nativa-install-engine-' . bin2hex(random_bytes(4));
        mkdir($tree, 0o750, true);

        try {
            $written = self::php([
                self::root() . '/bin/ops/sample-database.php',
                '--root=' . $tree,
                '--driver=sqlite',
                '--dsn=',
                '--prefix=nativa',
            ]);

            self::assertSame(0, $written['status'], $written['stderr']);

            $config = json_decode(
                (string) file_get_contents($tree . '/storage/config/database.json'),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertSame('sqlite', $config['driver'] ?? null);
            self::assertArrayNotHasKey('dsn', $config);
        } finally {
            self::removeTree($tree);
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{status: int, stdout: string, stderr: string}
     */
    private static function execute(array $arguments): array
    {
        return self::runCommand(array_merge(
            ['bash', self::root() . '/bin/build/install-sample.sh'],
            $arguments,
        ));
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{status: int, stdout: string, stderr: string}
     */
    private static function php(array $arguments): array
    {
        return self::runCommand(array_merge(['php'], $arguments));
    }

    /**
     * @param list<string> $command
     *
     * @return array{status: int, stdout: string, stderr: string}
     */
    private static function runCommand(array $command): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        /** @var array<int, resource> $pipes */
        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes, self::root());

        self::assertIsResource($process, 'The installer did not start.');

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'status' => proc_close($process),
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    private static function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
