<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP\Actions;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Presentations\Application\Services\PresentationPageCache;
use Modules\Presentations\Application\Services\PresentationService;
use Modules\Presentations\Interfaces\HTTP\PresentationAdminUi;

/**
 * POST /mark/presentations/{id}/hero — this deck opens the landing.
 *
 * The service clears the previous hero in the same locale inside the same
 * transaction, so the locale holds one hero and the partial index is the
 * backstop rather than the error.
 */
#[Route(path: '/mark/presentations/{id}/hero', method: 'POST', name: 'presentations.admin.hero')]
final class MarkPresentationHeroAction
{
    use ResolvesRouteUrls;

    public function handle(Request $request): Response
    {
        $id = (int) ($request->routeParam('id') ?? '0');
        $service = new PresentationService();
        $locale = $service->localeOf($id);

        if (null === $locale) {
            return $this->back($request, 'sk_SK');
        }

        $service->setHero($id, true);
        PresentationPageCache::invalidate();

        return $this->back($request, $locale);
    }

    private function back(Request $request, string $locale): Response
    {
        return Response::redirect(
            $this->url('presentations.admin.index')
            . '?locale=' . PresentationAdminUi::language($locale)
            . '&toast=' . rawurlencode('The landing now opens with this deck'),
        );
    }
}
