<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Kernel;
use Modules\Core\Interfaces\HTTP\Router;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppEnvironment;
use Tests\Support\Fakes\KernelSessionName;

/**
 * KernelCoverageTest: the kernel dispatch outcomes left out of the happy path.
 *
 * Manual middleware mode keeps the pipeline to security headers and the route
 * dispatch, so every case asserts the rendered response directly. The session
 * cases control their own session state and restore the ini and cookie state
 * in tearDown().
 */
final class KernelCoverageTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $cookie = [];

    private string|false $previousLifetime = false;

    private bool $sessionTouched = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cookie = $_COOKIE;
        $this->previousLifetime = ini_get('session.cookie_lifetime');
    }

    protected function tearDown(): void
    {
        if ($this->sessionTouched && PHP_SESSION_ACTIVE === session_status()) {
            session_destroy();
        }

        $_COOKIE = $this->cookie;

        if (false !== $this->previousLifetime && PHP_SESSION_NONE === session_status()) {
            // @mago-expect lint:no-ini-set
            ini_set('session.cookie_lifetime', (string) $this->previousLifetime);
        }

        AppEnvironment::restore();

        parent::tearDown();
    }

    #[Test]
    public function aMethodMismatchRenders405WithAllow(): void
    {
        $router = Router::fromEntries([], [[
            'path'          => '/submit',
            'method'        => 'POST',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => KernelCoveragePostAction::class,
        ]]);

        $response = (new Kernel($router, false))->handle(Request::create('GET', '/submit'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeader('Allow'));
        self::assertStringContainsString('Method Not Allowed', $response->getContent());
    }

    #[Test]
    public function aScalarResultBecomesHtml(): void
    {
        $router = Router::fromEntries([], [[
            'path'          => '/scalar',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => KernelCoverageScalarAction::class,
        ]]);

        $response = (new Kernel($router, false))->handle(Request::create('GET', '/scalar'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('scalar-body', $response->getContent());
        self::assertSame('text/html; charset=UTF-8', $response->getHeader('Content-Type'));
    }

    #[Test]
    public function aZeroArgumentConstructorActionStillRuns(): void
    {
        $router = Router::fromEntries([], [[
            'path'          => '/constructed',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => KernelCoverageNoArgsConstructorAction::class,
        ]]);

        $response = (new Kernel($router, false))->handle(Request::create('GET', '/constructed'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('constructed-body', $response->getContent());
    }

    #[Test]
    public function anUnsupportedResultBecomesAContextual500(): void
    {
        AppEnvironment::set('APP_DEBUG', 'true');

        $router = Router::fromEntries([], [[
            'path'          => '/unsupported',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => KernelCoverageNullAction::class,
        ]]);

        $response = (new Kernel($router, false))->handle(Request::create('GET', '/unsupported'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('Action handler returned an unsupported type: null', $response->getContent());
    }

    #[Test]
    public function aMissingConstructorDependencyBecomesAContextual500(): void
    {
        AppEnvironment::set('APP_DEBUG', 'true');

        $router = Router::fromEntries([], [[
            'path'          => '/needs',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => KernelCoverageNeedsDependencyAction::class,
        ]]);

        $response = (new Kernel($router, false))->handle(Request::create('GET', '/needs'));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('needs a DateTimeImmutable the Kernel cannot supply', $response->getContent());
    }

    #[Test]
    public function anActiveSessionCookieCarriesAnExpiryWhenTheLifetimeIsPositive(): void
    {
        $name = $this->freshSessionName();
        // @mago-expect lint:no-ini-set
        ini_set('session.cookie_lifetime', '3600');

        $response = (new Kernel($this->sessionRouter(KernelCoverageSessionAction::class), false))
            ->handle(Request::create('GET', '/session'));

        self::assertSame(200, $response->getStatusCode());

        $cookie = $response->getCookie($name);

        self::assertNotNull($cookie);
        self::assertNotSame('', $cookie['value']);
        self::assertSame(session_id(), $cookie['value']);

        $options = $cookie['options'];

        self::assertArrayHasKey('expires', $options);
        $expires = $options['expires'] ?? null;

        self::assertNotNull($expires);
        self::assertGreaterThan(time(), $expires);
        self::assertLessThanOrEqual(time() + 3600, $expires);
    }

    #[Test]
    public function aDestroyedSessionClearsTheCookieTheBrowserSent(): void
    {
        $name = $this->freshSessionName();
        // @mago-expect lint:no-ini-set
        ini_set('session.cookie_lifetime', '0');

        session_start();
        $_SESSION = ['probe' => 'value'];
        session_destroy();

        self::assertSame('', session_id());
        self::assertNotSame(PHP_SESSION_ACTIVE, session_status());

        $_COOKIE[$name] = 'old-session-id';

        $response = (new Kernel($this->sessionRouter(KernelCoverageIdleAction::class), false))
            ->handle(Request::create('GET', '/session'));

        $cookie = $response->getCookie($name);

        self::assertNotNull($cookie);
        self::assertSame('', $cookie['value']);

        $options = $cookie['options'];

        self::assertArrayHasKey('expires', $options);
        $expires = $options['expires'] ?? null;

        self::assertNotNull($expires);
        self::assertLessThan(time(), $expires);
    }

    #[Test]
    public function aGivenErrorRendererRendersFailures(): void
    {
        $response = (new Kernel(Router::fromEntries([], []), false, new KernelCoverageCustomRenderer()))
            ->handle(Request::create('GET', '/missing'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('custom:404:/missing', $response->getContent());
    }

    #[Test]
    public function aMissingSessionNameLeavesTheResponseWithoutACookie(): void
    {
        $router = $this->sessionRouter(KernelCoverageIdleAction::class);
        $response = KernelSessionName::with(
            static fn (): false => false,
            static fn (): Response => (new Kernel($router, false))
                ->handle(Request::create('GET', '/session')),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $response->getCookies());
    }

    private function freshSessionName(): string
    {
        $this->sessionTouched = true;

        if (PHP_SESSION_ACTIVE === session_status()) {
            session_destroy();
        }

        $name = session_name();

        if (!is_string($name)) {
            self::fail('session_name() returned no name');
        }

        return $name;
    }

    /**
     * @param class-string $action
     */
    private function sessionRouter(string $action): Router
    {
        return Router::fromEntries([], [[
            'path'          => '/session',
            'method'        => 'GET',
            'name'          => null,
            'handlerMethod' => 'handle',
            'action'        => $action,
        ]]);
    }
}

final class KernelCoverageCustomRenderer implements \Modules\Core\Kernel\Contracts\ErrorRendererInterface
{
    public function renderError(int $status, string $title, string $detail, ?string $path = null): Response
    {
        return Response::html('custom:' . $status . ':' . ($path ?? ''), $status);
    }
}

final class KernelCoveragePostAction
{
    public function handle(Request $_request): Response
    {
        return Response::html('posted');
    }
}

final class KernelCoverageScalarAction
{
    public function handle(Request $_request): string
    {
        return 'scalar-body';
    }
}

final class KernelCoverageNoArgsConstructorAction
{
    public function __construct()
    {
    }

    public function handle(Request $_request): string
    {
        return 'constructed-body';
    }
}

final class KernelCoverageNullAction
{
    public function handle(Request $_request): mixed
    {
        return null;
    }
}

final class KernelCoverageNeedsDependencyAction
{
    public function __construct(private readonly \DateTimeImmutable $when)
    {
    }

    public function handle(Request $_request): Response
    {
        return Response::html($this->when->format('Y'));
    }
}

final class KernelCoverageSessionAction
{
    public function handle(Request $_request): Response
    {
        if (PHP_SESSION_NONE === session_status()) {
            session_start();
        }

        return Response::html('started');
    }
}

final class KernelCoverageIdleAction
{
    public function handle(Request $_request): Response
    {
        return Response::html('idle');
    }
}
