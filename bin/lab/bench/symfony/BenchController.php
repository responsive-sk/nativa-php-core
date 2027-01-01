<?php

declare(strict_types = 1);

namespace App\Controller;

use PDO;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lab-only Symfony side of the benchmark: the same seven routes every other
 * side serves, through Symfony's routing, response and view layers.
 */
final class BenchController extends AbstractController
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
            @mkdir(dirname($cache), 0o775, true);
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
        $value = $this->pdo()->query('SELECT value FROM bench_item ORDER BY id LIMIT 1')->fetchColumn();

        return new JsonResponse(['value' => is_string($value) ? $value : '']);
    }

    #[Route('/api/echo', name: 'bench_echo', methods: ['POST'])]
    public function echo(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $body = is_array($data) ? $data : [];
        $name = $body['name'] ?? null;

        if (!is_string($name)) {
            return new JsonResponse(['error' => 'missing name'], 422);
        }

        return new JsonResponse(['name' => $name]);
    }

    #[Route('/session', name: 'bench_session', methods: ['GET'])]
    public function session(Request $request): JsonResponse
    {
        $session = $request->getSession();
        $visits = ((int) $session->get('visits', 0)) + 1;
        $session->set('visits', $visits);

        return new JsonResponse(['visits' => $visits]);
    }

    #[Route('/page', name: 'bench_page', methods: ['GET'])]
    public function pageLayout(): Response
    {
        $items = $this->pdo()->query('SELECT label FROM bench_page_item ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        return $this->render('bench_page.html.twig', ['items' => $items]);
    }

    #[Route('/api/items', name: 'bench_items', methods: ['POST'])]
    public function items(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $body = is_array($data) ? $data : [];
        $value = $body['value'] ?? null;

        if (!is_string($value)) {
            return new JsonResponse(['error' => 'missing value'], 422);
        }

        $pdo = $this->pdo();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ('pgsql' === $driver) {
            $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
            $statement->execute([$value]);
            $id = (int) $statement->fetchColumn();
        } else {
            $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
            $id = (int) $pdo->lastInsertId();
        }

        return new JsonResponse(['id' => $id], 201);
    }

    private function pdo(): PDO
    {
        $dsn = getenv('BENCH_DB_DSN');

        if (false === $dsn || '' === $dsn) {
            $dsn = 'sqlite:' . (string) getenv('BENCH_DB');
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
}
