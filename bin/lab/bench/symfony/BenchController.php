<?php

declare(strict_types = 1);

namespace App\Controller;

use PDO;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lab-only Symfony side of the benchmark: the same three routes every other
 * side serves, through Symfony's routing and response objects.
 */
final class BenchController
{
    #[Route('/api/ping', name: 'bench_ping', methods: ['GET'])]
    public function ping(): JsonResponse
    {
        return new JsonResponse(['pong' => true]);
    }

    #[Route('/bench', name: 'bench_html', methods: ['GET'])]
    public function page(): Response
    {
        $cache = dirname(__DIR__, 2) . '/var/cache/bench-page.html';
        $enabled = '1' === getenv('BENCH_PAGE_CACHE');

        if ($enabled) {
            $cached = is_file($cache) ? file_get_contents($cache) : false;

            if (is_string($cached)) {
                return new Response(
                    $cached,
                    200,
                    ['Content-Type' => 'text/html; charset=UTF-8', 'X-Cache' => 'HIT'],
                );
            }
        }

        $html = (string) file_get_contents((string) getenv('BENCH_PAGE'));

        if ($enabled) {
            @file_put_contents($cache, $html, LOCK_EX);
        }

        return new Response(
            $html,
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }

    #[Route('/db', name: 'bench_db', methods: ['GET'])]
    public function db(): JsonResponse
    {
        $pdo = new PDO('sqlite:' . (string) getenv('BENCH_DB'));
        $value = $pdo->query('SELECT value FROM bench_item LIMIT 1')->fetchColumn();

        return new JsonResponse(['value' => $value]);
    }
}
