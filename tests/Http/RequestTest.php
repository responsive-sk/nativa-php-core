<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AppEnvironment;

/**
 * RequestTest: the request object reads the HTTP request faithfully.
 *
 * The paths are the ones the kernel takes on every request: the superglobal
 * constructor, the typed accessors, the trusted-host guard on absolute URLs
 * and same-origin checks, and the trusted-proxy resolver for the client IP.
 * The tests set the environment and the superglobals themselves, then restore
 * both in tearDown() so the suite keeps its own process state.
 */
final class RequestTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server = [];

    /** @var array<string, mixed> */
    private array $get = [];

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var array<string, mixed> */
    private array $cookie = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = $_SERVER;
        $this->get = $_GET;
        $this->post = $_POST;
        $this->cookie = $_COOKIE;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = $this->get;
        $_POST = $this->post;
        $_COOKIE = $this->cookie;

        AppEnvironment::restore();

        parent::tearDown();
    }

    #[Test]
    public function createFromGlobalsReadsMethodPathHeadersQueryAndBody(): void
    {
        $_SERVER = [
            'REQUEST_METHOD' => 'post',
            'REQUEST_URI'    => '/a%20b?q=1',
            'HTTP_X_PROBE'   => 'yes',
            'HTTP_X_NUMBER'  => 7,
            'CONTENT_TYPE'   => 'application/x-www-form-urlencoded',
            'CONTENT_LENGTH' => '12',
        ];
        $_GET = ['q' => '1'];
        $_POST = ['name' => 'value'];

        $request = Request::createFromGlobals();

        self::assertSame('POST', $request->getMethod());
        self::assertSame('/a b', $request->getPathInfo());
        self::assertSame(['q' => '1'], $request->getQueryParams());
        self::assertSame(['name' => 'value'], $request->getBodyParams());
        self::assertSame(
            [
                'x-probe'      => 'yes',
                'x-number'     => '',
                'content-type' => 'application/x-www-form-urlencoded',
                'content-length' => '12',
            ],
            $request->getHeaders(),
        );
        self::assertSame('yes', $request->header('X-Probe'));

        $_SERVER['HTTP_X_LATE'] = 'late';

        self::assertNull($request->header('X-Late'));
        self::assertArrayNotHasKey('x-late', $request->getHeaders());
    }

    #[Test]
    public function createFromGlobalsFallsBackWhenSuperglobalValuesAreNotStrings(): void
    {
        $_SERVER = ['REQUEST_METHOD' => 42, 'REQUEST_URI' => 42];
        $_GET = [];
        $_POST = [];

        $request = Request::createFromGlobals();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/', $request->getPathInfo());

        $_SERVER = ['REQUEST_URI' => 'http://example.test'];

        self::assertSame('/', Request::createFromGlobals()->getPathInfo());
    }

    #[Test]
    public function accessorsReadAndWriteTheRequestState(): void
    {
        $request = Request::create(
            'get',
            '/start',
            ['q' => 'value', 'arr' => ['x']],
            ['name' => 'n', 'list' => ['a']],
            [],
            ['x-header' => 'h'],
        );

        self::assertSame('GET', $request->getMethod());
        self::assertTrue($request->isMethod('get'));
        self::assertFalse($request->isMethod('post'));

        $request->setPathInfo('/new');
        self::assertSame('/new', $request->getPathInfo());

        self::assertSame(['q' => 'value', 'arr' => ['x']], $request->getQueryParams());
        self::assertSame('value', $request->query('q'));
        self::assertSame('fallback', $request->query('missing', 'fallback'));

        self::assertSame(['name' => 'n', 'list' => ['a']], $request->getBodyParams());
        self::assertSame('n', $request->body('name'));
        self::assertSame('fallback', $request->body('missing', 'fallback'));

        self::assertSame('value', $request->queryString('q'));
        self::assertSame('fallback', $request->queryString('arr', 'fallback'));
        self::assertSame('fallback', $request->queryString('missing', 'fallback'));

        self::assertSame('n', $request->bodyString('name'));
        self::assertSame('fallback', $request->bodyString('list', 'fallback'));
        self::assertSame('', $request->bodyString('missing'));

        self::assertSame('h', $request->header('X-Header'));
        self::assertSame('d', $request->header('missing', 'd'));
        self::assertNull($request->header('missing'));
        self::assertSame(['x-header' => 'h'], $request->getHeaders());

        self::assertSame('default', $request->getAttribute('a', 'default'));
        $request->setAttribute('a', 'v');
        self::assertSame('v', $request->getAttribute('a'));

        self::assertSame([], $request->getRouteParams());
        $request->setRouteParams(['id' => '7']);
        self::assertSame(['id' => '7'], $request->getRouteParams());
        self::assertSame('7', $request->routeParam('id'));
        self::assertSame('d', $request->routeParam('missing', 'd'));
        self::assertNull($request->routeParam('missing'));
    }

    #[Test]
    public function absoluteUrlUsesTheHostHeaderAndTheRequestScheme(): void
    {
        AppEnvironment::without('TRUSTED_HOSTS');
        $this->plainHttp();

        self::assertSame(
            'http://localhost/a',
            Request::create('GET', '/a')->absoluteUrl('/a'),
        );
        self::assertSame(
            'http://example.test:8080/a',
            Request::create('GET', '/a', headers: ['host' => 'example.test:8080'])->absoluteUrl('/a'),
        );

        $_SERVER['HTTPS'] = 'on';

        self::assertSame(
            'https://example.test/a',
            Request::create('GET', '/a', headers: ['host' => 'example.test'])->absoluteUrl('/a'),
        );
    }

    #[Test]
    public function absoluteUrlGuardsTheHostHeaderWithTheAllowlist(): void
    {
        $this->plainHttp();

        AppEnvironment::set('TRUSTED_HOSTS', 'good.test, bad/host, , second.test');

        self::assertSame(
            'http://good.test/x',
            Request::create('GET', '/x', headers: ['host' => 'evil.test'])->absoluteUrl('/x'),
        );
        self::assertSame(
            'http://good.test:8443/x',
            Request::create('GET', '/x', headers: ['host' => 'good.test:8443'])->absoluteUrl('/x'),
        );

        AppEnvironment::set('TRUSTED_HOSTS', '   ');

        self::assertSame(
            'http://any.test/x',
            Request::create('GET', '/x', headers: ['host' => 'any.test'])->absoluteUrl('/x'),
        );

        AppEnvironment::set('TRUSTED_HOSTS', 'bad/host');

        self::assertSame(
            'http://other.test/x',
            Request::create('GET', '/x', headers: ['host' => 'other.test'])->absoluteUrl('/x'),
        );
    }

    #[Test]
    public function isSameOriginComparesOnlyTheHost(): void
    {
        AppEnvironment::without('TRUSTED_HOSTS');

        self::assertTrue(
            Request::create('GET', '/', headers: ['host' => 'example.test'])->isSameOrigin('https://example.test:8443/page'),
        );
        self::assertTrue(
            Request::create('GET', '/', headers: ['host' => 'example.test:8000'])->isSameOrigin('http://example.test/page'),
        );
        self::assertFalse(
            Request::create('GET', '/', headers: ['host' => 'example.test'])->isSameOrigin('https://evil.test/page'),
        );
        self::assertFalse(
            Request::create('GET', '/', headers: ['host' => 'example.test'])->isSameOrigin('not a url'),
        );
        self::assertFalse(
            Request::create('GET', '/', headers: ['host' => 'example.test'])->isSameOrigin('null'),
        );
        self::assertTrue(Request::create('GET', '/')->isSameOrigin('http://localhost/page'));

        AppEnvironment::set('TRUSTED_HOSTS', 'good.test');

        self::assertTrue(
            Request::create('GET', '/', headers: ['host' => 'evil.test'])->isSameOrigin('https://good.test/'),
        );
        self::assertFalse(
            Request::create('GET', '/', headers: ['host' => 'evil.test'])->isSameOrigin('https://evil.test/'),
        );
    }

    #[Test]
    public function isNativellaInternalRequestReadsTheServerVariableOnly(): void
    {
        self::assertTrue(
            Request::create('POST', '/_nativella/event', server: ['NATIVELLA_INTERNAL' => '1'])
                ->isNativellaInternalRequest(),
        );
        self::assertFalse(
            Request::create('POST', '/_nativella/event')->isNativellaInternalRequest(),
        );
        self::assertFalse(
            Request::create('POST', '/_nativella/event', headers: ['nativella-internal' => '1'])
                ->isNativellaInternalRequest(),
        );
    }

    #[Test]
    public function clientIpFailsClosedWithoutAUsableRemoteAddress(): void
    {
        AppEnvironment::without('TRUSTED_PROXIES');

        $_SERVER = [];
        $_GET = [];
        $_POST = [];

        self::assertSame('0.0.0.0', Request::createFromGlobals()->getClientIp());

        $_SERVER = ['REMOTE_ADDR' => 7];

        self::assertSame('0.0.0.0', $this->globalsIp());

        self::assertSame(
            '0.0.0.0',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => ''])->getClientIp(),
        );
    }

    #[Test]
    public function theForwardedChainSkipsEmptyAndInvalidHops(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.1, 10.0.0.2');

        $request = Request::create(
            'GET',
            '/',
            server: ['REMOTE_ADDR' => '10.0.0.1'],
            headers: ['x-forwarded-for' => '203.0.113.50, , not-an-ip, 10.0.0.2'],
        );

        self::assertSame('203.0.113.50', $request->getClientIp());
    }

    #[Test]
    public function theRealIpFallbackIsHonouredOnlyForAnUntrustedValidAddress(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.1, 10.0.0.2');

        self::assertSame(
            '203.0.113.51',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.1'],
                headers: ['x-real-ip' => '203.0.113.51'],
            )->getClientIp(),
        );
        self::assertSame(
            '10.0.0.1',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.1'],
                headers: ['x-real-ip' => '10.0.0.2'],
            )->getClientIp(),
        );
        self::assertSame(
            '10.0.0.1',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.1'],
                headers: ['x-real-ip' => 'nope'],
            )->getClientIp(),
        );
        self::assertSame(
            '10.0.0.1',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.1'],
                headers: ['x-real-ip' => ''],
            )->getClientIp(),
        );
        self::assertSame(
            '10.0.0.1',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.1'],
                headers: ['x-forwarded-for' => '10.0.0.2'],
            )->getClientIp(),
        );
    }

    #[Test]
    public function trustedProxyEntriesMatchExactAddressesAndCidrs(): void
    {
        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.1');

        self::assertSame(
            '2001:db8::1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '2001:db8::1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', 'not-an-ip');

        self::assertSame(
            '10.0.0.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/32');

        self::assertSame(
            '203.0.113.60',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.0.0.0'],
                headers: ['x-forwarded-for' => '203.0.113.60'],
            )->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '0.0.0.0/0');

        self::assertSame(
            '198.51.100.8',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '198.51.100.8'],
                headers: ['x-forwarded-for' => '203.0.113.61'],
            )->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/33');

        self::assertSame(
            '10.0.0.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/-1');

        self::assertSame(
            '10.0.0.1',
            $this->ipFor(Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.1'])),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/8');

        self::assertSame(
            '11.0.0.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '11.0.0.1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/24');

        self::assertSame(
            '10.0.1.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.0.1.1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.16.0.0/12');

        self::assertSame(
            '203.0.113.62',
            Request::create(
                'GET',
                '/',
                server: ['REMOTE_ADDR' => '10.17.1.1'],
                headers: ['x-forwarded-for' => '203.0.113.62'],
            )->getClientIp(),
        );
        self::assertSame(
            '10.32.0.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.32.0.1'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', '10.0.0.0/8');

        self::assertSame(
            '2001:db8::2',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '2001:db8::2'])->getClientIp(),
        );

        AppEnvironment::set('TRUSTED_PROXIES', 'not-an-ip/8');

        self::assertSame(
            '10.0.0.1',
            Request::create('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.1'])->getClientIp(),
        );
    }

    private function plainHttp(): void
    {
        unset($_SERVER['HTTPS'], $_SERVER['REQUEST_SCHEME'], $_SERVER['SERVER_PORT']);
    }

    private function globalsIp(): string
    {
        return Request::createFromGlobals()->getClientIp();
    }

    private function ipFor(Request $request): string
    {
        return $request->getClientIp();
    }
}
