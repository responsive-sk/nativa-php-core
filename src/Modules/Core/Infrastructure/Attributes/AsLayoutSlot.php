<?php

declare(strict_types = 1);

namespace Modules\Core\Infrastructure\Attributes;

use Attribute;
use Modules\Core\Domain\LayoutSlot;

/**
 * Marks a class as a provider for one public shell layout slot.
 *
 * Discovery looks for `Modules/<Name>/Interfaces/HTTP/*LayoutSlot.php` files
 * whose class carries this attribute and implements
 * `Modules\Core\Domain\Contracts\LayoutSlotProvider`.
 *
 * `surface` filters by a `PageSurface` key and `path` filters by an absolute
 * path or a segment prefix. A null filter matches every page; when both are
 * set both must match. Lower `priority` renders first, and a tie breaks by
 * class name.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsLayoutSlot
{
    public function __construct(
        public LayoutSlot $slot,
        public ?string $surface = null,
        public ?string $path = null,
        public int $priority = 100,
    ) {
    }
}
