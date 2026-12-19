<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\Router;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RouteConflictTest — a duplicate method and path fails the boot.
 *
 * Router registers routes in scan order, and at equal specificity the first
 * entry wins. Two actions declaring the same method and path therefore made
 * one of them unreachable without a word. An exact duplicate is now refused;
 * a literal path beside a pattern is not a duplicate and keeps its precedence.
 *
 * The paths are neutral for the same reason RoutePrecedenceTest uses neutral
 * paths: the test pins the rule, not a copy of two real routes.
 */
final class RouteConflictTest extends TestCase
{
    #[Test]
    public function aDuplicateMethodAndPathThrowsAtRegistration(): void
    {
        $router = new Router([], discover: false);
        $router->register(new Route('/a/b', 'GET', null), Router::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Duplicate route GET /a/b');

        $router->register(new Route('/a/b', 'GET', null), Request::class);
    }

    #[Test]
    public function anOverlappingMethodListThrows(): void
    {
        $router = new Router([], discover: false);
        $router->register(new Route('/a/b', 'GET|POST', null), Router::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Duplicate route POST /a/b');

        $router->register(new Route('/a/b', 'POST', null), Request::class);
    }

    #[Test]
    public function theSamePathWithDifferentMethodsIsAllowed(): void
    {
        $router = new Router([], discover: false);
        $router->register(new Route('/a/b', 'GET', null), Router::class);
        $router->register(new Route('/a/b', 'POST', null), Request::class);

        $get = $router->match(Request::create('GET', '/a/b'));
        $post = $router->match(Request::create('POST', '/a/b'));

        self::assertNotNull($get);
        self::assertSame(Router::class, $get['action']);
        self::assertNotNull($post);
        self::assertSame(Request::class, $post['action']);
    }

    #[Test]
    public function aPatternAndALiteralPathAreNotADuplicate(): void
    {
        $router = new Router([], discover: false);
        $router->register(new Route('/a/{id}', 'GET', null), Request::class);
        $router->register(new Route('/a/b', 'GET', null), Router::class);

        $literal = $router->match(Request::create('GET', '/a/b'));
        $pattern = $router->match(Request::create('GET', '/a/7'));

        self::assertNotNull($literal);
        self::assertSame(Router::class, $literal['action']);
        self::assertNotNull($pattern);
        self::assertSame(Request::class, $pattern['action']);
        self::assertSame(['id' => '7'], $pattern['params']);
    }

    #[Test]
    public function cacheHydrationRefusesADuplicateMethodAndPath(): void
    {
        $entries = [
            ['path' => '/a/b', 'method' => 'GET', 'name' => null, 'handlerMethod' => null, 'action' => Router::class],
            ['path' => '/a/b', 'method' => 'GET', 'name' => null, 'handlerMethod' => null, 'action' => Request::class],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Duplicate route GET /a/b');

        Router::fromEntries([], $entries);
    }
}
