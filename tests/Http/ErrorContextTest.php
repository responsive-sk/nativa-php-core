<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Application\Services\View\ViewRenderer;
use Modules\Core\Infrastructure\Env;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Paths\AppPaths;
use Modules\Core\Interfaces\HTTP\Actions\RobotsAction;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\ErrorPageRenderer;
use Modules\Core\Interfaces\HTTP\Kernel;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Core\Kernel\Contracts\ContextualError;
use Modules\Core\Kernel\Contracts\KernelException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ErrorContextTest — a kernel failure says what failed and what to try.
 *
 * `KernelException` implements `ContextualError`, so the kernel's own
 * failures carry context facts and one suggestion. `ErrorPageRenderer::
 * diagnostic()` renders the message, the context and the suggestion; a debug
 * page shows them and a production page keeps its generic detail while the
 * kernel log line carries the diagnostic.
 */
final class ErrorContextTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $previousEnv = [];

    /** @var array<string, mixed> */
    private array $previousServer = [];

    private string|false $previousProcessValue = false;

    protected function setUp(): void
    {
        $this->previousEnv = $_ENV;
        $this->previousServer = $_SERVER;
        $this->previousProcessValue = getenv('APP_DEBUG');
    }

    protected function tearDown(): void
    {
        $_ENV = $this->previousEnv;
        $_SERVER = $this->previousServer;

        if (false === $this->previousProcessValue) {
            putenv('APP_DEBUG');
        } else {
            putenv('APP_DEBUG=' . $this->previousProcessValue);
        }

        Env::reset();
    }

    #[Test]
    public function aKernelExceptionCarriesItsContextAndSuggestion(): void
    {
        $exception = new KernelException('The route did not resolve.', ['path' => '/a/b', 'attempt' => 2], 'Declare the route.');

        self::assertInstanceOf(ContextualError::class, $exception);
        self::assertInstanceOf(\RuntimeException::class, $exception);
        self::assertSame(['path' => '/a/b', 'attempt' => 2], $exception->context());
        self::assertSame('Declare the route.', $exception->suggestion());
    }

    #[Test]
    public function diagnosticRendersTheThreeParts(): void
    {
        $exception = new KernelException('The route did not resolve.', ['path' => '/a/b', 'retry' => false], 'Declare the route.');

        $text = ErrorPageRenderer::diagnostic($exception);

        self::assertStringContainsString('The route did not resolve.', $text);
        self::assertStringContainsString('path: /a/b', $text);
        self::assertStringContainsString('retry: false', $text);
        self::assertStringContainsString('What to try: Declare the route.', $text);
    }

    #[Test]
    public function diagnosticAddsTheTraceOnlyWhenAsked(): void
    {
        $exception = new KernelException('The route did not resolve.');

        self::assertStringNotContainsString('#0', ErrorPageRenderer::diagnostic($exception));

        $trace = $exception->getTraceAsString();

        if ('' === $trace) {
            self::fail('a thrown exception must carry a stack trace');
        }

        self::assertStringEndsWith($trace, ErrorPageRenderer::diagnostic($exception, true));
    }

    #[Test]
    public function aPlainThrowableRendersAsItsMessageOnly(): void
    {
        self::assertSame('plain failure', ErrorPageRenderer::diagnostic(new \RuntimeException('plain failure')));
    }

    #[Test]
    public function routerUnknownNameIsAContextualError(): void
    {
        try {
            new Router([], discover: false)->url('a.missing.name');
            self::fail('url() must throw for an unknown route name');
        } catch (KernelException $exception) {
            self::assertSame('Unknown route name: a.missing.name', $exception->getMessage());
            self::assertSame(['name' => 'a.missing.name'], $exception->context());
            self::assertNotNull($exception->suggestion());
            self::assertStringContainsString('hasRouteName()', $exception->suggestion());
        }
    }

    #[Test]
    public function duplicateRouteIsAContextualError(): void
    {
        $router = new Router([], discover: false);
        $router->register(new Route('/a/b', 'GET', null), Router::class);

        try {
            $router->register(new Route('/a/b', 'GET', null), Request::class);
            self::fail('register() must throw for a duplicate route');
        } catch (KernelException $exception) {
            self::assertSame('Duplicate route GET /a/b: ' . Router::class . ' and ' . Request::class . ' both declare it.', $exception->getMessage());
            self::assertSame(
                ['method' => 'GET', 'path' => '/a/b', 'action' => Request::class, 'claimed' => Router::class],
                $exception->context(),
            );
            self::assertNotNull($exception->suggestion());
        }
    }

    #[Test]
    public function theDebugPageShowsContextAndSuggestion(): void
    {
        $this->setDebug(true);

        $kernel = new Kernel($this->probeRouter(), false);
        $response = $kernel->handle(Request::create('GET', '/probe'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('has no missingHandler() method', $response->getContent());
        self::assertStringContainsString('handler: missingHandler', $response->getContent());
        self::assertStringContainsString('What to try: Add the method to the action', $response->getContent());
    }

    #[Test]
    public function theProductionPageKeepsTheGenericDetail(): void
    {
        $this->setDebug(false);

        $kernel = new Kernel($this->probeRouter(), false);
        $response = $kernel->handle(Request::create('GET', '/probe'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('An unexpected error occurred.', $response->getContent());
        self::assertStringNotContainsString('missingHandler', $response->getContent());
        self::assertStringNotContainsString('What to try', $response->getContent());
    }

    #[Test]
    public function aMissingTemplateIsAContextualError(): void
    {
        try {
            ViewRenderer::render('Templates/missing-probe.phtml');
            self::fail('render() must throw for a missing template');
        } catch (KernelException $exception) {
            self::assertSame('Template not found: Templates/missing-probe.phtml', $exception->getMessage());
            self::assertSame(['template' => 'Templates/missing-probe.phtml'], $exception->context());
            self::assertNotNull($exception->suggestion());
        }
    }

    #[Test]
    public function anUncreatableDirectoryIsAContextualError(): void
    {
        $file = sys_get_temp_dir() . '/nativa-path-probe-' . bin2hex(random_bytes(6));
        file_put_contents($file, 'x');
        $child = $file . '/child';

        try {
            AppPaths::instance()->ensureDir($child);
            self::fail('ensureDir() must throw when the parent is a file');
        } catch (KernelException $exception) {
            self::assertSame('Cannot create directory: ' . $child, $exception->getMessage());
            self::assertSame(['path' => $child], $exception->context());
            self::assertNotNull($exception->suggestion());
        } finally {
            @unlink($file);
        }
    }

    private function probeRouter(): Router
    {
        return Router::fromEntries([], [[
            'path'          => '/probe',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'missingHandler',
            'action'        => RobotsAction::class,
        ]]);
    }

    private function setDebug(bool $debug): void
    {
        $_ENV['APP_DEBUG'] = $debug ? 'true' : 'false';
        $_SERVER['APP_DEBUG'] = $debug ? 'true' : 'false';
        putenv('APP_DEBUG=' . ($debug ? 'true' : 'false'));
        Env::reset();
    }
}
