<?php

declare(strict_types = 1);

/**
 * Lab helper that runs inside app and loadgen containers.
 *
 * Usage:
 *   php helper.php db-reset <sqlite|mariadb|pgsql>
 *   php helper.php db-counts
 *   php helper.php state-clear <app-root> <sessions-dir> <cache-path> [all|session|cache]
 */
$command = $argv[1] ?? '';

/**
 * Read a lab environment variable from the process environment.
 */
function benchEnv(string $name, string $default = ''): string
{
    $value = getenv($name);

    if (false === $value || '' === $value) {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
    }

    return is_string($value) && '' !== $value ? $value : $default;
}

function benchPdo(): \PDO
{
    $dsn = benchEnv('BENCH_DB_DSN');

    if ('' === $dsn) {
        fwrite(STDERR, "Missing BENCH_DB_DSN\n");
        exit(1);
    }

    if (str_starts_with($dsn, 'sqlite:')) {
        $path = substr($dsn, 7);
        $dir = dirname($path);

        if ('' !== $dir && !is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
    }

    $user = benchEnv('BENCH_DB_USER');
    $password = benchEnv('BENCH_DB_PASSWORD');
    $pdo = new \PDO($dsn, '' === $user ? null : $user, '' === $password ? null : $password);
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    return $pdo;
}

function clearDirectory(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST,
    );

    /** @var \SplFileInfo $file */
    foreach ($iterator as $file) {
        $path = $file->getPathname();

        if ($file->isDir() && !$file->isLink()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
}

try {
    if ('db-reset' === $command) {
        $engine = $argv[2] ?? '';

        if (!in_array($engine, ['sqlite', 'mariadb', 'pgsql'], true)) {
            fwrite(STDERR, "Unknown database engine: {$engine}\n");
            exit(2);
        }

        $file = __DIR__ . '/db/' . $engine . '.sql';
        $sql = file_get_contents($file);

        if (false === $sql) {
            fwrite(STDERR, "Cannot read {$file}\n");
            exit(1);
        }

        $pdo = benchPdo();
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql);

        if (!is_array($parts)) {
            fwrite(STDERR, "Cannot split {$file}\n");
            exit(1);
        }

        foreach ($parts as $statement) {
            $statement = trim($statement);

            if ('' === $statement) {
                continue;
            }

            $pdo->exec($statement);
        }

        // The helper runs as root, while PHP-FPM runs as www-data. A SQLite
        // database created by root stays root-owned and read-only for the app,
        // so the insert route fails. Hand the file to the web user.
        $dsn = benchEnv('BENCH_DB_DSN');

        if (str_starts_with($dsn, 'sqlite:')) {
            $path = substr($dsn, 7);

            if (is_file($path)) {
                @chown($path, 'www-data');
                @chmod($path, 0o664);
            }
        }

        exit(0);
    }

    if ('db-counts' === $command) {
        $pdo = benchPdo();
        $items = (int) $pdo->query('SELECT COUNT(*) FROM bench_item')->fetchColumn();
        $pages = (int) $pdo->query('SELECT COUNT(*) FROM bench_page_item')->fetchColumn();
        echo "bench_item\t{$items}\nbench_page_item\t{$pages}\n";
        exit(0);
    }

    if ('state-clear' === $command) {
        $root = rtrim($argv[2] ?? (string) getcwd(), '/');
        $sessions = trim((string) ($argv[3] ?? ''), '/');
        $cache = trim((string) ($argv[4] ?? ''), '/');
        $scope = $argv[5] ?? 'all';

        if ('' === $root || '' === $sessions || !in_array($scope, ['all', 'session', 'cache'], true)) {
            fwrite(STDERR, "Invalid state-clear arguments: {$sessions} {$cache} {$scope}\n");
            exit(2);
        }

        if ('all' === $scope || 'session' === $scope) {
            clearDirectory($root . '/' . $sessions);
        }

        if (('all' === $scope || 'cache' === $scope) && '' !== $cache) {
            $target = $root . '/' . $cache;

            if (is_dir($target)) {
                clearDirectory($target);
            } elseif (is_file($target)) {
                @unlink($target);
            }
        }

        exit(0);
    }

    fwrite(STDERR, "Unknown command: {$command}\n");
    exit(2);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
