<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP\Actions;

use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Presentations\Application\Services\PresentationService;
use Modules\Presentations\Interfaces\HTTP\PresentationAdminUi;

/**
 * GET /mark/presentations — the panel's deck list, one language at a time.
 */
#[Route(path: '/mark/presentations', method: 'GET', name: 'presentations.admin.index')]
final class MarkPresentationsIndexAction
{
    use ResolvesRouteUrls;

    public function handle(Request $request): Response
    {
        $locale = PresentationAdminUi::requestLocale($request);
        $toast = $request->queryString('toast');
        $content = ('' === $toast ? '' : CardboardLayout::toast(urldecode($toast)))
            . PresentationAdminUi::index((new PresentationService())->all($locale), $locale, $this->router());

        return Response::html(CardboardLayout::render('Presentations', $content, 'presentations', router: $this->router()));
    }
}
