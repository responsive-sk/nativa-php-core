<?php

declare(strict_types = 1);

namespace Tests\Lab;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The metrics parser reads an `oha --output-format json` file and prints one
 * TSV row. The fixture below is a hand-checked sample, so the expected values
 * come from the sample itself and not from the parser under test.
 *
 * @internal
 *
 * @coversNothing
 */
final class OhaMetricsTest extends TestCase
{
    #[Test]
    public function it_reads_rps_latency_and_success_rate_from_oha_json(): void
    {
        require_once dirname(__DIR__, 2) . '/bin/lab/bench/oha-metrics.php';

        $metrics = \ohaMetricsFromJson(self::sample());

        self::assertSame(1234.56, $metrics['rps']);
        self::assertSame(12.5, $metrics['p50_ms']);
        self::assertSame(34.75, $metrics['p95_ms']);
        self::assertSame(56.125, $metrics['p99_ms']);
        self::assertSame(0.9875, $metrics['success_rate']);
    }

    #[Test]
    public function it_formats_one_tsv_row_with_two_and_three_and_four_decimals(): void
    {
        require_once dirname(__DIR__, 2) . '/bin/lab/bench/oha-metrics.php';

        self::assertSame(
            "1234.56\t12.500\t34.750\t56.125\t0.9875",
            \ohaMetricsRow(self::sample()),
        );
    }

    private static function sample(): string
    {
        return <<<'JSON'
{
  "metrics": {
    "requests_per_sec": 1234.56,
    "latency_ms": {
      "p50": 12.5,
      "p95": 34.75,
      "p99": 56.125
    }
  },
  "summary": {
    "successRate": 0.9875
  }
}
JSON;
    }
}
