<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppEnvironment;

/**
 * RequestClientIpTest: forwarded headers are honoured only from a trusted proxy.
 *
 * A client can send any X-Forwarded-For or X-Real-IP header. The request
 * returns such a value only when the direct peer is listed in
 * TRUSTED_PROXIES, and otherwise fails closed to REMOTE_ADDR. The tests set
 * the variable themselves so the result does not depend on a local .env.
 */
final class RequestClientIpTest extends TestCase
{
    protected function tearDown(): void
    {
        AppEnvironment::restore();

        parent::tearDown();
    }

    #[Test]
    public function forwardedHeadersAreIgnoredWithoutTrustedProxies(): void
    {
        AppEnvironment::without('TRUSTED_PROXIES');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '198.51.100.10'],
            headers: ['x-forwarded-for' => '203.0.113.23', 'x-real-ip' => '203.0.113.23'],
        );

        self::assertSame('198.51.100.10', $request->getClientIp());
    }

    #[Test]
    public function aTrustedProxyResolvesTheClientFromTheForwardedChain(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.1, , 10.0.0.2');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '10.0.0.2'],
            headers: ['x-forwarded-for' => '203.0.113.23, 10.0.0.1'],
        );

        self::assertSame('203.0.113.23', $request->getClientIp());
    }

    #[Test]
    public function aPeerOutsideTheTrustedListIsReturnedAsIs(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.1');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '198.51.100.10'],
            headers: ['x-forwarded-for' => '203.0.113.23'],
        );

        self::assertSame('198.51.100.10', $request->getClientIp());
    }

    #[Test]
    public function aCidrEntryTrustsTheSubnetItNames(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/8');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '10.20.30.40'],
            headers: ['x-forwarded-for' => '198.51.100.7'],
        );

        self::assertSame('198.51.100.7', $request->getClientIp());
    }

    #[Test]
    public function aMalformedCidrEntryTrustsNothing(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/not-a-prefix');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '10.0.0.1'],
            headers: ['x-forwarded-for' => '203.0.113.23'],
        );

        self::assertSame('10.0.0.1', $request->getClientIp());
    }
}
