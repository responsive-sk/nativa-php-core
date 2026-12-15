<?php

declare(strict_types = 1);

namespace Modules\Core\Domain\Contracts;

use Modules\Core\Interfaces\HTTP\LayoutSlotContext;

/**
 * A module's contribution to one fixed place in the public shell.
 *
 * The provider returns HTML bytes. The shell inserts them unchanged, with no
 * escaping, wrapper or separator, so the provider owns the safety and meaning
 * of its markup the same way a theme module owns the markup it returns.
 */
interface LayoutSlotProvider
{
    public function render(LayoutSlotContext $context): string;
}
