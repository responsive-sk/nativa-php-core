<?php

declare(strict_types = 1);

namespace Modules\Bench\Interfaces\HTTP\Actions;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use PDO;
use RuntimeException;

/**
 * Lab-only Nativa side of the benchmark: the same three routes every other
 * side serves, through the kernel's own route discovery and response objects.
 *
 * This directory is copied into the lab artifact as `src/Modules/Bench`. The
 * lab uses no catalogue and no `module:add`. It never lives in the tree's
 * catalogue.
 */
#[Route(path: '/api/ping', method: 'GET', name: 'bench.ping', handlerMethod: 'ping')]
#[Route(path: '/bench', method: 'GET', name: 'bench.html')]
#[Route(path: '/db', method: 'GET', name: 'bench.db', handlerMethod: 'db')]
final readonly class BenchAction
{
    public function handle(Request $request): Response
    {
        return Response::html(self::page());
    }

    public function ping(Request $request): Response
    {
        return Response::json(['pong' => true]);
    }

    public function db(Request $request): Response
    {
        $pdo = new PDO('sqlite:' . self::env('BENCH_DB'));
        $value = $pdo->query('SELECT value FROM bench_item LIMIT 1')->fetchColumn();

        return Response::json(['value' => $value]);
    }

    private static function page(): string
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
