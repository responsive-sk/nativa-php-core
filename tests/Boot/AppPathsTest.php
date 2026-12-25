<?php

declare(strict_types = 1);

namespace Tests\Boot;

use Modules\Core\Infrastructure\Paths\AppPaths;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AppPathsTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $previousProcess = [];

    protected function setUp(): void
    {
        parent::setUp();

        $key = 'DB_APP_PATHS_TEST';
        $this->previousProcess[$key] = getenv($key);
        putenv($key);
        AppPaths::resetInstance();
    }

    protected function tearDown(): void
    {
        foreach ($this->previousProcess as $key => $value) {
            if (false === $value) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
        }

        AppPaths::resetInstance();
        parent::tearDown();
    }

    #[Test]
    public function aRelativeDatabaseOverrideResolvesAgainstTheProjectRoot(): void
    {
        putenv('DB_APP_PATHS_TEST=storage/data/custom-test.db');

        self::assertSame(
            APP_BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'custom-test.db',
            AppPaths::instance()->database('app_paths_test'),
        );
    }

    #[Test]
    public function sessionsPathUsesTheStorageSessionsDirectory(): void
    {
        self::assertSame(
            APP_BASE_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions' . DIRECTORY_SEPARATOR . 'sess_probe',
            AppPaths::instance()->sessions('sess_probe'),
        );
    }

    #[Test]
    public function aModulePathWithoutATailStaysUnchanged(): void
    {
        self::assertSame(
            APP_BASE_PATH . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modules' . DIRECTORY_SEPARATOR . 'Core',
            AppPaths::instance()->moduleFile('Modules/Core'),
        );
    }
}
