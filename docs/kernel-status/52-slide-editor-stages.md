# Boot 87: a slide form in four folds, and lists that fold their writes

The slide form grew one control at a time: a layout, a span, a board, a
move, a colour, a picture and one field set per cell.
Every addition was right on its own, and the form asked an operator to read
all of them at once.

The measured form made that concrete: a `2x2` slide was 84 005 B with 26
inputs, 14 selects and 7 hints, and a `4x4` slide was 101 162 B with 44
inputs and 19 hints, while an `auto` slide was 58 596 B with 8 inputs.
The cells that held a section were open, so the repeated field sets were
what filled the page.

This round folds what repeats and leaves every field where it was.

## The form, in four folds

`PresentationMarkUi::stage()` wraps a title and a body in a `<details>`.
The form now builds four of them in reading order:

- Slide, open: title, eyebrow, tone, body and notes.
- Media, open: the path, the picker and the alternative text.
- Layout, open: the select, its preview and one hint.
- Cells, closed unless the request carries errors.

The cells are the repeated part, so only they start closed.
The layout stays outside them because the cells depend on the layout the
select names.

A refused save passes `[] !== $errors` into `sectionFields()` as its new
`bool $open` parameter, and the Cells group and every cell open with the
error list still above them.
`MarkSlideEditAction` already re-rendered the posted cells on a 400, so the
opened cells are the posted ones and not an empty grid.

## Cells that say what they hold

A folded cell's summary is built from the section it holds, not from its
coordinates alone: `Row 1, column 1 · Heading · 2 columns`.
An empty cell reads `Row 2, column 2 · Empty`, and a one by one cell names no
span.
The Cells summary names the filled count, `Cells · 1 of 4 filled`, so the
group says whether there is work inside before it is opened.

Every field keeps its name, its id and its place in the POST.
The fields are folded, not removed, so a page whose script did not run still
submits the same form.
The cells hint and the board hint merged into one sentence; the `2x2` form
went from 7 hints to 6 and the `4x4` from 19 to 18, because the covered cell
notes stay where the canonical spec requires them.

## Lists that fold their writes

The deck list is three columns now: Deck, Status and Actions.
The title, slug, status, slide count and hero mark stay visible.
The hero toggle and the delete form moved into one `More` disclosure.

The slides list is three columns too: Slide, Layout and Actions.
The row carries its number, title and tone; the layout cell is a badge with
the layout's own word, `Auto` or `2 x 2`, instead of the drawn grid that used
to repeat the tracks in every row.
The two move forms and the delete form sit in one `Move` disclosure; the edit
link stays outside it.

Both disclosures are native `<details>`, so they open without a script.
Both tables are inside `.m-table-scroll`, the panel's existing wrapper, which
keeps the page from overflowing on a narrow screen.
The order script's handle now goes at the start of the first cell, because
that cell holds the number and the title; before the move the glyph rendered
inside the tone line.

## The gate found a name

`SlideSectionBackground::NONE` was the empty string.
The ownership gate reads every owned value, so `''` became a value with an
owner and every empty string in the tree became a second spelling: 4 306
places against a ceiling of 681.
The constant and its regex partner are gone, and `normalize()` holds both
literals; the declaration count came back to its 385 and the literal count
under its ceiling.

## After

| surface | before | after |
|---|---|---|
| `auto` form | 58 596 B, 8 inputs, 2 selects | 59 260 B, 3 folds |
| `2x2` form | 84 005 B, 26 inputs, 14 selects, 7 hints | 84 757 B, 7 folds, 6 hints |
| `4x4` form | 101 162 B, 44 inputs, 26 selects, 19 hints | 101 997 B, 10 folds, 18 hints |
| deck list | 50 776 B, 4 decks, 16 buttons | 51 959 B, 4 decks, 4 disclosures |
| slides list | 66 180 B, 6 rows, 26 buttons, 34 layout cells | 62 110 B, 6 rows, 6 disclosures, 0 layout cells |

The bytes rose a little on the forms because the folds and summaries are
markup; the fields, inputs and selects are the same.
The slides list lost 4 070 B with the drawn layouts, and every row's visible
controls dropped from four to two: edit and `Move`.
A deck row's visible controls dropped from four to three: `Slides`, edit and
`More`.

## Browser

Chromium 158.0.8127.107 read the panel at 1280 px and 390 px from a logged in
development operator, driven over the DevTools protocol.

- The `4x4` editor rendered four stages with Slide, Media and Layout open and
  Cells closed with six folded cells.
- Clicking the Cells summary and then a cell summary opened both.
- Both lists rendered their disclosures closed, and a click opened one.
- The page's `scrollWidth` did not pass `innerWidth` at either width after the
  table wrapper; the deck table scrolls inside its wrapper at 390 px.
- With scripting off, the Cells group still opened on a click, which is the
  browser's own `<details>` and not a script.

The screenshots live in `/tmp` and are not committed.

## What this round did not close

- The covered cell notes stay, because the canonical spec requires a note in
  place of a covered cell's fields. A dense `4x4` still prints them when the
  Cells group opens.
- Dragging a span does not rewrite the folded summary; the next save renders
  the new one.
- The deck table needs a horizontal scroll for its actions at 390 px. The page
  itself does not overflow, but the actions are not all visible at once.
- Touch drag is unchanged; the move buttons inside the disclosure are the
  touch path.

## Verification

`composer test` read 2 061 tests and 14 384 assertions, with 19 skipped.
The module suite's 1 614 tests passed inside it.
`make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`,
`make mago-lint` and `make mago-guard` all exited 0.
