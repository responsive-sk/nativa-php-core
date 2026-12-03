<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP\Actions;

use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Markdown\Application\Services\MarkdownRenderer;
use Modules\Presentations\Application\Services\PresentationPageCache;
use Modules\Presentations\Application\Services\PresentationService;
use Modules\Presentations\Interfaces\HTTP\PresentationAdminUi;

/**
 * GET|POST /mark/presentations/{id} — edit one deck.
 */
#[Route(path: '/mark/presentations/{id}', method: 'GET|POST', name: 'presentations.admin.edit')]
final class MarkPresentationEditAction
{
    use ResolvesRouteUrls;

    public function handle(Request $request): Response
    {
        $locale = PresentationAdminUi::requestLocale($request);
        $id = (int) ($request->routeParam('id') ?? '0');
        $service = new PresentationService();
        $deck = $service->find($id);

        if (null === $deck) {
            return Response::html(
                CardboardLayout::render('Not found', CardboardLayout::emptyState('Presentation not found'), 'presentations', router: $this->router()),
                404,
            );
        }

        if (!$request->isMethod('POST')) {
            return Response::html(PresentationAdminUi::deckForm($deck, self::deckData($deck), [], $locale, $this->router()));
        }

        ['data' => $data, 'errors' => $errors] = PresentationAdminUi::deckRequest($request);

        if ([] !== $errors) {
            return Response::html(PresentationAdminUi::deckForm($deck, $data, $errors, $locale, $this->router()), 400);
        }

        $slug = '' !== $data['slug'] ? $data['slug'] : MarkdownRenderer::slugify($data['title']);

        if ($service->existsSlug($slug, $data['locale'], $id)) {
            return Response::html(
                PresentationAdminUi::deckForm($deck, array_merge($data, ['slug' => $slug]), ['A deck with this slug already exists in this language.'], $locale, $this->router()),
                400,
            );
        }

        $service->update($id, array_merge($data, ['slug' => $slug]));
        PresentationPageCache::invalidate();

        return Response::redirect(
            $this->url('presentations.admin.index')
            . '?locale=' . PresentationAdminUi::language($data['locale'])
            . '&toast=' . rawurlencode('Presentation saved'),
        );
    }

    /**
     * @param array<string, mixed> $deck
     *
     * @return array<string, string>
     */
    private static function deckData(array $deck): array
    {
        return [
            'locale' => (string) $deck['locale'],
            'slug' => (string) $deck['slug'],
            'title' => (string) $deck['title'],
            'eyebrow' => (string) $deck['eyebrow'],
            'summary' => (string) $deck['summary'],
            'cta_label' => (string) $deck['cta_label'],
            'hero_media' => (string) $deck['hero_media'],
            'status' => (string) $deck['status'],
        ];
    }
}
