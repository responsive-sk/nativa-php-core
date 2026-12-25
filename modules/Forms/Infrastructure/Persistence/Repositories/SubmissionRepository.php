<?php

declare(strict_types = 1);

namespace Modules\Forms\Infrastructure\Persistence\Repositories;

use Modules\Database\Contracts\ConnectionInterface;
use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\SqlDialect;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Infrastructure\Persistence\Statement;

/**
 * SubmissionRepository — stored answers and the queue they form.
 *
 * `countNew()` is a `COUNT(*)`, not `count(listForForm(...))`: the badge runs
 * on every admin page, and hydrating the rows to count them is a waste that
 * only shows up once a form is used.
 *
 * `recentPayloads()` is bounded on purpose. The result bars are a display aid
 * inside a page render; an unbounded `GROUP BY` over a growing table is a
 * latency bug waiting for the busiest form, so the service tallies the newest
 * N rows in PHP instead.
 */
final readonly class SubmissionRepository
{
    private SqlDialect $dialect;

    public function __construct(private ConnectionInterface $connection)
    {
        $this->dialect = SqlDialect::forDriver(Driver::fromName($connection->driverName()));
    }

    public function insert(FormSubmission $submission): void
    {
        $stmt = Statement::prepare($this->connection,
            'INSERT INTO form_submissions (id, form_id, form_slug, locale, payload, status, ip_address,'
            . ' payload_hash, derivation)'
            . ' VALUES (:id, :form_id, :form_slug, :locale, :payload, :status, :ip, :hash, :derivation)',
        );
        $stmt->execute([
            'id'         => $submission->id,
            'form_id'    => $submission->formId,
            'form_slug'  => $submission->formSlug,
            'locale'     => $submission->locale,
            'payload'    => (string) json_encode($submission->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status'     => $submission->status,
            'ip'         => $submission->ipAddress,
            'hash'       => $submission->payloadHash,
            'derivation' => $submission->derivation,
        ]);
    }

    /**
     * A row with the same answers, stored after `$since` and not marked spam.
     *
     * A spam row is skipped on purpose: a reader whose first attempt was
     * flagged (autofill, a fast submit) must be able to send the same words
     * again once the form has been open long enough.
     */
    public function findDuplicate(string $formId, string $locale, string $hash, string $since): ?FormSubmission
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT * FROM form_submissions WHERE form_id = :id AND locale = :locale'
            . ' AND payload_hash = :hash AND status <> :spam AND created_at >= :since'
            . ' ORDER BY created_at DESC, ' . $this->dialect->insertionOrder() . ' DESC LIMIT 1',
        );
        $stmt->execute([
            'id'     => $formId,
            'locale' => $locale,
            'hash'   => $hash,
            'spam'   => FormSubmission::STATUS_SPAM,
            'since'  => $since,
        ]);

        $row = $stmt->fetch();

        return is_array($row) ? FormSubmission::fromArray($row) : null;
    }

    /**
     * Record what the handlers did with one stored submission.
     */
    public function setDerivation(string $id, string $derivation, ?string $error = null): void
    {
        $stmt = Statement::prepare($this->connection,
            'UPDATE form_submissions SET derivation = :derivation, derivation_error = :error,'
            . ' derivation_at = CURRENT_TIMESTAMP WHERE id = :id',
        );
        $stmt->execute([
            'derivation' => $derivation,
            'error'      => $error,
            'id'         => $id,
        ]);
    }

    /**
     * How many rows sit in each derivation state, so an operator can see the
     * backlog before and after one retry pass.
     *
     * @return array{pending: int, done: int, failed: int, skipped: int, untracked: int}
     */
    public function countByDerivation(): array
    {
        $counts = [
            FormSubmission::DERIVATION_PENDING => 0,
            FormSubmission::DERIVATION_DONE    => 0,
            FormSubmission::DERIVATION_FAILED  => 0,
            FormSubmission::DERIVATION_SKIPPED => 0,
            'untracked'                        => 0,
        ];

        $stmt = Statement::prepare($this->connection,
            'SELECT derivation, COUNT(*) AS total FROM form_submissions GROUP BY derivation',
        );
        $stmt->execute();

        foreach ($stmt->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }

            $state = is_string($row['derivation'] ?? null) ? $row['derivation'] : 'untracked';

            if (\array_key_exists($state, $counts)) {
                $counts[$state] = (int) ($row['total'] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * Rows whose derivation did not finish, oldest first.
     *
     * A NULL row is a submission stored before derivation tracking existed. It
     * is never returned: re-deriving years of old submissions would create
     * reservations nobody asked for.
     *
     * @return list<FormSubmission>
     */
    public function derivationQueue(int $limit): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT * FROM form_submissions WHERE derivation IN (:pending, :failed)'
            . ' ORDER BY created_at ASC, ' . $this->dialect->insertionOrder() . ' ASC LIMIT :limit',
        );
        $stmt->bindValue(':pending', FormSubmission::DERIVATION_PENDING);
        $stmt->bindValue(':failed', FormSubmission::DERIVATION_FAILED);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        $submissions = [];

        foreach ($stmt->fetchAll() as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $submissions[] = FormSubmission::fromArray($row);
            }
        }

        return $submissions;
    }

    /**
     * Put a spam row back in the queue, with its derivation restarted.
     *
     * Returns the stored row when it was spam and is now new, null otherwise,
     * so a repeated restore is a no-op rather than a second audit row.
     */
    public function restoreFromSpam(string $id): ?FormSubmission
    {
        $stmt = Statement::prepare($this->connection,
            'UPDATE form_submissions SET status = :new, handled_at = NULL,'
            . ' derivation = :pending, derivation_error = NULL, derivation_at = NULL'
            . ' WHERE id = :id AND status = :spam',
        );
        $stmt->execute([
            'new'     => FormSubmission::STATUS_NEW,
            'pending' => FormSubmission::DERIVATION_PENDING,
            'spam'    => FormSubmission::STATUS_SPAM,
            'id'      => $id,
        ]);

        return $stmt->rowCount() > 0 ? $this->findById($id) : null;
    }

    /**
     * @return list<FormSubmission>
     */
    public function listForForm(string $formId): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT * FROM form_submissions WHERE form_id = :id ORDER BY created_at DESC, '
            . $this->dialect->insertionOrder() . ' DESC',
        );
        $stmt->execute(['id' => $formId]);

        $submissions = [];

        foreach ($stmt->fetchAll() as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $submissions[] = FormSubmission::fromArray($row);
            }
        }

        return $submissions;
    }

    public function findById(string $id): ?FormSubmission
    {
        $stmt = Statement::prepare($this->connection, 'SELECT * FROM form_submissions WHERE id = :id');
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch();

        return is_array($row) ? FormSubmission::fromArray($row) : null;
    }

    /**
     * How many submissions are WAITING for a moderator. Queue depth, not an
     * unread marker: handling is what clears it.
     */
    public function countNew(): int
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT COUNT(*) FROM form_submissions WHERE status = :status',
        );
        $stmt->execute(['status' => FormSubmission::STATUS_NEW]);

        return (int) $stmt->fetchColumn();
    }

    public function countNewForForm(string $formId): int
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT COUNT(*) FROM form_submissions WHERE form_id = :id AND status = :status',
        );
        $stmt->execute(['id' => $formId, 'status' => FormSubmission::STATUS_NEW]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Mark one submission handled. Idempotent: a second POST changes nothing,
     * and the inbox stays consistent.
     */
    public function markHandled(string $id): void
    {
        $stmt = Statement::prepare($this->connection,
            'UPDATE form_submissions SET status = :handled, handled_at = CURRENT_TIMESTAMP'
            . ' WHERE id = :id AND status = :new',
        );
        $stmt->execute([
            'handled' => FormSubmission::STATUS_HANDLED,
            'new'     => FormSubmission::STATUS_NEW,
            'id'      => $id,
        ]);
    }

    public function delete(string $id): void
    {
        Statement::prepare($this->connection, 'DELETE FROM form_submissions WHERE id = :id')
            ->execute(['id' => $id]);
    }

    /**
     * The newest payloads of one form, for the result bars.
     *
     * @return list<array<string, string>>
     */
    public function recentPayloads(string $formId, int $limit): array
    {
        $stmt = Statement::prepare($this->connection,
            'SELECT payload FROM form_submissions WHERE form_id = :id AND status <> :spam'
            . ' ORDER BY created_at DESC, ' . $this->dialect->insertionOrder() . ' DESC LIMIT :limit',
        );
        $stmt->bindValue(':id', $formId);
        $stmt->bindValue(':spam', FormSubmission::STATUS_SPAM);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        $payloads = [];

        foreach ($stmt->fetchAll() as $row) {
            $decoded = is_array($row) ? json_decode((string) ($row['payload'] ?? '{}'), true) : null;

            if (!is_array($decoded)) {
                continue;
            }

            $payload = [];

            foreach ($decoded as $key => $value) {
                if (is_string($key) && (is_string($value) || is_numeric($value))) {
                    $payload[$key] = (string) $value;
                }
            }

            $payloads[] = $payload;
        }

        return $payloads;
    }
}
