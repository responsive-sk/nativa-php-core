<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use Modules\Users\Domain\Contracts\Mailer;

/**
 * RecordingMailer — a Mailer that keeps every message in memory.
 *
 * The fake answers the transport question the way SendmailMailer or
 * HttpMailer does (a boolean), but writes nothing: a test asserts what was
 * sent and can choose the answer.
 */
final class RecordingMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, text: string}> */
    private array $sent = [];

    public function __construct(private readonly bool $accepts = true)
    {
    }

    public function send(string $to, string $subject, string $text): bool
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'text' => $text];

        return $this->accepts;
    }

    /**
     * @return list<array{to: string, subject: string, text: string}>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    public function count(): int
    {
        return count($this->sent);
    }

    /**
     * @return array{to: string, subject: string, text: string}|null
     */
    public function last(): ?array
    {
        return [] === $this->sent ? null : $this->sent[count($this->sent) - 1];
    }

    public function clear(): void
    {
        $this->sent = [];
    }
}
