<?php

declare(strict_types = 1);

namespace Tests\Application;

use Modules\Core\Application\Services\AttributeContributorScan;
use Modules\Core\Domain\Contracts\SitemapContributor;
use Modules\Core\Infrastructure\Attributes\AsSitemapContributor;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Fakes\CapturedErrorLog;
use Tests\Support\Fakes\CoreGlob;

/**
 * AttributeContributorScanTest: the shared contributor scan returns usable
 * classes sorted by priority and skips every unusable candidate with a bounded
 * log line instead of failing the surface.
 */
final class AttributeContributorScanTest extends TestCase
{
    protected function tearDown(): void
    {
        self::deleteFixture();

        parent::tearDown();
    }

    #[Test]
    public function validContributorsAreFoundAndUnusableCandidatesAreSkipped(): void
    {
        self::createFixture();

        $log = new CapturedErrorLog();

        try {
            $found = AttributeContributorScan::discover(
                SitemapContributor::class,
                AsSitemapContributor::class,
                'SitemapContributor.php',
                'probe',
            );
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        $probe = array_values(array_filter(
            $found,
            static fn (array $row): bool => str_starts_with($row[1]::class, 'TempScanProbe\\'),
        ));

        self::assertSame(
            [
                'TempScanProbe\\Application\\Services\\ProbeAlphaSitemapContributor',
                'TempScanProbe\\Interfaces\\HTTP\\ProbeGammaSitemapContributor',
                'TempScanProbe\\Application\\Services\\ProbeBetaSitemapContributor',
            ],
            array_map(static fn (array $row): string => $row[1]::class, $probe),
            'Usable contributors must answer in descending priority order across both layers.',
        );

        self::assertSame([10, 5, 0], array_map(static fn (array $row): int => $row[0], $probe));

        $broken = array_values(array_filter(
            $messages,
            static fn (string $message): bool => str_contains($message, 'ProbeBrokenSitemapContributor'),
        ));

        self::assertCount(1, $broken, 'The parse error must produce one skipped log line.');
        self::assertStringContainsString('[probe] contributor skipped:', $broken[0]);
    }

    #[Test]
    public function aFailedDirectoryGlobSkipsTheLayer(): void
    {
        $found = CoreGlob::with(
            static fn (string $_pattern, int $_flags = 0): false => false,
            static fn (): array => AttributeContributorScan::discover(
                SitemapContributor::class,
                AsSitemapContributor::class,
                'SitemapContributor.php',
                'probe',
            ),
        );

        self::assertSame([], $found);
    }

    private static function createFixture(): void
    {
        $module = self::modulePath();
        $application = $module . '/Application/Services';
        $interfaces = $module . '/Interfaces/HTTP';

        foreach ([$application, $interfaces] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot create scan fixture dir: ' . $dir);
            }
        }

        self::write($application . '/ProbeAlphaSitemapContributor.php', self::contributorSource(
            namespace: 'TempScanProbe\\Application\\Services',
            class: 'ProbeAlphaSitemapContributor',
            priority: 10,
        ));
        self::write($application . '/ProbeBetaSitemapContributor.php', self::contributorSource(
            namespace: 'TempScanProbe\\Application\\Services',
            class: 'ProbeBetaSitemapContributor',
            priority: 0,
        ));
        self::write($interfaces . '/ProbeGammaSitemapContributor.php', self::contributorSource(
            namespace: 'TempScanProbe\\Interfaces\\HTTP',
            class: 'ProbeGammaSitemapContributor',
            priority: 5,
        ));

        self::write(
            $application . '/ProbePlainSitemapContributor.php',
            "<?php\n\ndeclare(strict_types = 1);\n\nnamespace TempScanProbe\\Application\\Services;\n",
        );

        self::write(
            $application . '/ProbeNoClassSitemapContributor.php',
            "<?php\n\ndeclare(strict_types = 1);\n\n// AsSitemapContributor mentioned without a declaration.\n",
        );

        self::write($application . '/ProbeGhostSitemapContributor.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempScanProbe\Application\Services;

            /*
            AsSitemapContributor
            class ProbeGhost
            */
            PHP);

        self::write($application . '/ProbeNotContributorSitemapContributor.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempScanProbe\Application\Services;

            // AsSitemapContributor
            final class ProbeNotContributorSitemapContributor
            {
            }
            PHP);

        self::write($application . '/ProbeNoAttributeSitemapContributor.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempScanProbe\Application\Services;

            use Modules\Core\Domain\Contracts\SitemapContributor;

            /** AsSitemapContributor is mentioned but not applied. */
            final class ProbeNoAttributeSitemapContributor implements SitemapContributor
            {
                public function entries(): array
                {
                    return [];
                }
            }
            PHP);

        self::write($application . '/ProbeNeedsArgumentSitemapContributor.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempScanProbe\Application\Services;

            use Modules\Core\Domain\Contracts\SitemapContributor;
            use Modules\Core\Infrastructure\Attributes\AsSitemapContributor;

            #[AsSitemapContributor]
            final class ProbeNeedsArgumentSitemapContributor implements SitemapContributor
            {
                public function __construct(private string $required)
                {
                }

                public function entries(): array
                {
                    return [];
                }
            }
            PHP);

        self::write($application . '/ProbeBrokenSitemapContributor.php', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace TempScanProbe\Application\Services;

            // AsSitemapContributor
            final class ProbeBrokenSitemapContributor
            {
                public function broken( {
            }
            PHP);
    }

    private static function contributorSource(string $namespace, string $class, int $priority): string
    {
        return <<<PHP
            <?php

            declare(strict_types = 1);

            namespace {$namespace};

            use Modules\Core\Domain\Contracts\SitemapContributor;
            use Modules\Core\Infrastructure\Attributes\AsSitemapContributor;

            #[AsSitemapContributor(priority: {$priority})]
            final class {$class} implements SitemapContributor
            {
                public function entries(): array
                {
                    return [];
                }
            }

            PHP;
    }

    private static function write(string $path, string $content): void
    {
        file_put_contents($path, $content);
    }

    private static function modulePath(): string
    {
        return APP_BASE_PATH . '/src/Modules/TempScanProbe';
    }

    private static function deleteFixture(): void
    {
        $dir = self::modulePath();

        if (is_dir($dir)) {
            ModuleInstaller::deleteTree($dir);
        }
    }
}
