<?php

declare(strict_types = 1);

namespace Tests\Domain;

use Modules\Core\Domain\ShellNavItem;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ShellNavItemTest — the navigation value the shell chrome renders.
 *
 * The item carries a label, an optional translation key and nested children.
 * Replacing the label with a translated one keeps the rest of the item and
 * leaves the original untouched.
 */
final class ShellNavItemTest extends TestCase
{
    #[Test]
    public function childrenAreReportedAndWithLabelKeepsTheRestOfTheItem(): void
    {
        $child = new ShellNavItem('Deep', '/deep');
        $item = new ShellNavItem(
            'Label',
            '/blog',
            active: true,
            external: false,
            children: [$child],
            translationKey: 'nav.probe',
        );

        self::assertFalse($child->hasChildren());
        self::assertTrue($item->hasChildren());

        $renamed = $item->withLabel('Translated');

        self::assertSame('Translated', $renamed->label);
        self::assertSame($item->href, $renamed->href);
        self::assertSame($item->active, $renamed->active);
        self::assertSame($item->external, $renamed->external);
        self::assertSame($item->children, $renamed->children);
        self::assertSame('nav.probe', $renamed->translationKey);
        self::assertSame('Label', $item->label, 'The original item is unchanged.');
    }
}
