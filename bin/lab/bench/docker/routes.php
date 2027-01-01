<?php

declare(strict_types = 1);

/**
 * Print the route manifest as TSV for shell callers and tests.
 *
 * Columns: name, method, path, body, content_type, status, mutation,
 * expect_kind, expect_value.
 */
$path = __DIR__ . '/routes.json';
$raw = file_get_contents($path);

if (false === $raw) {
    fwrite(STDERR, "Cannot read {$path}\n");
    exit(1);
}

/** @var mixed $routes */
$routes = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

if (!is_array($routes)) {
    fwrite(STDERR, "routes.json must contain a list\n");
    exit(1);
}

foreach ($routes as $route) {
    if (!is_array($route)) {
        fwrite(STDERR, "Each route must be an object\n");
        exit(1);
    }

    $expect = $route['expect'] ?? [];
    $kind = is_array($expect) ? (string) ($expect['kind'] ?? '') : '';
    $value = is_array($expect) ? json_encode($expect, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

    echo implode("\t", [
        (string) ($route['name'] ?? ''),
        (string) ($route['method'] ?? ''),
        (string) ($route['path'] ?? ''),
        is_string($route['body'] ?? null) ? $route['body'] : '-',
        is_string($route['content_type'] ?? null) ? $route['content_type'] : '-',
        (string) ($route['status'] ?? ''),
        (string) ($route['mutation'] ?? ''),
        $kind,
        is_string($value) ? $value : '',
    ]), "\n";
}
