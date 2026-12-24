<?php

declare(strict_types = 1);

namespace Tests\Domain;

use Modules\Core\Domain\Permissions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PermissionsTest — the seed order and the admin-only subset have one owner.
 *
 * The seed reads `all()` in order and the role policy reads `adminOnly()`, so
 * both lists are asserted here where a change to either answers first.
 */
final class PermissionsTest extends TestCase
{
    #[Test]
    public function allReturnsEveryPermissionInSeedOrder(): void
    {
        self::assertSame([
            Permissions::MARK_ACCESS,
            Permissions::CONTENT,
            Permissions::SETTINGS,
            Permissions::USERS,
            Permissions::ROLES,
        ], Permissions::all());
    }

    #[Test]
    public function adminOnlyListsThePermissionsThatCanReshapeAccess(): void
    {
        self::assertSame(
            [Permissions::SETTINGS, Permissions::USERS, Permissions::ROLES],
            Permissions::adminOnly(),
        );
    }
}
