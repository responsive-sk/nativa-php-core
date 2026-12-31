<?php

declare(strict_types = 1);

namespace Tests\Theme;

use FilesystemIterator;
use Modules\Core\Application\Services\View\InlineCss;
use Modules\Core\Application\Services\View\Paths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\Support\Fakes\InlineCssPreg;

/**
 * ViewAssetPathTest: view path resolution under an override base and the
 * forbidden at-rule stripping that guards every inline style block.
 */
final class ViewAssetPathTest extends TestCase
{
    private string $sandbox = '';

    protected function setUp(): void
    {
        Paths::overrideBase(null);
        $this->sandbox = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nativa-view-path-' . bin2hex(random_bytes(8));

        if (!mkdir($this->sandbox, 0o775, true) && !is_dir($this->sandbox)) {
            throw new RuntimeException('Cannot create view path sandbox: ' . $this->sandbox);
        }

        Paths::overrideBase($this->sandbox);
    }

    protected function tearDown(): void
    {
        Paths::overrideBase(null);
        self::removeTree($this->sandbox);
    }

    #[Test]
    public function moduleFilesResolveDirectlyThroughGroupsAndBackToTheDeclaredPath(): void
    {
        $this->write('src/Probe/asset.css', 'direct');
        $this->write('src/Modules/Bar/asset.css', 'bar');
        $this->write('src/Modules/Group/Foo/asset.css', 'grouped');

        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Probe' . DIRECTORY_SEPARATOR . 'asset.css',
            Paths::src('Probe/asset.css'),
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Probe' . DIRECTORY_SEPARATOR . 'asset.css',
            Paths::moduleFile('Probe/asset.css'),
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Missing' . DIRECTORY_SEPARATOR . 'file.css',
            Paths::moduleFile('Missing/file.css'),
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR . 'Bar' . DIRECTORY_SEPARATOR . 'asset.css',
            Paths::moduleFile('Modules/Bar/asset.css'),
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR . 'Group' . DIRECTORY_SEPARATOR . 'Foo' . DIRECTORY_SEPARATOR . 'asset.css',
            Paths::moduleFile('Modules/Foo/asset.css'),
            'A grouped module must resolve through the one-level group glob.',
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR . 'Foo',
            Paths::moduleFile('Modules/Foo'),
            'A module path without a tail must stay the declared path.',
        );
        self::assertSame(
            $this->sandbox . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR . 'Unknown' . DIRECTORY_SEPARATOR . 'asset.css',
            Paths::moduleFile('Modules/Unknown/asset.css'),
            'A module with no grouped file must stay the declared path.',
        );
    }

    #[Test]
    public function inlineCssStripsCommentsCharsetImportAndBothLayerForms(): void
    {
        $this->write('src/Themes/Probe/critical/probe.css', <<<'CSS'
            /* A header that says @charset @import @layer are banned. */
            @charset "UTF-8";
            @import url("probe-import.css");
            @layer base, theme;
            @layer probe {
              .probe-a { color: red; }
              .probe-b {
                color: blue;
              }
            }
            .probe-keep { color: green; }
            CSS);

        $css = InlineCss::file('Themes/Probe/critical/probe.css');

        self::assertStringContainsString('.probe-keep', $css);
        self::assertStringNotContainsString('@charset', $css);
        self::assertStringNotContainsString('@import', $css);
        self::assertStringNotContainsString('@layer', $css);
        self::assertStringNotContainsString('A header that says', $css);
        self::assertStringNotContainsString('.probe-a', $css);
        self::assertStringNotContainsString('.probe-b', $css);
        self::assertSame($css, InlineCss::file('Themes/Probe/critical/probe.css'));
        self::assertSame('', InlineCss::file('Themes/Probe/critical/missing.css'));
    }

    #[Test]
    public function anUnterminatedLayerFallsBackToStrippingTheTail(): void
    {
        $strip = new \ReflectionMethod(InlineCss::class, 'stripForbiddenAtRules');
        $css = InlineCssPreg::with(
            static fn (
                string $_pattern,
                string $_replacement,
                string $_subject,
                int $_limit = -1,
                ?int &$_count = null,
            ): null => null,
            static fn (): mixed => $strip->invoke(null, '@layer'),
        );

        self::assertSame('', $css);
    }

    private function write(string $relative, string $content): void
    {
        $path = $this->sandbox . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $dir = dirname($path);

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create sandbox dir: ' . $dir);
        }

        file_put_contents($path, $content);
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
