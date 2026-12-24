<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ResponseTest: the response value object and its in-process send path.
 *
 * Headers are not readable from the CLI SAPI, so `ResponseSendTest` keeps the
 * wire proof through the built-in server. This file covers the accessors, the
 * cookie store and one `send()` call under `ob_start()` that runs every
 * formatting branch and asserts the captured body.
 */
final class ResponseTest extends TestCase
{
    #[Test]
    public function cookiesAreKeptReplacedAndLookedUpByName(): void
    {
        $response = new Response();
        $response->setCookie('a', '1', ['path' => '/']);
        $response->setCookie('b', '2');
        $response->setCookie('a', '3');

        self::assertCount(2, $response->getCookies());
        self::assertSame(['b', 'a'], array_column($response->getCookies(), 'name'));

        $cookie = $response->getCookie('a');

        self::assertNotNull($cookie);
        self::assertSame('3', $cookie['value']);
        self::assertSame([], $cookie['options']);
        self::assertNull($response->getCookie('missing'));

        $b = $response->getCookie('b');

        self::assertNotNull($b);
        self::assertSame('2', $b['value']);
    }

    #[Test]
    public function headersAndContentAreReadAndWritten(): void
    {
        $response = new Response('body', 201);

        self::assertSame('body', $response->getContent());
        self::assertSame(201, $response->getStatusCode());
        self::assertNull($response->getHeader('X-Probe'));
        self::assertSame([], $response->getHeaders());

        $response->setContent('new body');
        $response->setHeader('X-Probe', 'one');
        $response->setHeader('X-Probe', 'two');

        self::assertSame('new body', $response->getContent());
        self::assertSame('two', $response->getHeader('X-Probe'));
        self::assertSame(['X-Probe' => 'two'], $response->getHeaders());
    }

    #[Test]
    public function factoriesSetTheirStatusAndContentType(): void
    {
        $html = Response::html('hi', 202);

        self::assertSame(202, $html->getStatusCode());
        self::assertSame('hi', $html->getContent());
        self::assertSame('text/html; charset=UTF-8', $html->getHeader('Content-Type'));

        $xml = Response::xml('<x/>');

        self::assertSame(200, $xml->getStatusCode());
        self::assertSame('<x/>', $xml->getContent());
        self::assertSame('application/xml; charset=UTF-8', $xml->getHeader('Content-Type'));

        $atom = Response::xml('<feed/>', 'application/atom+xml; charset=UTF-8');

        self::assertSame('application/atom+xml; charset=UTF-8', $atom->getHeader('Content-Type'));
    }

    #[Test]
    public function redirectsCarryTheirStatusAndLocation(): void
    {
        foreach ([301, 302, 303, 307, 308] as $status) {
            $response = Response::redirect('/target', $status);

            self::assertSame($status, $response->getStatusCode());
            self::assertSame('/target', $response->getHeader('Location'));
            self::assertSame('', $response->getContent());
            self::assertTrue($response->isRedirect());
        }

        self::assertFalse((new Response('', 200))->isRedirect());
        self::assertFalse((new Response('', 429))->isRedirect());
    }

    #[Test]
    public function sendWritesTheBodyAndFormatsEveryCookieShape(): void
    {
        $response = new Response('payload', 201);
        $response->setHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->setCookie('full', 'a b/c', [
            'expires'  => 1_893_456_000,
            'path'     => '/',
            'domain'   => 'example.test',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $response->setCookie('bare', 'value');
        $response->setCookie('blank', 'value', ['domain' => '', 'samesite' => '']);

        ob_start();

        try {
            @$response->send();
        } finally {
            $output = (string) ob_get_clean();
        }

        self::assertSame('payload', $output);
    }
}
