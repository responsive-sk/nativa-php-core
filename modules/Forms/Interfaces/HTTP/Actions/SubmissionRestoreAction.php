<?php

declare(strict_types = 1);

namespace Modules\Forms\Interfaces\HTTP\Actions;

use Modules\Audit\Interfaces\HTTP\AuditServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Interfaces\HTTP\ResolvesRouteUrls;
use Modules\Forms\Application\FormsServices;
use Modules\Forms\Application\Services\FormSubmissionMailHandler;
use Modules\Forms\Domain\Entities\FormSubmission;

/**
 * Restore a spam row — POST /mark/forms/{slug}/submissions/{id}/restore.
 *
 * The timing verdict is a guess, and autofill is the case it guesses wrong on:
 * a real reader's browser fills and submits a form in under two seconds. So a
 * spam row is kept and the organizer can put it back in the queue, where its
 * derivation starts over. Only a spam row can be restored; a repeated POST is
 * a no-op.
 *
 * The row is checked against the form before it is touched, for the same
 * reason the handled action does: an `id` from another definition must not be
 * moderatable through this slug's URL.
 */
#[Route(
    path: '/mark/forms/{slug}/submissions/{id}/restore',
    method: 'POST',
    name: 'mark.forms.submissions.restore',
)]
final readonly class SubmissionRestoreAction
{
    use ResolvesRouteUrls;

    public function handle(Request $request): Response
    {
        $locale = ContentLocaleServices::mapper()->code($request->queryString('locale', 'sk'));
        $language = ContentLocaleServices::mapper()->languageCode($locale);
        $slug = (string) ($request->routeParam('slug') ?? '');
        $id = (string) ($request->routeParam('id') ?? '');
        $form = FormsServices::forms()->findBySlug($slug, $locale);
        $submission = FormsServices::submissions()->findById($id);

        if (null === $form || null === $submission || $submission->formId !== $form->id) {
            return Response::redirect($this->url('mark.forms') . '?locale=' . $language);
        }

        $restored = FormsServices::submissions()->restoreFromSpam($id);

        if (null === $restored) {
            return Response::redirect(
                $this->url('mark.forms.submissions', ['slug' => $form->slug]) . '?locale=' . $language,
            );
        }

        // Restoring is the organizer saying "this reader was real", so the
        // handlers run now rather than waiting for the next retry pass. The
        // row records the outcome the same way a first submission does.
        $outcome = FormsServices::submissionHandlers()->handle($form, $restored);

        FormsServices::submissions()->setDerivation(
            $restored->id,
            $outcome['ok'] ? FormSubmission::DERIVATION_DONE : FormSubmission::DERIVATION_FAILED,
            $outcome['error'],
        );

        if ($outcome['ok']) {
            FormSubmissionMailHandler::enqueue($form, $restored);
        }

        AuditServices::log(
            'form.submission.restored',
            'form',
            'Restored a ' . FormSubmission::STATUS_SPAM . ' submission on ' . $form->slug,
            $request->getClientIp(),
        );

        return Response::redirect(
            $this->url('mark.forms.submissions', ['slug' => $form->slug]) . '?locale=' . $language,
        );
    }
}
