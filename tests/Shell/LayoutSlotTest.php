<?php

declare(strict_types = 1);

namespace Tests\Shell;

use FilesystemIterator;
use Modules\Core\Application\Services\LayoutSlotRegistry;
use Modules\Core\Domain\LayoutSlot;
use Modules\Core\Domain\PageSurface;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * LayoutSlotTest: the four fixed public shell slots and their provider rules.
 *
 * Each test writes the smallest fixture module under `src/Modules/TempSlot/`,
 * resets the registry before and after, and removes the directory in teardown.
 * The slot names come from the enum, never from copied strings.
 */
final class LayoutSlotTest extends TestCase
{
    private string $moduleRoot = '';

    private string $fixtureDir = '';

    protected function setUp(): void
    {
        LayoutSlotRegistry::reset();
        $this->moduleRoot = AppPaths::instance()->src('Modules') . '/TempSlot';
        $this->fixtureDir = $this->moduleRoot . '/Interfaces/HTTP';
        self::removeTree($this->moduleRoot);
        mkdir($this->fixtureDir, 0o775, true);
    }

    protected function tearDown(): void
    {
        LayoutSlotRegistry::reset();
        self::removeTree($this->moduleRoot);
    }

    #[Test]
    public function theEnumOwnsTheFourSlotNames(): void
    {
        $this->assertSame(
            ['body-start', 'content-before', 'content-after', 'body-end'],
            array_map(static fn (LayoutSlot $slot): string => $slot->value, LayoutSlot::cases()),
        );
    }

    #[Test]
    public function theShellPlacesEachSlotAtItsFixedPosition(): void
    {
        $this->writeProvider('BodyStartLayoutSlot', 'BodyStart', '<i id="slot-body-start"></i>');
        $this->writeProvider('ContentBeforeLayoutSlot', 'ContentBefore', '<i id="slot-content-before"></i>');
        $this->writeProvider('ContentAfterLayoutSlot', 'ContentAfter', '<i id="slot-content-after"></i>');
        $this->writeProvider('BodyEndLayoutSlot', 'BodyEnd', '<i id="slot-body-end"></i>');

        $html = FrontendLayout::render('Test', '<p id="page-content">x</p>', theme: ThemeResolver::KERNEL_THEME);

        $body = strpos($html, '<body');
        $bodyStart = strpos($html, 'id="slot-body-start"');
        $header = strpos($html, '<header');
        $main = strpos($html, '<main');
        $contentBefore = strpos($html, 'id="slot-content-before"');
        $content = strpos($html, 'id="page-content"');
        $contentAfter = strpos($html, 'id="slot-content-after"');
        $mainEnd = strpos($html, '</main>');
        $footerEnd = strpos($html, '</footer>');
        $bodyEnd = strpos($html, 'id="slot-body-end"');
        $toggle = strpos($html, '<!-- Theme toggle handler');

        foreach ([$body, $bodyStart, $header, $main, $contentBefore, $content, $contentAfter, $mainEnd, $footerEnd, $bodyEnd, $toggle] as $position) {
            $this->assertNotFalse($position);
        }

        $this->assertLessThan($header, $bodyStart, 'body-start is not before the theme header.');
        $this->assertLessThan($bodyStart, $body, 'body-start is not after <body>.');
        $this->assertLessThan($contentBefore, $main, 'content-before is not inside <main>.');
        $this->assertLessThan($content, $contentBefore, 'content-before is not before the page content.');
        $this->assertLessThan($contentAfter, $content, 'content-after is not after the page content.');
        $this->assertLessThan($mainEnd, $contentAfter, 'content-after is not inside <main>.');
        $this->assertLessThan($bodyEnd, $footerEnd, 'body-end is not after </footer>.');
        $this->assertLessThan($toggle, $bodyEnd, 'body-end is not before the toggle script.');
    }

    #[Test]
    public function anEmptyShellRendersTheSameDocument(): void
    {
        $first = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
        LayoutSlotRegistry::reset();
        $second = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $this->assertSame($first, $second, 'A shell with no provider is not deterministic.');
        $this->assertStringContainsString('<body class="kernel-shell">', $first);
        $this->assertStringNotContainsString('slot-', $first);
    }

    #[Test]
    public function anInstalledModuleSuppliesAProvider(): void
    {
        $this->writeProvider('InstalledLayoutSlot', 'BodyStart', '<aside>installed</aside>');

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString('<aside>installed</aside>', $html);
    }

    #[Test]
    public function aClassWithoutTheContractIsSkipped(): void
    {
        $this->writeClass(
            'SkippedContractLayoutSlot',
            '#[AsLayoutSlot(slot: LayoutSlot::BodyStart)]',
            '',
            false,
        );

        $log = $this->captureLog(static function (): void {
            $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringNotContainsString('SkippedContractLayoutSlot', $html);
        });

        $lines = array_values(array_filter(explode("\n", trim($log))));
        $this->assertCount(1, $lines, 'The skipped provider did not produce exactly one log line.');
        $this->assertStringContainsString('SkippedContractLayoutSlot', $lines[0]);
        $this->assertStringContainsString('LayoutSlotProvider', $lines[0]);
    }

    #[Test]
    public function aProviderRendersOnlyOnItsSurface(): void
    {
        $this->writeProvider('ArticleSurfaceLayoutSlot', 'BodyStart', '<i id="article-slot"></i>', surface: 'PageSurface::ARTICLE');

        $article = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/post', theme: ThemeResolver::KERNEL_THEME, surface: PageSurface::ARTICLE);
        $listing = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blog', theme: ThemeResolver::KERNEL_THEME, surface: PageSurface::LISTING);

        $this->assertStringContainsString('id="article-slot"', $article);
        $this->assertStringNotContainsString('id="article-slot"', $listing);
    }

    #[Test]
    public function aPathFilterMatchesSegmentBoundariesOnly(): void
    {
        $this->writeProvider('BlogPathLayoutSlot', 'BodyStart', '<i id="blog-path-slot"></i>', path: '/blog');

        $blog = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blog', theme: ThemeResolver::KERNEL_THEME);
        $post = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blog/post', theme: ThemeResolver::KERNEL_THEME);
        $blogger = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blogger', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString('id="blog-path-slot"', $blog);
        $this->assertStringContainsString('id="blog-path-slot"', $post);
        $this->assertStringNotContainsString('id="blog-path-slot"', $blogger);
    }

    #[Test]
    public function surfaceAndPathMustBothMatch(): void
    {
        $this->writeProvider(
            'ListingBlogLayoutSlot',
            'BodyStart',
            '<i id="listing-blog-slot"></i>',
            surface: 'PageSurface::LISTING',
            path: '/blog',
        );

        $article = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blog/post', theme: ThemeResolver::KERNEL_THEME, surface: PageSurface::ARTICLE);
        $listing = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/blog', theme: ThemeResolver::KERNEL_THEME, surface: PageSurface::LISTING);

        $this->assertStringNotContainsString('id="listing-blog-slot"', $article);
        $this->assertStringContainsString('id="listing-blog-slot"', $listing);
    }

    #[Test]
    public function lowerPriorityRendersFirst(): void
    {
        $this->writeProvider('HighPriorityLayoutSlot', 'BodyStart', '<i id="priority-20"></i>', priority: 20);
        $this->writeProvider('LowPriorityLayoutSlot', 'BodyStart', '<i id="priority-10"></i>', priority: 10);

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $low = strpos($html, 'id="priority-10"');
        $high = strpos($html, 'id="priority-20"');
        $this->assertNotFalse($low);
        $this->assertNotFalse($high);
        $this->assertLessThan($high, $low, 'The higher priority rendered before the lower one.');
    }

    #[Test]
    public function aPriorityTieBreaksByClassName(): void
    {
        $this->writeProvider('ZetaTieLayoutSlot', 'BodyStart', '<i id="tie-zeta"></i>', priority: 50);
        $this->writeProvider('AlphaTieLayoutSlot', 'BodyStart', '<i id="tie-alpha"></i>', priority: 50);

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $alpha = strpos($html, 'id="tie-alpha"');
        $zeta = strpos($html, 'id="tie-zeta"');
        $this->assertNotFalse($alpha);
        $this->assertNotFalse($zeta);
        $this->assertLessThan($zeta, $alpha, 'The tie did not break by class name.');
    }

    #[Test]
    public function providerBytesAreInsertedUnchanged(): void
    {
        $raw = '<aside data-raw="1">raw bytes</aside>';
        $this->writeProvider('RawBytesLayoutSlot', 'BodyStart', $raw);

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString($raw, $html, 'The shell wrapped, escaped or separated the provider bytes.');
    }

    #[Test]
    public function theKernelThemeCarriesASlotInsideItsMain(): void
    {
        $this->writeProvider('MainSlotLayoutSlot', 'ContentBefore', '<i id="inside-main"></i>');

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $main = strpos($html, '<main');
        $slot = strpos($html, 'id="inside-main"');
        $mainEnd = strpos($html, '</main>');

        $this->assertNotFalse($main);
        $this->assertNotFalse($slot);
        $this->assertNotFalse($mainEnd);
        $this->assertGreaterThan($main, $slot);
        $this->assertLessThan($mainEnd, $slot);
    }

    #[Test]
    public function aProviderThatThrowsIsNotSwallowed(): void
    {
        $this->writeClass(
            'ThrowingLayoutSlot',
            '#[AsLayoutSlot(slot: LayoutSlot::BodyStart)]',
            "    public function render(LayoutSlotContext \$context): string\n    {\n        throw new \\RuntimeException('boom');\n    }",
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');

        FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
    }

    #[Test]
    public function anUnknownSurfaceIsSkippedWithOneLogLine(): void
    {
        $this->writeClass(
            'UnknownSurfaceLayoutSlot',
            "#[AsLayoutSlot(slot: LayoutSlot::BodyStart, surface: 'not-a-surface')]",
            self::providerBody('<i id="unknown-surface"></i>'),
        );

        $log = $this->captureLog(static function (): void {
            $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringNotContainsString('id="unknown-surface"', $html);
        });

        $lines = array_values(array_filter(explode("\n", trim($log))));
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('UnknownSurfaceLayoutSlot', $lines[0]);
        $this->assertStringContainsString('unknown surface', $lines[0]);
    }

    #[Test]
    public function aCandidateWithoutTheMarkerIsSkippedAndBadDeclarationsAreLogged(): void
    {
        file_put_contents($this->fixtureDir . '/PlainLayoutSlot.php', "<?php\n\n// no marker here\n");
        file_put_contents(
            $this->fixtureDir . '/NoClassLayoutSlot.php',
            "<?php\n\n// AsLayoutSlot mentioned without a declaration.\n",
        );
        file_put_contents($this->fixtureDir . '/GhostLayoutSlot.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempSlot\Interfaces\HTTP;

            /*
            AsLayoutSlot
            class TempSlotGhostLayoutSlot
            */
            PHP);

        $log = $this->captureLog(static function (): void {
            $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringContainsString('<main', $html);
            self::assertStringNotContainsString('GhostLayoutSlot', $html);
        });

        $lines = array_values(array_filter(
            explode("\n", trim($log)),
            static fn (string $line): bool => str_contains($line, 'layout slot provider skipped'),
        ));

        $this->assertCount(2, $lines);
        $this->assertStringContainsString('no class declaration', $log);
        $this->assertStringContainsString('class could not be loaded', $log);
    }

    #[Test]
    public function aProviderFileNotPreloadedIsLoadedByTheScan(): void
    {
        $this->writeClass(
            'DeferredLayoutSlot',
            '#[AsLayoutSlot(slot: LayoutSlot::BodyStart)]',
            self::providerBody('<i id="deferred-slot"></i>'),
            true,
            false,
        );

        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString('id="deferred-slot"', $html);
    }

    #[Test]
    public function aProviderWithoutTheAttributeOrWithRequiredConstructorArgumentsIsSkipped(): void
    {
        $this->writeClass('MissingAttributeLayoutSlot', '', self::providerBody('<i id="missing-attr"></i>'));
        $this->writeClass(
            'NeedsArgumentLayoutSlot',
            '#[AsLayoutSlot(slot: LayoutSlot::BodyStart)]',
            "    public function __construct(private string \$required)\n    {\n    }\n\n"
                . self::providerBody('<i id="needs-arg"></i>'),
        );

        $log = $this->captureLog(static function (): void {
            $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringNotContainsString('id="missing-attr"', $html);
            self::assertStringNotContainsString('id="needs-arg"', $html);
        });

        $this->assertStringContainsString('missing AsLayoutSlot attribute', $log);
        $this->assertStringContainsString('constructor requires arguments', $log);
    }

    #[Test]
    public function anInvalidPathIsSkippedAndRootPathMatchesOnlyTheRoot(): void
    {
        $this->writeProvider('RelativePathLayoutSlot', 'BodyStart', '<i id="relative-path-slot"></i>', path: 'relative/path');
        $this->writeProvider('RootPathLayoutSlot', 'BodyStart', '<i id="root-path-slot"></i>', path: '/');

        $log = $this->captureLog(static function (): void {
            $root = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringContainsString('id="root-path-slot"', $root);
            self::assertStringNotContainsString('id="relative-path-slot"', $root);
        });

        $other = FrontendLayout::render('Test', '<p>x</p>', currentPath: '/probe', theme: ThemeResolver::KERNEL_THEME);

        $this->assertStringContainsString('invalid path relative/path', $log);
        $this->assertStringNotContainsString('id="root-path-slot"', $other);
    }

    #[Test]
    public function anAttributeThatCannotBeInstantiatedIsLoggedAndSkipped(): void
    {
        $this->writeClass(
            'ThrowingAttributeLayoutSlot',
            "#[AsLayoutSlot(slot: 'not-a-slot')]",
            self::providerBody('<i id="bad-attribute-slot"></i>'),
        );

        $log = $this->captureLog(static function (): void {
            $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);
            self::assertStringNotContainsString('id="bad-attribute-slot"', $html);
        });

        $this->assertStringContainsString('ThrowingAttributeLayoutSlot', $log);
        $this->assertStringContainsString('LayoutSlot', $log);
    }

    private function writeProvider(
        string $class,
        string $slotCase,
        string $output,
        ?string $surface = null,
        ?string $path = null,
        int $priority = 100,
    ): void {
        $arguments = ['slot: LayoutSlot::' . $slotCase];

        if (null !== $surface) {
            $arguments[] = 'surface: ' . $surface;
        }

        if (null !== $path) {
            $arguments[] = 'path: ' . var_export($path, true);
        }

        if (100 !== $priority) {
            $arguments[] = 'priority: ' . $priority;
        }

        $this->writeClass(
            $class,
            '#[AsLayoutSlot(' . implode(', ', $arguments) . ')]',
            self::providerBody($output),
        );
    }

    private function writeClass(
        string $class,
        string $attribute,
        string $body,
        bool $implementsProvider = true,
        bool $load = true,
    ): void {
        $imports = "use Modules\\Core\\Domain\\LayoutSlot;\n"
            . "use Modules\\Core\\Domain\\PageSurface;\n"
            . "use Modules\\Core\\Infrastructure\\Attributes\\AsLayoutSlot;\n"
            . "use Modules\\Core\\Interfaces\\HTTP\\LayoutSlotContext;\n";

        if ($implementsProvider) {
            $imports = "use Modules\\Core\\Domain\\Contracts\\LayoutSlotProvider;\n" . $imports;
        }

        $implements = $implementsProvider ? ' implements LayoutSlotProvider' : '';
        $content = "<?php\n\n"
            . "declare(strict_types = 1);\n\n"
            . "namespace TempSlot\\Interfaces\\HTTP;\n\n"
            . $imports
            . "\n"
            . $attribute . "\n"
            . 'final class ' . $class . $implements . "\n"
            . "{\n"
            . $body . "\n"
            . "}\n";

        file_put_contents($this->fixtureDir . '/' . $class . '.php', $content);

        if ($load) {
            require_once $this->fixtureDir . '/' . $class . '.php';
        }
    }

    private static function providerBody(string $output): string
    {
        return "    public function render(LayoutSlotContext \$context): string\n"
            . "    {\n"
            . '        return ' . var_export($output, true) . ";\n"
            . '    }';
    }

    /**
     * Capture the error_log target around one callback.
     */
    private function captureLog(callable $callback): string
    {
        $file = tempnam(sys_get_temp_dir(), 'layout-slot-log-');
        $this->assertIsString($file);
        $previous = ini_get('error_log');
        // @mago-expect lint:no-ini-set
        ini_set('error_log', $file);

        try {
            $callback();
        } finally {
            // @mago-expect lint:no-ini-set
            ini_set('error_log', false === $previous ? '' : $previous);
        }

        $content = (string) file_get_contents($file);
        @unlink($file);

        return $content;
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

        /** @var SplFileInfo $item */
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($path);
    }
}
