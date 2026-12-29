<?php

declare(strict_types = 1);

namespace Modules\Forms\Interfaces\HTTP\Actions;

use Modules\Blog\Interfaces\HTTP\Actions\BlogArticleAction;
use Modules\ContentLocale\Interfaces\HTTP\ContentLocaleServices;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Infrastructure\Http\Response;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Forms\Application\FormsServices;
use Modules\Forms\Application\Services\FormSubmissionMailHandler;
use Modules\Forms\Application\Services\ReturnTargetResolver;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Domain\Model\FormFieldType;
use Modules\Forms\Domain\Validation\FormValidator;
use Modules\Pages\Interfaces\HTTP\Actions\PageViewAction;

/**
 * FormSubmitAction — POST /forms/{slug}.
 *
 * The same posture as `QuestionSubmitAction`, because the same attacks apply:
 *
 *  1. CSRF is enforced globally by `CsrfMiddleware` (the form carries its
 *     field), before this action runs.
 *  2. The honeypot is checked BEFORE the definition lookup, so a bot cannot
 *     probe which slugs exist by timing a 404 against a redirect.
 *  3. The per-IP global window and the per-IP, per-form window are checked
 *     before any write.
 *  4. The timing signal is read before the duplicate comparison: a reader whose
 *     first attempt was marked spam must be able to send the same words again,
 *     and a duplicate check first would answer success while storing nothing.
 *  5. Undeclared keys are dropped and stored values are raw; escaping happens
 *     at render time.
 *  6. A refusal carries NO `Location` header. `Response::send()` rewrites any
 *     302 carrying one, so a refusal that also redirects leaves the browser
 *     on the unchanged page with the refusal discarded.
 *
 * PRG: success redirects to the embedding subject with `form-sent=1` and the
 * form's anchor. A validation failure RE-RENDERS that subject through its own
 * action, so the reader's words survive and there is one renderer per surface.
 * With no usable return target there is nothing to re-render, and guessing the
 * locale home would silently drop the text: that case answers 400.
 */
#[Route(path: '/forms/{slug}', method: 'POST', name: 'forms.submit')]
final readonly class FormSubmitAction
{
    private const int RATE_LIMIT = 5;

    private const int RATE_WINDOW = 300;

    /**
     * One address may not spend a fresh allowance on every form slug. Chosen
     * for a site where a reader sends one form and a family sends two or three.
     */
    private const int GLOBAL_LIMIT = 12;

    private const int GLOBAL_WINDOW = 600;

    /**
     * A form cannot be filled in under two seconds, and a tab left open for
     * more than two hours is a stale document, not a reader.
     */
    private const int MIN_FILL_SECONDS = 2;

    private const int MAX_FORM_AGE = 7200;

    private const int DUPLICATE_WINDOW = 600;

    /**
     * The Kernel injects the Router; the hand-off to `BlogArticleAction` needs
     * it to resolve the owner-edit link of the re-rendered article.
     */
    public function __construct(private ?RouterInterface $router = null)
    {
    }

    public function handle(Request $request): Response
    {
        $slug = ($request->routeParam('slug') ?? '');

        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $slug)) {
            return $this->refusal('Bad request', 'Invalid form address.', 400);
        }

        $locale = $this->locale($request);
        $resolver = new ReturnTargetResolver();
        $return = $resolver->resolve($request->bodyString('form_return'), $locale);

        // Honeypot before the lookup: a bot learns nothing from the response.
        if ('' !== trim($request->bodyString('form_website'))) {
            return $this->redirectTo($return, $locale, $slug);
        }

        $form = $this->resolve($slug, $locale);

        if (null === $form || !$form->schema->isValid()) {
            return $this->refusal('Not found', 'There is no published form at that address.', 404);
        }

        $ip = $request->getClientIp();
        $copy = FormsServices::copy($locale);

        if (!FormsServices::limiter()->isAllowed('form-ip:' . $ip, self::GLOBAL_LIMIT, self::GLOBAL_WINDOW)
            || !FormsServices::limiter()->isAllowed('form:' . $slug . ':' . $ip, self::RATE_LIMIT, self::RATE_WINDOW)
        ) {
            return $this->refusal(
                'Too many submissions',
                $copy['forms.error.rate_limit'] ?? 'Please wait a few minutes before sending again.',
                429,
            );
        }

        $payload = $this->payload($request, $form);
        $hash = self::payloadHash($payload);
        $spamReason = $this->spamReason($request, $slug, $form, $payload);

        // A spam verdict is stored, never dropped: autofill can submit a real
        // reader's form in under a second, and an organizer can restore the row
        // from the inbox. No handler runs for it, so no order is created.
        if (null !== $spamReason) {
            $spam = FormSubmission::create(
                $form->id,
                $form->slug,
                $form->locale,
                $payload,
                $ip,
                $hash,
                FormSubmission::DERIVATION_SKIPPED,
                FormSubmission::STATUS_SPAM,
            );

            FormsServices::submissions()->insert($spam);

            // The reason is one of this action's own sentences; no field value
            // is ever logged.
            error_log(sprintf('[forms] submission marked spam: form=%s reason=%s', $slug, $spamReason));

            return $this->redirectTo($return, $locale, $slug);
        }

        $since = gmdate('Y-m-d H:i:s', time() - self::DUPLICATE_WINDOW);

        if (null !== FormsServices::submissions()->findDuplicate($form->id, $form->locale, $hash, $since)) {
            return $this->redirectTo($return, $locale, $slug);
        }

        $result = (new FormValidator())->validate($form->schema, $payload, $copy);

        if ([] !== $result['errors']) {
            if (null === $return) {
                return $this->refusal(
                    'Could not send the form',
                    'The page this form belongs to could not be found, so the submission was not sent.',
                    400,
                );
            }

            return $this->reRenderWithErrors($request, $return, $result['errors'], $result['invalid'], $payload);
        }

        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            $payload,
            $ip,
            $hash,
        );

        FormsServices::submissions()->insert($submission);

        // The submission is stored before a handler runs. The registry reports
        // what happened, the row records it, and a handler failure never turns
        // a delivered form into a 500.
        $outcome = FormsServices::submissionHandlers()->handle($form, $submission);

        FormsServices::submissions()->setDerivation(
            $submission->id,
            $outcome['ok'] ? FormSubmission::DERIVATION_DONE : FormSubmission::DERIVATION_FAILED,
            $outcome['error'],
        );

        // The mail rides the outbox and is written after the row exists. Its
        // own failure is logged, never allowed to undo a delivered form.
        if ($outcome['ok']) {
            FormSubmissionMailHandler::enqueue($form, $submission);
        }

        return $this->redirectTo($return, $locale, $slug);
    }

    /**
     * Why this submission is not trusted, or null when the timing is plausible.
     *
     * The value is compared with the session copy, so a bot cannot invent an
     * old timestamp: the session is the verifier and no new secret exists. This
     * is a speed bump against fetch-and-blast scripts, not a proof of humanity.
     *
     * @param array<string, string> $payload
     */
    private function spamReason(Request $request, string $slug, Form $form, array $payload): ?string
    {
        $submitted = $request->bodyString('form_issued');
        $issued = $_SESSION['form_issued'][$slug] ?? null;

        if ('' === $submitted || !is_numeric($issued)) {
            return 'missing issue time';
        }

        if (!hash_equals((string) $issued, $submitted)) {
            return 'issue time does not match the session';
        }

        $age = time() - (int) $submitted;

        if ($age < self::MIN_FILL_SECONDS) {
            return 'submitted too soon';
        }

        if ($age > self::MAX_FORM_AGE) {
            return 'form was open too long';
        }

        if (self::answersLookRandom($form, $payload)) {
            return 'answers look like random tokens';
        }

        return null;
    }

    /**
     * Answers that are single random-looking tokens are the shape a script
     * fills; a reader writes a word or a sentence. Deliberately conservative:
     * every filled text answer must be one token, with at least one that looks
     * random (12 or more ASCII letters or digits, three or more case changes,
     * or no vowels). A real one-word message beside a normal name still passes,
     * and a flagged row stays in the inbox for restore.
     *
     * @param array<string, string> $payload
     */
    private static function answersLookRandom(Form $form, array $payload): bool
    {
        $values = [];

        foreach ($form->schema->fields() as $field) {
            if (FormFieldType::TEXT !== $field->type && FormFieldType::TEXTAREA !== $field->type) {
                continue;
            }

            $value = trim($payload[$field->key] ?? '');

            if ('' !== $value) {
                $values[] = $value;
            }
        }

        if ([] === $values) {
            return false;
        }

        $random = false;

        foreach ($values as $value) {
            if (1 === preg_match('/\s/u', $value)) {
                return false;
            }

            if (1 === preg_match('/^[A-Za-z0-9]{12,}$/', $value)
                && ((int) preg_match_all('/(?=[a-z][A-Z]|[A-Z][a-z])/', $value) >= 3
                    || 0 === preg_match('/[aeiouAEIOU]/', $value))
            ) {
                $random = true;
            }
        }

        return $random;
    }

    /**
     * The canonical payload fingerprint, independent of field order.
     *
     * @param array<string, string> $payload
     */
    private static function payloadHash(array $payload): string
    {
        ksort($payload);

        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The declared keys only. A checkbox answers `1` or nothing; every other
     * type answers a trimmed string. Unknown keys never reach storage, which
     * is what keeps the payload equal to the schema.
     *
     * @return array<string, string>
     */
    private function payload(Request $request, Form $form): array
    {
        $payload = [];

        foreach ($form->schema->fields() as $field) {
            if (FormFieldType::CHECKBOX === $field->type) {
                $payload[$field->key] = '1' === $request->bodyString($field->key) ? '1' : '';

                continue;
            }

            $payload[$field->key] = trim($request->bodyString($field->key));
        }

        return $payload;
    }

    /**
     * Exact locale, then the configured default, mirroring the block.
     */
    private function resolve(string $slug, string $locale): ?Form
    {
        $form = FormsServices::forms()->findPublished($slug, $locale);

        if (null !== $form) {
            return $form;
        }

        $default = ContentLocaleServices::mapper()->defaultLocale();

        if ($default === $locale) {
            return null;
        }

        return FormsServices::forms()->findPublished($slug, $default);
    }

    /**
     * Dispatch to the embedding surface, the same hand-off
     * `QuestionSubmitAction::reRenderWithErrors()` makes: the page action reads
     * `routeParam('slug')` and `getPathInfo()`, and passes the three attributes
     * into `MarkdownBlockContext`.
     *
     * @param list<string>          $errors
     * @param list<string>          $invalid
     * @param array<string, string> $old
     */
    private function reRenderWithErrors(
        Request $request,
        string $return,
        array $errors,
        array $invalid,
        array $old,
    ): Response {
        $request->setAttribute('form_errors', $errors);
        $request->setAttribute('form_invalid', $invalid);
        $request->setAttribute('form_old', $old);

        if (str_starts_with($return, '/blog/')) {
            $request->setRouteParams(['slug' => substr($return, \strlen('/blog/'))]);
            $request->setPathInfo($return);

            return (new BlogArticleAction($this->router))->handle($request);
        }

        $request->setRouteParams(['slug' => trim($return, '/')]);
        $request->setPathInfo('/' === $return ? '/' : $return);

        return (new PageViewAction())->handle($request);
    }

    private function redirectTo(?string $target, string $locale, string $slug): Response
    {
        $path = $target ?? '/';

        return Response::redirect(
            ContentLocaleServices::mapper()->urlPrefix($locale) . $path . '?form-sent=1#form-' . rawurlencode($slug),
        );
    }

    /**
     * A bare refusal page, deliberately without a `Location` header.
     */
    private function refusal(string $title, string $message, int $status): Response
    {
        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="UTF-8"><title>' . $title . '</title></head>'
            . '<body><h1>' . $title . '</h1><p>' . $message . '</p></body></html>',
            $status,
        );
    }

    private function locale(Request $request): string
    {
        $locale = $request->getAttribute('locale');

        return ContentLocaleServices::mapper()->code(is_string($locale) ? $locale : '');
    }
}
