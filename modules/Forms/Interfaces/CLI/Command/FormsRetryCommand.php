<?php

declare(strict_types = 1);

namespace Modules\Forms\Interfaces\CLI\Command;

use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\CLI\CommandOptions;
use Modules\Forms\Application\FormsServices;
use Modules\Forms\Domain\Entities\FormSubmission;
use RuntimeException;

/**
 * bin/nativa forms:retry — offer unfinished submissions to the handlers again.
 *
 * A submission is stored before its handlers run, and the row records the
 * outcome. That means a handler that threw, or a CLI drain that stopped
 * halfway, leaves a `pending` or `failed` row an operator can retry without
 * re-reading the form. A handler is expected to be idempotent (the reservation
 * handler is), so a retry after a partial run does not duplicate its work.
 *
 * `--dry-run` prints the queue and writes nothing, which is the safe way to
 * see whether a deployment actually has a backlog.
 *
 * A row with a NULL derivation is a submission stored before this column
 * existed. It is never retried: re-deriving years of old submissions would
 * create reservations nobody asked for. Restoring a spam row, by contrast,
 * sets it back to `pending`, which is the one deliberate way in.
 *
 * Options keep the `--limit=N | --limit N` spelling of `outbox:process`:
 *
 *     forms:retry [--limit=N | --limit N] [--dry-run]
 */
final class FormsRetryCommand
{
    private const int DEFAULT_LIMIT = 50;

    /**
     * @param list<string> $argv the command's own arguments, index 0 being the
     *                           command name
     *
     * @return int 0 when every retried row finished, 1 when one failed or an
     *             option was not understood
     */
    public static function run(array $argv, CliOutput $output): int
    {
        try {
            $parsed = CommandOptions::parse(
                array_slice($argv, 1),
                ['limit'],
                ['dry-run'],
            );

            if ([] !== $parsed['positional']) {
                throw new RuntimeException(sprintf('unexpected argument "%s".', $parsed['positional'][0]));
            }

            $options = $parsed['options'];
        } catch (RuntimeException $e) {
            $output->writeln('forms:retry: ' . $e->getMessage());

            return 1;
        }

        $limit = max(1, (int) ($options['limit'] ?? self::DEFAULT_LIMIT));
        $dryRun = isset($options['dry-run']);

        $repository = FormsServices::submissions();

        self::report($output, 'before', $repository->countByDerivation());

        $queue = $repository->derivationQueue($limit);

        if ($dryRun) {
            foreach ($queue as $submission) {
                $output->writeln(sprintf(
                    'would retry %s (%s, %s)',
                    $submission->id,
                    $submission->formSlug,
                    $submission->derivation ?? 'untracked',
                ));
            }

            $output->writeln(sprintf('Would retry: %d row(s) (limit %d)', \count($queue), $limit));

            return 0;
        }

        $done = 0;
        $failed = 0;

        foreach ($queue as $submission) {
            $form = FormsServices::forms()->findById($submission->formId);

            if (null === $form) {
                $repository->setDerivation(
                    $submission->id,
                    FormSubmission::DERIVATION_FAILED,
                    'the form definition was removed',
                );
                ++$failed;

                continue;
            }

            $outcome = FormsServices::submissionHandlers()->handle($form, $submission);

            $repository->setDerivation(
                $submission->id,
                $outcome['ok'] ? FormSubmission::DERIVATION_DONE : FormSubmission::DERIVATION_FAILED,
                $outcome['error'],
            );

            $outcome['ok'] ? ++$done : ++$failed;
        }

        $output->writeln(sprintf('Retried: done=%d failed=%d (limit %d)', $done, $failed, $limit));

        self::report($output, 'after', $repository->countByDerivation());

        return 0 === $failed ? 0 : 1;
    }

    /**
     * @param array{pending: int, done: int, failed: int, skipped: int, untracked: int} $counts
     */
    private static function report(CliOutput $output, string $when, array $counts): void
    {
        $output->writeln(sprintf(
            'Derivation %s: pending=%d failed=%d done=%d skipped=%d untracked=%d',
            $when,
            $counts['pending'],
            $counts['failed'],
            $counts['done'],
            $counts['skipped'],
            $counts['untracked'],
        ));
    }
}
