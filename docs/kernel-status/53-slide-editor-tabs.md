# Boot 88: a slide form in four tabs, and a refusal that names its tab

The folds of Boot 87 answered the size of the form and left a page that
still had to be scrolled to reach the cells: every stage was open on load,
so the operator read the layout, the cells and the notes before the one
control they came for.
A tab shows one stage and keeps every field in the document, which is what
this round measures.

## The bar and the panels

`PresentationMarkUi::stage()` is a `<section class="pra-stage">` with
`data-tab-panel` and `role="tabpanel"`, not a `<details>`.
`tabBar()` builds the panel's own control, `m-tabs__bar` with
`m-tabs__btn`, in the reading order the folds already had: Slide, Media,
Layout, then Cells on a grid slide.
The Cells button carries the filled count, `Cells · 1 of 4 filled`, so the
bar says whether a slide has cells before it is opened.

The buttons are buttons and not links.
The panels are one form, so a navigation would discard a half-written
slide; `slide-tabs.js` writes `?stage=<key>` with `replaceState` instead,
which reloads into the same tab without leaving the page.

Every panel stays in the document, so the POST keeps its shape and a page
whose script did not run shows the stages stacked rather than one.
The cells stay `<details>` inside their panel, because a grid repeats them
and they are the one part that has to fold.

## A refusal opens its own tab

The old rule opened the cells wherever the refusal came from, which put a
missing title and its message in different views on a grid slide.
`slideRequest()` now returns a fifth key, `stage`, naming the earliest tab
an error belongs to, and the two slide actions pass it to `slideForm()` as
`$refusedStage`.
A stage the form does not render, for example `cells` after a layout was
refused, falls back to Slide.

Five refusals were posted from a `2x2` slide and read back from the answer:

| refused field | status | tab opened |
|---|---|---|
| empty title | 400 | Slide, with the Cells tab still in the bar |
| image without alternative text | 400 | Media |
| layout the store does not know | 400 | Layout, three tabs and no cells |
| cell without a kind | 400 | Cells |
| cell background `red` | 400 | Cells |

## What the measurements say

The page was read in Chromium with the viewport 900 px tall, so a page
height of 900 means the content fits the window and does not scroll.
The deck held an `auto` slide and a `2x2` slide with one section.

| state | 1280 before | 1280 after | 390 before | 390 after |
|---|---|---|---|---|
| `auto`, on load | 982 | 900 | 1 027 | 900 |
| `2x2`, on load | 1 006 | 900 | 1 051 | 900 |
| `2x2`, cells open | 2 893 | 900 | 3 110 | 900 |

The form inside the page at 1280 px: 829 -> 512 for `auto`, and 2 740 ->
361 for the grid with its cells open.
After the change every tab fits the window, so opening Cells no longer
grows the page at all.

The form is slightly larger in bytes, because the bar and the panel
attributes are added and nothing is removed:
`auto` 5 131 -> 5 528 (+397 B, +7.7 %) and `2x2` 17 624 -> 18 112
(+488 B, +2.8 %), with the control counts unchanged at 6 inputs / 2 selects
/ 2 textareas for `auto` and 24 / 14 / 5 for the grid.
The old page also opened every stage on load, so the folds did not hide
anything until the operator closed them.

## Working from a tab at 390 px

The narrow screen is where a tab could have become a scroll trap, so the
controls that live in panels were exercised at 390 px:

- the span board sat at 24..366 px with `scrollWidth` 390, and neither the
  board nor the page overflowed;
- `ArrowDown` on the row handle grew a section from one row to two, wrote
  `cells[1][1][row_span]=2` and left the status line naming the new span;
- a pointer drag on the right handle grew the same section from one column
  to two and wrote `cells[1][1][column_span]=2`;
- `Pick from Media` in the Media tab opened `#media-picker-modal` at the
  full 390 px and closed again, with the page still at `scrollWidth` 390.

## Checks

- `vendor/bin/phpunit modules/Presentations/tests`: 97 tests,
  711 assertions, including `aRefusedFieldOpensItsOwnStage`.
- `composer test`: 2 066 tests, 14 432 assertions, 19 skipped.
- `php -l` on the three changed PHP files, `make lint`, and
  `make mago-lint` at 0 issues.
- The module was reinstalled with `module:remove Presentations --force`
  and `module:add Presentations` before every browser read.

The change landed as `9c6b4480` for the tabs and `00cee396` for the
refused field's tab.
