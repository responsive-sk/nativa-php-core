<?php

declare(strict_types = 1);

namespace Tests\Lab;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The Docker benchmark lab is testable without Docker: options are validated
 * before any container call, the compose and fixture files exist on disk,
 * dialect seeds agree on the same rows, and every side declares the same
 * routes from the one manifest.
 *
 * @internal
 *
 * @coversNothing
 */
final class DockerBenchmarkTest extends TestCase
{
    #[Test]
    public function helpNamesTheDockerLabSwitchesAndSettings(): void
    {
        $result = $this->runScript([], ['--help']);

        self::assertSame(0, $result['exit']);
        foreach (['--engine', '--server', 'PAGE_CACHE', 'DOCKER_BIN', 'APP_CPUS', 'APP_MEMORY', 'PHP_WORKERS', 'NGINX_WORKERS', 'APACHE_WORKERS'] as $needle) {
            self::assertStringContainsString($needle, $result['stdout']);
        }
    }

    #[Test]
    public function anUnknownEngineIsRefusedBeforeAnyDockerCall(): void
    {
        $result = $this->runScript(['DOCKER_BIN' => '/nonexistent/docker-bench'], ['--engine=mysql']);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString("unknown engine 'mysql'", $result['stderr']);
    }

    #[Test]
    public function anUnknownServerIsRefusedBeforeAnyDockerCall(): void
    {
        $result = $this->runScript(['DOCKER_BIN' => '/nonexistent/docker-bench'], ['--server=caddy']);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString("unknown server 'caddy'", $result['stderr']);
    }

    #[Test]
    public function anUnknownPageCacheValueIsRefused(): void
    {
        $result = $this->runScript([
            'DOCKER_BIN' => '/nonexistent/docker-bench',
            'PAGE_CACHE' => 'maybe',
        ]);

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('PAGE_CACHE must be true or false', $result['stderr']);
    }

    #[Test]
    public function missingDockerNamesDockerComposeAsThePrerequisite(): void
    {
        $result = $this->runScript(
            ['DOCKER_BIN' => '/nonexistent/docker-bench'],
            ['--engine=sqlite', '--server=nginx'],
        );

        self::assertSame(2, $result['exit']);
        self::assertStringContainsString('Docker Compose', $result['stderr']);
    }

    #[Test]
    public function composeAndLabFixturesArePresent(): void
    {
        $root = dirname(__DIR__, 2);

        $files = [
            'bin/lab/bench/versions.env',
            'bin/lab/bench/lib.sh',
            'bin/lab/bench/page-layout.html',
            'bin/lab/bench/docker/routes.json',
            'bin/lab/bench/docker/routes.php',
            'bin/lab/bench/docker/helper.php',
            'bin/lab/bench/docker/bodies/echo.json',
            'bin/lab/bench/docker/bodies/items.json',
            'bin/lab/bench/docker/db/sqlite.sql',
            'bin/lab/bench/docker/db/mariadb.sql',
            'bin/lab/bench/docker/db/pgsql.sql',
            'bin/lab/docker/compose.yaml',
            'bin/lab/docker/php/Dockerfile',
            'bin/lab/docker/php/entrypoint.sh',
            'bin/lab/docker/php/nginx.conf',
            'bin/lab/docker/php/apache.conf',
            'bin/lab/docker/php/mpm_event.conf',
            'bin/lab/docker/php/php-fpm.pool.conf',
            'bin/lab/docker/php/nativa-prepend.php',
            'bin/lab/docker/loadgen/Dockerfile',
            'bin/lab/docker/db/mariadb-init.sh',
            'bin/lab/docker/db/postgres-init.sh',
            'bin/lab/benchmark-docker.sh',
        ];

        foreach ($files as $file) {
            self::assertFileExists($root . '/' . $file, $file);
        }
    }

    #[Test]
    public function pinsHaveOneOwnerAndBothLabsSourceIt(): void
    {
        $root = dirname(__DIR__, 2);
        $versions = (string) file_get_contents($root . '/bin/lab/bench/versions.env');

        foreach (['PHP_IMAGE', 'NGINX_IMAGE', 'APACHE_IMAGE', 'MARIADB_IMAGE', 'POSTGRES_IMAGE', 'COMPOSER_IMAGE', 'OHA_IMAGE', 'OHA_VERSION', 'LARAVEL_VERSION', 'SYMFONY_VERSION'] as $key) {
            self::assertMatchesRegularExpression('/^' . preg_quote($key, '/') . '=\$\{' . preg_quote($key, '/') . ':-[^}]+\}$/m', $versions, $key);
        }

        $host = (string) file_get_contents($root . '/bin/lab/php-benchmark.sh');
        self::assertStringContainsString('bin/lab/bench/versions.env', $host);
        self::assertStringContainsString('bin/lab/bench/lib.sh', $host);
        self::assertStringNotContainsString('LARAVEL_VERSION=${LARAVEL_VERSION:-', $host);

        $docker = (string) file_get_contents($root . '/bin/lab/benchmark-docker.sh');
        self::assertStringContainsString('bin/lab/bench/versions.env', $docker);
        self::assertStringContainsString('bin/lab/bench/lib.sh', $docker);
    }

    #[Test]
    public function sqliteSeedCreatesOneItemAndTwentyPageRows(): void
    {
        $root = dirname(__DIR__, 2);
        $sql = (string) file_get_contents($root . '/bin/lab/bench/docker/db/sqlite.sql');
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec($sql);

        $itemsStatement = $pdo->query('SELECT id, value FROM bench_item ORDER BY id');
        self::assertInstanceOf(PDOStatement::class, $itemsStatement);
        $items = $itemsStatement->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame([['id' => 1, 'value' => 'one row']], $items);

        $labelsStatement = $pdo->query('SELECT label FROM bench_page_item ORDER BY id');
        self::assertInstanceOf(PDOStatement::class, $labelsStatement);
        $labels = $labelsStatement->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame($this->expectedLabels(), $labels);

        $pdo->exec("INSERT INTO bench_item (value) VALUES ('next')");
        self::assertSame(2, (int) $pdo->lastInsertId());
    }

    #[Test]
    public function mariaDbAndPostgresSeedsCarryTheSameTablesAndLabels(): void
    {
        $root = dirname(__DIR__, 2);
        $cases = [
            'mariadb.sql' => 'AUTO_INCREMENT',
            'pgsql.sql' => 'GENERATED BY DEFAULT AS IDENTITY',
        ];

        foreach ($cases as $file => $identity) {
            $sql = (string) file_get_contents($root . '/bin/lab/bench/docker/db/' . $file);

            self::assertStringContainsString('bench_item', $sql, $file);
            self::assertStringContainsString("'one row'", $sql, $file);
            self::assertStringContainsString('bench_page_item', $sql, $file);
            self::assertStringContainsString($identity, $sql, $file);

            foreach ($this->expectedLabels() as $label) {
                self::assertStringContainsString("'" . $label . "'", $sql, $file);
            }

            $count = preg_match_all("/'item-\\d{2}'/", $sql);
            self::assertSame(20, $count, $file);
        }
    }

    #[Test]
    public function routeManifestOwnsSevenRoutesAndEverySideDeclaresThem(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = json_decode((string) file_get_contents($root . '/bin/lab/bench/docker/routes.json'), true);

        self::assertIsArray($routes);
        self::assertCount(7, $routes);

        $expected = [
            '/api/ping' => ['GET', 200, 'read-only', null],
            '/bench' => ['GET', 200, 'read-only', null],
            '/db' => ['GET', 200, 'read-only', null],
            '/api/echo' => ['POST', 200, 'read-only', 'bodies/echo.json'],
            '/session' => ['GET', 200, 'session', null],
            '/page' => ['GET', 200, 'read-only', null],
            '/api/items' => ['POST', 201, 'insert-row', 'bodies/items.json'],
        ];

        $nativa = (string) file_get_contents($root . '/bin/lab/bench/nativa-module/Interfaces/HTTP/Actions/BenchAction.php');
        $laravel = (string) file_get_contents($root . '/bin/lab/bench/laravel/routes.php');
        $symfony = (string) file_get_contents($root . '/bin/lab/bench/symfony/BenchController.php');

        $seen = [];

        foreach ($routes as $route) {
            self::assertIsArray($route);
            $path = $route['path'] ?? null;
            self::assertIsString($path);
            $seen[] = $path;
            self::assertArrayHasKey($path, $expected);
            [$method, $status, $mutation, $body] = $expected[$path];

            self::assertSame($method, $route['method']);
            self::assertSame($status, $route['status']);
            self::assertSame($mutation, $route['mutation']);
            self::assertSame($body, $route['body']);

            if (is_string($body)) {
                self::assertFileExists($root . '/bin/lab/bench/docker/' . $body);
            }

            self::assertMatchesRegularExpression(
                "/#\\[Route\\(path: '" . preg_quote($path, '/') . "', method: '" . $method . "'/",
                $nativa,
            );
            self::assertStringContainsString(
                'Route::' . strtolower($method) . "('" . $path . "'",
                $laravel,
            );
            self::assertMatchesRegularExpression(
                "/#\\[Route\\('" . preg_quote($path, '/') . "'[^\\]]*methods: \\['" . $method . "'\\]\\)\\]/",
                $symfony,
            );
        }

        self::assertSame($this->routePaths(), $seen);

        $tsv = $this->runProcess(['php', $root . '/bin/lab/bench/docker/routes.php'], $root);
        self::assertSame(0, $tsv['exit']);
        $lines = array_values(array_filter(explode("\n", trim($tsv['stdout']))));
        self::assertCount(7, $lines);

        foreach ($lines as $line) {
            $columns = explode("\t", $line);
            self::assertGreaterThanOrEqual(9, count($columns));
            self::assertContains($columns[2], $this->routePaths());
            self::assertNotSame('', $columns[5]);
        }
    }

    /** @return list<string> */
    private function routePaths(): array
    {
        return [
            '/api/ping',
            '/bench',
            '/db',
            '/api/echo',
            '/session',
            '/page',
            '/api/items',
        ];
    }

    #[Test]
    public function composeDefinesProfilesHealthchecksLimitsAndWorkers(): void
    {
        $root = dirname(__DIR__, 2);
        $compose = (string) file_get_contents($root . '/bin/lab/docker/compose.yaml');

        foreach ([
            'nativa:',
            'laravel:',
            'symfony:',
            'mariadb:',
            'postgres:',
            'loadgen:',
            'profiles: ["nginx", "apache"]',
            'profiles: ["mariadb"]',
            'profiles: ["pgsql"]',
            'healthcheck:',
            'APP_CPUS',
            'APP_MEMORY',
            'PHP_WORKERS',
            'NGINX_WORKERS',
            'APACHE_WORKERS',
            'WEB_SERVER',
            'SIDE',
            'BENCH_CONTEXT',
            'mariadb-init.sh',
            'postgres-init.sh',
        ] as $needle) {
            self::assertStringContainsString($needle, $compose, $needle);
        }

        $entrypoint = (string) file_get_contents($root . '/bin/lab/docker/php/entrypoint.sh');
        foreach (['8.5.12', 'curl', 'json', 'mbstring', 'pdo', 'pdo_sqlite', 'sqlite3', 'pdo_mysql', 'pdo_pgsql'] as $needle) {
            self::assertStringContainsString($needle, $entrypoint, $needle);
        }

        $dockerfile = (string) file_get_contents($root . '/bin/lab/docker/php/Dockerfile');
        self::assertStringContainsString('docker-php-ext-install pdo_mysql pdo_pgsql', $dockerfile);
        self::assertStringContainsString('nativa-builder', $dockerfile);
        self::assertStringContainsString('laravel-builder', $dockerfile);
        self::assertStringContainsString('symfony-builder', $dockerfile);
    }

    #[Test]
    public function realisticFixturesUseNativeSessionsAndSharedPageShapes(): void
    {
        $root = dirname(__DIR__, 2);
        $laravel = (string) file_get_contents($root . '/bin/lab/bench/laravel/routes.php');
        $symfony = (string) file_get_contents($root . '/bin/lab/bench/symfony/BenchController.php');
        $nativa = (string) file_get_contents($root . '/bin/lab/bench/nativa-module/Interfaces/HTTP/Actions/BenchAction.php');

        self::assertStringContainsString("Route::get('/session'", $laravel);
        self::assertStringContainsString('request->session()', $laravel);
        self::assertStringContainsString('withoutMiddleware', $laravel);
        self::assertStringContainsString('SESSION_DRIVER=file', (string) file_get_contents($root . '/bin/lab/docker/php/Dockerfile'));

        self::assertStringContainsString("Route('/session'", $symfony);
        self::assertStringContainsString('getSession()', $symfony);
        self::assertStringContainsString('session.storage.factory.native', (string) file_get_contents($root . '/bin/lab/bench/symfony/framework.yaml'));

        self::assertStringContainsString('session_start()', $nativa);
        self::assertStringContainsString('bench_page_item', $nativa);
        self::assertStringContainsString('RETURNING id', $nativa);

        $fixture = (string) file_get_contents($root . '/bin/lab/bench/page-layout.html');
        self::assertStringContainsString('<h1>bench page</h1>', $fixture);
        self::assertStringContainsString('<li>item-01</li>', $fixture);
        self::assertStringContainsString('<li>item-20</li>', $fixture);

        foreach ([
            'bin/lab/bench/nativa-module/Interfaces/HTTP/Views/page.php',
            'bin/lab/bench/laravel/bench-page.blade.php',
            'bin/lab/bench/symfony/bench_page.html.twig',
        ] as $template) {
            self::assertFileExists($root . '/' . $template);
        }
    }

    /**
     * @return list<string>
     */
    private function expectedLabels(): array
    {
        $labels = [];

        for ($i = 1; $i <= 20; $i++) {
            $labels[] = sprintf('item-%02d', $i);
        }

        return $labels;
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
        $inherited = getenv();

        foreach ($environment as $name => $value) {
            $inherited[$name] = $value;
        }

        return $this->runProcess(
            ['bash', $root . '/bin/lab/benchmark-docker.sh', ...$arguments],
            $root,
            $inherited,
        );
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runProcess(array $command, string $root, array $environment = []): array
    {
        $process = proc_open(
            $command,
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            $root,
            [] === $environment ? null : $environment,
        );

        if (!is_resource($process)) {
            self::fail('Could not start ' . $command[0] . '.');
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
