<?php

declare(strict_types = 1);

namespace Modules\Forms\Domain\Entities;

use DateTimeImmutable;

/**
 * FormSubmission — one stored answer set, and its place in the queue.
 *
 * `payload` is the raw strings the reader submitted, keyed by field key. It is
 * stored raw and escaped at render time, the same rule comments and questions
 * follow: escaping on the way in makes a second escape a double-encode on the
 * page, and it mangles text that legitimately contains punctuation.
 *
 * `STATUS_NEW` is queue depth, not unread state: handling a submission is what
 * clears the badge, because the badge answers "is anything waiting".
 */
final readonly class FormSubmission
{
    public const string STATUS_NEW = 'new';

    public const string STATUS_HANDLED = 'handled';

    /**
     * A row the timing signal did not trust. It is stored rather than dropped,
     * because autofill can submit a real reader's form in under a second, and
     * an organizer can restore it from the inbox.
     */
    public const string STATUS_SPAM = 'spam';

    /**
     * Derivation is the submission's second half: the handlers that turn it
     * into whatever another module owns (a reservation, today). The state lives
     * on this row, in this database, because that is the only place SQLite can
     * write the submission and its outcome together.
     */
    public const string DERIVATION_PENDING = 'pending';

    public const string DERIVATION_DONE = 'done';

    public const string DERIVATION_FAILED = 'failed';

    /**
     * No handler was offered by design: a spam row. Restoring it flips the
     * state back to pending.
     */
    public const string DERIVATION_SKIPPED = 'skipped';

    /**
     * @param array<string, string> $payload
     */
    public function __construct(
        public string $id,
        public string $formId,
        public string $formSlug,
        public string $locale,
        public array $payload,
        public string $status,
        public ?string $ipAddress,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $handledAt = null,
        public ?string $payloadHash = null,
        public ?string $derivation = null,
        public ?string $derivationError = null,
        public ?DateTimeImmutable $derivationAt = null,
    ) {
    }

    /**
     * @param array<string, string> $payload
     */
    public static function create(
        string $formId,
        string $formSlug,
        string $locale,
        array $payload,
        ?string $ipAddress,
        ?string $payloadHash = null,
        string $derivation = self::DERIVATION_PENDING,
        string $status = self::STATUS_NEW,
    ): self {
        return new self(
            bin2hex(random_bytes(16)),
            $formId,
            $formSlug,
            $locale,
            $payload,
            $status,
            $ipAddress,
            new DateTimeImmutable(),
            null,
            $payloadHash,
            $derivation,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $decoded = json_decode((string) ($row['payload'] ?? '{}'), true);
        $payload = [];

        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && (is_string($value) || is_numeric($value))) {
                $payload[$key] = (string) $value;
            }
        }

        return new self(
            (string) ($row['id'] ?? ''),
            (string) ($row['form_id'] ?? ''),
            (string) ($row['form_slug'] ?? ''),
            (string) ($row['locale'] ?? ''),
            $payload,
            (string) ($row['status'] ?? self::STATUS_NEW),
            is_string($row['ip_address'] ?? null) ? $row['ip_address'] : null,
            self::date($row['created_at'] ?? null),
            self::date($row['handled_at'] ?? null),
            is_string($row['payload_hash'] ?? null) ? $row['payload_hash'] : null,
            is_string($row['derivation'] ?? null) ? $row['derivation'] : null,
            is_string($row['derivation_error'] ?? null) ? $row['derivation_error'] : null,
            self::date($row['derivation_at'] ?? null),
        );
    }

    /**
     * The stored answers a reader actually gave: an entry whose value is empty
     * after trimming is a skipped optional field, not an answer. The raw value
     * is returned so a reader's own spacing is still theirs to see, and every
     * renderer reads this list instead of repeating the emptiness test.
     *
     * @return array<string, string>
     */
    public function answeredPayload(): array
    {
        $answered = [];

        foreach ($this->payload as $key => $value) {
            if ('' === trim($value)) {
                continue;
            }

            $answered[$key] = $value;
        }

        return $answered;
    }

    public function isNew(): bool
    {
        return self::STATUS_NEW === $this->status;
    }

    public function isSpam(): bool
    {
        return self::STATUS_SPAM === $this->status;
    }

    /**
     * The row after its handlers were offered to it, or after a retry.
     */
    public function withDerivation(string $state, ?string $error = null): self
    {
        return new self(
            $this->id,
            $this->formId,
            $this->formSlug,
            $this->locale,
            $this->payload,
            $this->status,
            $this->ipAddress,
            $this->createdAt,
            $this->handledAt,
            $this->payloadHash,
            $state,
            $error,
            new DateTimeImmutable(),
        );
    }

    /**
     * The same row restored from spam: the queue sees it again and its
     * derivation starts from the beginning.
     */
    public function restored(): self
    {
        return new self(
            $this->id,
            $this->formId,
            $this->formSlug,
            $this->locale,
            $this->payload,
            self::STATUS_NEW,
            $this->ipAddress,
            $this->createdAt,
            null,
            $this->payloadHash,
            self::DERIVATION_PENDING,
            null,
            null,
        );
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || '' === $value) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
