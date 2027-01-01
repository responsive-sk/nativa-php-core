<?php

declare(strict_types = 1);

namespace Tests\Lab;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The lab script refuses a page-cache scenario when its environment switches
 * are malformed, before it builds or starts any server.
 *
 * @internal
 *
 * @coversNothing
 */
final class BenchmarkScriptTest extends TestCase
{
    #[Test]
    public function anUnknownPageCacheValueIsRefused(): void
    {
        $result = $this->runScript(['PAGE_CACHE' => 'maybe']);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('PAGE_CACHE must be true or false', $result['stderr']);
    }

    #[Test]
    public function aNonPositivePageCacheTtlIsRefused(): void
    {
        $result = $this->runScript(['PAGE_CACHE' => 'true', 'PAGE_CACHE_TTL' => '0']);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('PAGE_CACHE_TTL must be a positive integer', $result['stderr']);
    }

    #[Test]
    public function helpNamesThePageCacheSwitch(): void
    {
        $result = $this->runScript([], ['--help']);

        self::assertSame(0, $result['exit']);
        self::assertStringContainsString('PAGE_CACHE', $result['stdout']);
        self::assertStringContainsString('PAGE_CACHE_TTL', $result['stdout']);
    }

    /**
     * @param array<string, string> $environment
     * @param list<string>          $arguments
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runScript(array $environment, array $arguments = []): array
    {
        $root = dirname(__DIR__, 2);
        $command = ['bash', $root . '/bin/lab/php-benchmark.sh', ...$arguments];
        $inherited = getenv();

        foreach ($environment as $name => $value) {
            $inherited[$name] = $value;
        }

        $process = proc_open(
            $command,
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
            $inherited,
        );

        if (!is_resource($process)) {
            self::fail('Could not start bin/lab/php-benchmark.sh.');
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
}
