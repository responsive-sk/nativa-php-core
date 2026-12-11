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
    public function theExporterReceivesTheOverlay(): void
    {
        $result = self::execute(['--modules=Health', '--print-command']);

        self::assertSame(0, $result['status'], $result['stderr']);
        self::assertStringContainsString('bin/build/export-core.sh', $result['stdout']);
        self::assertStringContainsString('--profile-overlay', $result['stdout']);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{status: int, stdout: string, stderr: string}
     */
    private static function execute(array $arguments): array
    {
        $command = array_merge(
            ['bash', self::root() . '/bin/build/install-sample.sh'],
            $arguments,
        );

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

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
