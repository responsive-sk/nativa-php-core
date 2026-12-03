<?php

declare(strict_types = 1);

namespace Modules\Presentations\Interfaces\HTTP\Actions;

use Modules\Cardboard\Interfaces\HTTP\CardboardLayout;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Presentations\Application\Services\PresentationPageCache;
use Modules\Presentations\Application\Services\PresentationService;
use Modules\Presentations\Interfaces\HTTP\PresentationAdminUi;

/**
 * GET|POST /mark/presentations/{id}/slides/{slideId} — edit one slide.
 */
#[Route(path: '/mark/presentations/{id}/slides/{slideId}', method: 'GET|POST', name: 'presentations.admin.slide.edit')]
final class MarkSlideEditAction
{
    use ResolvesRouteUrls;

    public function handle(Request $request): Response
    {
        $locale = PresentationAdminUi::requestLocale($request);
        $id = (int) ($request->routeParam('id') ?? '0');
        $slideId = (int) ($request->routeParam('slideId') ?? '0');
        $service = new PresentationService();
        $deck = $service->find($id);
        $slide = $service->findSlide($slideId);

        if (null === $deck || null === $slide || $slide['presentation_id'] !== $id) {
            return Response::html(
                CardboardLayout::render('Not found', CardboardLayout::emptyState('Slide not found'), 'presentations', router: $this->router()),
                404,
            );
        }

        if (!$request->isMethod('POST')) {
            return Response::html(PresentationAdminUi::slideForm($deck, $slide, self::slideData($slide), [], $locale, $this->router()));
        }

        ['data' => $data, 'errors' => $errors] = PresentationAdminUi::slideRequest($request);

        if ([] !== $errors) {
            return Response::html(PresentationAdminUi::slideForm($deck, $slide, $data, $errors, $locale, $this->router()), 400);
        }

        $service->updateSlide($slideId, $data);
        PresentationPageCache::invalidate();

        return Response::redirect(
            $this->url('presentations.admin.slides', ['id' => $id])
            . '?locale=' . PresentationAdminUi::language($locale)
            . '&toast=' . rawurlencode('Slide saved'),
        );
    }

    /**
     * @param array<string, mixed> $slide
     *
     * @return array<string, string>
     */
    private static function slideData(array $slide): array
    {
        return [
            'eyebrow' => (string) $slide['eyebrow'],
            'title' => (string) $slide['title'],
            'body' => (string) $slide['body'],
            'media' => (string) $slide['media'],
            'media_alt' => (string) $slide['media_alt'],
            'tone' => (string) $slide['tone'],
            'notes' => (string) $slide['notes'],
        ];
    }
}
