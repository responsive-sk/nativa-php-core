<?php

declare(strict_types = 1);

namespace Modules\Bench\Interfaces\HTTP\Actions;

use Modules\Core\Domain\PageSurface;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use PDO;
use RuntimeException;

/**
 * Lab-only Nativa side of the benchmark: the same seven routes every other
 * side serves, through the kernel's own route discovery and response objects.
 *
 * This directory is copied into the lab artifact as `src/Modules/Bench`. The
 * lab uses no catalogue and no `module:add`. It never lives in the tree's
 * catalogue.
 */
#[Route(path: '/api/ping', method: 'GET', name: 'bench.ping', handlerMethod: 'ping')]
#[Route(path: '/bench', method: 'GET', name: 'bench.html')]
#[Route(path: '/db', method: 'GET', name: 'bench.db', handlerMethod: 'db')]
#[Route(path: '/api/echo', method: 'POST', name: 'bench.echo', handlerMethod: 'echo')]
#[Route(path: '/session', method: 'GET', name: 'bench.session', handlerMethod: 'session')]
#[Route(path: '/page', method: 'GET', name: 'bench.page', handlerMethod: PageSurface::PAGE)]
#[Route(path: '/api/items', method: 'POST', name: 'bench.items', handlerMethod: 'items')]
final readonly class BenchAction
{
    public function handle(Request $request): Response
    {
        return Response::html(self::pageHtml());
    }

    public function ping(Request $request): Response
    {
        return Response::json(['pong' => true]);
    }

    public function db(Request $request): Response
    {
        $value = self::pdo()->query('SELECT value FROM bench_item ORDER BY id LIMIT 1')->fetchColumn();

        return Response::json(['value' => is_string($value) ? $value : '']);
    }

    public function echo(Request $request): Response
    {
        $body = self::jsonBody();
        $name = $body['name'] ?? null;

        if (!is_string($name)) {
            return Response::json(['error' => 'missing name'], 422);
        }

        return Response::json(['name' => $name]);
    }

    public function session(Request $request): Response
    {
        if (PHP_SESSION_NONE === session_status()) {
            session_start();
        }

        $_SESSION['visits'] = ((int) ($_SESSION['visits'] ?? 0)) + 1;

        return Response::json(['visits' => (int) $_SESSION['visits']]);
    }

    public function page(Request $request): Response
    {
        $statement = self::pdo()->query('SELECT label FROM bench_page_item ORDER BY id');
        $items = $statement->fetchAll(PDO::FETCH_COLUMN);
        $view = dirname(__DIR__) . '/Views/page.php';

        ob_start();
        include $view;
        $html = (string) ob_get_clean();

        return Response::html($html);
    }

    public function items(Request $request): Response
    {
        $body = self::jsonBody();
        $value = $body['value'] ?? null;

        if (!is_string($value)) {
            return Response::json(['error' => 'missing value'], 422);
        }

        $pdo = self::pdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ('pgsql' === $driver) {
            $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
            $statement->execute([$value]);
            $id = (int) $statement->fetchColumn();
        } else {
            $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
            $id = (int) $pdo->lastInsertId();
        }

        return Response::json(['id' => $id], 201);
    }

    private static function pdo(): PDO
    {
        $dsn = getenv('BENCH_DB_DSN');

        if (false === $dsn || '' === $dsn) {
            $dsn = 'sqlite:' . self::env('BENCH_DB');
        }

        if (str_starts_with($dsn, 'sqlite:')) {
            $path = substr($dsn, 7);
            $dir = dirname($path);

            if ('' !== $dir && !is_dir($dir)) {
                @mkdir($dir, 0o775, true);
            }
        }

        $user = getenv('BENCH_DB_USER');
        $password = getenv('BENCH_DB_PASSWORD');
        $pdo = new PDO(
            $dsn,
            false === $user || '' === $user ? null : $user,
            false === $password || '' === $password ? null : $password,
        );
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    /**
     * @return array<string, mixed>
     */
    private static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');

        if (!is_string($raw) || '' === trim($raw)) {
            return [];
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    private static function pageHtml(): string
    {
        $file = self::env('BENCH_PAGE');
        $html = file_get_contents($file);

        if (false === $html) {
            throw new RuntimeException('Cannot read ' . $file);
        }

        return $html;
    }

    private static function env(string $name): string
    {
        $value = getenv($name);

        if (false === $value || '' === $value) {
            throw new RuntimeException('Missing ' . $name);
        }

        return $value;
    }
}
