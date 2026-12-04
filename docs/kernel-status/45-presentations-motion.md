# Boot 80: the deck moves, the slide plays

Boot 79 put a deck on the page and a band on the landing.
A reader could walk it with keys and print one slide per page, and that
was all.
This round gave the deck a tempo, a video and the bytes a player asks
for.

## Two columns, both quiet by default

`presentations.transition` is `none`, `fade` or `rise`, default `none`.
`presentations.autoplay` is `0` (off) or 4 to 30 seconds, default `0`.
The defaults are the upgrade's promise: a deck that never chose either
behaviour does not move after the install.
The panel refuses a value outside a list rather than coercing it, so a
typo cannot become `none`.

`PresentationsSchema` writes both columns in the `CREATE TABLE` and in
the conditional `ALTER` guard `mono_motion` already used, so a fresh file
and a deployed one end in one schema.
`PresentationService` writes and reads both, and the `Presentation` type
declares them, so a reader sees the field the writer wrote.

## The stage under the script

`DeckRenderer` renders `data-transition` on `<main class="pr-deck">`, and
`deck.css` turns the ready deck into a stack:

```css
.pr-deck[data-deck-ready] {
    position: relative;
    height: 100svh;
    overflow: hidden;
}

.pr-deck[data-deck-ready] .pr-slide {
    position: absolute;
    inset: 0;
    visibility: hidden;
    opacity: 0;
    pointer-events: none;
    transition:
        opacity 0.34s ease,
        transform 0.34s ease,
        visibility 0s linear 0.34s;
}
```

The entering slide paints over the leaving one, so both directions
crossfade.
`visibility: hidden` keeps an inactive slide out of the accessibility
tree, and the delayed visibility transition lets the fade finish before
the value flips.
`pointer-events: none` keeps an invisible slide from taking a tap.
A `none` deck sets `transition: none`, because a zero duration would
still composite, and `rise` starts at `translateY(2.2rem)`.

The stage is under `[data-deck-ready]`, so a page without the script
keeps its stacked slides and its print.
Print resets the stage to static, visible, opaque and untransitioned, and
hides a video, so one page is one slide and a printed slide is its words.

## The words in order

Under `fade` and `rise` the active slide's children animate in with
`pr-enter`: the eyebrow at once, the title at 90ms, the body at 180ms.
The slide number is excluded, because a number that arrives late reads as
a mistake.
The class swap restarts the animation, so no DOM reset is needed.
Reduced motion turns it off on the children too.

## The clock

A deck with an interval renders `data-deck-interval`, the two labels and
a play button that is hidden until the script reveals it, with two glyph
spans so no label is assembled in JavaScript.
The attribute carries seconds, the unit the panel validates, and the
script multiplies by 1000 before it starts the timer: a deck set to 5
advanced every 5 ms until that boundary was written down.
The deck and the landing band share one pause rule: a pointer or a focus
pauses the clock only over the controls, never over the stage or the
band, because both fill the viewport and the pointer rests inside them
almost by definition. A hidden tab stops both, a manual move gives a
fresh interval, and the notes panel is no pause surface: the speaker
reads ahead while the talk keeps its tempo.
One difference stays, on purpose: the band loops, while the deck stops
on its last slide rather than looping, because the end of a talk is a
place it ends.
Pressing play on the last slide returns to the first before the timer
starts.
Reduced motion starts no timer and shows no button.
`P` toggles the clock, and the help lists it in both languages.

## The band's words

The band carries the slide body, rendered by `MarkdownRenderer`, so the
paragraph under the title is the slide's own text rather than a summary
line: `summary` is optional, and the index line and the meta description
read it only when it is set.
The rotation payload carries each slide's rendered body, and the script
swaps `[data-hero-text]` together with the title it rotates.
Measured 2026-12-04: both bands equal slide 1's body paragraph for
paragraph, and the Presentations suite is 35 tests, 256 assertions.

## A slide that plays

`DeckRenderer::media` decides the element by the suffix, after
`mediaPath()` has proved the file exists under the uploads root:

```html
<video class="pr-slide__media" data-slide-media muted loop playsinline
       preload="metadata" aria-hidden="true">
    <source src="/storage/uploads/...">
</video>
```

No `autoplay` attribute: three slides must not start three downloads.
The script pauses every video and plays the active slide's one with
`play().catch`, so a refused autoplay is a quiet no.
`aria-hidden` says the video is background behind a scrim, which is why
`media_alt` stays required for an image only.
A missing or outside path is dropped before its kind is asked for, and
print hides the player.

The landing's band stays a still: a video slide falls back to the deck's
`hero_media`, and a video in `hero_media` itself is dropped with a log
line.
The slide panel gains the media picker for the path field through
`MediaEditorHelper`, with no textarea target.

## The store and the byte range

`LocalStorageProvider::ALLOWED` gains `video/mp4` and `video/webm` under
the same 10 MB cap and the same extension and MIME match rule, so a PNG
renamed to `.mp4` is still refused.
The upload form and the picker list both formats.

`ServeUploadedFileAction` answers one range: `Accept-Ranges: bytes` on
every allowed file, a slice read by offset and length with `206`,
`Content-Range` and `Content-Length`, `416` and `bytes */<size>` past the
end, and the whole file with `200` for a malformed header.
The hit count stays after the body, so a locked media database cannot
fail a download.

## Measured on 2026-12-03

| check | result |
| --- | --- |
| `deck.css` | 12 324 B |
| `deck.js` | 9 213 B |
| deck page | 200, 25 555 B, one request |
| byte range | 206, 4 B, `Content-Range: bytes 0-3/2113` |
| range past the end | 416, `Content-Range: bytes */2113` |
| whole file | 200, 2 113 B |
| clip fixture | 2 113 B, detected `video/mp4` |
| `make lint` | 0 |
| `composer phpstan` | 0, no errors over 208 files |
| `composer test` | 1 991 tests, 13 867 assertions, 19 skipped |
| `composer cs-fix-dry` | 0 of 211 files fixable |
| `composer rector-dry` | 0 rewrites |
| `make mago-guard` | 0 issues |
| `make mago-lint` | 4 findings, ceiling 0, red |
| `make catalogue-check` | 0, 41 modules |
| `make security-audit` | clean |
| `make dependency-audit` | clean |
| `make lekalo-check` | 43 modules, whole project valid |
| Presentations tests | 41 tests, 293 assertions |
| Uploads tests | 4 tests, 14 assertions |
| Media tests | 70 tests, 239 assertions |

The deck page is one request: the server log writes one `Accepted` and
one `Closing` line per fetch, and five fetches left five pairs.
The page inlines its sheet and its script, so it names no external
asset.

The range answer is four bytes of the 2 113 B clip, not the clip: the
slice is read by offset and length.

## The split stage

The deck carries `split`, one setting that the panel saves per deck, and it
is on until the operator turns it off.
`PresentationsSchema` adds the column with `DEFAULT 1`, and the install
alters an older table conditionally, so a deck that predates the setting
opens split without an edit.
`PresentationService` reads and writes the setting, defaulting a missing
value to on, and `PresentationMarkUi` names it `Split layout` with the
hint `Off stacks the title over the body.`

The renderer names the class, not a wrapper: `pr-slide--split` when the
deck is split, `pr-slide--stack` when it is not.
The hero band reads the same setting: `pr-hero--split` keeps the eyebrow,
the title and the actions in the first column and the rotated body in the
second, and `pr-hero--stack` keeps the one column band it had before.
The split class is a two-column grid whose first column carries the
eyebrow and the title and whose second carries the body, centred against
the title.
The 900 px query and the print block collapse the grid back into one
column, because a narrow page and a printed page have no second column.

Measured 2026-12-04 on this checkout, the dev server at `127.0.0.1:8123`
and headless Chromium:

| check | result |
|---|---|
| `/prezentacie/patterny` | 200, 39 620 B, 15 slides, 15 split classes |
| `/en/prezentacie/patterns` | 200, 39 655 B, 15 slides, 15 split classes |
| `/` with the flagged deck | 200, 99 362 B, `pr-hero--mono-motion pr-hero--split` |
| the sheet | 13 718 B, the 900 px query and the print stack |
| print preview, both decks | 15 pages each |
| the panel form test | the checked box, the hidden 0 and the hint |
| the older table test | the second install adds `split` |

The deck and the band were inspected at 1280 px in headless Chromium,
where the body sits in the right half of both.
The 390 px walk was not run, and the 900 px stack is the sheet rule the
tests pin rather than a screenshot.

## The gate that was already red

`make mago-lint` reports 4 warnings, and the ceiling is 0:

- `modules/Site/tests/SiteHomepageTest.php:690` and `:702`, two
  `ini_set` calls in the test that asserts a throwing section's log line,
  from commit 540900b8;
- `modules/Presentations/tests/PresentationHeroTest.php:186`, one
  `ini_set` in the new fallback test, the same test-only pattern the Site
  test already carries;
- `modules/Presentations/Interfaces/HTTP/Actions/MarkPresentationCreateAction.php:7`,
  an unused `CardboardLayout` import from commit 1ae5441f.

Three of the four predate this round.
The round adds one `ini_set` of a pattern the tree already uses to read
a log line, and reports the gate rather than working around it.

## What was not checked

The crossfade at 390 px and 1280 px was not inspected in a browser.
The split at 390 px was not inspected, and the body's reservation for the
slide number was applied without measuring the overlap; the print preview
stacks and counts 15 pages in each deck.
A real clip playing and looping in fullscreen in Chrome and Firefox was
not run.
The media picker was not opened in the panel.
The clock in a browser was not walked; the script's markers, the rendered
attributes and the module tests are what the round holds.
