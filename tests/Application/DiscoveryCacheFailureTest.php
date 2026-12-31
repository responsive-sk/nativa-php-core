<?php

declare(strict_types = 1);

namespace Tests\Application;

use Modules\Core\Application\Services\DiscoveryCache;
use Modules\Core\Interfaces\HTTP\Actions\HomepageAction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\CapturedErrorLog;
use Tests\Support\PreservesCache;

/**
 * DiscoveryCacheFailureTest: every failure mode of the discovery cache degrades
 * to a rescan or a bounded log line, never to an exception or a stale payload.
 */
final class DiscoveryCacheFailureTest extends TestCase
{
    use PreservesCache;

    /** @var list<string> */
    private array $tmpFiles = [];

    /** @var list<string> */
    private array $tmpDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->captureCache();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            if (is_dir($file)) {
                $this->removeTree($file);
            } elseif (is_file($file)) {
                @unlink($file);
            }
        }

        foreach ($this->tmpDirs as $dir) {
            if (is_dir($dir)) {
                $this->removeTree($dir);
            }
        }

        $this->tmpFiles = [];
        $this->tmpDirs = [];

        $this->restoreCache();

        parent::tearDown();
    }

    #[Test]
    public function aWorldWritableCacheFileIsIgnoredAndRescanned(): void
    {
        $dir = $this->tmpDir();
        $cacheFile = $this->tmpFile();
        $stub = self::stub();
        $seed = new DiscoveryCache([$dir], $cacheFile);
        $seed->build(static fn () => $stub, static fn (): array => []);

        self::assertTrue(chmod($cacheFile, 0o666));
        clearstatcache();

        $scans = 0;
        $log = new CapturedErrorLog();

        try {
            $result = (new DiscoveryCache([$dir], $cacheFile))->routes(
                static function () use (&$scans, $stub) {
                    $scans++;

                    return $stub;
                },
                static fn (): array => [],
            );
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertSame(1, $scans, 'A world-writable cache file must be ignored and rescanned.');
        self::assertSame($stub, $result);
        self::assertNotEmpty(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'world-writable'),
        ));
    }

    #[Test]
    public function everyMalformedPayloadFieldFallsBackToAScan(): void
    {
        $dir = $this->tmpDir();
        $cacheFile = $this->tmpFile();
        $stub = self::stub();

        /** @var array<string, \Closure(array<string, mixed>): array<string, mixed>> $cases */
        $cases = [
            'builtAt' => static function (array $data): array {
                $data['builtAt'] = 'not-an-int';

                return $data;
            },
            'routes' => static function (array $data): array {
                $data['routes'] = 'not-an-array';

                return $data;
            },
            'middleware' => static function (array $data): array {
                $data['middleware'] = 'not-an-array';

                return $data;
            },
            'middleware element' => static function (array $data): array {
                $data['middleware'] = [123];

                return $data;
            },
            'migrators' => static function (array $data): array {
                $data['migrators'] = 'not-an-array';

                return $data;
            },
            'migrator element' => static function (array $data): array {
                $data['migrators'] = ['users' => 123];

                return $data;
            },
            'migrator key' => static function (array $data): array {
                $data['migrators'] = [0 => HomepageAction::class];

                return $data;
            },
            'missing migrators' => static function (array $data): array {
                unset($data['migrators']);

                return $data;
            },
            'route entry' => static function (array $data): array {
                $data['routes'] = [['path' => '/probe']];

                return $data;
            },
        ];

        foreach ($cases as $label => $mutate) {
            $base = $this->baseCache($dir, $cacheFile, $stub);
            $variant = $mutate($base);
            $variantFile = $this->tmpFile();
            file_put_contents($variantFile, "<?php\nreturn " . var_export($variant, true) . ";\n");

            $scans = 0;
            $cache = new DiscoveryCache([$dir], $variantFile);
            $result = $cache->routes(
                static function () use (&$scans, $stub) {
                    $scans++;

                    return $stub;
                },
                static fn (): array => [],
            );

            self::assertSame(1, $scans, 'Malformed ' . $label . ' must trigger a rescan.');
            self::assertSame($stub, $result);
            self::assertTrue($cache->status()['fresh'], 'A rescan must rewrite a fresh ' . $label . ' cache.');
        }
    }

    #[Test]
    public function aMissingScanDirectoryIsFingerprintedAndTheCacheIsFresh(): void
    {
        $missing = sys_get_temp_dir() . '/discovery-missing-' . bin2hex(random_bytes(8));
        $stub = self::stub();
        $scans = 0;
        $cache = new DiscoveryCache([$missing], $this->tmpFile());

        $result = $cache->routes(
            static function () use (&$scans, $stub) {
                $scans++;

                return $stub;
            },
            static fn (): array => [],
        );

        self::assertSame(1, $scans);
        self::assertSame($stub, $result);
        self::assertTrue($cache->status()['fresh']);
    }

    #[Test]
    public function aCacheDirectoryThatCannotBeCreatedIsLoggedAndThePayloadIsReturned(): void
    {
        $dir = $this->tmpDir();
        $blocker = $dir . '/blocker';
        file_put_contents($blocker, 'probe');
        $cacheFile = $blocker . '/nested/cache.php';
        $stub = self::stub();
        $scans = 0;
        $log = new CapturedErrorLog();

        try {
            $result = (new DiscoveryCache([$dir], $cacheFile))->routes(
                static function () use (&$scans, $stub) {
                    $scans++;

                    return $stub;
                },
                static fn (): array => [],
            );
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertSame(1, $scans);
        self::assertSame($stub, $result);
        self::assertFalse(is_file($cacheFile));
        self::assertNotEmpty(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'cannot create cache directory'),
        ));
    }

    #[Test]
    public function anUnwritableTemporaryFileIsLoggedAndThePayloadIsReturned(): void
    {
        $dir = $this->tmpDir();
        $cacheFile = '/proc/nativa-discovery-probe-' . bin2hex(random_bytes(8)) . '.php';
        $stub = self::stub();
        $scans = 0;
        $log = new CapturedErrorLog();

        try {
            $result = (new DiscoveryCache([$dir], $cacheFile))->routes(
                static function () use (&$scans, $stub) {
                    $scans++;

                    return $stub;
                },
                static fn (): array => [],
            );
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertSame(1, $scans);
        self::assertSame($stub, $result);
        self::assertNotEmpty(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'cannot write cache temp file'),
        ));
    }

    #[Test]
    public function aFailedPublishRenameIsLoggedAndTheTemporaryFileIsRemoved(): void
    {
        $dir = $this->tmpDir();
        $target = $dir . '/cache-target';
        self::assertTrue(mkdir($target, 0o775));
        $stub = self::stub();
        $scans = 0;
        $log = new CapturedErrorLog();

        try {
            $result = (new DiscoveryCache([$dir], $target))->routes(
                static function () use (&$scans, $stub) {
                    $scans++;

                    return $stub;
                },
                static fn (): array => [],
            );
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertSame(1, $scans);
        self::assertSame($stub, $result);
        self::assertDirectoryExists($target);
        self::assertSame([], glob($dir . '/.discovery-*.tmp') ?: []);
        self::assertNotEmpty(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'cannot publish cache file'),
        ));
    }

    #[Test]
    public function clearCacheLogsWhenTheCacheFileCannotBeRemoved(): void
    {
        if (function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            self::markTestSkipped('Directory permissions do not stop root from unlinking.');
        }

        $cacheDir = APP_BASE_PATH . '/storage/cache';
        $path = $cacheDir . '/' . DiscoveryCache::FILE;

        if (!is_file($path)) {
            file_put_contents($path, "<?php\nreturn [];\n");
        }

        $previous = fileperms($cacheDir);
        self::assertIsInt($previous);
        self::assertTrue(chmod($cacheDir, 0o555));
        clearstatcache();

        $log = new CapturedErrorLog();

        try {
            DiscoveryCache::clearCache();
            $messages = $log->messages();
        } finally {
            $log->restore();
            chmod($cacheDir, $previous & 0o7777);
            clearstatcache();
        }

        self::assertFileExists($path);
        self::assertNotEmpty(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'cannot remove stale cache file'),
        ));
    }

    /**
     * @param list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}> $stub
     *
     * @return array{version: int, builtAt: int, fingerprint: string, routes: list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}>, middleware: list<class-string>, migrators: array<string, string>}
     */
    private function baseCache(string $dir, string $cacheFile, array $stub): array
    {
        $cache = new DiscoveryCache([$dir], $cacheFile);
        $cache->build(static fn () => $stub, static fn (): array => []);
        clearstatcache();

        /** @var array{version: int, builtAt: int, fingerprint: string, routes: list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}>, middleware: list<class-string>, migrators: array<string, string>} $data */
        $data = include $cacheFile;

        return $data;
    }

    /**
     * @return list<array{path: string, method: string, name: string|null, handlerMethod: string|null, action: class-string}>
     */
    private static function stub(): array
    {
        return [[
            'path' => '/probe',
            'method' => 'GET',
            'name' => null,
            'handlerMethod' => null,
            'action' => HomepageAction::class,
        ]];
    }

    private function tmpFile(): string
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'discovery-cache-failure-' . bin2hex(random_bytes(8)) . '.php';
        $this->tmpFiles[] = $file;

        return $file;
    }

    private function tmpDir(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'discovery-cache-failure-dir-' . bin2hex(random_bytes(8));

        if (!mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create temp scan dir: ' . $dir);
        }

        $this->tmpDirs[] = $dir;

        return $dir;
    }

    private function removeTree(string $path): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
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
