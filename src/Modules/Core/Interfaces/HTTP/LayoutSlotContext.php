<?php

declare(strict_types = 1);

namespace Modules\Core\Interfaces\HTTP;

use Modules\Core\Domain\PageSurface;

/**
 * The facts a layout slot provider sees for one page render.
 *
 * The context carries no request object and no database handle: a provider
 * gets the path the shell was given, the resolved surface key and the active
 * theme name.
 */
final readonly class LayoutSlotContext
{
    public function __construct(
        public string $currentPath,
        public string $surface,
        public string $theme,
    ) {
    }

    /**
     * Build the context with the surface normalised to a declared key.
     */
    public static function for(string $currentPath, ?string $surface, string $theme): self
    {
        return new self($currentPath, PageSurface::orPage($surface), $theme);
    }
}
