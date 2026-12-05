# Boot 81: a deck reorders in one drag

Boot 80 gave the deck a tempo and a player.
Its order was still authored one step at a time: every row carried an up arrow
and a down arrow, every press was a POST and a full page reload, and a deck
that arrived out of order cost one round trip per step.

This round made the row itself the control.
The server already owned the hard part, so the round is mostly about which
layer answers which question.

## The store was ready, so the round did not touch it

`PresentationService::renumber()` takes an ordered id list and writes the whole
list inside one transaction, with the `position + 100000` offset that keeps
`UNIQUE (presentation_id, position)` from colliding mid-flight.
`moveSlide()` is a two line caller of it.
`reorderSlides()` is the second caller and the only new store method:

```php
$stored = $this->slideIds($presentationId);
$posted = $orderedIds;
sort($posted);
sort($stored);

if ($posted !== $stored) {
    return false;
}

$this->renumber($presentationId, $orderedIds);
$this->touch($presentationId);
```

`sorted equality` answers every refusal the route needs in one comparison: a
missing id, a repeated one, a different length, another deck's slide.
A refusal writes nothing and returns `false`, and `renumber()` is unchanged,
because the unique range and the transaction were already its job.

## The route, and the path it could not take

`POST /mark/presentations/{id}/order`, name
`presentations.admin.slide.order`, body `order` = comma separated slide ids,
CSRF through the form field the panel's POST middleware already enforces.

- `302` to the slides screen with the toast `Slides reordered`.
- `400` with the message and the screen re-rendered when the list is not the
  deck's, or when one part of `order` is empty or not a number.
- `404` from the same not-found state `MarkSlidesAction` renders.
- `PresentationPageCache::invalidate()` on the success path only.

The path is not `/slides/order`, which the screen's shape suggests.
Measured while writing the route: `Router::matchPass()` walks
`$this->routes` in registration order and returns the first pattern that
matches both the path and the method, and `scanDirectory()` fills that list
from a `RecursiveDirectoryIterator`, which is filesystem order rather than
alphabetical.
`MarkSlideEditAction` answers `GET|POST /mark/presentations/{id}/slides/{slideId}`,
so a checkout that scanned it first would read `order` as a slide id, find no
slide 0, and answer 404.
The order route therefore stands one segment above `{slideId}`, where no other
pattern reaches.
`everyAdminNameTheUiUsesHasARoute` now names it and asserts its URL, so the
name the screen builds and the name the router knows cannot drift apart.

## The script is 4 614 bytes and ships no dependency

`slide-order.js` is a classic script inlined by `PresentationMarkUi::slides()`
through `CardboardLayout::script(InlineJs::file(...))`.
Measured: 4 614 B, against `deck.js` 10 484 B and `hero.js` 7 122 B in the same
module, and `Frontend/packages` is untouched.

Its contract, as the panel needs it:

- Rows are found by `[data-slide-id]` inside `[data-slide-order]`, and the order
  they sit in at init is the revert list.
- The script creates the `<span class="pra-drag-handle" draggable="true">` in
  each row's first cell.
  `draggable` sits on the handle and not on the `<tr>`, because row level
  dragging is uneven across browsers, and the server ships no handle at all, so
  a page whose script did not run offers nothing it cannot honour.
- `dragstart` marks the row, `dragover` marks the row under the pointer and
  prevents the default, `drop` moves the node and posts the ids the table now
  holds, `dragend` clears the marks.
- The POST is `application/x-www-form-urlencoded` to `[data-order-url]`, with
  the token read from the row's own form field.
- Success is `location.assign(response.url)`, because `fetch` follows the `302`
  and only the server can number the rows again and carry the toast.
- A `400` or a network failure puts the rows back where the page rendered them
  and writes the reason into `[data-slide-order-status]`, the `aria-live`
  region the screen renders.

The up and down buttons stay in every row, unchanged.
They are the keyboard path and the no JavaScript path, and the drag is an
addition to them rather than a replacement.

## What the tests hold

`PresentationOrderTest` is new and holds the seam: the order is written as
given, a foreign slide is refused, and a repeated or missing id is refused,
each refusal leaving every position where it was.

`PresentationMarkTest` grew by five:

- `theOrderRouteKeepsTheListItWasGiven` posts the reversed list, reads the
  `302` and its toast, then the stored order and the rendered order.
- `theOrderRouteRefusesAListThatIsNotTheDeck` posts a second deck's slide id
  and reads the `400` and the unchanged positions.
- `theOrderRouteRefusesADuplicateOrMissingSlide` posts a repeated id and a list
  one short.
- `theSlidesScreenMarksItsRowsAndKeepsItsButtons` reads `data-slide-order`,
  `data-order-url`, `data-slide-id`, `data-slide-title`, the status region, the
  four move forms and their tokens, and asserts that no handle and no
  `draggable="true"` came from PHP.
- `theOrderScriptPostsTheRowsItWasGiven` reads the installed script as text and
  asserts the selector, the order URL, the token field, the handle class and
  `location.assign`, because the tree has no browser in its suite.

Measured after the round: the module directory answers 55 tests and 392
assertions, and `make lint`, `composer phpstan`, `composer cs-fix-dry`,
`composer rector-dry`, `make mago-guard` and `make mago-lint` all exit 0 with
zero findings.

One gate caught this round's own draft: the first script test spelled `_token`
twice, and `NameOwnershipContractTest` counts that field's name at 683 places
against a ceiling of 681.
The fix was not a higher ceiling.
`CsrfMiddleware::TOKEN_KEY` is private, so the test now reads the field name off
`CardboardLayout::csrfField()` and asserts that the script posts it.

## What this round did not close

- The drag was not watched in a browser here.
  The suite has no browser, and the session behind `/mark` is not driven from
  this checkout, so the observed evidence is the markup, the script read as
  text, and the route's answers.
  A real drag is a hand check in the running panel, and calling it done without
  one would be a claim nothing measured.
- No touch gesture.
  A pointer drag on a touch device does not raise the drag events, so touch
  operators keep the buttons; a touch handle is a later change with its own
  measurement.
- No undo.
  A mis-drop is corrected by dragging the row back or by the buttons.
- No drag between decks.
  A slide belongs to one deck and the service refuses another deck's id, which
  is why the refusal exists at the seam and not only in the script.
- The positions column is renumbered by the server on the redirect, not live in
  the DOM.
