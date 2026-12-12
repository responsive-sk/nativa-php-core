<?php

declare(strict_types = 1);

namespace Modules\Setup\Tests;

// The fixture is a trait beside these cases, and a module's tests are loaded
// file by file rather than through the autoloader, so it is required here.
require_once __DIR__ . '/SetupTestTree.php';

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Setup\Interfaces\HTTP\Actions\SetupAction;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SetupActionTest — the three routes, their guard and the session-carried step.
 *
 * The step is the case worth reading twice: SQLite writes no `database.json`,
 * so a wizard that asked the file which step to render would send an operator
 * who chose SQLite back to the engine form forever. The session carries the
 * choice, and the test deletes it to prove the fallback is the engine step.
 *
 * The token case calls the action directly, without the middleware, because
 * that is the caller the action's own `verify()` exists for.
 */
final class SetupActionTest extends TestCase
{
    use SetupTestTree;

    protected function setUp(): void
    {
        $this->setUpTree();
    }

    protected function tearDown(): void
    {
        $this->tearDownTree();
    }

    #[Test]
    public function theSqliteChoiceSurvivesTheRedirect(): void
    {
        $engine = $this->action();

        $response = $engine->engine($this->request('POST', '/setup/engine', $this->engineBody()));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/setup?step=account', $response->getHeader('Location'));
        self::assertFileDoesNotExist($this->configPath(), 'SQLite keeps the kernel default.');

        $account = $this->action()->handle($this->request('GET', '/setup'));

        self::assertSame(200, $account->getStatusCode());
        self::assertStringContainsString('Claim this site', $account->getContent());
        self::assertSame('no-store', $account->getHeader('Cache-Control'));

        $_SESSION = [];

        $back = $this->action()->handle($this->request('GET', '/setup'));

        self::assertStringContainsString(
            'Set up this site',
            $back->getContent(),
            'a request without the session choice renders the engine step.',
        );
    }

    #[Test]
    public function aPostWithoutATokenWritesNothing(): void
    {
        $action = $this->action();

        $engine = $action->engine($this->request('POST', '/setup/engine', ['engine' => 'sqlite']));
        $account = $action->account($this->request('POST', '/setup/account', $this->accountBody(['_token' => ''])));

        self::assertSame(403, $engine->getStatusCode());
        self::assertSame(403, $account->getStatusCode());
        self::assertFileDoesNotExist($this->configPath());
        self::assertFileDoesNotExist($this->lockPath());
        self::assertSame(0, $this->userCount());
    }

    #[Test]
    public function theThreeRoutesAreClassAttributes(): void
    {
        // The router reads the CLASS attributes; a method attribute compiles
        // and then answers 404 without a failing route. Measured on an exported
        // sample on 2026-12-12: /setup answered 404 while the methods carried
        // the attributes and this class carried none.
        $routes = array_map(
            static fn (\ReflectionAttribute $attribute): Route => $attribute->newInstance(),
            (new \ReflectionClass(SetupAction::class))->getAttributes(Route::class),
        );

        self::assertCount(3, $routes);
        self::assertSame(['/setup', '/setup/engine', '/setup/account'], array_map(
            static fn (Route $route): string => $route->path,
            $routes,
        ));
        self::assertSame(['GET', 'POST', 'POST'], array_map(
            static fn (Route $route): string => $route->method,
            $routes,
        ));
        self::assertSame([null, 'engine', 'account'], array_map(
            static fn (Route $route): ?string => $route->handlerMethod,
            $routes,
        ));
    }

    #[Test]
    public function aTreeWithoutTheUsersSliceAnswers404(): void
    {
        // The guard asks `class_exists()`, and no test can unload a slice from
        // its own process, so the answer comes from a child with its own
        // autoloader. Both runs use the same script and the same empty tree;
        // the only difference is whether `Modules\Users` may load.
        $fixture = __DIR__ . '/fixtures/absent-users.php';

        $withSlice = $this->runFixture($fixture, true);
        $withoutSlice = $this->runFixture($fixture, false);

        self::assertTrue($withSlice['slice'], 'Users is installed here; the child only refuses to load it.');
        self::assertTrue($withSlice['provisioner']);
        self::assertSame(200, $withSlice['status'], 'the control: the same script serves the form when the slice loads.');

        self::assertFalse($withoutSlice['provisioner'], 'the child refused the one class the guard asks for.');
        self::assertSame(
            404,
            $withoutSlice['status'],
            'a wizard that cannot create an account answers 404, not 500.',
        );
    }

    #[Test]
    public function pagesDoesNotSwallowTheWizard(): void
    {
        $router = Router::fromEntries([], []);

        // Both routes registered by hand, so this is about the passes and not
        // about discovery: the wizard's static path first, then the Pages
        // catch-all exactly as its class attribute carries it.
        $router->register(new Route(path: '/setup', method: 'GET', name: 'setup.index'), SetupAction::class);
        // FQ inline on purpose: naming Pages through a `use` line would put it
        // in the module's dependency closure, and the wizard does not need it.
        $router->register(
            new Route(path: '/{slug}', method: 'GET'),
            \Modules\Pages\Interfaces\HTTP\Actions\PageViewAction::class,
        );

        $match = $router->match(Request::create('GET', '/setup'));

        self::assertNotNull($match, 'the wizard has to be reachable on a tree with Pages installed.');
        self::assertSame(SetupAction::class, $match['action']);
        self::assertSame('/setup', $match['route']->path);
    }

    /**
     * @return array{status: int, provisioner: bool, slice: bool}
     */
    private function runFixture(string $fixture, bool $allowUsers): array
    {
        $command = sprintf(
            'SETUP_ALLOW_USERS=%s %s %s 2>&1',
            $allowUsers ? '1' : '0',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($fixture),
        );

        $output = [];
        $exit = 0;
        exec($command, $output, $exit);

        $text = implode("\n", $output);

        self::assertSame(0, $exit, 'the child exits cleanly: ' . $text);

        $lines = array_values(array_filter(
            array_map(trim(...), $output),
            static fn (string $line): bool => '' !== $line,
        ));

        $decoded = json_decode((string) end($lines), true);

        self::assertIsArray($decoded, 'the child prints one JSON object last: ' . $text);

        return [
            'status'      => (int) $decoded['status'],
            'provisioner' => (bool) $decoded['provisioner'],
            'slice'       => (bool) $decoded['slice'],
        ];
    }
}
