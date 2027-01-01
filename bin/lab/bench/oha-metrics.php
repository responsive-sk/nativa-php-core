<?php

declare(strict_types = 1);

/**
 * Parse an `oha --output-format json` payload.
 *
 * @return array{rps: float, p50_ms: float, p95_ms: float, p99_ms: float, success_rate: float}
 */
function ohaMetricsFromJson(string $raw): array
{
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($data)) {
        throw new \InvalidArgumentException('oha output must be a JSON object');
    }

    $metrics = $data['metrics'] ?? null;
    $summary = $data['summary'] ?? [];

    if (!is_array($metrics)) {
        throw new \InvalidArgumentException('oha output is missing metrics');
    }

    $latency = $metrics['latency_ms'] ?? null;

    if (!is_array($latency)) {
        throw new \InvalidArgumentException('oha output is missing latency_ms');
    }

    return [
        'rps' => (float) ($metrics['requests_per_sec'] ?? 0),
        'p50_ms' => (float) ($latency['p50'] ?? 0),
        'p95_ms' => (float) ($latency['p95'] ?? 0),
        'p99_ms' => (float) ($latency['p99'] ?? 0),
        'success_rate' => (float) (is_array($summary) ? ($summary['successRate'] ?? 0) : 0),
    ];
}

/**
 * Format the parser result as one TSV row:
 * requests per second, p50, p95, p99 (ms) and success rate.
 */
function ohaMetricsRow(string $raw): string
{
    $metrics = ohaMetricsFromJson($raw);

    return sprintf(
        "%.2f\t%.3f\t%.3f\t%.3f\t%.4f",
        $metrics['rps'],
        $metrics['p50_ms'],
        $metrics['p95_ms'],
        $metrics['p99_ms'],
        $metrics['success_rate'],
    );
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $path = $argv[1] ?? '';
    $raw = '' !== $path ? file_get_contents($path) : false;

    if (false === $raw) {
        fwrite(STDERR, "Cannot read oha output\n");
        exit(1);
    }

    echo ohaMetricsRow($raw), "\n";
}
