<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use Modules\Auth\Domain\AuthIdentity;
use Modules\Auth\Domain\Contracts\AuthProvider;
use Modules\Core\Infrastructure\Http\Request;

/**
 * FakeAuthProvider — an AuthProvider configured by a test.
 *
 * The fake answers who the request is, which paths are protected and what
 * they require, and records every noted event. Paths are matched exactly or
 * by a directory prefix, the same rule the real provider uses.
 */
final class FakeAuthProvider implements AuthProvider
{
    /** @var list<array{event: string, context: array<string, mixed>}> */
    private array $events = [];

    /**
     * @param list<string>          $protectedPaths
     * @param array<string, string> $permissions    path or prefix => permission name
     * @param list<string>          $guestOnlyPaths
     */
    public function __construct(
        private ?AuthIdentity $identity = null,
        private readonly array $protectedPaths = [],
        private readonly array $permissions = [],
        private readonly array $guestOnlyPaths = [],
    ) {
    }

    public function identity(Request $request): ?AuthIdentity
    {
        return $this->identity;
    }

    public function setIdentity(?AuthIdentity $identity): void
    {
        $this->identity = $identity;
    }

    public function isProtectedPath(string $path): bool
    {
        foreach ($this->protectedPaths as $protected) {
            if ($path === $protected || str_starts_with($path, rtrim($protected, '/') . '/')) {
                return true;
            }
        }

        return null !== $this->requiredPermission($path);
    }

    public function requiredPermission(string $path): ?string
    {
        foreach ($this->permissions as $prefix => $permission) {
            if ($path === $prefix || str_starts_with($path, rtrim($prefix, '/') . '/')) {
                return $permission;
            }
        }

        return null;
    }

    public function guestOnlyPaths(): array
    {
        return $this->guestOnlyPaths;
    }

    public function noteEvent(string $event, array $context): void
    {
        $this->events[] = ['event' => $event, 'context' => $context];
    }

    /**
     * @return list<array{event: string, context: array<string, mixed>}>
     */
    public function events(): array
    {
        return $this->events;
    }
}
