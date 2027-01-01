<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Middleware\SecurityHeadersMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppEnvironment;

/**
 * SecurityHeadersMiddlewareTest: the CSP header is one fixed directive list
 * with the per-request nonce substituted, the HTML placeholder is replaced
 * with that same nonce, and non-HTML bodies pass through untouched.
 */
final class SecurityHeadersMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        AppEnvironment::restore();

        parent::tearDown();
    }

    #[Test]
    public function theCspTemplateSubstitutesTheNonceInTheHeaderAndBody(): void
    {
        AppEnvironment::without('APP_ENV');

        $middleware = new SecurityHeadersMiddleware();
        $response = $middleware->handle(
            Request::create('GET', '/', headers: ['accept' => 'text/html']),
            static fn (): Response => Response::html('<p>' . SecurityHeadersMiddleware::NONCE_PLACEHOLDER . '</p>'),
        );

        self::assertSame(1, preg_match('#<p>([0-9a-f]{32})</p>#', $response->getContent(), $matches));
        $nonce = (string) ($matches[1] ?? '');
        self::assertNotSame('', $nonce);

        self::assertSame(
            "default-src 'self'; "
            . "script-src 'self' 'nonce-{$nonce}'; "
            . "style-src 'self' 'nonce-{$nonce}'; "
            . "style-src-elem 'self' 'unsafe-inline'; "
            . "style-src-attr 'unsafe-inline'; "
            . "img-src 'self' data: blob: https://res.cloudinary.com; "
            . "font-src 'self'; "
            . "connect-src 'self'; "
            . "frame-src 'none'; "
            . "object-src 'none'; "
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "frame-ancestors 'none'",
            $response->getHeader('Content-Security-Policy'),
        );
        self::assertSame('nosniff', $response->getHeader('X-Content-Type-Options'));
        self::assertSame('DENY', $response->getHeader('X-Frame-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->getHeader('Referrer-Policy'));
        self::assertSame('camera=(), microphone=(), geolocation=()', $response->getHeader('Permissions-Policy'));
        self::assertNull($response->getHeader('Strict-Transport-Security'));
    }

    #[Test]
    public function aNonHtmlBodyIsNotRewrittenAndProductionAddsHsts(): void
    {
        AppEnvironment::set('APP_ENV', 'production');

        $response = (new SecurityHeadersMiddleware())->handle(
            Request::create('GET', '/api/ping'),
            static fn (): Response => Response::json(['pong' => true]),
        );

        self::assertSame('{"pong":true}', $response->getContent());
        self::assertStringContainsString("'nonce-", (string) $response->getHeader('Content-Security-Policy'));
        self::assertSame(
            'max-age=31536000; includeSubDomains; preload',
            $response->getHeader('Strict-Transport-Security'),
        );
    }
}
