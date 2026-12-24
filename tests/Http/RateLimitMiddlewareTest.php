<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Domain\Contracts\PageCacheReader;
use Modules\Core\Domain\Contracts\RateLimiter;
use Modules\Core\Domain\Contracts\SecurityEventSink;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Middleware\RateLimitMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\CapturedErrorLog;

/**
 * RateLimitMiddlewareTest: the middleware's guards and its 429 fallback.
 *
 * The limiter, cache and sink are in-file fakes so the test covers every
 * branch of the kernel middleware without an installed module. The address
 * comes from a documentation range so no real client value is involved.
 */
final class RateLimitMiddlewareTest extends TestCase
{
    #[Test]
    public function loopbackPassesWithoutAskingTheLimiterFactory(): void
    {
        $calls = 0;
        $middleware = new RateLimitMiddleware(static function () use (&$calls): object {
            $calls++;

            throw new \RuntimeException('the factory must not be called for loopback');
        });

        $response = $middleware->handle(Request::create('GET', '/docs'), $this->next());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('next', $response->getContent());
        self::assertSame(0, $calls);
    }

    #[Test]
    public function aJunkFactoryProductPassesThrough(): void
    {
        $middleware = new RateLimitMiddleware(static fn (): object => new \stdClass());

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('next', $response->getContent());
    }

    #[Test]
    public function anAllowedRequestPassesThrough(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(true);
        $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter);

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('next', $response->getContent());
    }

    #[Test]
    public function aRefusalWithoutASinkOrCacheAnswersABare429(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(false);
        $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter);

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('Too Many Requests', $response->getContent());
        self::assertSame('30', $response->getHeader('Retry-After'));
        self::assertNull($response->getHeader('X-Cache'));
    }

    #[Test]
    public function aRefusalWithACacheMissAnswersABare429(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(false);
        $cache = new RateLimitMiddlewareTestCache(null);
        $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter, $cache);

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('Too Many Requests', $response->getContent());
        self::assertSame('30', $response->getHeader('Retry-After'));
        self::assertNull($response->getHeader('X-Cache'));
        self::assertSame('cache:/docs', $cache->lastKey);
    }

    #[Test]
    public function aRefusalWithACacheHitServesTheCachedHtml(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(false);
        $cache = new RateLimitMiddlewareTestCache([
            'content'    => '<p>cached</p>',
            'statusCode' => 200,
            'headers'    => [],
        ]);
        $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter, $cache);

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('<p>cached</p>', $response->getContent());
        self::assertSame('30', $response->getHeader('Retry-After'));
        self::assertSame('HIT', $response->getHeader('X-Cache'));
    }

    #[Test]
    public function aRefusalRecordsTheTripThroughTheSink(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(false);
        $sink = new RateLimitMiddlewareTestSink();
        $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter, null, $sink);

        $response = $middleware->handle($this->remoteRequest(), $this->next());

        self::assertSame(429, $response->getStatusCode());
        self::assertSame(
            [['rate_limit:' . RateLimitMiddlewareTestLimiter::ip(), '/docs', RateLimitMiddlewareTestLimiter::ip()]],
            $sink->trips,
        );
    }

    #[Test]
    public function aThrowingSinkKeepsThe429AndLogsTheFailure(): void
    {
        $limiter = new RateLimitMiddlewareTestLimiter(false);
        $sink = new RateLimitMiddlewareTestThrowingSink();
        $log = new CapturedErrorLog();

        try {
            $middleware = new RateLimitMiddleware(static fn (): RateLimiter => $limiter, null, $sink);
            $response = $middleware->handle($this->remoteRequest(), $this->next());
            $logged = $log->contains('[rate] could not record the trip: sink down');
        } finally {
            $log->restore();
        }

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('30', $response->getHeader('Retry-After'));
        self::assertTrue($logged);
    }

    /**
     * @return callable(Request): Response
     */
    private function next(): callable
    {
        return static fn (Request $_request): Response => Response::html('next');
    }

    private function remoteRequest(): Request
    {
        return Request::create('GET', '/docs', server: ['REMOTE_ADDR' => RateLimitMiddlewareTestLimiter::ip()]);
    }
}

final class RateLimitMiddlewareTestLimiter implements RateLimiter
{
    public static function ip(): string
    {
        return '203.0.113.21';
    }

    public function __construct(private readonly bool $allowed)
    {
    }

    public function isAllowed(string $key, int $maxRequests, int $windowSeconds): bool
    {
        return $this->allowed;
    }

    public function getRetryAfter(string $key): int
    {
        return 30;
    }
}

final class RateLimitMiddlewareTestCache implements PageCacheReader
{
    public string $lastKey = '';

    /**
     * @param array{content: string, statusCode: int, headers: array<string, string>}|null $entry
     */
    public function __construct(private readonly ?array $entry)
    {
    }

    public function get(string $key): ?array
    {
        return $this->entry;
    }

    public function cacheKeyForRequest(Request $request): string
    {
        $this->lastKey = 'cache:' . $request->getPathInfo();

        return $this->lastKey;
    }
}

final class RateLimitMiddlewareTestSink implements SecurityEventSink
{
    /** @var list<array{string, string, string}> */
    public array $trips = [];

    public function authorizationDenied(
        string $path,
        string $required,
        string $userId,
        array $roles,
        string $ip,
    ): void {
    }

    public function rateLimitTripped(string $key, string $scope, string $ip): void
    {
        $this->trips[] = [$key, $scope, $ip];
    }
}

final class RateLimitMiddlewareTestThrowingSink implements SecurityEventSink
{
    public function authorizationDenied(
        string $path,
        string $required,
        string $userId,
        array $roles,
        string $ip,
    ): void {
        throw new \RuntimeException('sink down');
    }

    public function rateLimitTripped(string $key, string $scope, string $ip): void
    {
        throw new \RuntimeException('sink down');
    }
}
