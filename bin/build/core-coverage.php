#!/usr/bin/env php
<?php

declare(strict_types = 1);

/**
 * core-coverage.php — the owner of the Core coverage command and its floors.
 *
 * The default path runs the full PHPUnit suite with coverage enabled, writes a
 * temporary Clover report, and evaluates only files under src/Modules/Core.
 * The `--clover <file>` path evaluates an existing report without running the
 * suite, so focused tests and negative controls need no coverage driver.
 *
 * The floor constants are integer basis points: 9955 is 99.55%. They are set
 * from the measured gate run on a clean tree without .env and never rewritten
 * by the gate.
 */

final class CoreCoverageError extends \RuntimeException
{
}

final readonly class CoreCoverageGate
{
    public function __construct(private string $root)
    {
    }

    /**
     * @return array{lines: int, methods: int, classes: int}
     */
    /**
     * Kernel slices this gate measures. A method rather than a constant so the
     * name-ownership ratchet does not spend a declaration on a list read here.
     *
     * @return list<string>
     */
    private static function slices(): array
    {
        return ['Core', 'Database', 'Tooling', 'KernelTheme'];
    }

    /**
     * @return array<string, array{lines: int, methods: int, classes: int}>
     */
    private static function floorBasisPoints(): array
    {
        return [
            'Core' => [
                'lines' => 10000,
                'methods' => 10000,
                'classes' => 10000,
            ],
            'Database' => [
                'lines' => 9828,
                'methods' => 9687,
                'classes' => 8800,
            ],
            'Tooling' => [
                'lines' => 9963,
                'methods' => 9836,
                'classes' => 8333,
            ],
            'KernelTheme' => [
                'lines' => 9895,
                'methods' => 9642,
                'classes' => 0,
            ],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        $args = array_slice($arguments, 1);

        if ([] !== $args && '--clover' === $args[0]) {
            if (2 !== count($args) || '' === $args[1]) {
                throw new \CoreCoverageError('Usage: core-coverage.php --clover <report.xml>');
            }

            return $this->evaluate($args[1]);
        }

        if (in_array('--clover', $args, true) || str_starts_with($args[0] ?? '', '--clover=')) {
            throw new \CoreCoverageError('Use `--clover <report.xml>` on its own.');
        }

        return $this->runSuite($args);
    }

    /**
     * @param list<string> $passthroughArguments
     */
    private function runSuite(array $passthroughArguments): int
    {
        $phpunit = $this->root . '/vendor/bin/phpunit';

        if (!is_file($phpunit)) {
            throw new \CoreCoverageError("PHPUnit is missing at {$phpunit}.");
        }

        if (!extension_loaded('xdebug') && !extension_loaded('pcov')) {
            throw new \CoreCoverageError('No coverage driver is loaded; install Xdebug or PCOV.');
        }

        $report = tempnam(sys_get_temp_dir(), 'core-coverage-');

        if (false === $report) {
            throw new \CoreCoverageError('Could not create a temporary Clover report path.');
        }

        @unlink($report);

        $cleanup = static function () use ($report): void {
            if (is_file($report)) {
                @unlink($report);
            }
        };
        register_shutdown_function($cleanup);

        try {
            $command = [
                PHP_BINARY,
                $phpunit,
                '--no-progress',
                '--exclude-group',
                'postgres',
                '--exclude-group',
                'mariadb',
                '--coverage-clover',
                $report,
            ];

            foreach ($passthroughArguments as $argument) {
                $command[] = $argument;
            }

            $environment = getenv();

            if (!is_array($environment)) {
                $environment = [];
            }

            $environment['XDEBUG_MODE'] = 'coverage';

            $process = proc_open(
                $command,
                [
                    0 => STDIN,
                    1 => STDOUT,
                    2 => STDERR,
                ],
                $pipes,
                $this->root,
                $environment,
            );

            if (!is_resource($process)) {
                throw new \CoreCoverageError('Could not start PHPUnit.');
            }

            $exitCode = proc_close($process);

            if (0 !== $exitCode) {
                fwrite(STDERR, "Core coverage: PHPUnit failed with exit code {$exitCode}; the coverage report was not evaluated.\n");

                return $exitCode;
            }

            return $this->evaluate($report);
        } finally {
            $cleanup();
        }
    }

    private function evaluate(string $path): int
    {
        if (!is_file($path)) {
            throw new \CoreCoverageError("Clover report is missing: {$path}");
        }

        $contents = file_get_contents($path);

        if (false === $contents || '' === trim($contents)) {
            throw new \CoreCoverageError("Clover report is empty or unreadable: {$path}");
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contents);
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        if (false === $xml) {
            throw new \CoreCoverageError("Clover report is malformed: {$path}");
        }

        if ('coverage' !== $xml->getName()) {
            throw new \CoreCoverageError('Clover report root element is not <coverage>.');
        }

        $files = $xml->xpath('//file');

        if (false === $files) {
            throw new \CoreCoverageError('Clover report file entries could not be read.');
        }

        $stats = [];

        foreach (self::slices() as $slice) {
            $stats[$slice] = [
                'files'     => 0,
                'lt'        => 0,
                'lc'        => 0,
                'mt'        => 0,
                'mc'        => 0,
                'ct'        => 0,
                'cc'        => 0,
            ];
        }

        foreach ($files as $file) {
            if (!$file instanceof \SimpleXMLElement) {
                throw new \CoreCoverageError('Clover report contains a file entry of an unexpected type.');
            }

            $name = (string) ($file['name'] ?? '');

            if ('' === $name) {
                throw new \CoreCoverageError('Clover report contains a file entry with no name.');
            }

            $normalized = str_replace('\\', '/', $name);
            $slice = null;

            foreach (self::slices() as $candidate) {
                if (str_contains($normalized, '/src/Modules/' . $candidate . '/')) {
                    $slice = $candidate;

                    break;
                }
            }

            if (null === $slice) {
                continue;
            }

            $stats[$slice]['files']++;

            if (!isset($file->metrics[0])) {
                throw new \CoreCoverageError("Clover metrics are missing for {$name}.");
            }

            $fileMetrics = $file->metrics[0];
            $stats[$slice]['lt'] += $this->metric($fileMetrics, 'statements', $name);
            $stats[$slice]['lc'] += $this->metric($fileMetrics, 'coveredstatements', $name);
            $stats[$slice]['mt'] += $this->metric($fileMetrics, 'methods', $name);
            $stats[$slice]['mc'] += $this->metric($fileMetrics, 'coveredmethods', $name);

            foreach ($file->class as $class) {
                if (!$class instanceof \SimpleXMLElement) {
                    throw new \CoreCoverageError("Clover report contains a class entry of an unexpected type in {$name}.");
                }

                $className = (string) ($class['name'] ?? $name);

                if (!isset($class->metrics[0])) {
                    throw new \CoreCoverageError("Clover metrics are missing for class {$className}.");
                }

                $classMetrics = $class->metrics[0];
                $classStatements = $this->metric($classMetrics, 'statements', "class {$className}");
                $classCovered = $this->metric($classMetrics, 'coveredstatements', "class {$className}");

                if ($classCovered > $classStatements) {
                    throw new \CoreCoverageError("Clover covered statements exceed statements for class {$className}.");
                }

                if ($classStatements > 0) {
                    $stats[$slice]['ct']++;

                    if ($classCovered === $classStatements) {
                        $stats[$slice]['cc']++;
                    }
                }
            }
        }

        $failed = false;

        foreach (self::slices() as $slice) {
            $value = $stats[$slice];

            if (0 === $value['files']) {
                throw new \CoreCoverageError("Clover report contains no file under src/Modules/{$slice}/ ({$slice} scope is empty).");
            }

            if ($value['lc'] > $value['lt']) {
                throw new \CoreCoverageError("Clover covered statements exceed statements in the {$slice} scope.");
            }

            if ($value['mc'] > $value['mt']) {
                throw new \CoreCoverageError("Clover covered methods exceed methods in the {$slice} scope.");
            }

            if ($value['lt'] <= 0 || $value['mt'] <= 0 || $value['ct'] <= 0) {
                throw new \CoreCoverageError("{$slice} scope has no measurable lines, methods or classes.");
            }

            $linesBp = self::basisPoints($value['lc'], $value['lt']);
            $methodsBp = self::basisPoints($value['mc'], $value['mt']);
            $classesBp = self::basisPoints($value['cc'], $value['ct']);
            $floors = self::floorBasisPoints()[$slice];

            fwrite(STDOUT, sprintf(
                "%s coverage: lines %d/%d (%.2f%%, floor %.2f%%), methods %d/%d (%.2f%%, floor %.2f%%), fully covered classes %d/%d (%.2f%%, floor %.2f%%)\n",
                $slice,
                $value['lc'],
                $value['lt'],
                $value['lc'] * 100 / $value['lt'],
                $floors['lines'] / 100,
                $value['mc'],
                $value['mt'],
                $value['mc'] * 100 / $value['mt'],
                $floors['methods'] / 100,
                $value['cc'],
                $value['ct'],
                $value['cc'] * 100 / $value['ct'],
                $floors['classes'] / 100,
            ));

            foreach ([
                ['lines', $value['lc'], $value['lt'], $linesBp, $floors['lines']],
                ['methods', $value['mc'], $value['mt'], $methodsBp, $floors['methods']],
                ['classes', $value['cc'], $value['ct'], $classesBp, $floors['classes']],
            ] as [$label, $covered, $total, $currentBp, $floorBp]) {
                if ($currentBp < $floorBp) {
                    fwrite(STDERR, sprintf(
                        "%s coverage below floor: %s %d/%d (%.2f%%) < floor %.2f%% (%d bp).\n",
                        $slice,
                        $label,
                        $covered,
                        $total,
                        $covered * 100 / $total,
                        $floorBp / 100,
                        $floorBp,
                    ));
                    $failed = true;
                }
            }
        }

        return $failed ? 1 : 0;
    }

    private function metric(\SimpleXMLElement $metrics, string $attribute, string $subject): int
    {
        if (!isset($metrics[$attribute])) {
            throw new \CoreCoverageError("Clover metrics for {$subject} have no {$attribute} attribute.");
        }

        $value = (string) $metrics[$attribute];

        if (1 !== preg_match('/^[0-9]+$/', $value)) {
            throw new \CoreCoverageError("Clover metric {$attribute} for {$subject} is not a non-negative integer.");
        }

        return (int) $value;
    }

    private static function basisPoints(int $covered, int $total): int
    {
        return intdiv($covered * 10000, $total);
    }
}

$root = dirname(__DIR__, 2);
$rawArguments = $_SERVER['argv'] ?? [];
$arguments = is_array($rawArguments)
    ? array_values(array_map(static fn (mixed $argument): string => is_scalar($argument) ? (string) $argument : '', $rawArguments))
    : [];

try {
    $exitCode = (new \CoreCoverageGate($root))->run($arguments);
} catch (\CoreCoverageError $error) {
    fwrite(STDERR, 'Core coverage error: ' . $error->getMessage() . "\n");
    exit(1);
}

exit($exitCode);
