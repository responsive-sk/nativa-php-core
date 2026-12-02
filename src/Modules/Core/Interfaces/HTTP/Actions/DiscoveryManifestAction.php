<?php

declare(strict_types = 1);

namespace Modules\Core\Interfaces\HTTP\Actions;

use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Domain\DiscoverySpec;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\FrontendLayout;

/**
 * DiscoveryManifestAction: the agentic resource manifest at both well-known
 * paths.
 *
 * ARD v0.91 names `/.well-known/ard.json` as the canonical path and calls
 * `/.well-known/ai-catalog.json` its predecessor. Lighthouse 13.6 reads the
 * ARD name first and the old name last, so a deployment that answers only one
 * of them is invisible to half the readers. The bytes are the same document;
 * only the media type differs.
 *
 * The tree offers no MCP server, A2A agent or agent skill, so `entries` is an
 * empty array. That is a valid manifest and an honest one: inventing an entry
 * would advertise a resource that does not exist.
 */
#[Route(path: self::ARD_PATH, name: 'ard-manifest')]
#[Route(path: self::AI_CATALOG_PATH, name: 'ai-catalog')]
final readonly class DiscoveryManifestAction
{
    public const string ARD_PATH = '/.well-known/ard.json';

    public const string AI_CATALOG_PATH = '/.well-known/ai-catalog.json';

    public function handle(Request $request): Response
    {
        $manifest = [
            'specVersion' => DiscoverySpec::AiCatalog->value,
            'host' => [
                'displayName' => ShellContextProviderRegistry::siteName()
                    ?? FrontendLayout::DEFAULT_SITE_NAME,
            ],
            'entries' => [],
        ];

        $content = json_encode(
            $manifest,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        $response = new Response($content . "\n");
        $response->setHeader(
            'Content-Type',
            self::AI_CATALOG_PATH === $request->getPathInfo()
                ? 'application/ai-catalog+json; charset=utf-8'
                : 'application/json; charset=utf-8',
        );
        $response->setHeader('Cache-Control', 'public, max-age=3600');

        return $response;
    }
}
