<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

Route::get('/api/ping', static fn (): SymfonyResponse => response()->json(['pong' => true]));

Route::get('/bench', static function (): SymfonyResponse {
    $cache = storage_path('framework/cache/bench-page.html');
    $enabled = '1' === getenv('BENCH_PAGE_CACHE');

    if ($enabled) {
        $cached = is_file($cache) ? file_get_contents($cache) : false;

        if (is_string($cached)) {
            return response($cached, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'X-Cache' => 'HIT']);
        }
    }

    $html = (string) file_get_contents((string) getenv('BENCH_PAGE'));

    if ($enabled) {
        @file_put_contents($cache, $html, LOCK_EX);
    }

    return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
});

Route::get('/db', static function (): SymfonyResponse {
    $pdo = new \PDO('sqlite:' . (string) getenv('BENCH_DB'));
    $value = $pdo->query('SELECT value FROM bench_item LIMIT 1')->fetchColumn();

    return response()->json(['value' => $value]);
});
