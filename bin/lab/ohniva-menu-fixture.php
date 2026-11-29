#!/usr/bin/env php
<?php

declare(strict_types = 1);

/*
 * ohniva-menu-fixture.php, one page with the theme's real header and assets.
 *
 * The browser check in `ohniva-menu-glyph.mjs` needs a document whose menu
 * button is the one `OhnivaTheme::header()` emits, with the stylesheets and
 * the script that ship beside it. The markup is rendered here rather than
 * copied into the check: a hand-written copy of the button would keep passing
 * after the theme changed, which is the defect the check exists to catch.
 *
 * The asset paths stay root-absolute, the way they are in production, so the
 * local server has to answer `/modules/...`; the check gives it the module
 * tree and nothing else.
 *
 *   php bin/lab/ohniva-menu-fixture.php > storage/cache/ohniva-menu.html
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../src/init.php';

use Modules\Core\Domain\ShellNavItem;
use Modules\Core\Interfaces\HTTP\ShellContext;
use Modules\Themes\Ohniva\Theme\OhnivaTheme;

/**
 * The shell the check renders.
 *
 * Three header items and one footer item are enough to tell a list that is
 * hidden from one that never rendered, and the current path marks the first
 * item the way the live site does.
 */
$shell = ShellContext::from(
    'Ohnivá show',
    [
        new ShellNavItem('Vitajte', '/', true),
        new ShellNavItem('Info', '/about'),
        new ShellNavItem('Kontakt', '/contact'),
    ],
    [new ShellNavItem('Články', '/blog')],
    '/',
    null,
    'sk',
    ['sk'],
    false,
);

$sheets = [
    'cascade-ohniva.css',
    'ohniva.css',
];

echo "<!doctype html>\n<html lang=\"sk\">\n<head>\n<meta charset=\"utf-8\">\n";
echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";

foreach ($sheets as $sheet) {
    echo '<link rel="stylesheet" href="/modules/Themes/Ohniva/assets/critical/'
        . $sheet . '">' . "\n";
}

echo "</head>\n<body>\n";
echo (new OhnivaTheme())->header($shell);
echo '<script src="/modules/Themes/Ohniva/assets/scripts/ohniva.js"></script>' . "\n";
echo "</body>\n</html>\n";
