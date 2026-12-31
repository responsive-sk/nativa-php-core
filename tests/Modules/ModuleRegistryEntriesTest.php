<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Core\Infrastructure\Env;
use Modules\Tooling\ModuleCatalog;
use Modules\Tooling\ModuleInstaller;
use Modules\Tooling\ModuleRegistry;
use Modules\Tooling\RegistryTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PreservesCache;

/**
 * Registry index, lock validation and refusal matrix. The lifecycle tests run
 * real archives; these cases pin the malformed inputs and the cheap refusals
 * that must happen before any download touches the tree.
 */
final class ModuleRegistryEntriesTest extends TestCase
{
    use PreservesCache;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureCache();

        $this->root = sys_get_temp_dir() . '/nativa-registry-entries-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
        mkdir($this->root . '/storage', 0o775, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->root);

        $this->restoreCache();

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('invalidIndexBodies')]
    public function entriesRefuseMalformedIndexes(string $body, string $message): void
    {
        $this->assertRefuses(fn () => $this->registry($body)->entries(), $message);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidIndexBodies(): iterable
    {
        $sha = str_repeat('a', 64);
        $base = ['requires' => [], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $sha];

        yield 'not json'              => ['not json', 'Registry index is not valid JSON'];

        yield 'not an object'         => ['[]', 'Registry index must be an object'];

        yield 'wrong schema'          => ['{"schema_version":2,"modules":{}}', 'Registry index must be an object'];

        yield 'empty snapshot'        => ['{"schema_version":1,"version":" ","modules":{}}', 'Registry index version must be a non-empty string'];

        yield 'invalid module name'   => [json_encode(['schema_version' => 1, 'modules' => ['lower' => $base]], JSON_THROW_ON_ERROR), 'invalid module name'];

        yield 'entry not an object'   => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => 'x']], JSON_THROW_ON_ERROR), 'is not an object'];

        yield 'requires not a list'   => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => ['a' => 'b']] + $base]], JSON_THROW_ON_ERROR), 'invalid requires list'];

        yield 'self dependency'       => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => ['Alpha']] + $base]], JSON_THROW_ON_ERROR), 'invalid dependency'];

        yield 'kernel dependency'     => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => ['Core']] + $base]], JSON_THROW_ON_ERROR), 'invalid dependency'];

        yield 'bad dependency name'   => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => ['bad']] + $base]], JSON_THROW_ON_ERROR), 'invalid dependency'];

        yield 'missing archive'       => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => [], 'sha256' => $sha]]], JSON_THROW_ON_ERROR), 'has no archive'];

        yield 'bad sha256'            => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => [], 'archive' => 'https://registry.test/a.tgz', 'sha256' => strtoupper($sha)]]], JSON_THROW_ON_ERROR), 'no lowercase sha256'];

        yield 'invalid entry version' => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['version' => ' ', 'requires' => [], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $sha]]], JSON_THROW_ON_ERROR), 'invalid version'];

        yield 'non-http archive'      => [json_encode(['schema_version' => 1, 'modules' => ['Alpha' => ['requires' => [], 'archive' => 'ftp://registry.test/a.tgz', 'sha256' => $sha]]], JSON_THROW_ON_ERROR), 'must use HTTP(S)'];
    }

    #[Test]
    public function entriesResolveRelativeArchivesAndSortEntries(): void
    {
        $sha = str_repeat('b', 64);

        $body = json_encode([
            'schema_version' => 1,
            'version'        => '2.0.0',
            'modules'        => [
                'Beta'  => ['requires' => ['Alpha', 'Alpha'], 'archive' => 'archives/beta.tgz', 'sha256' => $sha, 'version' => '1.0.0'],
                'Alpha' => ['requires' => [], 'archive' => '/abs/alpha.tgz', 'sha256' => $sha],
            ],
        ], JSON_THROW_ON_ERROR);

        $entries = $this->registry($body, 'https://registry.test/v1/registry.json')->entries();

        self::assertSame(['Alpha', 'Beta'], array_keys($entries));
        self::assertSame(['Alpha'], $entries['Beta']['requires']);
        self::assertSame('https://registry.test/abs/alpha.tgz', $entries['Alpha']['archive']);
        self::assertSame('https://registry.test/v1/archives/beta.tgz', $entries['Beta']['archive']);
        self::assertSame('2.0.0', $entries['Alpha']['version']);
        self::assertSame('1.0.0', $entries['Beta']['version']);

        $this->assertRefuses(
            fn () => $this->registry($body, 'registry.json')->entries(),
            'Registry index URL is not absolute.',
        );
    }

    #[Test]
    public function stateSplitsAvailableUpdatesAndRollbacks(): void
    {
        $old = str_repeat('a', 64);
        $new = str_repeat('b', 64);

        $body = json_encode([
            'schema_version' => 1,
            'version'        => '2.0.0',
            'modules'        => [
                'Alpha' => ['requires' => [], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $new, 'version' => '2.0.0'],
                'Beta'  => ['requires' => [], 'archive' => 'https://registry.test/b.tgz', 'sha256' => $old, 'version' => '1.0.0'],
                'Gamma' => ['requires' => [], 'archive' => 'https://registry.test/g.tgz', 'sha256' => $old, 'version' => '1.0.0'],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('modules/Beta/src/B.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Beta/src/B.php', "<?php\n");
        $this->writeLock(json_encode([
            'schema_version' => 1,
            'snapshot'       => '1.0.0',
            'modules'        => [
                'Alpha' => [
                    'version'  => '1.0.0',
                    'sha256'   => $old,
                    'archive'  => 'https://registry.test/a-old.tgz',
                    'rollback' => null,
                ],
                'Beta' => [
                    'version'  => '1.0.0',
                    'sha256'   => $old,
                    'archive'  => 'https://registry.test/b.tgz',
                    'rollback' => [
                        'version'   => '0.9.0',
                        'sha256'    => $old,
                        'archive'   => 'https://registry.test/b0.tgz',
                        'catalogue' => 'module-registry-backups/Beta-1',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $registry = $this->registry($body);
        $state = $registry->state();

        self::assertSame(['Gamma'], array_keys($state['available']));
        self::assertSame(['Alpha'], array_keys($state['updates']));
        self::assertSame('1.0.0', $state['updates']['Alpha']['current']);
        self::assertSame('2.0.0', $state['updates']['Alpha']['entry']['version']);
        self::assertSame(['Beta'], array_keys($state['rollbacks']));
        self::assertSame(['current' => '1.0.0', 'version' => '0.9.0'], $state['rollbacks']['Beta']);
        self::assertSame(['Gamma'], array_keys($registry->available()));
    }

    #[Test]
    public function updateRefusesPreconditionsBeforeDownloading(): void
    {
        $old = str_repeat('a', 64);
        $new = str_repeat('b', 64);
        $entry = ['requires' => [], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $new, 'version' => '2.0.0'];
        $locked = ['version' => '1.0.0', 'sha256' => $old, 'archive' => 'https://registry.test/a-old.tgz', 'rollback' => null];

        $index = static fn (array $modules): string => json_encode(['schema_version' => 1, 'modules' => $modules], JSON_THROW_ON_ERROR);
        $lock = static fn (array $modules): string => json_encode(['schema_version' => 1, 'snapshot' => null, 'modules' => $modules], JSON_THROW_ON_ERROR);

        $this->fresh();
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $entry]))->update('bad-name'),
            "Invalid module name 'bad-name'.",
        );

        $this->fresh();
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $entry]))->update('Alpha'),
            "Module 'Alpha' was not installed from the registry.",
        );

        $this->fresh();
        $this->writeLock($lock(['Alpha' => $locked]));
        $this->assertRefuses(
            fn () => $this->registry($index([]))->update('Alpha'),
            "Module 'Alpha' is no longer in the registry.",
        );

        $this->fresh();
        $this->writeLock($lock(['Alpha' => $locked]));
        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $entry]))->update('Alpha'),
            "Module 'Alpha' is not installed.",
        );

        $this->fresh();
        $this->writeLock($lock(['Alpha' => $locked]));
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $entry]))->update('Alpha'),
            "Module 'Alpha' is no longer catalogued.",
        );

        $this->fresh();
        $this->writeLock($lock(['Alpha' => $locked]));
        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $same = ['sha256' => $old] + $entry;
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $same]))->update('Alpha'),
            "Module 'Alpha' is already up to date.",
        );

        $this->fresh();
        $this->writeLock($lock(['Alpha' => $locked]));
        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $needsBeta = ['requires' => ['Beta']] + $entry;
        $this->assertRefuses(
            fn () => $this->registry($index(['Alpha' => $needsBeta]))->update('Alpha'),
            "dependency 'Beta' is not installed",
        );
    }

    #[Test]
    public function updateAllReportsAPreparationFailureBeforeDownloading(): void
    {
        $old = str_repeat('a', 64);
        $new = str_repeat('b', 64);

        $body = json_encode([
            'schema_version' => 1,
            'modules'        => [
                'Alpha' => ['requires' => ['Beta'], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $new, 'version' => '2.0.0'],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->writeLock($this->lockJson([
            'Alpha' => ['version' => '1.0.0', 'sha256' => $old, 'archive' => 'https://registry.test/a-old.tgz', 'rollback' => null],
        ]));

        $result = $this->registry($body)->updateAll();

        $failure = $result[array_key_last($result)];

        self::assertSame([], $result['updated']);
        self::assertIsArray($failure);
        self::assertSame('Alpha', $failure['name']);
        $error = $failure['error'] ?? null;
        self::assertIsString($error);
        self::assertStringContainsString("dependency 'Beta' is not installed", $error);
    }

    #[Test]
    public function rollbackRefusesPreconditionsWithoutATransport(): void
    {
        $old = str_repeat('a', 64);
        $rollback = [
            'version'   => '0.9.0',
            'sha256'    => $old,
            'archive'   => 'https://registry.test/a0.tgz',
            'catalogue' => 'module-registry-backups/Alpha-1',
        ];
        $entry = [
            'version'  => '1.0.0',
            'sha256'   => $old,
            'archive'  => 'https://registry.test/a.tgz',
            'rollback' => $rollback,
        ];

        $this->fresh();
        $this->assertRefuses(fn () => $this->offline()->rollback('bad-name'), "Invalid module name 'bad-name'.");

        $this->fresh();
        $this->assertRefuses(fn () => $this->offline()->rollback('Alpha'), "Module 'Alpha' was not installed from the registry.");

        $this->fresh();
        $this->writeLock($this->lockJson(['Alpha' => ['rollback' => null] + $entry]));
        $this->assertRefuses(fn () => $this->offline()->rollback('Alpha'), 'has no previous registry version');

        $this->fresh();
        $this->writeLock($this->lockJson(['Alpha' => $entry]));
        $this->assertRefuses(fn () => $this->offline()->rollback('Alpha'), "Module 'Alpha' is not installed.");

        $this->fresh();
        $this->writeLock($this->lockJson(['Alpha' => $entry]));
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->assertRefuses(fn () => $this->offline()->rollback('Alpha'), "Module 'Alpha' is no longer catalogued.");

        $this->fresh();
        $this->writeLock($this->lockJson(['Alpha' => $entry]));
        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->assertRefuses(fn () => $this->offline()->rollback('Alpha'), "Rollback backup for 'Alpha' is missing.");
    }

    #[Test]
    public function installRefusesInvalidUnknownAndMissingDependencyCases(): void
    {
        $sha = str_repeat('a', 64);
        $body = json_encode([
            'schema_version' => 1,
            'modules'        => [
                'Alpha' => ['requires' => ['Ghost'], 'archive' => 'https://registry.test/a.tgz', 'sha256' => $sha, 'version' => '1.0.0'],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->fresh();
        $this->assertRefuses(fn () => $this->registry($body)->install('bad-name'), "Invalid module name 'bad-name'.");

        $this->fresh();
        $this->write('modules/Alpha/src/A.php', "<?php\n");
        $this->write('src/Modules/Alpha/src/A.php', "<?php\n");
        $this->assertRefuses(fn () => $this->registry($body)->install('Alpha'), "Module 'Alpha' is already installed.");

        $this->fresh();
        $this->assertRefuses(
            fn () => $this->registry($body)->install('Alpha'),
            'missing dependencies: Ghost',
        );

        $this->fresh();
        $this->assertRefuses(
            fn () => $this->registry($body)->install('Beta'),
            "Module 'Beta' is not installed, catalogued or in the registry.",
        );
    }

    /**
     * @param array<string, mixed> $lock
     */
    #[Test]
    #[DataProvider('invalidLockBodies')]
    public function stateRefusesMalformedLockFiles(array $lock, string $message): void
    {
        $body = json_encode(['schema_version' => 1, 'modules' => []], JSON_THROW_ON_ERROR);
        $this->writeLock(json_encode($lock, JSON_THROW_ON_ERROR));

        $this->assertRefuses(fn () => $this->registry($body)->state(), $message);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidLockBodies(): iterable
    {
        yield 'wrong schema'       => [['schema_version' => 2, 'modules' => []], 'Registry lock must be an object'];

        yield 'non-string snapshot' => [['schema_version' => 1, 'snapshot' => 123, 'modules' => []], 'non-string snapshot'];

        yield 'invalid module key' => [['schema_version' => 1, 'modules' => ['lower' => self::lockEntry()]], 'invalid module entry'];

        yield 'entry not an object' => [['schema_version' => 1, 'modules' => ['Alpha' => 'x']], 'invalid module entry'];

        yield 'invalid version'    => [['schema_version' => 1, 'modules' => ['Alpha' => ['version' => ' '] + self::lockEntry()]], 'invalid version'];

        yield 'invalid sha256'     => [['schema_version' => 1, 'modules' => ['Alpha' => ['sha256' => str_repeat('A', 64)] + self::lockEntry()]], 'invalid sha256'];

        yield 'missing archive'    => [['schema_version' => 1, 'modules' => ['Alpha' => ['archive' => ''] + self::lockEntry()]], 'has no archive'];

        yield 'rollback not array' => [['schema_version' => 1, 'modules' => ['Alpha' => ['rollback' => 'yes'] + self::lockEntry()]], 'invalid rollback'];

        yield 'rollback version'   => [['schema_version' => 1, 'modules' => ['Alpha' => ['rollback' => ['version' => ''] + self::rollbackEntry()] + self::lockEntry()]], 'rollback for Alpha has an invalid version'];

        yield 'rollback sha256'    => [['schema_version' => 1, 'modules' => ['Alpha' => ['rollback' => ['sha256' => str_repeat('A', 64)] + self::rollbackEntry()] + self::lockEntry()]], 'rollback for Alpha has an invalid sha256'];

        yield 'rollback archive'   => [['schema_version' => 1, 'modules' => ['Alpha' => ['rollback' => ['archive' => ''] + self::rollbackEntry()] + self::lockEntry()]], 'rollback for Alpha has no archive'];

        yield 'rollback catalogue' => [['schema_version' => 1, 'modules' => ['Alpha' => ['rollback' => ['catalogue' => ''] + self::rollbackEntry()] + self::lockEntry()]], 'rollback for Alpha has no catalogue backup'];
    }

    #[Test]
    public function stateRefusesAnInvalidLockJson(): void
    {
        $body = json_encode(['schema_version' => 1, 'modules' => []], JSON_THROW_ON_ERROR);
        $this->writeLock('{not json');

        $this->assertRefuses(fn () => $this->registry($body)->state(), 'Registry lock is not valid JSON');
    }

    #[Test]
    public function stateRefusesAnUnreadableLockFile(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Permission refusals need a non-root user.');
        }

        $body = json_encode(['schema_version' => 1, 'modules' => []], JSON_THROW_ON_ERROR);
        $this->writeLock($this->lockJson([]));
        $lock = $this->root . '/storage/module-registry.json';
        chmod($lock, 0o000);

        try {
            $this->assertRefuses(fn () => $this->registry($body)->state(), 'Cannot read the registry lock');
        } finally {
            chmod($lock, 0o600);
        }
    }

    #[Test]
    public function offlineRegistryRefusesEntriesWithoutATransport(): void
    {
        $this->assertRefuses(fn () => $this->offline()->entries(), 'Registry transport is not configured');
    }

    #[Test]
    public function theUninstallHandleOwnsNoTransport(): void
    {
        $registry = ModuleRegistry::forUninstall();

        $this->assertRefuses(fn () => $registry->entries(), 'Registry transport is not configured');
    }

    #[Test]
    public function forgetRefusesAnInvalidNameAndIgnoresAnUnknownModule(): void
    {
        $registry = $this->offline();

        $this->assertRefuses(fn () => $registry->forget('bad-name'), "Invalid module name 'bad-name'.");
        $registry->forget('Absent');

        self::assertFileDoesNotExist($this->root . '/storage/module-registry.json');
    }

    #[Test]
    public function fromEnvIsOptInAndBuildsARegistryOnlyWithAUrl(): void
    {
        $savedEnv = $_ENV['MODULE_REGISTRY_URL'] ?? null;
        $savedServer = $_SERVER['MODULE_REGISTRY_URL'] ?? null;
        $savedProcess = getenv('MODULE_REGISTRY_URL');

        unset($_ENV['MODULE_REGISTRY_URL'], $_SERVER['MODULE_REGISTRY_URL']);
        putenv('MODULE_REGISTRY_URL=');
        Env::reset();

        try {
            self::assertNull(ModuleRegistry::fromEnv());

            putenv('MODULE_REGISTRY_URL=https://registry.test/registry.json');
            Env::reset();

            self::assertInstanceOf(ModuleRegistry::class, ModuleRegistry::fromEnv());
        } finally {
            unset($_ENV['MODULE_REGISTRY_URL'], $_SERVER['MODULE_REGISTRY_URL']);

            if (null !== $savedEnv) {
                $_ENV['MODULE_REGISTRY_URL'] = $savedEnv;
            }

            if (null !== $savedServer) {
                $_SERVER['MODULE_REGISTRY_URL'] = $savedServer;
            }

            if (false === $savedProcess) {
                putenv('MODULE_REGISTRY_URL');
            } else {
                putenv('MODULE_REGISTRY_URL=' . $savedProcess);
            }

            Env::reset();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function lockEntry(): array
    {
        return [
            'version'  => '1.0.0',
            'sha256'   => str_repeat('a', 64),
            'archive'  => 'https://registry.test/a.tgz',
            'rollback' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rollbackEntry(): array
    {
        return [
            'version'   => '0.9.0',
            'sha256'    => str_repeat('a', 64),
            'archive'   => 'https://registry.test/a0.tgz',
            'catalogue' => 'module-registry-backups/Alpha-1',
        ];
    }

    /**
     * @param array<string, mixed> $modules
     */
    private function lockJson(array $modules): string
    {
        return json_encode(['schema_version' => 1, 'snapshot' => null, 'modules' => $modules], JSON_THROW_ON_ERROR);
    }

    private function fresh(): void
    {
        self::removeTree($this->root . '/modules');
        self::removeTree($this->root . '/src');
        self::removeTree($this->root . '/storage');
        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
        mkdir($this->root . '/storage', 0o775, true);
    }

    private function registry(string $indexBody, string $indexUrl = 'https://registry.test/registry.json'): ModuleRegistry
    {
        $transport = new class ($indexBody) implements RegistryTransport {
            public function __construct(private readonly string $body)
            {
            }

            public function get(string $url, int $limit): string
            {
                if (strlen($this->body) > $limit) {
                    throw new RuntimeException('Registry fixture is larger than the limit.');
                }

                return $this->body;
            }
        };

        return $this->build($transport, $indexUrl);
    }

    private function offline(): ModuleRegistry
    {
        return $this->build(null, '');
    }

    private function build(?RegistryTransport $transport, string $indexUrl): ModuleRegistry
    {
        $catalog = new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules');

        return new ModuleRegistry(
            $catalog,
            new ModuleInstaller($catalog),
            $transport,
            $indexUrl,
            $this->root . '/modules',
            $this->root . '/storage/module-registry.json',
        );
    }

    private function write(string $relative, string $content): void
    {
        $path = $this->root . '/' . $relative;
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        file_put_contents($path, $content);
    }

    private function writeLock(string $body): void
    {
        $this->write('storage/module-registry.json', $body);
    }

    private function assertRefuses(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail('Expected a RuntimeException containing: ' . $message);
        } catch (RuntimeException $e) {
            self::assertStringContainsString($message, $e->getMessage());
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
