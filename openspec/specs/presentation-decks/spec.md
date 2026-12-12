# presentation-decks Specification

## Purpose

A deck is authored once in the panel and shown two ways: as a fullscreen
presentation at its own address, and, when flagged, as the opening band of
the site's landing. Both read the same rows, so the front door cannot say
something the deck does not. The same deck travels as one Markdown file,
out of the panel and back in.

## Requirements

### Requirement: A deck renders its slides in order

A published presentation SHALL render every slide at `/prezentacie/<slug>`
in its stored order, one slide per section, each with its eyebrow, title,
body and optional media. A draft or an unknown slug SHALL answer 404, not a
preview. The deck SHALL be a complete document with its own head, stylesheet
and script, and SHALL NOT be wrapped in the theme's shell.

#### Scenario: A published deck renders its slides

- GIVEN a published deck with three slides
- WHEN `/prezentacie/<slug>` is requested
- THEN the response is a 200 and carries the three slides in order
- AND each slide carries its own text and its index
- PINS: modules/Presentations/tests/PresentationDeckTest.php::aPublishedDeckRendersItsSlidesInOrder

#### Scenario: A draft is not a public page

- GIVEN a deck whose status is `draft`
- WHEN its slug is requested
- THEN the response is a 404
- AND the body names no slide
- PINS: modules/Presentations/tests/PresentationDeckTest.php::aDraftDeckIsANotFound

#### Scenario: The deck is resolved in its own locale

- GIVEN a Slovak deck and no English deck with the same slug
- WHEN `/en/prezentacie/<slug>` is requested
- THEN the response is a 404
- AND the Slovak address still answers 200
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theDeckIsResolvedInItsOwnLocale

### Requirement: The deck is readable without JavaScript

The server SHALL render every slide into the document, and the sheet SHALL
stack them in reading order when the script has not run. The controls
SHALL be hidden until the script reveals them. No slide text SHALL be built
in JavaScript.

#### Scenario: No script still reads

- GIVEN the deck HTML as served
- WHEN the document is read without the script
- THEN every slide is in the body in order
- AND the controls and the notes panel are hidden
- AND the root does not carry the script's ready marker
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theDeckReadsWithoutJavaScriptAndKeepsItsPrintRules

### Requirement: The deck's controls are an enhancement

The deck script SHALL provide next and previous on the arrow keys, space
and page keys, `Home` and `End`, a hash deep link (`#p3`), a progress
indicator, fullscreen on `f`, speaker notes on `n`, and print styles that
place one slide on each page. Motion SHALL be off under
`prefers-reduced-motion`.

#### Scenario: The script carries the controls and the sheet carries print

- GIVEN the deck's script and stylesheet
- WHEN both are read
- THEN every key the deck documents has a handler
- AND the sheet hides the controls when printing and breaks after each
  slide
- AND the sheet turns transitions off under reduced motion
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theDeckScriptCarriesEveryControl

### Requirement: A flagged deck opens the landing

A published deck flagged as the hero for its locale SHALL render the
landing's hero band through the `homepage-sections` port. The band SHALL
carry the deck's first slide, its summary and a call that opens the deck.
No flagged deck, a draft deck, or a deck with no slides SHALL answer null,
and the site's own hero SHALL stay.

#### Scenario: The hero comes from the flagged deck

- GIVEN a published deck flagged as the hero with a first slide
- WHEN `/` is rendered
- THEN the opening band carries that slide's eyebrow and title
- AND its call links to the deck
- PINS: modules/Presentations/tests/PresentationHeroTest.php::theHeroComesFromTheFlaggedDeck

#### Scenario: A draft is not a hero

- GIVEN a deck flagged as the hero whose status is `draft`
- WHEN `/` is rendered
- THEN the site's own hero is on the page
- AND the draft's title is absent
- PINS: modules/Presentations/tests/PresentationHeroTest.php::aDraftDeckIsNotAHero

#### Scenario: The hero is escaped and local

- GIVEN a flagged deck whose first slide title carries markup and whose
  media path leaves `/storage`
- WHEN the hero is rendered
- THEN the markup is text and not an element
- AND the outside path is not rendered
- PINS: modules/Presentations/tests/PresentationHeroTest.php::theHeroIsEscapedAndLocal

### Requirement: The admin authors decks and slides

The module SHALL offer a Presentations entry in the panel with deck and
slide forms under `/mark`, behind the panel's own gate and CSRF. Saving a
deck SHALL clear the previous hero in the same locale. Moving or deleting a
slide SHALL keep positions contiguous from 1. Every write SHALL invalidate
the cached `/` and `/prezentacie` pages.

#### Scenario: A second hero moves the flag

- GIVEN one published hero in a locale
- WHEN another published deck is flagged as the hero
- THEN the first deck is no longer the hero
- AND the locale has one hero
- PINS: modules/Presentations/tests/PresentationMarkTest.php::oneDeckIsTheHeroPerLocale

#### Scenario: Positions stay contiguous

- GIVEN three slides
- WHEN the third is moved up and the middle one is deleted
- THEN the remaining slides are numbered 1 and 2
- AND the deck renders in that order
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theStoreKeepsSlidesNumberedAndMovesThem

#### Scenario: A write invalidates the pages it changes

- GIVEN a cached `/` and a cached `/prezentacie`
- WHEN a slide is saved
- THEN both cache entries are gone
- AND an unrelated page keeps its entry
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aWriteInvalidatesThePagesItChanges

### Requirement: The deck copy follows the prose rule

No deck field in either locale SHALL carry an em dash, and every slide
SHALL be one idea: a title, and a body that is a sentence, a list, a quote
or a code line, never a paragraph of a page.

#### Scenario: No deck copy carries an em dash

- GIVEN decks authored in both locales
- WHEN every field is read
- THEN no field carries an em dash
- PINS: modules/Presentations/tests/PresentationDeckTest.php::noDeckCopyCarriesAnEmDash

### Requirement: A deck carries one transition and one interval

A deck SHALL store its `transition` as `none`, `fade` or `rise` and its
`autoplay` as `0` (off) or 4 to 30 seconds. Both SHALL default to no
motion and no clock, so a deployed deck keeps its cut until the operator
chooses otherwise, and a value outside either set SHALL be refused rather
than coerced.

#### Scenario: A deck carries its transition

- GIVEN a deck saved with `fade` and `8`
- WHEN its page renders
- THEN `data-transition="fade"` and `data-deck-interval="8"` are on the deck
- AND a deck saved with no choice carries `none` and no interval
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theDeckCarriesItsTransition

#### Scenario: A choice outside the list is refused

- GIVEN a panel form posted with `spin` or with `2` seconds
- WHEN it is saved
- THEN the response is a 400 with a message
- AND the deck is unchanged
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theDeckFormSavesItsTransitionAndItsAutoplay

### Requirement: The deck crossfades between slides when motion is set

With `fade` or `rise` the deck SHALL stack its slides and fade the
entering slide over the leaving one, and with `none` it SHALL cut. The
stage SHALL be declared only under the script's ready marker, and an
inactive slide SHALL leave the accessibility tree and take no tap. A
printed deck SHALL reset the stage to static and opaque.

#### Scenario: The sheet crossfades and still prints

- GIVEN a deck saved with `rise` and a script that has marked it ready
- WHEN the next slide is shown
- THEN the leaving slide fades out as the entering one fades in
- AND an inactive slide is not visible to a screen reader
- AND the print block restores a static, opaque slide
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theSheetCrossfadesAndRestoresPrint

### Requirement: A slide's content enters in order

With `fade` or `rise` the slide's eyebrow, title and body SHALL enter
with a delay of 0, 90 and 180 milliseconds, and the slide number SHALL
not animate. Under `prefers-reduced-motion` no transition and no
animation SHALL run, and a slide SHALL show its words at once.

#### Scenario: The words arrive in order

- GIVEN a deck saved with `fade` and an active slide
- WHEN the slide is shown
- THEN its eyebrow, title and body animate with growing delays
- AND its number does not animate
- AND a reduced-motion browser shows all three at once
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theContentEntersInOrderOnItsSlide

### Requirement: The deck advances by itself only when it is told to

When an interval is set the deck SHALL advance on that interval, SHALL
stop at the last slide, and SHALL carry a play button that is `hidden`
until the script reveals it. Pointing at the deck, focusing inside it or
hiding the tab SHALL stop the clock, and a manual move SHALL restart it,
so a reader gets the full interval on the slide they chose. Under
`prefers-reduced-motion` there SHALL be no clock and no button.

#### Scenario: The clock stops at the end and the button stops it

- GIVEN a deck saved with an interval of 8 seconds
- WHEN it reaches its last slide
- THEN the clock stops and the button reads `play`
- AND pressing it shows the first slide and starts the clock again
- AND a hidden tab runs no clock at all
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theScriptCarriesTheIntervalAndThePause

### Requirement: A slide's media may be a short video

A slide whose `media` is an existing `.mp4` or `.webm` under the uploads
root SHALL render a muted, looping, inline `<video>` behind the scrim, and
an image SHALL render an `<img>` with its alternative text. A video SHALL
need no alternative text, and the script SHALL play only the active
slide's video, so a deck of three slides downloads one clip.

#### Scenario: A video slide renders a player

- GIVEN a slide whose media is an existing clip under the uploads root
- WHEN the deck renders
- THEN the slide carries a muted, looping `<video>` with no autoplay
- AND the script plays the active slide's video only
- AND the print block hides the video
- PINS: modules/Presentations/tests/PresentationDeckTest.php::aVideoSlideRendersAVideoElement

### Requirement: The landing band shows a still

The hero band SHALL render an image only: a slide whose media is a video
SHALL fall back to the deck's own hero image, and a video in that field
SHALL be dropped with the section's log line.

#### Scenario: A video slide leaves the band a still

- GIVEN a flagged deck whose first slide carries a video
- WHEN the landing renders
- THEN the band carries an `<img>` with the deck's hero image
- AND no `<video>` is in the band
- PINS: modules/Presentations/tests/PresentationHeroTest.php::aVideoSlideFallsBackToTheStill

### Requirement: A slide gives the body the right half

The deck SHALL lay every slide out in two columns: the eyebrow and the
title in the left column, the body in the right column, vertically
centred against the title. The deck MAY stack the columns when the deck's
`split` setting is off. A narrow viewport and a printed page SHALL stack
them. A slide without a body SHALL keep its title in the left column and
render no empty body block.

#### Scenario: A slide puts its body in the right half

- GIVEN a published deck whose `split` is on
- WHEN the deck page renders
- THEN every slide carries `pr-slide--split`
- AND the sheet places the eyebrow and the title in the first grid area
  and the body in the second
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theSlideSplitsItsBodyIntoTheRightHalf

#### Scenario: The sheet stacks a narrow page and a printed one

- GIVEN a split deck
- WHEN the viewport is 900 px or narrower, or the page is printed
- THEN the sheet overrides the grid with one column
- AND the title precedes the body in that column
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theSheetStacksAColumnOnANarrowPage

#### Scenario: A slide without a body keeps its title on the left

- GIVEN a slide whose body is empty
- WHEN the deck page renders
- THEN the title keeps the first column
- AND no body block is emitted for the empty half
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theSlideSplitsItsBodyIntoTheRightHalf

### Requirement: The band gives its rotated body the right half

The hero band SHALL follow the deck's `split` and place the body it
rotates in the right half, with the claim and its actions in the left
half. A narrow viewport SHALL stack them.

#### Scenario: The band gives the rotated body the right half

- GIVEN a flagged deck whose `split` is on
- WHEN the landing renders its hero band
- THEN the band carries `pr-hero--split`
- AND the sheet places the eyebrow, the title and the actions in the
  first grid area and the body in the second
- PINS: modules/Presentations/tests/PresentationHeroTest.php::theBandSplitsItsBodyIntoTheRightHalf

### Requirement: The split is a deck setting, on by default

The `split` setting SHALL live on the deck row, default to on, and be
carried by the panel's deck form as a checked box labelled `Split
layout` with the hint `Off stacks the title over the body.` The service
SHALL read a missing value as on, so a row written before the column
existed reads split.

#### Scenario: Stacking is the operator's choice and split is the default

- GIVEN the panel's deck form
- WHEN the operator saves a deck without touching the split box
- THEN the deck stores the split on
- AND a deck saved with the box cleared carries `pr-slide--stack` and
  puts the body back under the title
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theStoreKeepsTheSplitOption

#### Scenario: A row written before the column existed reads split

- GIVEN a deck row without a `split` value
- WHEN the service reads the deck
- THEN the setting reads on
- AND the deck renders as split rather than stacked
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theStoreKeepsTheSplitOption

### Requirement: A slide may lay its content out as a grid

A slide SHALL carry one layout from `auto`, `2x1`, `1x2`, `2x2`, `3x3` and
`4x4`, columns first. `auto` SHALL render the slide as it renders today. A
grid layout SHALL render at most one section per cell, positioned by the
section's row and its column. A section MAY cover a rectangle of cells, and no
two sections SHALL share a cell. A narrow viewport and a printed page SHALL
stack the cells in reading order.

#### Scenario: The grid renders one cell per section

- GIVEN a published slide whose layout is `2x2`, with a heading in cell 1,1
  and a still in cell 2,1
- WHEN the deck page renders
- THEN the slide carries `pr-grid--2x2`
- AND the heading carries `pr-cell-r1 pr-cell-c1` and the still carries
  `pr-cell-r2 pr-cell-c1`
- AND cells 1,2 and 2,2 emit nothing
- PINS: modules/Presentations/tests/PresentationGridTest.php::theDeckRendersTheGridAndItsCells

#### Scenario: A section may cover several cells

- GIVEN a published slide whose layout is `2x2`, with a heading in cell 1,1
  covering both columns and a quote in cell 2,1
- WHEN the deck page renders
- THEN the heading carries `pr-cell-r1 pr-cell-c1 pr-span-c2`
- AND it is one element, not one per covered cell
- AND the quote keeps `pr-cell-r2 pr-cell-c1`
- PINS: modules/Presentations/tests/PresentationGridTest.php::aSectionMayCoverSeveralCells

#### Scenario: A slide with auto keeps today's markup

- GIVEN a slide whose layout is `auto`
- WHEN the deck page renders
- THEN the slide carries the deck's split or stack class
- AND no grid element appears on it
- PINS: modules/Presentations/tests/PresentationDeckTest.php::theSlideSplitsItsBodyIntoTheRightHalf

#### Scenario: The sheet stacks the grid on a narrow page and on paper

- GIVEN a grid slide in a deck
- WHEN the viewport is 900 px or narrower, or the page is printed
- THEN the sheet overrides the grid with one column
- AND every cell drops its row and its column and follows reading order
- PINS: modules/Presentations/tests/PresentationGridTest.php::theGridStacksOnANarrowPageAndInPrint

### Requirement: The panel authors a slide's grid

The panel's slide form SHALL offer the six layouts and, for a grid, one field
set per anchor with its kind, body, media, alternative text and spans. It
SHALL offer only the spans the anchor has room for. A section with no kind, a
span past the layout and a shared cell SHALL be refused. A rectangle outside
the posted layout SHALL be dropped and counted, and a save as `auto` SHALL
leave the cells untouched.

#### Scenario: The form renders the cells of the slide's layout

- GIVEN a slide whose layout is `2x2`
- WHEN its edit screen renders
- THEN the form offers the six layout values
- AND it carries four field sets named `cells[1][1]` to `cells[2][2]`
- AND each field set offers the four kinds and its own picker target
- AND a slide whose layout is `auto` carries no field set
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideFormOffersTheLayoutsAndTheCells

#### Scenario: The form offers the spans a cell can cover

- GIVEN a slide whose layout is `2x2`
- WHEN its edit screen renders
- THEN cell 1,1 offers rows 1 to 2 and columns 1 to 2
- AND cell 2,2 offers a row and a column span of 1 only
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideFormOffersTheLayoutsAndTheCells

#### Scenario: The layout and its cells are stored by one POST

- GIVEN the slide edit form with layout `2x2` and two cells filled
- WHEN it is saved
- THEN the response redirects to the slides screen
- AND the service reads layout `2x2`
- AND it reads both cells with their kinds and bodies
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theLayoutAndItsSectionsAreStored

#### Scenario: A section without a kind is refused

- GIVEN a posted cell with a body and an empty kind
- WHEN the slide is saved
- THEN the response is a 400 with a message
- AND no cell of that slide is written
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aSectionWithoutAKindIsRefused

#### Scenario: A save as auto leaves the grid's cells dormant

- GIVEN a `2x2` slide with four sections
- WHEN the form posts layout `auto`
- THEN the deck renders the slide as today
- AND the four stored cells are still there
- AND a second save as `2x2` carrying no cells, which is what the `auto` form
  posts, stores the layout and renders the four cells in place
- PINS: modules/Presentations/tests/PresentationMarkTest.php::switchingToAutoKeepsTheCellsDormant

#### Scenario: A cell outside the new layout is dropped and counted

- GIVEN a `3x3` slide with a section in cell 3,3
- WHEN the form posts layout `2x2`
- THEN the cell is gone from the store
- AND the cells inside `2x2` stay
- AND the toast names one dropped section
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aSectionOutsideThePostedLayoutIsDroppedAndReported
- PINS: modules/Presentations/tests/PresentationGridTest.php::aSpanTheNewLayoutNoLongerCoversIsDropped

#### Scenario: A span past the layout is refused

- GIVEN a `2x2` slide form
- WHEN a cell in 1,2 posts a column span of 2
- THEN the response is a 400 with a message
- AND no cell of that slide is written
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aSpanOutsideThePostedLayoutIsRefused

#### Scenario: Two sections may not share a cell

- GIVEN a `2x2` slide form
- WHEN one section posts a two row span from 1,1 and another starts at 2,1
- THEN the response is a 400 naming the shared cell
- AND no cell of that slide is written
- PINS: modules/Presentations/tests/PresentationMarkTest.php::twoSectionsOverOneCellAreRefused

### Requirement: The panel resizes and moves a section

A grid form SHALL render a board whose edges resize a section's spans, and the
selects SHALL stay the no-script control. A covered cell SHALL render a note
naming the section that holds it. An anchor SHALL offer a move target that
rewrites its cell in the same POST and keeps its kind, words, media and span.
A move outside the layout, past the edge or onto a covered cell SHALL be
refused without a write.

#### Scenario: An operator resizes a span on the form's board

- GIVEN a `2x2` slide with a heading in cell 1,1 covering both columns
- WHEN its edit screen renders
- THEN the board marks a box at row 1, column 1 with row span 1 and column
  span 2
- AND the box carries a right and a bottom handle
- AND the two cells under the heading are empty placeholders
- AND the page ships the script that writes the span selects
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSpanMapLetsAnOperatorDragAnEdge

#### Scenario: A covered cell is a note

- GIVEN a `2x2` slide whose section at 1,1 covers the whole grid
- WHEN its edit screen renders
- THEN it carries one field set and three notes naming row 1, column 1
- AND the covered cells carry no field of their own
- PINS: modules/Presentations/tests/PresentationMarkTest.php::coveredCellsRenderANoteInsteadOfAFieldSet

#### Scenario: A move carries the section's rectangle

- GIVEN a `2x2` slide with a heading at 1,1 covering two columns
- WHEN the form posts that cell with a move to row 2, column 1
- THEN the response redirects to the slides screen
- AND the heading is stored at row 2, column 1
- AND its body and its column span are the same
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aSectionMovesToTheCellItNames

#### Scenario: A move onto a covered cell is refused

- GIVEN a `2x2` slide with a text section at 1,1 covering two columns and a
  text section at 2,1
- WHEN the first section posts a move to row 2, column 1
- THEN the response is a 400 naming row 2, column 1
- AND both sections stay where they were
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aMoveOntoACoveredCellIsRefused

#### Scenario: A move that leaves the layout is refused

- GIVEN a `2x2` slide with a section at 1,1 covering two columns
- WHEN it posts a move to row 1, column 2
- THEN the response is a 400
- AND the section keeps its anchor and its span
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aMoveOfASpanPastTheEdgeIsRefused

#### Scenario: A move outside the layout is refused

- GIVEN a `2x2` slide with a section at 1,1
- WHEN it posts a move to row 3, column 1
- THEN the response is a 400 with a message
- AND the section keeps its anchor
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aMoveOutsideTheLayoutIsRefused

### Requirement: A grid slide keeps a fallback for its own words

A grid slide with no section that renders SHALL print its own eyebrow, title
and body in its first cell, and its title SHALL stay the slide's accessible
name. A media section SHALL render the still or clip a slide's media renders
and SHALL drop a path outside the uploads root with the section's log line.
The landing band SHALL read the first text or quote section when the slide's
own body is empty.

#### Scenario: An empty grid keeps the slide's own words

- GIVEN a slide whose layout is `4x4` and which has no sections
- WHEN the deck page renders
- THEN its first cell carries the slide's eyebrow, title and body
- AND no other cell is emitted
- PINS: modules/Presentations/tests/PresentationGridTest.php::anEmptyGridKeepsTheSlidesOwnWords

#### Scenario: A media section drops a path outside the uploads root

- GIVEN a `2x2` slide with one media section whose path leaves
  `/storage/uploads/`
- WHEN the deck page renders
- THEN the section emits no element
- AND the grid falls back to the slide's own words
- PINS: modules/Presentations/tests/PresentationGridTest.php::aMediaSectionDropsAPathOutsideTheUploadsRoot

#### Scenario: The band reads the first text section when the slide has no body

- GIVEN a flagged deck whose first slide is a grid slide with no body and a
  text section
- WHEN the landing renders
- THEN the band carries that section's body
- PINS: modules/Presentations/tests/PresentationHeroTest.php::theBandFallsBackToTheFirstTextSection

### Requirement: The panel's slide editor stages its controls

The panel's slide form SHALL present the slide, its media, its layout and its
cells as four labelled tabs in that order, and the bar SHALL switch them
without navigating, so an open form keeps what was typed. Every field SHALL
stay in the document whichever tab is open, and a page with no script SHALL
show the panels stacked rather than hidden. Every field name and refusal
SHALL stay as it is.

#### Scenario: A grid slide opens on Slide with its cells behind a tab

- GIVEN a `2x2` slide with three sections
- WHEN its edit screen renders
- THEN the tabs appear as Slide, Media, Layout and Cells
- AND the form opens on Slide
- AND the Cells tab is not the active one
- AND choosing it shows every cell's fields
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideFormStagesItsControls

#### Scenario: A cell summary names what the cell holds

- GIVEN a `2x2` slide with a heading at 1,1 covering two columns
- WHEN its edit screen renders
- THEN the cell's `<summary>` reads
  `Row 1, column 1 · Heading · 2 columns`
- AND an empty cell reads `Row 2, column 2 · Empty`
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideFormStagesItsControls

#### Scenario: A refused field opens its own tab

- GIVEN a grid slide form that posts an invalid value
- WHEN the form re-renders with its errors
- THEN the tab that holds the refused field is the active one
- AND a refused cell opens Cells with every cell carrying `open`
- AND the error list stays visible at the top of the form
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aRefusedFieldOpensItsOwnStage

#### Scenario: The form still works without scripting

- GIVEN a grid slide
- WHEN the edit screen renders with no script
- THEN the four panels are visible one under another
- AND every cell's kind, text, spans, background and move controls are present
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideFormStagesItsControls

### Requirement: The panel's lists fold their secondary actions

The panel's deck list SHALL show each deck's title, status, slide count and
hero mark in one row, and its slide list SHALL show each slide's number,
title, tone and layout name in one row. The hero, move and delete actions
SHALL sit inside a native disclosure, while the edit link and the drag handle
stay outside it. The slide list SHALL name the layout instead of drawing it.
Every action SHALL keep its form, its CSRF field and its no-script path.

#### Scenario: A deck row keeps its facts and folds its writes

- GIVEN a deck with a title, a status and two slides
- WHEN the deck list renders
- THEN the row shows the title, the status, `2 slides` and its hero mark
- AND the hero form and the delete form are inside a `<details>`
- AND no write form is outside that disclosure
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theDeckListFoldsSecondaryActions

#### Scenario: A slide row names its layout and folds its moves

- GIVEN a `2x2` slide
- WHEN the slides list renders
- THEN its row shows the `2 x 2` badge and no drawn layout cell
- AND the edit link is outside the disclosure
- AND the up, down and delete forms are inside it
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideListFoldsItsMoves

#### Scenario: The lists still work without scripting

- GIVEN a list screen with no script
- WHEN the operator opens a row's disclosure
- THEN the browser opens it
- AND every form inside submits with its CSRF field
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlideListFoldsItsMoves

### Requirement: A deck travels as one Markdown file

Exporting SHALL write one Markdown file per deck at
`<dir>/<locale>/<slug>.md`, whose front matter carries the deck, its slides in
order and each slide's grid sections, and whose body is empty. The path SHALL
agree with the `locale` and `slug` it carries, and an import SHALL match a
deck by that pair, never by a row id.

#### Scenario: An exported deck is one file with an empty body

- GIVEN a published deck with three slides
- WHEN `presentations:export` writes the directory
- THEN one `.md` file exists under `<dir>/<locale>/`
- AND its front matter names the deck and all three slides
- AND its body is empty
- PINS: modules/Presentations/tests/PresentationPortTest.php::anExportedDeckIsOneMarkdownFile

#### Scenario: A deck comes back as it went out

- GIVEN a deck with a `2x2` slide whose heading spans two columns
- WHEN it is exported and imported into an empty table
- THEN the deck fields read the same
- AND the slides are in the same order with their sections and spans
- PINS: modules/Presentations/tests/PresentationPortTest.php::aDeckRoundTripsThroughItsFile

#### Scenario: A path that disagrees with its front matter is refused

- GIVEN a file under `en_US/` whose front matter says `sk_SK`
- WHEN the import runs
- THEN it refuses the file and names both sides
- AND no deck is written
- PINS: modules/Presentations/tests/PresentationPortTest.php::aFilePathMustAgreeWithItsFrontMatter

### Requirement: Import validates the directory before it writes

Import SHALL parse and validate every file before the first write, refusing an
unknown key, a value outside a closed set, a position that is not 1 to n and a
section outside its layout, with the file and line named. An existing deck
SHALL be replaced only with `--force`, `--dry-run` SHALL write nothing, and a
run with a refusal SHALL exit 1 with the tables untouched.

#### Scenario: A bad file leaves the tables untouched

- GIVEN a directory with two valid files and one unknown key
- WHEN the import runs
- THEN it exits 1 naming that file and line
- AND every table row count is what it was before
- PINS: modules/Presentations/tests/PresentationPortTest.php::aBadFileLeavesTheTablesUntouched

#### Scenario: An existing deck needs --force

- GIVEN a deck that already exists in the target tree
- WHEN the file is imported without `--force`
- THEN the command reports the collision and exits 1
- AND the deck keeps its stored title and slides
- PINS: modules/Presentations/tests/PresentationPortTest.php::anExistingDeckNeedsForce

#### Scenario: A dry run writes nothing

- GIVEN a directory of valid files
- WHEN the import runs with `--dry-run`
- THEN it reports what it would create and replace
- AND no deck, slide or section row is added
- PINS: modules/Presentations/tests/PresentationPortTest.php::aDryRunWritesNothing

### Requirement: Replacing a deck is one transaction

Replacing a deck SHALL write the row, its slides and their sections in one
transaction, so a failure leaves the previous deck and its slides as they
were. A create SHALL leave no deck row when its slides cannot be written.

#### Scenario: A failed write leaves the old deck

- GIVEN a deck being replaced by a file with three slides
- WHEN the write fails after the old slides are deleted
- THEN the old deck row is unchanged
- AND its slides and sections are still stored
- PINS: modules/Presentations/tests/PresentationPortTest.php::writingADeckReplacesItsSlidesInOneTransaction

### Requirement: The port reports what did not travel

Each command SHALL print a summary with the counts it changed, and SHALL exit
1 when a file is refused or a directory holds no Markdown file. A media path
the target tree does not have SHALL be reported and kept, and an imported hero
SHALL leave its locale with one hero.

#### Scenario: An empty directory exits one

- GIVEN a directory with no `*.md` file
- WHEN the import runs
- THEN it exits 1 with a message naming the directory
- PINS: modules/Presentations/tests/PresentationPortTest.php::anEmptyDirectoryExitsOne

#### Scenario: Dangling media is reported and kept

- GIVEN a file naming a media path the target tree does not have
- WHEN it is imported
- THEN the report names that path
- AND the stored value is unchanged
- PINS: modules/Presentations/tests/PresentationPortTest.php::danglingMediaIsReportedAndKept

#### Scenario: A hero import keeps one hero per locale

- GIVEN a locale that already has a hero
- WHEN a file flagged `is_hero` is imported with `--force`
- THEN the imported deck is the locale's only hero
- AND `/` and `/prezentacie` are invalidated
- PINS: modules/Presentations/tests/PresentationPortTest.php::aHeroImportKeepsOneHero

### Requirement: The panel reads one file with the codec's own reader

The panel SHALL accept one `.md` file at a time on `/mark/presentations` and
SHALL read it with `DeckMarkdown`, so an uploaded file is refused exactly where
an exported one would be, with the file and the line named. The path rule is
the one exception: a browser hands over bytes and a filename, not a locale
folder, so the filename SHALL NOT be required to agree with the front matter or
the slug. The locale and the slug are still judged by value.

#### Scenario: A downloaded deck comes back as the same deck

- GIVEN a deck the panel offered as a file
- WHEN that file is uploaded through the panel's form
- THEN the deck is stored with the same title
- AND it keeps both of its slides
- PINS: modules/Presentations/tests/PresentationMarkTest.php::anUploadedFileBecomesADeck

#### Scenario: A refused file names itself and writes nothing

- GIVEN a file carrying a key the format does not know
- WHEN it is uploaded
- THEN the panel answers 400 naming the file and the line
- AND the number of stored decks is what it was
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aRefusedFileNamesItsLineAndWritesNothing

### Requirement: The upload has a size limit it checks on the bytes

The panel SHALL read at most 262 144 B of an upload and SHALL refuse a larger
payload with the limit named, writing nothing. The limit SHALL be applied to
the bytes that arrived rather than to the size the browser reported, and a PHP
upload error SHALL be answered in a sentence rather than as a code.

#### Scenario: A file over the limit is refused

- GIVEN an upload one byte over the limit
- WHEN it is posted to the import route
- THEN the panel answers 400 naming the limit
- PINS: modules/Presentations/tests/PresentationMarkTest.php::aFileOverTheLimitIsRefused

### Requirement: An existing deck is replaced only on request

The panel SHALL match an upload to a stored deck by locale and slug. Without
the form's replace field it SHALL refuse, name the pair and leave the stored
deck as it was. With it the deck SHALL be written through
`PresentationService::writeDeck()`, the file's `is_hero` SHALL be applied
through `setHero()`, and `/` and `/prezentacie` SHALL be invalidated once.

#### Scenario: An upload without replace keeps the stored deck

- GIVEN a stored deck and a file carrying its locale and slug
- WHEN the file is uploaded with replace unticked
- THEN the panel answers 400 saying the deck exists
- AND the stored deck keeps its title
- PINS: modules/Presentations/tests/PresentationMarkTest.php::anUploadWithoutReplaceKeepsTheStoredDeck

#### Scenario: An upload with replace overwrites the stored deck

- GIVEN the same file with a new title
- WHEN it is uploaded with replace ticked
- THEN the panel redirects to the list with a toast
- AND the stored deck carries the new title and the file's slides
- PINS: modules/Presentations/tests/PresentationMarkTest.php::anUploadWithReplaceOverwritesTheStoredDeck

### Requirement: The upload asks for the permission its section already has

The route SHALL live under `/mark/presentations` and SHALL therefore require
`Permissions::CONTENT`, the permission every other deck screen asks for. No new
permission SHALL be introduced.

#### Scenario: The upload inherits the section's permission

- GIVEN the panel's path prefix table
- WHEN a path is resolved for `/mark/presentations/import`
- THEN the longest matching prefix is `/mark/presentations`
- AND the permission is `Permissions::CONTENT`
- PINS: tests/Architecture/MarkRoutePolicyTest.php::aDeckUploadPathResolvesToContent

### Requirement: The deck document links its compiled assets

When the Presentations bundle exists, the deck document SHALL link its compiled
`deck` stylesheet in the head and SHALL tag its compiled `deck` script by URL
with the hash in the file name. When the bundle is absent it SHALL keep the
authored CSS and JavaScript inline, byte for byte.

#### Scenario: A built deck is cached by name

- GIVEN `public/dist/presentations/manifest.json` carries the `deck` row
- WHEN the deck document renders
- THEN the head links `assets/deck-<hash>.css`
- AND the body tags `assets/deck-<hash>.js` as a module script
- AND the document carries no inline deck CSS and no authored comment
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theDeckLinksAndScriptsTheHashedFiles

#### Scenario: A build-less deck is unchanged

- GIVEN a tree with no Presentations bundle
- WHEN the deck document renders
- THEN the authored `deck.css` and `deck.js` are inline as today
- AND no `/dist/presentations/` URL appears
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::withoutTheBuildEverySurfaceCarriesTheAuthoredBytes

### Requirement: The landing band inlines the compiled hero

The landing band SHALL keep its inline `<style>` and `<script>` blocks and
SHALL fill them with the compiled `hero` bytes when the bundle exists, and with
the authored bytes otherwise. The inline script SHALL carry no module syntax.

#### Scenario: A built band carries compiled bytes

- GIVEN the Presentations bundle is built
- WHEN the landing band renders
- THEN the style body equals the `hero` row's CSS file
- AND the script body equals the `hero` row's script file, apart from the
  block's indentation
- AND the inline script passes `DeferredScriptFormatTest`
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theLandingCarriesTheCompiledHeroBytes

### Requirement: The index page links its compiled sheet

When the index page renders inside the public shell and the bundle exists, its
sheet SHALL travel as a head stylesheet URL and the content SHALL carry no
inline Presentations sheet. Without the bundle the sheet SHALL stay inline.

#### Scenario: A built index carries no inline sheet

- GIVEN the Presentations bundle is built
- WHEN `/prezentacie` renders
- THEN the head links the hashed `index` stylesheet
- AND the content carries no inline `pr-index` sheet
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theIndexHeadLinksTheHashedSheetAndTagsNoScript

### Requirement: The panel reorders a deck's slides in one gesture

The slide list SHALL let an operator drag a row to a new place, and the drop
SHALL post the deck's slide ids in their new order to one route. The route
SHALL write that order through the service that already renumbers a whole
list in one transaction, and SHALL refuse a list that is not exactly the
deck's own slides. The up and down buttons SHALL stay in every row as the
keyboard and no JavaScript path.

#### Scenario: The posted order is stored and rendered as posted

- GIVEN a published deck with five slides
- WHEN the order route receives the id list in reverse
- THEN it answers 302 back to the slides screen
- AND the screen lists the slides in the posted order, numbered from 1
- AND the stored positions read 1 to 5
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theOrderRouteKeepsTheListItWasGiven

#### Scenario: A list that is not the deck is refused

- GIVEN a deck with three slides and another deck's slide id
- WHEN the order route receives a list naming that foreign id
- THEN it answers 400 with a message
- AND every position in the deck is unchanged
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theOrderRouteRefusesAListThatIsNotTheDeck

#### Scenario: A duplicate or a missing id is refused

- GIVEN a deck with three slides and a list of two ids, one of them repeated
- WHEN the order route receives it
- THEN it answers 400 and writes nothing
- AND the stored order still numbers the slides from 1 without a hole
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theOrderRouteRefusesADuplicateOrMissingSlide

#### Scenario: The buttons stay when the script does not run

- GIVEN the slides screen as served
- WHEN the document is read without the script
- THEN every row still carries its up and down form and its CSRF field
- AND the drag handle is added by the script, not by the server
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theSlidesScreenMarksItsRowsAndKeepsItsButtons
- PINS: modules/Presentations/tests/PresentationMarkTest.php::theOrderScriptPostsTheRowsItWasGiven
