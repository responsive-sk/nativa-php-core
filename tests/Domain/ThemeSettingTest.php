<?php

declare(strict_types = 1);

namespace Tests\Domain;

use Modules\Core\Domain\ThemeSetting;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ThemeSettingTest — one field a theme declares as admin-editable.
 *
 * The form renders the choices, the save path checks the value and the
 * renderer falls back to a usable value when a theme declares a default its
 * own field would reject.
 */
final class ThemeSettingTest extends TestCase
{
    #[Test]
    public function aSelectFieldAcceptsItsOptionsAndLabelsThem(): void
    {
        $field = ThemeSetting::select(
            'nav_toggle_icon',
            'Menu icon',
            ['auto' => 'Auto', 'burger' => 'Burger'],
            'auto',
        );

        self::assertSame('select', $field->type);
        self::assertTrue($field->hasAcceptableDefault());
        self::assertSame('auto', $field->fallbackValue());
        self::assertTrue($field->accepts(' burger '), 'Padding around a posted choice is trimmed before the lookup.');
        self::assertFalse($field->accepts('unknown choice'));
        self::assertSame('Burger', $field->optionLabel('burger'));
        self::assertSame('unknown choice', $field->optionLabel('unknown choice'));
    }

    #[Test]
    public function anUnacceptableSelectDefaultFallsBackToTheFirstOption(): void
    {
        $field = ThemeSetting::select(
            'nav_toggle_icon',
            'Menu icon',
            ['auto' => 'Auto', 'burger' => 'Burger'],
            'unknown-default',
        );

        self::assertFalse($field->hasAcceptableDefault());
        self::assertSame('auto', $field->fallbackValue());
    }

    #[Test]
    public function aTextFieldAcceptsBoundedTrimmedTextAndFallsBackToEmpty(): void
    {
        $field = ThemeSetting::text('tagline', 'Tagline', '');

        self::assertSame('text', $field->type);
        self::assertSame([], $field->options);
        self::assertFalse($field->hasAcceptableDefault());
        self::assertSame('', $field->fallbackValue(), 'A text field has no option list, so the fallback is empty.');
        self::assertTrue($field->accepts('Short line'));
        self::assertFalse($field->accepts('   '));
        self::assertTrue($field->accepts(str_repeat('x', 200)));
        self::assertFalse($field->accepts(str_repeat('x', 201)));
    }
}
