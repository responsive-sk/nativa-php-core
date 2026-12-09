<?php

declare(strict_types = 1);

namespace Modules\Docs\Application\Services;

use Modules\Core\Domain\Contracts\DiscoveryContributor;
use Modules\Core\Domain\DiscoveryEntry;
use Modules\Core\Infrastructure\Attributes\AsDiscoveryContributor;

/**
 * DocsDiscoveryContributor — the documentation surface's entry for
 * `/.well-known/ard.json`.
 *
 * `/llms.txt` is the one artifact this tree publishes FOR a machine reader: a
 * Markdown overview of the deployment and the sections it serves. An agent
 * that finds the origin through the manifest learns where that overview is
 * without guessing a path; the Docs action still owns the file's bytes and its
 * route, so this class spells neither.
 */
#[AsDiscoveryContributor(priority: 0)]
final readonly class DocsDiscoveryContributor implements DiscoveryContributor
{
    /**
     * @return list<DiscoveryEntry>
     */
    public function entries(): array
    {
        return [
            new DiscoveryEntry(
                name: 'llms-txt',
                displayName: 'Site overview for language models',
                type: 'text/markdown',
                path: '/llms.txt',
                description: 'One Markdown file describing the site, its sections and the platform it runs on.',
                queries: [
                    'what is this site about',
                    'where is the documentation',
                    'which pages does this site publish',
                ],
            ),
        ];
    }
}
