# Boot 82: a slide is a grid of cells

Boot 81 let an operator move a slide with one gesture.
Its shape was still fixed: eyebrow and title on the left, the body on the
right, and the whole deck decided by its `split` setting.
A slide that needs a still beside a quote, or four short claims in a square,
had one place to put them, and that place was a single Markdown body.

This round gave the slide an arrangement of its own.
The store, the renderer and the panel each answer one question, and the
compatibility line is `auto`: a slide that carries it renders exactly what it
rendered before.

## Two closed sets, and why they are enums

`modules/Presentations/Domain/SlideLayout.php` owns the six arrangements:
`auto`, `2x1`, `1x2`, `2x2`, `3x3` and `4x4`, columns first.
`modules/Presentations/Domain/SlideSectionKind.php` owns the four kinds:
`heading`, `text`, `quote` and `media`.
Both are backed enums.

That is not a style choice.
Rule 2 of `docs/name-ownership.md` charges every literal of an owned value,
and a constant class declaring `TEXT = 'text'` would have claimed three
English words the Markdown renderer, the media field and half the test suite
already spell.
The `FormFieldType` lesson (Boot 47) is the same one, and the ledger's
ceilings did not move: `NameOwnershipContractTest` is green at 4 tests and 9
assertions.

`auto` is not an empty grid.
`isGrid()` is false for it, `columns()` and `rows()` are zero, and `covers()`
answers false for every cell.
That single fact is what lets the renderer keep its old branch and what makes
the layout select reversible.

## The store: one column, one table, one unique key

`presentation_slides` gained one column through the conditional `ALTER` the
module already uses:

```sql
layout VARCHAR(10) NOT NULL DEFAULT 'auto'
```

`presentation_slide_sections` holds the cells:

```sql
slide_id     <fk> NOT NULL REFERENCES presentation_slides(id) ON DELETE CASCADE,
grid_row     INTEGER NOT NULL,
grid_column  INTEGER NOT NULL,
kind         VARCHAR(10) NOT NULL,
body         TEXT NOT NULL DEFAULT '',
media        VARCHAR(300) NOT NULL DEFAULT '',
media_alt    VARCHAR(200) NOT NULL DEFAULT '',
UNIQUE (slide_id, grid_row, grid_column)
```

`grid_row` and `grid_column` are not `row` and `position`: the first is a SQL
keyword and the second is the slide's own order.
The unique key is the placement rule itself, so a form bug cannot store two
sections in one cell and the renderer never has to choose.

`ON DELETE CASCADE` is the backstop, not the rule.
SQLite enforces it only with the foreign key pragma on, so `deleteSlide()`
deletes the cells before the slide row and `delete()` deletes the slides
before the deck, which is the belt and braces the module already used.
`deletingASlideTakesItsCells` reads the table directly to prove it.

Both statements are idempotent, and the schema test that installs twice still
passes, because a deployment that installed an earlier slice must migrate on
its next request rather than on a hand run.

## The service: the drop count is read before the delete

`PresentationService` gained three methods.
`sections()` reads one slide's cells row major and `sectionsOf()` reads a
deck's cells in one statement keyed by slide id, because the deck page renders
every slide and a per-slide query in a renderer would be a database in the
wrong layer.

`replaceSections()` replaces a slide's whole cell list in one transaction:

```php
$layout = SlideLayout::tryFrom($slide['layout']) ?? SlideLayout::Auto;
$dropped = 0;

foreach ($this->sections($slideId) as $section) {
    if (!$layout->covers($section['grid_row'], $section['grid_column'])) {
        ++$dropped;
    }
}
```

The count is read before the delete because after it the information is gone.
A repeated cell throws before the transaction, because the unique key would
otherwise turn a caller's bug into a `SQLSTATE` mid-flight, and the panel
cannot build one: its field names are the coordinates.

The method does not `touch()` the deck row.
`updateSlide()` already owns `updated_at`, and a panel save writes both; a
second touch would move one timestamp twice.
The layout and the cells are still two statements, so a crash between them
leaves a layout whose cells the renderer filters, and the next save repairs it.

`addSlide()` and `updateSlide()` read `layout?: string` and default it to
`auto`, so a caller and a fixture written before the column existed keep
working without a type error.

## The renderer: a grid, a fallback, one branch

`DeckRenderer` takes an optional fifth argument, the sections map, and its
`sections()` loop asks each slide's layout:

- `auto`: the markup is untouched, and the deck tests that count
  `class="pr-slide pr-slide--split"` still count three.
- a grid: `<div class="pr-slide__grid pr-grid--2x2">` with one
  `pr-slide__section pr-section--<kind> pr-cell-r2 pr-cell-c1` per cell, in
  reading order, and an empty cell emits nothing.

A grid with no rendered cell falls back to the slide's own eyebrow, title and
body in cell 1,1, keeping the `h1` on the first slide and `h2` elsewhere.
The fallback is why choosing `4x4` cannot blank a slide; the cells come after
the words.

A section's content is a switch and nothing else: a heading is escaped text
because it is a word and not a document, text and quote go through
`MarkdownRenderer`, and media goes through the same `mediaPath()` and
`isVideoPath()` the slide's own media uses.
A path outside `/storage/uploads/` is logged and dropped, the cell is not
emitted, and if the whole grid drops the fallback renders instead.
A section video carries `data-slide-media`, so `deck.js` pauses it when the
slide is left; a slide with several clips plays the first, because the script
selects one per slide.

## The panel: a layout first, its cells after the first save

`PresentationMarkUi::slideRequest()` gained `layout` and a `sections` key, and
`slideSections()` reads `$request->body('cells')` against the posted layout's
bounds.
The coordinates are the field names (`cells[2][3][kind]`), which PHP parses
into a nested array, so the kernel needed no change at all.
A cell with content and no kind is a 400 with a message; an unknown kind, a
media kind without a path and a path without alternative text are the same.

`slideForm()` renders the six layouts and, when the slide already has a grid,
one `<details>` per cell with a kind select, a Markdown textarea, a media
input with its own picker target (`cell-2-2-media`) and an alternative text.
The create screen offers the layout and no cells, because a new slide has no
grid to render yet: choosing `4x4` and saving once reveals its sixteen field
sets on the edit screen.
One form, one POST, one CSRF field, and no new route.

The plan's review caught two ways this could have shipped wrong, and both are
guarded:

- `MarkSlideEditAction::slideData()` had to gain `layout`. Without it the GET
  form would open on `auto` while the store said `2x2`, and the first save
  would stack the slide again.
- `replaceSections()` is called only when the stored layout and the posted
  layout are both grids. An `auto` form renders no cells, so its POST carries
  no `cells`; replacing the rows with that empty list would delete exactly the
  dormant sections the operator asked to keep.

`switchingToAutoKeepsTheCellsDormant` posts `auto`, reads the deck page for the
old markup, then posts `2x2` with no cells and finds the four rows still
there and rendered.

## The sheet, measured

`deck.css` went from 12 324 B to 16 613 B, and the growth is the grid: six
track rules, eight placement rules (`pr-cell-r1` to `pr-cell-c4`), the kind
styles and the quiet title and body overrides a fallback cell needs.
The rows are `minmax(0, 1fr)` so a full 4x4 cannot grow the slide it is
clipped to, and the same reset sits inside the sheet's existing narrow and
print blocks: one column, `grid-row: auto`, `grid-column: auto`, and the cells
follow because the renderer emitted them row major.

The round found one test-only trap worth recording: the sheet is inlined in
the deck page, so an assertion that the page does not contain `pr-grid--`
fails on the stylesheet rather than on the markup.
The assertion names `class="pr-slide__grid` instead, which only markup prints.

## The read at 1280 and 390 px

The form was opened the way an operator opens it: a server on temp databases,
a seeded account, and a published deck whose slide carries a 2 x 2 with all
four cells filled.
The page was screenshotted at 1280 x 1400 and 390 x 1200, and the deck at
1280 x 800 and 390 x 844.

What the read shows:

- The layout select is the first field, it says `2 x 2`, and its hint is one
  line at 1280 and two at 390.
- The slide's own fields follow, and the cells follow them as four `<details>`
  blocks with a `Row 2, column 1` summary. A cell with content opens, an empty
  one stays closed, so a 4 x 4 of empty cells is sixteen summaries and not
  sixteen textareas; the page grows when the operator opens a cell.
- At 390 the panel collapses to its hamburger, the form is one column, the
  path input and its picker button stay on one row, and no field is clipped at
  the right edge. The textareas measure 228 px, which is the panel's own
  field width, not the grid's.
- The deck at 1280 places the heading, the text, the quote and the second text
  in the four cells, the quote keeps its rule, and the grid block is centred in
  the slide with the caption bar over the lower half, as `auto` already lays
  it.
- The deck at 390 stacks the same cells in reading order, keeps the quote's
  indentation, and nothing leaves the viewport.

The eyebrow is absent from both deck reads by design: a grid that carries a
cell prints the cells, and the slide's eyebrow, title and body are the empty
grid's fallback. The title stays the slide's accessible name.

## The keyboard walk, driven by hand

The read above is a picture. This one is key events: Chromium 158 in headless
mode, driven over the DevTools protocol with real `Input.dispatchKeyEvent`
calls, against the same temp databases and a `2x2` slide whose four cells are
filled, with one image in the media library. The operator signed in through
the login form, typed both fields, tabbed to `Sign in` and pressed Enter.

What holds:

- The tab order is the document order and the reading order. The panel's own
  chrome comes first and costs 31 stops, from the skip link to `Logout`; the
  form then runs the layout select, the eyebrow, the title, the tone, the
  media path and its picker, the alternative text, the body and the notes, and
  only then the cells. Each open cell is six stops: its summary, the kind, the
  body, the media path, the picker button and the alternative text.
- A folded cell leaves the tab order. Tab from a closed summary lands on the
  next cell's summary, not on a field nobody can see, so a 4x4 with every cell
  folded is sixteen stops and a 4x4 with every cell open is ninety six.
- A `<details>` toggles from the keyboard. Enter closes it and opens it again,
  Space does the same, and its four fields are in the order only while it is
  open.
- Focus is visible: the focused picker button carries a 2 px solid outline and
  the kind select a 3 px ring.
- Each cell's picker button carries its own target. The button in row 2,
  column 1 opens the library for `cell-2-1-media`, and the one path that fills
  a value puts it there: the cell's field takes the URL and the slide's own
  media field stays empty.

What the walk found open, and did not fix:

- A library item is a `div` with `tabIndex -1`, no role and no key handler.
  `focus()` on it does not take focus, so the keyboard can open the library
  and cannot choose from it. Choosing needs a pointer.
- Opening does not move focus. After Enter the focus stays on the button
  behind the overlay, and Tab walks the page behind it: from the row 2, column
  1 alternative text, through the rest of the 2x2, to `Save slide`. Nothing
  inside the dialog is reached.
- Escape does nothing. The modal stays open.
- The way out is a detour. From `Save slide` three more tabs reach `Close`
  (`Cancel`, `Upload new`, `Close`), and after Enter the focus falls to `body`
  instead of returning to the button that opened the modal.
- The modal is a `div` whose `style.display` is toggled between `block` and
  `none`. It carries no `role="dialog"`, no `aria-modal` and no label, and
  nothing behind it is made inert while it is open.

None of that is the grid's own markup: the field sets, the summaries and the
per-cell target are what they claim. It is the picker Media shares with five
editors, and a fix there is a change of its own rather than a line in this
one.

## What the round measured

- Module suite: 70 tests and 515 assertions, from 55 and 392.
- Full suite: 2 035 tests and 14 215 assertions, 19 skipped.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`,
  `make mago-guard` and `make mago-lint` each exit 0.
- `NameOwnershipContractTest`: 4 tests, 9 assertions, both ceilings unchanged.
- `deck.css`: 16 613 B; the installed slice and the catalogue measure the same.
- Changed files: 17, of them three new (two enums and the grid test).

## What it did not close

- No spans and no merged cells. One section per cell is what the unique key
  can enforce; a span needs an overlap rule and a renderer that resolves it.
- No dragging a section between cells. The cell is chosen by the field set it
  owns, and the reading order is the grid's.
- The keyboard walk above covers the tab order, a folded cell and the
  picker's opening, but not the picker's list: its items are not reachable, so
  the value was filled by a pointer. That is Media's shared surface and stays
  open.
- A 4x4 of long paragraphs clips. The sheet does not auto-fit text, the panel
  hint says a cell holds a line or two, and a paragraph belongs in 2x2.
- The private client's database seed carried five decks without cells when
  this round shipped. A later regeneration laid six slides out in a grid, and
  it installs against the new column because `layout` has a default.
