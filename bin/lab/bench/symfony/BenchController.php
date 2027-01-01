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
        $html = file_get_contents((string) getenv('BENCH_PAGE'));

        return new Response(
            (string) $html,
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
