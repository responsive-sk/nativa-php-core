<?php

declare(strict_types = 1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

$benchEnv = static function (string $name, string $default = ''): string {
    $value = getenv($name);

    if (false === $value || '' === $value) {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? null;
    }

    return is_string($value) && '' !== $value ? $value : $default;
};

$benchPdo = static function () use ($benchEnv): \PDO {
    $dsn = $benchEnv('BENCH_DB_DSN');

    if ('' === $dsn) {
        $dsn = 'sqlite:' . $benchEnv('BENCH_DB');
    }

    if (str_starts_with($dsn, 'sqlite:')) {
        $path = substr($dsn, 7);
        $dir = dirname($path);

        if ('' !== $dir && !is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
    }

    $user = $benchEnv('BENCH_DB_USER');
    $password = $benchEnv('BENCH_DB_PASSWORD');
    $pdo = new \PDO($dsn, '' === $user ? null : $user, '' === $password ? null : $password);
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

    return $pdo;
};

$benchJson = static function (Request $request): array {
    $data = json_decode($request->getContent(), true);

    return is_array($data) ? $data : [];
};

$light = static fn ($route) => $route->withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    ValidateCsrfToken::class,
    VerifyCsrfToken::class,
]);

$light(Route::get('/api/ping', static fn (): SymfonyResponse => response()->json(['pong' => true])));

$light(Route::get('/bench', static function (): SymfonyResponse {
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
}));

$light(Route::get('/db', static function () use ($benchPdo): SymfonyResponse {
    $value = $benchPdo()->query('SELECT value FROM bench_item ORDER BY id LIMIT 1')->fetchColumn();

    return response()->json(['value' => is_string($value) ? $value : '']);
}));

$light(Route::post('/api/echo', static function (Request $request) use ($benchJson): SymfonyResponse {
    $body = $benchJson($request);
    $name = $body['name'] ?? null;

    if (!is_string($name)) {
        return response()->json(['error' => 'missing name'], 422);
    }

    return response()->json(['name' => $name]);
}));

Route::get('/session', static function (Request $request): SymfonyResponse {
    $visits = ((int) $request->session()->get('visits', 0)) + 1;
    $request->session()->put('visits', $visits);

    return response()->json(['visits' => $visits]);
});

$light(Route::get('/page', static function () use ($benchPdo): SymfonyResponse {
    $items = $benchPdo()->query('SELECT label FROM bench_page_item ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);

    return response()->view('bench-page', ['items' => $items], 200, ['Content-Type' => 'text/html; charset=UTF-8']);
}));

$light(Route::post('/api/items', static function (Request $request) use ($benchJson, $benchPdo): SymfonyResponse {
    $body = $benchJson($request);
    $value = $body['value'] ?? null;

    if (!is_string($value)) {
        return response()->json(['error' => 'missing value'], 422);
    }

    $pdo = $benchPdo();
    $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

    if ('pgsql' === $driver) {
        $statement = $pdo->prepare('INSERT INTO bench_item (value) VALUES (?) RETURNING id');
        $statement->execute([$value]);
        $id = (int) $statement->fetchColumn();
    } else {
        $pdo->prepare('INSERT INTO bench_item (value) VALUES (?)')->execute([$value]);
        $id = (int) $pdo->lastInsertId();
    }

    return response()->json(['id' => $id], 201);
}));
