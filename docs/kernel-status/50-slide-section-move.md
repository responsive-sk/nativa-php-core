# Boot 85: a section moves to the cell it names

Boot 83 gave a section a rectangle and Boot 84 gave its edge a drag.
A section authored in the wrong cell still had to be retyped into another
field set, which is how a move turns into a retyped section and a lost image
path.
This round added the move to the same POST that already carries the cells.

## The form: one field set per anchor, a note per covered cell

`sectionFields()` renders a field set only for the cell a section is anchored
at.
A cell another section covers renders a note naming that anchor and saying
that editing the covering section frees it.
Before this round the same cell rendered an empty field set with a hint to
leave it alone, which was a rule the operator had to remember and the parser
had to refuse.

Each anchor also carries a `Move to` select.
Its first option is the cell the section holds now, and every other cell of
the layout follows as `row:column`.
The select is a convenience, not the rule: the parser still refuses a target
that leaves the layout or lands on another section.

## The parser: re-anchor, then ask the same two questions

`slideSections()` reads `move` from the anchor's field set and re-anchors the
section before the bounds and overlap checks run.
That order is the whole implementation: a move is not a second kind of write,
it is the same placement rule applied to a different cell.
The kind, the body, the media path and the two spans are read from the same
fields, so they travel with the anchor.

Three refusals join the two the span round already had:

- a value that is not a `row:column` pair answers "A section can move only to
  a cell of the layout.";
- a target outside the layout answers "A section cannot move outside the
  layout.";
- a rectangle that would leave the layout from its new anchor answers the
  existing "span past the edge" message.

A move onto a cell another section covers answers the existing
"Two sections cover row R, column C." message.
Every refusal happens before a transaction, so the store is untouched.

## The board and a refused save

A 400 re-renders the posted cells, and a refused save can post two sections in
one cell.
`spanMap()` now keeps the first box when two anchors share a cell rather than
drawing one box over the other.
The store is still unchanged by the refusal; the error page is a picture of
what was posted, and the note under it names the cell that collided.

## Measured

- Module suite: 83 tests and 596 assertions, from 78 and 572.
- Five new tests: a move that keeps its body and span, a move onto a covered
  cell, a move whose rectangle leaves the layout, a move outside the layout,
  and a covered cell rendered as a note.
- The real form for a `2x2` section covering the whole grid: 68 830 B, one
  field set, three covered-cell notes, and a move select with the current cell
  plus the other three.
- Headless Chromium at 1280 px and at 390 px: the same one field set, three
  notes and four-option move select, and no field or document overflow at
  either width.
- The drag check from Boot 84 still passes all nine checks against the same
  form.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-lint` and `make mago-guard` exit 0.

## What it did not close

- No swap. A move onto a covered cell is refused, and the operator frees the
  cell or moves the other section first.
- No drag between cells. The move is a select, so it needs no script and no
  second route.
- No move across slides or decks. A slide's grid is the whole surface.
- A refused move re-renders the posted cells, so the refused section is not
  shown and the operator retries from the slides screen. The store is
  unchanged, and the error names the cell that collided.
