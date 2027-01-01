<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

Route::get('/api/ping', static fn (): SymfonyResponse => response()->json(['pong' => true]));

Route::get('/bench', static function (): SymfonyResponse {
    $html = file_get_contents((string) getenv('BENCH_PAGE'));

    return response((string) $html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
});

Route::get('/db', static function (): SymfonyResponse {
    $pdo = new \PDO('sqlite:' . (string) getenv('BENCH_DB'));
    $value = $pdo->query('SELECT value FROM bench_item LIMIT 1')->fetchColumn();

    return response()->json(['value' => $value]);
});
