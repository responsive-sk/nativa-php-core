<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use Modules\Users\Domain\Contracts\PasswordResetMailer;

/**
 * RecordingPasswordResetMailer — a PasswordResetMailer that records links.
 *
 * Use it where a reset test needs the delivered token without writing it to
 * disk. The fake never throws, matching the port's contract.
 */
final class RecordingPasswordResetMailer implements PasswordResetMailer
{
    /** @var list<array{email: string, token: string, ttl: int}> */
    private array $sent = [];

    public function sendResetLink(string $email, #[\SensitiveParameter] string $token, int $ttlHours): void
    {
        $this->sent[] = ['email' => $email, 'token' => $token, 'ttl' => $ttlHours];
    }

    /**
     * @return list<array{email: string, token: string, ttl: int}>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * @return array{email: string, token: string, ttl: int}|null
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
