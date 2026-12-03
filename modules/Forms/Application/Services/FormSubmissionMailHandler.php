<?php

declare(strict_types = 1);

namespace Modules\Forms\Application\Services;

use Modules\Core\Infrastructure\Env;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Outbox\Application\Services\OutboxDrain;
use Modules\Outbox\Application\Services\OutboxProcessor;
use Modules\Outbox\Domain\Model\OutboxMessage;
use Modules\Outbox\Interfaces\HTTP\OutboxServices;
use Modules\Settings\Application\Mail\MailTransport;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use Modules\Users\Domain\Contracts\Mailer;
use Modules\Users\Infrastructure\Mail\MailerFactory;
use RuntimeException;
use Throwable;

/**
 * FormSubmissionMailHandler — the e-mail half of a stored submission.
 *
 * A submission is written to `forms.db`, and the mail about it is written to
 * `outbox.db` after that write succeeds. The outbox is not a transaction
 * spanning a second database (this kit has none), but it does make delivery
 * retryable: a send that fails leaves the message in `failed`, and
 * `php bin/nativa outbox:process` delivers it once the transport is fixed.
 *
 * Two recipients, one message: the organizer at Settings' `admin_email` (the
 * same address the panel already asks for, so there is no second place to name
 * "the admin"), and the reader's address when the form declared an `email`
 * field. The payload carries the answers as text, so the handler never reads a
 * second database and the outbox stays a delivery queue rather than a second
 * view of the form.
 *
 * The payload is a closed shape: `submission`, `form`, `title`, `locale`,
 * `answers`, `customer`, `link`. It is JSON in `outbox.db`, which is the same
 * operator-owned storage as the submission itself.
 *
 * Registration happens in `src/composition.php`, not in `OutboxDrain`: Outbox
 * must not import Forms (Forms imports Outbox to record), and the kernel's
 * composition file is the one list every delivery process wires.
 */
final readonly class FormSubmissionMailHandler
{
    public const string TYPE = 'form.submission.received';

    public function __construct(
        private Mailer $mailer,
        private string $organizer,
        private string $baseUrl = '',
        private bool $transportConfigured = true,
    ) {
    }

    /**
     * Bind the handler on a processor, using this deployment's transport and
     * the organizer address stored in Settings.
     */
    public static function register(OutboxProcessor $processor): void
    {
        $processor->registerHandler(self::TYPE, static function (OutboxMessage $message): void {
            self::fromSettings()->handle($message);
        });
    }

    /**
     * The handler a deployment sends with — the only factory that reads
     * Settings and the environment, so a test constructs the object directly.
     */
    public static function fromSettings(): self
    {
        $stored = SettingsServices::settings()->get('admin_email', '');
        $configuration = MailerFactory::configuration();

        return new self(
            MailerFactory::createFor($configuration),
            is_string($stored) ? trim($stored) : '',
            rtrim(trim((string) (Env::get('APP_URL') ?? '')), '/'),
            MailTransport::Disabled !== $configuration->resolved,
        );
    }

    /**
     * Record the mail for one stored submission.
     *
     * Same contract as the outbox's other producers: the submission is already
     * stored, so failing to record the mail must not surface as a failed
     * submission. Returns false and logs instead of throwing.
     */
    public static function enqueue(Form $form, FormSubmission $submission): bool
    {
        $baseUrl = rtrim(trim((string) (Env::get('APP_URL') ?? '')), '/');

        try {
            OutboxServices::repository()->save(OutboxMessage::create(
                self::TYPE,
                self::payload($form, $submission, $baseUrl),
            ));
        } catch (Throwable $exception) {
            error_log(sprintf(
                '[forms] could not queue the mail for submission %s: %s',
                $submission->id,
                $exception->getMessage(),
            ));

            return false;
        }

        // Deliver at the end of this request like every other outbox producer;
        // a crash before that leaves the message pending for the next drain.
        OutboxDrain::defer();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(Form $form, FormSubmission $submission, string $baseUrl = ''): array
    {
        $answers = [];
        $answered = $submission->answeredPayload();

        foreach ($form->schema->fields() as $field) {
            if (array_key_exists($field->key, $answered)) {
                $answers[$field->label] = $answered[$field->key];
            }
        }

        $customer = $submission->payload['email'] ?? '';
        $customer = is_string($customer) && false !== filter_var($customer, FILTER_VALIDATE_EMAIL)
            ? $customer
            : '';

        return [
            'submission' => $submission->id,
            'form'       => $form->slug,
            'title'      => $form->title,
            'locale'     => $form->locale,
            'answers'    => $answers,
            'customer'   => $customer,
            // Root-relative works for an operator already signed in; APP_URL
            // makes the same link work from a mail client.
            'link' => $baseUrl . '/mark/forms/' . $form->slug . '/submissions',
        ];
    }

    /**
     * Deliver both messages. A recipient the deployment has not configured is
     * logged and skipped; a transport that refuses a message throws, which is
     * what leaves the outbox row `failed` for a retry.
     */
    public function handle(OutboxMessage $message): void
    {
        $payload = $message->payload();
        $answers = is_array($payload['answers'] ?? null) ? $payload['answers'] : [];
        $title = is_string($payload['title'] ?? null) ? $payload['title'] : '';
        $locale = is_string($payload['locale'] ?? null) ? $payload['locale'] : '';
        $link = is_string($payload['link'] ?? null) ? $payload['link'] : '';
        $customer = is_string($payload['customer'] ?? null) ? $payload['customer'] : '';
        $slovak = str_starts_with($locale, 'sk');

        // No transport and somewhere to send it is a configuration answer, not
        // a transport refusal: name the screen an operator can fix instead of
        // blaming a message that was never handed to a transport.
        if (('' !== $this->organizer || '' !== $customer) && !$this->transportConfigured) {
            throw new RuntimeException('no mail transport is configured; set one at /mark/settings?tab=mail');
        }

        $delivered = false;
        $body = self::answers($answers);

        if ('' === $this->organizer) {
            error_log(sprintf(
                '[forms] "%s" was not sent to the organizer - admin_email is empty; set it at /mark/settings',
                $title,
            ));
        } else {
            $subject = ($slovak ? 'Nová odpoveď: ' : 'New submission: ') . $title;
            $text = $body . "\n\n" . ($slovak ? 'Zobraziť v paneli: ' : 'Open in the panel: ') . $link;

            if (!$this->mailer->send($this->organizer, $subject, $text)) {
                throw new RuntimeException('the organizer mail was not accepted by the transport');
            }

            $delivered = true;
        }

        if ('' !== $customer) {
            $subject = ($slovak ? 'Potvrdenie: ' : 'Confirmation: ') . $title;
            $text = ($slovak
                ? "Ďakujeme, vaša odpoveď bola prijatá.\n\n"
                : "Thank you, your submission was received.\n\n") . $body;

            if (!$this->mailer->send($customer, $subject, $text)) {
                throw new RuntimeException('the customer mail was not accepted by the transport');
            }

            $delivered = true;
        } elseif ($slovak) {
            // Nothing to confirm to: the form has no usable `email` answer.
            error_log(sprintf('[forms] no customer address on "%s"; only the organizer was mailed', $title));
        }

        if (!$delivered && '' !== $link) {
            error_log(sprintf('[forms] no mail was sent for "%s" (%s)', $title, $link));
        }
    }

    /**
     * @param array<mixed> $answers
     */
    private static function answers(array $answers): string
    {
        $lines = [];

        foreach ($answers as $label => $value) {
            if (!is_string($label) || (!is_string($value) && !is_numeric($value))) {
                continue;
            }

            $lines[] = $label . ': ' . (string) $value;
        }

        return implode("\n", $lines);
    }
}
