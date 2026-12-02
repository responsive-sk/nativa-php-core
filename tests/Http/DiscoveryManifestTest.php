<?php

declare(strict_types = 1);

namespace Tests\Http;

use Modules\Core\Domain\DiscoverySpec;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Actions\DiscoveryManifestAction;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Core\Interfaces\HTTP\ThemeResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DiscoveryManifestTest — the machine-readable answer to "what can an agent
 * reach on this origin?".
 *
 * The tree ships no MCP server or agent skill, so the manifest's entry list is
 * empty. What is asserted here is that the document is still a valid one, that
 * both the ARD path and its predecessor answer with the same bytes, and that
 * the shell points at the canonical one.
 */
final class DiscoveryManifestTest extends TestCase
{
    #[Test]
    public function theArdManifestIsValidJsonWithAnEmptyEntryList(): void
    {
        $response = self::handle(DiscoveryManifestAction::ARD_PATH);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeader('Content-Type'));
        self::assertSame('public, max-age=3600', $response->getHeader('Cache-Control'));

        $manifest = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($manifest);
        self::assertSame(DiscoverySpec::AiCatalog->value, $manifest['specVersion']);
        self::assertSame([], $manifest['entries'], 'The tree offers no agentic resource; an invented entry would be a lie.');

        $host = $manifest['host'];

        self::assertIsArray($host);
        self::assertArrayHasKey('displayName', $host);
        self::assertIsString($host['displayName']);
        self::assertNotSame('', $host['displayName']);
    }

    #[Test]
    public function theAiCatalogPredecessorServesTheSameDocument(): void
    {
        $ard = self::handle(DiscoveryManifestAction::ARD_PATH);
        $catalog = self::handle(DiscoveryManifestAction::AI_CATALOG_PATH);

        self::assertSame($ard->getContent(), $catalog->getContent(), 'One manifest, two names; the bytes must not drift.');
        self::assertSame(
            'application/ai-catalog+json; charset=utf-8',
            $catalog->getHeader('Content-Type'),
            'The predecessor path keeps the media type its spec names.',
        );
    }

    #[Test]
    public function theRouterServesBothWellKnownPaths(): void
    {
        $router = new Router([APP_BASE_PATH . '/src/Modules']);

        self::assertTrue($router->hasPath(DiscoveryManifestAction::ARD_PATH));
        self::assertTrue($router->hasPath(DiscoveryManifestAction::AI_CATALOG_PATH));
    }

    #[Test]
    public function thePublicShellPointsAtTheArdManifest(): void
    {
        $html = FrontendLayout::render('Test', '<p>x</p>', theme: ThemeResolver::KERNEL_THEME);

        self::assertStringContainsString(
            '<link rel="ard" href="' . DiscoveryManifestAction::ARD_PATH . '">',
            $html,
            'An agent reading the page needs the same pointer robots.txt carries.',
        );
    }

    private static function handle(string $path): \Modules\Core\Infrastructure\Http\Response
    {
        return (new DiscoveryManifestAction())->handle(Request::create('GET', $path));
    }
}
