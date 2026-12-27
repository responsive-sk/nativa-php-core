<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Application\Services\AssetManager;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\ThemeRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BuiltStylesheetLinkTest — a built theme links its stylesheets.
 *
 * A theme with a build serves hashed stylesheets under `public/dist/<bundle>/`;
 * the shell emits one `<link rel="stylesheet">` per base and surface sheet in
 * manifest order instead of inlining their bytes in every response. The
 * compiled `critical` entry (Iskra) stays inline and is asserted by
 * `CompiledCriticalChunksTest`; a tree without a build inlines the authored
 * files and is asserted there too.
 */
final class BuiltStylesheetLinkTest extends TestCase
{
    #[Test]
    public function aBuiltThemeLinksItsStylesheetsInsteadOfInliningThem(): void
    {
        $checked = 0;

        foreach (array_keys(ThemeRegistry::all()) as $name) {
            $theme = ThemeRegistry::get($name);

            if (null === $theme) {
                continue;
            }

            $bundle = $theme->bundle();
            $manifestPath = AppPaths::instance()->public('dist/' . $bundle . '/manifest.json');

            if (!is_file($manifestPath)) {
                continue;
            }

            $assets = new AssetManager($bundle);

            if ([] !== $assets->entryCssUrls('critical')) {
                continue; // the compiled critical chunk stays inline
            }

            $urls = $assets->cssUrlsForSurface($theme->jsKey(), null);

            if ([] === $urls) {
                continue;
            }

            $html = FrontendLayout::render('Test', '<p>x</p>', theme: $name);
            $head = substr($html, 0, (int) strpos($html, '</head>'));
            $position = -1;

            foreach ($urls as $url) {
                $tag = '<link rel="stylesheet" href="' . $url . '">';
                $found = strpos($head, $tag);

                $this->assertNotFalse(
                    $found,
                    sprintf('Theme `%s` does not link `%s` in its head: a built stylesheet must be served as a file.', $name, $url),
                );
                $this->assertGreaterThan(
                    $position,
                    $found,
                    sprintf('Theme `%s` does not link its stylesheets in manifest order.', $name),
                );
                $position = $found;
            }

            $this->assertStringNotContainsString(
                '<style ',
                $head,
                sprintf('Theme `%s` inlines a <style> block although its build resolves linked stylesheets.', $name),
            );

            $checked++;
        }

        if (0 === $checked) {
            $this->markTestSkipped('No built theme without a compiled critical row is installed; run `make assets` with a theme installed.');
        }
    }
}
