<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use Modules\Core\Domain\Contracts\SecurityEventSink;

/**
 * RecordingSecurityEventSink — collects the kernel's two security events.
 *
 * The kernel raises an authorization denial or a rate-limit trip through this
 * port; this fake keeps them in memory so a test asserts the fact without an
 * outbox table.
 */
final class RecordingSecurityEventSink implements SecurityEventSink
{
    /** @var list<array{path: string, required: string, user_id: string, roles: list<string>, ip: string}> */
    private array $denials = [];

    /** @var list<array{key: string, scope: string, ip: string}> */
    private array $trips = [];

    /**
     * @param list<string> $roles
     */
    public function authorizationDenied(
        string $path,
        string $required,
        string $userId,
        array $roles,
        string $ip,
    ): void {
        $this->denials[] = [
            'path' => $path,
            'required' => $required,
            'user_id' => $userId,
            'roles' => $roles,
            'ip' => $ip,
        ];
    }

    public function rateLimitTripped(string $key, string $scope, string $ip): void
    {
        $this->trips[] = ['key' => $key, 'scope' => $scope, 'ip' => $ip];
    }

    /**
     * @return list<array{path: string, required: string, user_id: string, roles: list<string>, ip: string}>
     */
    public function denials(): array
    {
        return $this->denials;
    }

    /**
     * @return list<array{key: string, scope: string, ip: string}>
     */
    public function trips(): array
    {
        return $this->trips;
    }

    public function clear(): void
    {
        $this->denials = [];
        $this->trips = [];
    }
}
