# Boot 86: a cell wears the colour or the picture an operator picks

A grid cell held a kind, words, media and a rectangle.
Its surface was the slide's tone and nothing else, so two text cells in one row
read as one block.
This round gives a section an optional background colour and an optional
background picture, both stored with the section and drawn on the deck.

## The value: one shape, one owner

`SlideSectionBackground` owns the syntax the way `SlideLayout` owns the
arrangements.
A stored colour is a six digit hex value with a leading `#`, lower case, or the
empty string for no colour.
The service normalises and refuses anything else before a transaction, and the
panel refuses the same value with a 400, so a style attribute never carries
text nothing checked.
`#rgb`, `rgb()` and alpha are not accepted: a cell's surface is one colour, not
a function the sheet has to parse.

`isLight()` weights the channels the way the eye does and answers whether the
cell needs dark ink.
The deck writes one of two classes, `pr-section--ink-dark` or
`pr-section--ink-light`, so the colours stay in `deck.css` and the module does
not repeat the palette.

## A picture behind the words

A section may also carry a background image, stored in `background_image` as
the path the operator posted.
`DeckRenderer::mediaPath()` is the judge: a local path outside
`/storage/uploads/` or a file that is gone is dropped with the section's log
line, and an absolute https URL renders as stored.
The cell gets `pr-slide__section--image`, `background-size: cover` and
`background-position: center`, plus a `::before` scrim that matches the ink.
A picture alone keeps the sheet's light ink; a colour beside it still decides
the contrast, so a light colour draws a light scrim and dark words over the
photograph.

## The sheet and the panel

A tinted cell adds `pr-slide__section--tinted`, which pads the colour into a
block with rounded corners.
The inline style carries only `background-color:#rrggbb`; the words choose
their ink from the class, so a pastel cell on a dark slide stays readable.

The slide form gives every anchor a `Background` text field next to the
spans, prefilled with the stored value and empty for the slide's own surface.
Beside it a native colour picker writes that same input, and typing a valid
hex moves the swatch, so the operator can pick or paste without two submitted
values. A page whose script did not run keeps the text field.
The next field is `Background image`, with the same Media picker the cell's
own media uses, and the same two accepted shapes: an uploads path or an
absolute https URL.
The field also carries a direct upload: a file input posts through the same
`/mark/media/upload-json` endpoint the library uses, with the same CSRF token
and base64 field, and writes the returned URL into the field.
The operator does not leave the slide, and the library button stays for a
picture somebody already uploaded.
An invalid value answers "A section background is a #rrggbb colour or empty."
and writes no cell.

## Measured

- Module suite: 1606 tests and 7713 assertions before, 1610 and 7742 after.
- Four new tests: the colour round trip and the two inks on the deck page,
  the picture and the dropped local file, the service refusing a non-colour
  without a write, and the panel refusing the same POST with a 400.
- The demo deck `/prezentacie/layout-demo` renders 9 tinted cells over the
  five layouts, in four colours and both ink classes, plus four background
  pictures and one media cell, 200 over HTTP.
- The 2 x 2 form carries one background field per anchor, one picker that
  names it, one image field with its Media target and a direct upload, and the
  stored `#f4d03f` comes back in the value.
- `make mago-lint` exits 0 with 0 issues.

## What it did not close

- No alpha or gradient colours: one opaque colour per cell.
- No video background, focal point or parallax: the picture is `cover` in the
  centre.
- The scrim is fixed per ink, not measured per photograph; a very bright
  picture behind light words still relies on that gradient.
- No per-cell ink override. Contrast is a computation, not a setting.
- The panel's span board keeps its neutral boxes; the colour and the picture
  are read on the deck and in the form's fields.
