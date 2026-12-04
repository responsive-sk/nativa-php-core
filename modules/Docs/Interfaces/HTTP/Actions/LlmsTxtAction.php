<?php

declare(strict_types = 1);

namespace Modules\Docs\Interfaces\HTTP\Actions;

use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Router;

/**
 * LlmsTxtAction serves /llms.txt, the overview a language model reads first.
 *
 * Follows the llms.txt v2 spec (https://github.com/answerdotai/llms-txt):
 * a Markdown file with an H1 header, a short description, and links to the
 * surfaces this tree publishes.
 *
 * ## The document names the DEPLOYMENT, not the kernel
 *
 * The title used to be the literal `Nativa PHP Core` and the paragraph under
 * it the kernel's architecture, so on the responsive.sk artifact a model read
 * a framework's README while the pages beside it carried the studio's name.
 * The first line and the description now come from the shell port
 * (`FrontendLayout::brandSuffix()` and `siteDescription()`), which is the same
 * answer every page uses, so a deployment that renames itself in `/mark` is
 * renamed here too and no site name is spelled in this file.
 *
 * Nativa PHP is named once, as the framework the site runs on: it is the
 * platform behind these pages, not the site's whole identity, and a reader
 * that mistakes the two learns the wrong thing about the deployment.
 *
 * Both identity values are free text an editor typed, so they are collapsed
 * to one line before serving: a stored newline would otherwise open a fake
 * Markdown section inside a file a model parses by line.
 */
#[Route(path: '/llms.txt', method: 'GET', name: 'llms-txt')]
final readonly class LlmsTxtAction
{
    /**
     * llms.txt body — Markdown link placeholders like (/sk/blog), made
     * absolute against the request host before serving.
     */
    private const string TEMPLATE = <<<'TXT'
        # {{site_name}}

        {{site_description}}

        The site runs on Nativa PHP, a kernel-only PHP framework with zero Composer runtime dependencies, attribute routing, a middleware pipeline and per-module SQLite databases. A module that is installed extends the surfaces listed below through its own routes.

        ## Sections

        - [Homepage](/): the home surface
        - [Documentation](/docs): guides published in this deployment
        - [Sitemap](/sitemap.xml): XML sitemap for search engines
        - [Robots](/robots.txt): crawler permissions

        ## Platform

        - Zero Composer runtime dependencies, self-hosted PSR-4 autoloader
        - SQLite per-module databases, migrated idempotently on boot
        - One theme that needs no build (plain CSS, inlined)
        - Strict CSP with per-request nonces
        TXT;

    /**
     * @var list<string> paths linked from TEMPLATE (Markdown placeholder form).
     *                   Only routes this tree serves: advertising a module's route here
     *                   would teach a crawler to find a 404 (same rule as the sitemap).
     */
    private const array LINKED_PATHS = [
        '/',
        '/sitemap.xml',
        '/robots.txt',
    ];

    public function __construct(private ?Router $router = null)
    {
    }

    public function handle(Request $request): Response
    {
        $paths = $this->linkedPaths();
        $template = $this->withIdentity(self::TEMPLATE);
        $template = in_array('/docs', $paths, true)
            ? $template
            : str_replace("- [Documentation](/docs): guides published in this deployment\n", '', $template);

        $content = $this->absolutizeLinks($request->absoluteUrl(''), $template, $paths);

        $response = new Response($content);
        $response->setHeader('Content-Type', 'text/plain; charset=utf-8');

        return $response;
    }

    /**
     * The fixed surfaces, plus docs only when the installed module routes it.
     *
     * @return list<string>
     */
    private function linkedPaths(): array
    {
        $paths = self::LINKED_PATHS;

        if (null !== $this->router && $this->router->hasPath('/docs')) {
            array_splice($paths, 1, 0, ['/docs']);
        }

        return $paths;
    }

    /**
     * Fill the two identity placeholders from the shell port.
     *
     * The name falls back to the kernel's own label (through
     * `brandSuffix()`), so a tree whose Settings module is absent still opens
     * with a title. A missing description DROPS its paragraph rather than
     * borrowing the kernel's, because an empty line under the header is
     * truthful and the platform paragraph below already says what this is.
     */
    private function withIdentity(string $template): string
    {
        $template = str_replace('{{site_name}}', self::singleLine(FrontendLayout::brandSuffix()), $template);
        $description = ShellContextProviderRegistry::siteDescription();

        if (null === $description || '' === trim($description)) {
            return str_replace("{{site_description}}\n\n", '', $template);
        }

        return str_replace('{{site_description}}', self::singleLine($description), $template);
    }

    /**
     * One line of text, whatever the editor stored: a newline inside the name
     * or the description would otherwise start a block a model reads as a
     * section, and the file's structure is what makes it parsable at all.
     */
    private static function singleLine(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value));

        return is_string($collapsed) ? $collapsed : trim($value);
    }

    /**
     * Replace the Markdown link placeholders in TEMPLATE with absolute URLs.
     *
     * @param list<string> $paths
     */
    private function absolutizeLinks(string $host, string $template, array $paths): string
    {
        $search = array_map(
            static fn (string $path): string => '(' . $path . ')',
            $paths,
        );
        $replace = array_map(
            static fn (string $path): string => '(' . $host . $path . ')',
            $paths,
        );

        return str_replace($search, $replace, $template);
    }
}
