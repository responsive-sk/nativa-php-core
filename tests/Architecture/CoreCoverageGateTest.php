<?php

declare(strict_types = 1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CoreCoverageGateTest — the Core coverage gate must fail for every wrong
 * answer that would otherwise look green.
 *
 * The fixtures are synthetic Clover reports so this test needs no Xdebug and no
 * installed catalogue. Each floor is broken alone, the Core path boundary has a
 * low sibling under CoreExtra, and missing or malformed reports fail closed.
 *
 * @internal
 *
 * @coversNothing
 */
final class CoreCoverageGateTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/nativa-core-coverage-gate-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);
    }

    protected function tearDown(): void
    {
        if ('' !== $this->tmpDir) {
            $files = glob($this->tmpDir . '/*');

            if (is_array($files)) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }

            if (is_dir($this->tmpDir)) {
                rmdir($this->tmpDir);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function aCoveredCoreScopePassesWhileNonCoreFilesAreIgnored(): void
    {
        $result = $this->runClover($this->clover(
            $this->fileNode('/repo/src/Modules/Core/Domain/Fixture.php', 10, 10, 2, 2, 10, 10),
            $this->fileNode('/repo/src/Modules/Audit/Domain/Skipped.php', 20, 0, 4, 0, 5, 0),
            $this->fileNode('/repo/src/Modules/CoreExtra/Domain/Skipped.php', 20, 0, 4, 0, 5, 0),
            $this->fileNode('/repo/src/Modules/CoreExtra/Domain/Ready.php', 20, 20, 4, 4, 5, 5),
        ));

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('', $result['stderr']);
        self::assertStringContainsString('Core coverage: lines 10/10 (100.00%, floor ', $result['stdout']);
        self::assertStringContainsString('methods 2/2 (100.00%, floor ', $result['stdout']);
        self::assertStringContainsString('fully covered classes 1/1 (100.00%, floor ', $result['stdout']);
    }

    #[Test]
    public function aLineMetricBelowFloorFailsAndNamesLines(): void
    {
        $result = $this->runClover($this->clover(
            $this->fileNode('/repo/src/Modules/Core/Domain/Fixture.php', 100, 0, 10, 10, 5, 5),
        ));

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Core coverage below floor: lines', $result['stderr']);
        self::assertStringNotContainsString('below floor: methods', $result['stderr']);
        self::assertStringNotContainsString('below floor: classes', $result['stderr']);
    }

    #[Test]
    public function aMethodMetricBelowFloorFailsAndNamesMethods(): void
    {
        $result = $this->runClover($this->clover(
            $this->fileNode('/repo/src/Modules/Core/Domain/Fixture.php', 100, 100, 10, 0, 5, 5),
        ));

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Core coverage below floor: methods', $result['stderr']);
        self::assertStringNotContainsString('below floor: lines', $result['stderr']);
        self::assertStringNotContainsString('below floor: classes', $result['stderr']);
    }

    #[Test]
    public function aClassMetricBelowFloorFailsAndNamesClasses(): void
    {
        $result = $this->runClover($this->clover(
            $this->fileNode('/repo/src/Modules/Core/Domain/Fixture.php', 100, 100, 10, 10, 5, 0),
        ));

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Core coverage below floor: classes', $result['stderr']);
        self::assertStringNotContainsString('below floor: lines', $result['stderr']);
        self::assertStringNotContainsString('below floor: methods', $result['stderr']);
    }

    #[Test]
    public function anEmptyCoreScopeFailsInsteadOfPassingVacuously(): void
    {
        $result = $this->runClover($this->clover(
            $this->fileNode('/repo/src/Modules/Audit/Domain/Skipped.php', 20, 0, 4, 0, 5, 0),
        ));

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Core scope is empty', $result['stderr']);
    }

    #[Test]
    public function malformedXmlFailsWithAClearError(): void
    {
        $result = $this->runClover('<coverage><project>');

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Clover report is malformed', $result['stderr']);
    }

    #[Test]
    public function missingFileMetricsFailWithAClearError(): void
    {
        $result = $this->runClover(
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<coverage><project>'
            . '<file name="/repo/src/Modules/Core/Domain/Missing.php">'
            . '<class name="Missing" namespace="Modules\Core">'
            . '<metrics statements="1" coveredstatements="1"/>'
            . '</class>'
            . '</file>'
            . '</project></coverage>',
        );

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('metrics are missing', $result['stderr']);
    }

    #[Test]
    public function aMissingReportPathFailsWithAClearError(): void
    {
        $result = $this->runScript(['--clover', $this->tmpDir . '/missing.xml']);

        self::assertSame(1, $result['exit']);
        self::assertStringContainsString('Clover report is missing', $result['stderr']);
    }

    /**
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runClover(string $xml): array
    {
        $path = $this->tmpDir . '/' . bin2hex(random_bytes(4)) . '.xml';
        file_put_contents($path, $xml);

        return $this->runScript(['--clover', $path]);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runScript(array $arguments): array
    {
        $root = dirname(__DIR__, 2);
        $command = [PHP_BINARY, $root . '/bin/build/core-coverage.php'];

        foreach ($arguments as $argument) {
            $command[] = $argument;
        }

        $environment = getenv();

        $process = proc_open(
            $command,
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
            $environment,
        );

        if (!is_resource($process)) {
            self::fail('Could not start bin/build/core-coverage.php.');
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [
            'exit' => $exit,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }

    private function clover(string ...$files): string
    {
        $joined = implode('', $files);

        foreach (['Database', 'Tooling', 'KernelTheme'] as $slice) {
            if (!str_contains($joined, '/src/Modules/' . $slice . '/')) {
                $files[] = $this->fileNode(
                    '/repo/src/Modules/' . $slice . '/Domain/Fixture.php',
                    10,
                    10,
                    1,
                    1,
                    10,
                    10,
                );
            }
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<coverage><project>'
            . implode('', $files)
            . '</project></coverage>';
    }

    private function fileNode(
        string $path,
        int $lines,
        int $coveredLines,
        int $methods,
        int $coveredMethods,
        int $classLines,
        int $classCoveredLines,
    ): string {
        return sprintf(
            '<file name="%s">'
            . '<class name="Fixture" namespace="Modules\\Core">'
            . '<metrics statements="%d" coveredstatements="%d" methods="1" coveredmethods="1"/>'
            . '</class>'
            . '<metrics statements="%d" coveredstatements="%d" methods="%d" coveredmethods="%d"/>'
            . '</file>',
            $path,
            $classLines,
            $classCoveredLines,
            $lines,
            $coveredLines,
            $methods,
            $coveredMethods,
        );
    }
}
