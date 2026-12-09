<?php

declare(strict_types = 1);

namespace Tests\Theme;

use Modules\Core\Application\Services\AssetManager;
use Modules\Core\Infrastructure\Paths\AppPaths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CompiledCriticalChunksTest: the reader half of the compiled `critical` row.
 *
 * A theme's build can carry one reserved entry, `critical`, whose row names a
 * CSS file and a JavaScript file from the same build. `AssetManager` is the
 * only reader of that row, so this file pins what it answers: the row's CSS
 * URLs, the row's script bytes, and empty answers when either the row or its
 * file is absent. The layout preference and the rendered page are pinned by
 * this class too, once the shell reads the row.
 *
 * The subject is discovered, never named: every bundle `AssetManager` knows is
 * asked for a manifest on disk, and the built ones are read. A tree with no
 * build skips, like the rest of `tests/Theme/`.
 *
 * One case needs a manifest the build did not write: a row whose asset was
 * pruned. It edits the built manifest, asserts, and restores the exact bytes in
 * `finally`, because `public/dist` is build output and a test may not leave it
 * describing files it does not have.
 */
final class CompiledCriticalChunksTest extends TestCase
{
    /** @var list<string>|null built bundle names, resolved once */
    private static ?array $bundles = null;

    protected function setUp(): void
    {
        if ([] === self::builtBundles()) {
            $this->markTestSkipped('No known bundle has a manifest under public/dist, so there is no row to read; run `make assets`.');
        }
    }

    protected function tearDown(): void
    {
        // PHPUnit runs tearDown() even after a skipped setUp(); keep it a no-op
        // so the skip is not followed by a second failure.
    }

    #[Test]
    public function aBuiltCriticalEntryAnswersItsCssAndItsScript(): void
    {
        $bundle = $this->bundleWithCriticalRow();

        if (null === $bundle) {
            $this->markTestSkipped('No built bundle carries a `critical` row, so the compiled path has nothing to read.');
        }

        $row = self::manifest($bundle)['src/critical.ts'];
        $cssFiles = $row['css'] ?? [];
        $scriptFile = $row['file'] ?? '';

        $this->assertNotSame([], $cssFiles, 'The `critical` row names no CSS file, so the reader would inline the fallback.');
        $this->assertNotSame('', $scriptFile, 'The `critical` row names no script file.');

        $assets = new AssetManager($bundle);

        $this->assertSame(
            array_map(static fn (string $file): string => '/dist/' . $bundle . '/' . $file, $cssFiles),
            $assets->entryCssUrls('critical'),
            'The reader does not answer the row\'s own CSS files in manifest order.',
        );

        $script = $assets->entryScript('critical');

        $this->assertNotNull($script, 'The row names a script and the reader answered nothing.');
        $this->assertSame(
            (string) file_get_contents(self::path($bundle, $scriptFile)),
            $script,
            'The reader does not answer the row\'s script bytes.',
        );

        foreach ($cssFiles as $file) {
            $this->assertFileExists(self::path($bundle, $file), sprintf('The manifest names %s, which is not on disk.', $file));
        }
    }

    #[Test]
    public function aBundleWithoutTheCompiledEntryAnswersEmpty(): void
    {
        $bundles = array_values(array_filter(
            self::builtBundles(),
            static fn (string $bundle): bool => !isset(self::manifest($bundle)['src/critical.ts']),
        ));

        if ([] === $bundles) {
            $this->markTestSkipped('Every built bundle carries a `critical` row, so the absent-row answer has no subject here.');
        }

        foreach ($bundles as $bundle) {
            $assets = new AssetManager($bundle);

            $this->assertSame([], $assets->entryCssUrls('critical'), sprintf('`%s` has no `critical` row and the reader answered CSS.', $bundle));
            $this->assertNull($assets->entryScript('critical'), sprintf('`%s` has no `critical` row and the reader answered a script.', $bundle));
        }
    }

    #[Test]
    public function aRowWhoseFileIsGoneAnswersEmpty(): void
    {
        $bundle = $this->bundleWithCriticalRow();

        if (null === $bundle) {
            $this->markTestSkipped('No built bundle carries a `critical` row, so the pruned-asset case has no manifest to edit.');
        }

        $manifestPath = self::bundlePath($bundle) . '/manifest.json';
        $original = (string) file_get_contents($manifestPath);

        $decoded = self::manifest($bundle);
        $decoded['src/critical-gone.ts'] = [
            'file' => 'assets/critical-gone-00000000.js',
            'css' => ['assets/critical-gone-00000000.css'],
            'isEntry' => true,
        ];
        // A CSS-only row names its sheet in `file`; the script reader must not
        // answer it, which is the shape that keeps the two readers apart.
        $decoded['src/critical-css.ts'] = ['file' => 'assets/critical-css-00000000.css', 'isEntry' => true];

        try {
            file_put_contents(
                $manifestPath,
                (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            );

            $assets = new AssetManager($bundle);

            $this->assertSame(
                [],
                $assets->entryCssUrls('critical-gone'),
                'A row whose CSS file is gone answered a URL the page cannot read.',
            );
            $this->assertNull(
                $assets->entryScript('critical-gone'),
                'A row whose script file is gone answered bytes the page cannot read.',
            );
            $this->assertNull(
                $assets->entryScript('critical-css'),
                'A CSS-only row answered a script; the `.js` guard did not hold.',
            );
        } finally {
            file_put_contents($manifestPath, $original);
        }
    }

    /**
     * The first built bundle whose manifest carries a resolved `critical` entry.
     */
    private function bundleWithCriticalRow(): ?string
    {
        foreach (self::builtBundles() as $bundle) {
            if (isset(self::manifest($bundle)['src/critical.ts'])) {
                return $bundle;
            }
        }

        return null;
    }

    /**
     * Bundles `AssetManager` resolves and whose manifest is on disk.
     *
     * @return list<string>
     */
    private static function builtBundles(): array
    {
        if (null !== self::$bundles) {
            return self::$bundles;
        }

        $built = [];
        foreach (AssetManager::knownBundles() as $bundle) {
            if (is_file(self::bundlePath($bundle) . '/manifest.json')) {
                $built[] = $bundle;
            }
        }

        return self::$bundles = $built;
    }

    /**
     * @return array<string, array{file?: string, css?: list<string>}>
     */
    private static function manifest(string $bundle): array
    {
        $decoded = json_decode((string) file_get_contents(self::bundlePath($bundle) . '/manifest.json'), true);

        if (!is_array($decoded)) {
            return [];
        }

        /** @var array<string, array{file?: string, css?: list<string>}> $decoded */
        return $decoded;
    }

    private static function bundlePath(string $bundle): string
    {
        return AppPaths::instance()->public('dist/' . $bundle);
    }

    private static function path(string $bundle, string $file): string
    {
        return self::bundlePath($bundle) . '/' . $file;
    }
}
