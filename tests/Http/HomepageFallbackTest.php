<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Application\Services\HomepageSurfaceRegistry;
use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Actions\HomepageAction;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * HomepageFallbackTest — the kernel's own landing when no module owns it.
 *
 * The kernel must answer `/` with no shell provider and no homepage surface
 * installed. The two fallback lines this pins are the default locale and the
 * canonical URL: both are reachable only when no module answers, so the test
 * temporarily hides the installed provider and surface files and restores them
 * in tearDown().
 */
final class HomepageFallbackTest extends TestCase
{
    private string $backupDir = '';

    /** @var list<array{from: string, to: string}> */
    private array $hidden = [];

    protected function setUp(): void
    {
        parent::setUp();

        ShellContextProviderRegistry::reset();
        HomepageSurfaceRegistry::reset();
    }

    protected function tearDown(): void
    {
        $this->restoreHidden();

        ShellContextProviderRegistry::reset();
        HomepageSurfaceRegistry::reset();

        parent::tearDown();
    }

    #[Test]
    public function theKernelFallsBackWhenNoProviderOrSurfaceIsInstalled(): void
    {
        $this->hideDiscoveredFiles();
        ShellContextProviderRegistry::reset();
        HomepageSurfaceRegistry::reset();

        $response = (new HomepageAction())->handle(Request::create('GET', '/'));

        self::assertSame(200, $response->getStatusCode());

        $html = (string) $response->getContent();

        self::assertStringContainsString('<title>' . FrontendLayout::DEFAULT_SITE_NAME . '</title>', $html);
        self::assertStringContainsString('<link rel="canonical" href="http://localhost/">', $html);
        self::assertStringContainsString('<main', $html);
    }

    private function hideDiscoveredFiles(): void
    {
        $this->backupDir = sys_get_temp_dir() . '/nativa-homepage-fallback-' . bin2hex(random_bytes(6));

        if (!mkdir($this->backupDir, 0o775, true) && !is_dir($this->backupDir)) {
            throw new RuntimeException('Cannot create homepage fallback backup dir: ' . $this->backupDir);
        }

        $patterns = [
            APP_BASE_PATH . '/src/Modules/*/Interfaces/HTTP/*ShellContextProvider.php',
            APP_BASE_PATH . '/src/Modules/*/Interfaces/HTTP/*HomepageSurface.php',
        ];
        $index = 0;

        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                $to = $this->backupDir . '/' . $index . '-' . basename($file);

                if (!rename($file, $to)) {
                    throw new RuntimeException('Cannot hide discovered file: ' . $file);
                }

                $this->hidden[] = ['from' => $file, 'to' => $to];
                $index++;
            }
        }
    }

    private function restoreHidden(): void
    {
        foreach (array_reverse($this->hidden) as $pair) {
            if (!rename($pair['to'], $pair['from'])) {
                throw new RuntimeException('Cannot restore discovered file: ' . $pair['from']);
            }
        }

        $this->hidden = [];

        if ('' !== $this->backupDir && is_dir($this->backupDir)) {
            rmdir($this->backupDir);
        }

        $this->backupDir = '';
    }
}
