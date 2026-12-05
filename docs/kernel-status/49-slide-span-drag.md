# Boot 84: a span is a gesture

Boot 83 gave a section a rectangle and left two selects as the only control.
Choosing four cells meant reading two numbers off the selects and trusting the
deck to show the rectangle that was meant.
This round put the rectangle on the form as a board, and the edge of a box is
the handle.

## The board: one box per stored section

`PresentationMarkUi::spanMap()` renders a grid of fixed tracks with one box per
stored section, placed by the same row, column and spans the deck uses.
A cell no section covers is a dashed placeholder, so the rectangle can be read
against the layout it sits in.
The board is not rendered when the grid holds no section, because there is no
edge to drag and the field sets are the only thing the operator can fill.

The panel's sheet belongs to the theme, and a module does not add an entry to
it, so the board is drawn with inline styles.
That is the same exemption the CSS-in-PHP contract already records for a
`style` attribute: the rule is about tag bodies built in PHP, not values.
A row track is 64 px, so a 4 x 4 stays four short boxes rather than a page.

## The handles: a pointer and an arrow key

Each box carries a button on its right edge and a button on its bottom edge.
The buttons are not decoration: they are in the tab order, their labels name
the section and the edge, and the arrow keys resize the box.
A drag is not a gesture every operator can perform, and the two selects below
still carry the same values when the script has not run.

The script owns the geometry. One cell is one column track plus the gap, or one
row track plus the gap, read from the board's computed style rather than
repeated as a constant.
The pointer is captured on the handle, so a fast drag that leaves the ten pixel
strip keeps resizing, and a move of one track and one gap rounds to one cell.

`apply()` writes the new spans in three places: the box's data attributes, its
`gridArea`, and the two selects the POST reads. The status region prints the
rectangle in a sentence and says the save is what keeps it.

## The clamp

A box stops at the layout's edge and at another section's rectangle, which are
the same two refusals the service and the parser make.
The check walks the candidate spans from one upwards and stops at the first
that intersects another rectangle.
A grid is at most sixteen cells, so the walk costs nothing worth measuring,
and a refused save can no longer arrive from a drag the form drew.

## Measured

- `slide-grid.js`: 6 723 B, a classic script like `slide-order.js`.
- Module suite: 78 tests and 572 assertions, from 77 and 552.
- One new test, `theSpanMapLetsAnOperatorDragAnEdge`, holds the board, the two
  handles, the two placeholders and the script's names.
- Headless Chromium, against the real form rendered by the module: nine checks
  pass. The board reads 2 x 2, the heading starts as one cell, the right edge
  grows the column span to 2, the row span stays 1, the bottom edge grows the
  row span to 2, the box reads `1 / 1 / span 2 / span 2`, the status names the
  rectangle, `ArrowUp` shrinks the row span back to 1, and the column span
  survives that keyboard step.
- `make lint`, `composer cs-fix-dry`, `composer rector-dry`,
  `make mago-lint` and `make mago-guard` exit 0.
- The client seed regenerated in the same round imports 75 rows through
  `db:import`, and `/prezentacie/demo` answers 200 with one
  `pr-span-r2 pr-span-c2` heading over a `2x2` grid.

## What it did not close

- No dragging a section to another start cell. The edge changes the rectangle;
  the start cell is still the field set's coordinate, and moving it would need
  a second gesture and a second rule.
- No corner handle of its own. The two edges meet, and a pointer on the corner
  picks whichever handle is on top.
- The board reads stored sections only. Text typed into a field set has no box
  until the save, because a box is a row and the form has not written one yet.
- A box cannot grow over another section, so an operator who needs the room
  shrinks or empties the other section first. The refusal is the service's own
  rule, repeated in the gesture rather than removed from it.
