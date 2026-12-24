<?php

declare(strict_types = 1);

namespace Tests\Http;

use FilesystemIterator;
use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Interfaces\HTTP\ErrorPageRenderer;
use Modules\Core\Interfaces\HTTP\ThemeRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\AppEnvironment;

/**
 * ErrorPageRendererTest: the error page renders styled, and degrades to the
 * bare escaped page when the shell itself cannot render.
 *
 * The two failure paths need a real provider the registry discovers, so the
 * test writes one temporary slice under src/Modules and removes it in
 * tearDown(). The provider throws only when the ZZ_PROBE_THROW environment
 * value asks for that failure, so one slice covers both cases.
 */
final class ErrorPageRendererTest extends TestCase
{
    private string $probeRoot = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->probeRoot = APP_BASE_PATH . '/src/Modules/ZzProbeThrowTheme';
        ShellContextProviderRegistry::reset();
        ThemeRegistry::reset();
    }

    protected function tearDown(): void
    {
        AppEnvironment::restore();

        if ('' !== $this->probeRoot && is_dir($this->probeRoot)) {
            $this->removeTree($this->probeRoot);
        }

        ShellContextProviderRegistry::reset();
        ThemeRegistry::reset();

        parent::tearDown();
    }

    #[Test]
    public function aNullPathRendersTheKernelThemeErrorPage(): void
    {
        AppEnvironment::without('ZZ_PROBE_THROW');
        ShellContextProviderRegistry::reset();

        $response = ErrorPageRenderer::response(404, 'Not Found', 'The page is gone.', null);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeader('Content-Type'));
        self::assertStringContainsString('404 Not Found', $response->getContent());
        self::assertStringContainsString('The page is gone.', $response->getContent());
    }

    #[Test]
    public function aPathRendersThroughTheResolvedTheme(): void
    {
        AppEnvironment::without('ZZ_PROBE_THROW');
        ShellContextProviderRegistry::reset();

        $response = ErrorPageRenderer::response(403, 'Forbidden', 'No entry.', '/private');

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('403 Forbidden', $response->getContent());
        self::assertStringContainsString('No entry.', $response->getContent());
        self::assertStringContainsString('noindex', $response->getContent());
    }

    #[Test]
    public function aThrowingThemeProviderFallsBackToTheKernelTheme(): void
    {
        $this->installProbe();
        AppEnvironment::set('ZZ_PROBE_THROW', 'throw-theme');
        ShellContextProviderRegistry::reset();

        $response = ErrorPageRenderer::response(404, 'Not Found', 'Detail text.', '/probe');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('404 Not Found', $response->getContent());
        self::assertStringContainsString('Detail text.', $response->getContent());
        self::assertStringContainsString('<html lang=', $response->getContent());
    }

    #[Test]
    public function aThrowingSiteNameFallsBackToTheBareEscapedPage(): void
    {
        $this->installProbe();
        AppEnvironment::set('ZZ_PROBE_THROW', 'throw-site');
        ShellContextProviderRegistry::reset();

        $response = ErrorPageRenderer::response(500, 'Server <Error>', '<b>broken</b>', '/boom');
        $content = $response->getContent();

        self::assertSame(500, $response->getStatusCode());
        self::assertStringStartsWith('<!DOCTYPE html><html><head>', $content);
        self::assertStringContainsString('<title>500 Server &lt;Error&gt;</title>', $content);
        self::assertStringContainsString('<h1 style="font-size:1.5rem">500 Server &lt;Error&gt;</h1>', $content);
        self::assertStringContainsString('&lt;b&gt;broken&lt;/b&gt;', $content);
        self::assertStringNotContainsString('<b>broken</b>', $content);
    }

    private function installProbe(): void
    {
        $directory = $this->probeRoot . '/Interfaces/HTTP';

        if (!is_dir($directory)) {
            self::assertTrue(mkdir($directory, 0o775, true));
        }

        $source = <<<'PHP'
<?php

declare(strict_types = 1);

namespace Modules\ZzProbeThrowTheme\Interfaces\HTTP;

use Modules\Core\Domain\Contracts\ShellContextProvider;
use Modules\Core\Infrastructure\Attributes\AsShellContextProvider;
use Modules\Core\Infrastructure\Env;

#[AsShellContextProvider(priority: -1000)]
final class ZzProbeThrowThemeShellContextProvider implements ShellContextProvider
{
    public function siteName(): ?string
    {
        if ('throw-site' === Env::get('ZZ_PROBE_THROW')) {
            throw new \RuntimeException('probe site name failure');
        }

        return null;
    }

    public function siteDescription(): ?string
    {
        return null;
    }

    public function theme(): ?string
    {
        if ('throw-theme' === Env::get('ZZ_PROBE_THROW')) {
            throw new \RuntimeException('probe theme failure');
        }

        return null;
    }

    public function defaultLocale(): ?string
    {
        return null;
    }

    public function languages(): array
    {
        return [];
    }

    public function htmlLang(): ?string
    {
        return null;
    }

    public function localePrefix(): ?string
    {
        return null;
    }

    public function activeLocale(): ?string
    {
        return null;
    }

    public function copy(string $group, string $locale): array
    {
        return [];
    }

    public function navigation(string $slot, string $currentPath): array
    {
        return [];
    }

    public function themeSettings(): array
    {
        return [];
    }
}
PHP;

        file_put_contents($directory . '/ZzProbeThrowThemeShellContextProvider.php', $source . "\n");
    }

    private function removeTree(string $path): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }

            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($path);
    }
}
