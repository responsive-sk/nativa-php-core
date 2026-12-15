<?php

declare(strict_types = 1);

namespace Modules\Core\Domain;

/**
 * LayoutSlot — the four fixed places the public shell lets a module fill.
 *
 * The enum is the one owner of the slot names. A provider claims one through
 * `#[AsLayoutSlot(slot: LayoutSlot::...)]`, so a misspelled slot cannot be
 * expressed and no second literal owner appears in the tree.
 */
enum LayoutSlot: string
{
    /** After `<body class="...">`, before the theme header. */
    case BodyStart = 'body-start';

    /** Inside the theme's `pageWrap()`, before the page content. */
    case ContentBefore = 'content-before';

    /** Inside the theme's `pageWrap()`, after the page content. */
    case ContentAfter = 'content-after';

    /** After the theme footer, before the toggle script. */
    case BodyEnd = 'body-end';
}
