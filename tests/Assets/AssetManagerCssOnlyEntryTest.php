<?php

declare(strict_types = 1);

namespace Tests\Assets;

use FilesystemIterator;
use Modules\Core\Application\Services\AssetManager;
use Modules\Core\Infrastructure\Paths\AppPaths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * AssetManagerCssOnlyEntryTest: a manifest row whose stylesheet sits in `file`
 * with no `css` array resolves through the same reader and a row whose file is
 * missing answers nothing.
 */
final class AssetManagerCssOnlyEntryTest extends TestCase
{
    private string $bundleDir = '';

    protected function setUp(): void
    {
        $this->bundleDir = AppPaths::instance()->public('dist/TempCssProbe');
        self::removeTree($this->bundleDir);

        if (!mkdir($this->bundleDir . '/assets', 0o775, true) && !is_dir($this->bundleDir . '/assets')) {
            throw new RuntimeException('Cannot create asset probe bundle: ' . $this->bundleDir);
        }

        file_put_contents($this->bundleDir . '/manifest.json', json_encode([
            'src/probe.css' => ['file' => 'assets/probe-abc.css'],
            'src/gone.css'  => ['css' => ['assets/gone-abc.css']],
        ], JSON_THROW_ON_ERROR));

        file_put_contents($this->bundleDir . '/assets/probe-abc.css', 'body{}');
    }

    protected function tearDown(): void
    {
        self::removeTree($this->bundleDir);
    }

    #[Test]
    public function cssOnlyAndMissingEntriesResolveFromTheManifest(): void
    {
        $assets = (new AssetManager())->forBundle('TempCssProbe');

        self::assertTrue($assets->isAvailable());
        self::assertSame(
            ['/dist/TempCssProbe/assets/probe-abc.css'],
            $assets->entryCssUrls('probe'),
            'A CSS-only manifest row must answer its file URL.',
        );
        self::assertSame(
            [],
            $assets->entryCssUrls('gone'),
            'A row whose file is missing must answer no URL.',
        );
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $item */
        foreach ($items as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($path);
    }
}
