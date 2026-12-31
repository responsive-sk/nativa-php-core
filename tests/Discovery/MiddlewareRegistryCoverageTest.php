<?php

declare(strict_types = 1);

namespace Tests\Discovery;

use Modules\Core\Interfaces\HTTP\Middleware\MiddlewareRegistry;
use Modules\Tooling\ModuleInstaller;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Tests\Support\Fakes\CapturedErrorLog;
use Tests\Support\Fakes\CoreGlob;

/**
 * MiddlewareRegistryCoverageTest — the discovery and prime guards around the
 * middleware pipeline.
 *
 * A middleware that silently does not join the pipeline is a security surface
 * that looks present and is not. These cases pin the skip paths that keep the
 * scan honest and the prime path that must survive a stale cached class list.
 */
final class MiddlewareRegistryCoverageTest extends TestCase
{
    private string $probeRoot = '';

    protected function setUp(): void
    {
        MiddlewareRegistry::reset();
    }

    protected function tearDown(): void
    {
        if ('' !== $this->probeRoot && is_dir($this->probeRoot)) {
            ModuleInstaller::deleteTree($this->probeRoot);
        }

        $this->probeRoot = '';
        MiddlewareRegistry::reset();

        parent::tearDown();
    }

    #[Test]
    public function middlewareOutsideTheAutoloaderIsLoadedFromItsFile(): void
    {
        self::writeProbe('ProbeRequireMiddleware', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace ProbeMwAlias\Middleware;

            use Modules\Core\Infrastructure\Attributes\AsMiddleware;
            use Modules\Core\Infrastructure\Http\Request;
            use Modules\Core\Infrastructure\Http\Response;
            use Modules\Core\Interfaces\HTTP\Middleware\MiddlewareInterface;

            #[AsMiddleware(priority: 7)]
            final class ProbeRequireMiddleware implements MiddlewareInterface
            {
                public function handle(Request $request, callable $next): Response
                {
                    return Response::html('probe');
                }
            }
            PHP);

        $classes = MiddlewareRegistry::discoveredClasses();

        self::assertContains('ProbeMwAlias\\Middleware\\ProbeRequireMiddleware', $classes);
    }

    #[Test]
    public function aClassDeclarationThatNeverRunsIsSkipped(): void
    {
        $before = MiddlewareRegistry::discoveredClasses();

        self::writeProbe('ProbeGhostMiddleware', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace ProbeMwGhost\Middleware;

            use Modules\Core\Infrastructure\Attributes\AsMiddleware;
            use Modules\Core\Infrastructure\Http\Request;
            use Modules\Core\Infrastructure\Http\Response;
            use Modules\Core\Interfaces\HTTP\Middleware\MiddlewareInterface;

            if (false) {
                #[AsMiddleware]
                final class ProbeGhostMiddleware implements MiddlewareInterface
                {
                    public function handle(Request $request, callable $next): Response
                    {
                        return Response::html('probe');
                    }
                }
            }
            PHP);

        self::assertSame($before, MiddlewareRegistry::discoveredClasses());
    }

    #[Test]
    public function middlewareWithoutTheAttributeIsSkipped(): void
    {
        $before = MiddlewareRegistry::discoveredClasses();

        self::writeProbe('ProbeNoAttributeMiddleware', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace Modules\TempMiddlewareProbe\Interfaces\HTTP\Middleware;

            use Modules\Core\Infrastructure\Http\Request;
            use Modules\Core\Infrastructure\Http\Response;
            use Modules\Core\Interfaces\HTTP\Middleware\MiddlewareInterface;

            /** AsMiddleware is mentioned here without being applied. */
            final class ProbeNoAttributeMiddleware implements MiddlewareInterface
            {
                public function handle(Request $request, callable $next): Response
                {
                    return Response::html('probe');
                }
            }
            PHP);

        self::assertSame($before, MiddlewareRegistry::discoveredClasses());
    }

    #[Test]
    public function middlewareWhoseConstructorNeedsArgumentsIsSkipped(): void
    {
        $before = MiddlewareRegistry::discoveredClasses();

        self::writeProbe('ProbeNeedsArgumentMiddleware', <<<'PHP'
            <?php

            declare(strict_types = 1);

            namespace Modules\TempMiddlewareProbe\Interfaces\HTTP\Middleware;

            use Modules\Core\Infrastructure\Attributes\AsMiddleware;
            use Modules\Core\Infrastructure\Http\Request;
            use Modules\Core\Infrastructure\Http\Response;
            use Modules\Core\Interfaces\HTTP\Middleware\MiddlewareInterface;

            #[AsMiddleware]
            final class ProbeNeedsArgumentMiddleware implements MiddlewareInterface
            {
                public function __construct(private string $required)
                {
                }

                public function handle(Request $request, callable $next): Response
                {
                    return Response::html('probe');
                }
            }
            PHP);

        self::assertSame($before, MiddlewareRegistry::discoveredClasses());
    }

    #[Test]
    public function primeLogsAndSkipsAClassThatCannotConstruct(): void
    {
        $log = new CapturedErrorLog();

        try {
            MiddlewareRegistry::prime([ReflectionClass::class]);
            $middleware = MiddlewareRegistry::all();
            $messages = $log->messages();
        } finally {
            $log->restore();
        }

        self::assertSame([], $middleware);
        self::assertStringContainsString(
            '[middleware] skipping ReflectionClass:',
            implode("\n", $messages),
        );
    }

    #[Test]
    public function primeSkipsAClassThatIsNotMiddleware(): void
    {
        MiddlewareRegistry::prime([stdClass::class]);

        self::assertSame([], MiddlewareRegistry::all());
    }

    #[Test]
    public function failedGlobsReturnNoMiddlewareClasses(): void
    {
        $innerFailure = CoreGlob::with(
            static fn (string $pattern, int $_flags = 0): array|false => str_ends_with($pattern, '/*/Interfaces/HTTP/Middleware')
                ? [APP_BASE_PATH . '/src/Modules/Core/Interfaces/HTTP/Middleware']
                : false,
            static fn (): array => MiddlewareRegistry::discoveredClasses(),
        );
        $outerFailure = CoreGlob::with(
            static fn (string $_pattern, int $_flags = 0): false => false,
            static fn (): array => MiddlewareRegistry::discoveredClasses(),
        );

        self::assertSame([], $innerFailure);
        self::assertSame([], $outerFailure);
    }

    private function writeProbe(string $file, string $source): void
    {
        $dir = APP_BASE_PATH . '/src/Modules/TempMiddlewareProbe/Interfaces/HTTP/Middleware';
        $this->probeRoot = APP_BASE_PATH . '/src/Modules/TempMiddlewareProbe';

        if (!is_dir($dir) && !mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create middleware probe dir: ' . $dir);
        }

        file_put_contents($dir . '/' . $file . '.php', $source . "\n");
    }
}
