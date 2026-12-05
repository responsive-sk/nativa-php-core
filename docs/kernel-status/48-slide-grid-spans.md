# Boot 83: a cell can cover several cells

Boot 82 laid a slide out as a grid, one section to one cell.
A 2 x 2 of four short claims was the largest unit the store could express, and
a heading that needed the whole top row cost a heading and an empty cell beside
it.
This round gave a section a rectangle.

## The store: two columns, one default

`presentation_slide_sections` gained two columns through the conditional
`ALTER` the module already uses:

```sql
row_span    INTEGER NOT NULL DEFAULT 1,
column_span INTEGER NOT NULL DEFAULT 1
```

Both defaults describe the cell a section already occupied, so an installed
slice migrates on its next request and a stored section keeps its one cell.
The migration test creates the old table, inserts a row, installs the schema
twice and reads `1` and `1` back.
The fresh install and the ALTER still spell one schema, because the table
creation owns the columns and the ALTER only reaches a table that predates
them.

The unique key `(slide_id, grid_row, grid_column)` is unchanged and still
speaks only about the start cell.
A rectangle is not a coordinate, so the key cannot be the overlap rule: a
section may start in a cell another section already covers and the insert would
pass.
The rule therefore lives in the service, where a list is validated before the
transaction opens.

## The rectangle rule

`SlideLayout::coversArea()` answers whether both opposite corners of a 1 based
rectangle belong to the arrangement.
A grid is rectangular, so those two cells are the only bounds a span can leave,
and a span shorter than one cell is never covered.

`PresentationService::replaceSections()` applies that answer twice:

- the old sections are counted as dropped when the new layout no longer covers
  their whole rectangle, not merely their start cell;
- each new section is refused before the delete when its rectangle leaves the
  layout, when a span is below one, or when it intersects a rectangle already
  placed.

The overlap test is pairwise and the grid is at most sixteen cells, so the
cost is bounded by the same number the form renders.
A refusal writes nothing: validation runs before `beginTransaction()`, and the
`dropped` count is still read before the delete.

## The renderer: an end line, not a new start

The renderer emits `pr-span-rN` and `pr-span-cN` only when the span is larger
than one.
`deck.css` places the cell with the existing `pr-cell-rN` and `pr-cell-cN`
classes, and the span classes extend the end line:

```css
.pr-span-r2 { grid-row-end: span 2; }
.pr-span-c2 { grid-column-end: span 2; }
```

The narrow and print blocks already set `grid-row: auto` and
`grid-column: auto` on every child, and that shorthand clears a start and an
end together, so a spanned section stacks in reading order with the rest.

A rectangle the layout no longer covers is skipped, the same way a start cell
outside the layout always was.
The layout shrink that creates one is repaired by the next save, which counts
the section as dropped.

## The panel: two selects per cell, bounded by the cell

`PresentationMarkUi::slideSections()` reads `row_span` and `column_span` from
the field names, defaults a missing value to one, and refuses a span past the
edge or an overlap with the same two checks the service makes.
That makes the failure a 400 with a sentence rather than an exception in the
store after the form has already promised a save.

`sectionFields()` renders `Rows covered` and `Columns covered` beside the kind.
The options stop at the cell's remaining rows and columns, so the last cell of
a 2 x 2 offers one and one, while 1,1 offers two and two.
A stored span larger than the posted layout is clamped in the form, and the
service's dropped count still reports the section the smaller layout no longer
covers.

The form still renders one field set per cell, including cells under a
section's span.
The hint says to leave those cells empty, and the overlap check refuses a form
that fills one anyway.
That keeps the field names a pure coordinate and adds no hidden index.

## Measured

- Module suite: 77 tests and 552 assertions, from 70 and 515.
- Seven new tests: four in `PresentationGridTest`, three in `PresentationMarkTest`.
- `deck.css`: 17 069 B, from 16 613 B; the installed slice and the catalogue
  measure the same.
- Chromium 158, computed layout at 1280 px: the heading is `grid-row: 1`,
  `grid-column: 1`, `grid-column-end: span 2`, the quote is row 2, column 1,
  and the heading is about twice the quote's width.
- The same page at 600 px: both sections read `auto` for their row and column,
  so the span and the placement are gone and the cells follow reading order.
- `make lint`, `composer cs-fix-dry`, `composer rector-dry`,
  `ScenarioTestBindingContractTest` and `NameOwnershipContractTest` exit 0.
- Changed files: 9 tracked code and spec files, plus this part and its row.

## What it did not close

- No pointer resize and no dragging a section's edge. The two selects are the
  control, and they are bounded by the layout rather than by a free rectangle.
- No automatic reflow for text that fills a larger cell. A wide heading keeps
  the heading style, and a 4 x 4 of long paragraphs still clips.
- The client seed was not regenerated. Its 16 sections import with `1` and `1`,
  because both columns have a default; a span has to be authored in the panel
  or added by a later export.
- A layout shrunk before the next save leaves a rectangle the renderer skips.
  The slide falls back only when nothing else renders, and the save that
  follows counts the dropped section.
