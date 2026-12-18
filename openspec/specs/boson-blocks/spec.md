# boson-blocks Specification

## Purpose

The Boson theme's landing bands can be placed in a page's Markdown body
without editing the theme or a template. The theme owns the `bo-` markup and
the home sheet that styles it, so the block lives in the theme module and is
discovered through the same Markdown seam as the theme-neutral blocks.

## Requirements

### Requirement: Boson landing bands expand inside rendered content

A class marked `#[AsMarkdownBlock]` in the `Boson` module SHALL own the
`{{boson:<kind>|...}}` placeholder and SHALL expand the kinds `hero`,
`segment`, `surfaces`, `stacks`, `columns`, `accordion`, `compare`, `split`,
`principles` and `cta` after Markdown is rendered. Every text value SHALL be
escaped on output. An unknown kind SHALL be logged and left byte-identical. A
known kind with no usable content SHALL log one line and render nothing.

#### Scenario: The hero band renders escaped copy

- GIVEN a `hero` placeholder with a title, description, two actions and a
  discover label
- WHEN the block expands
- THEN the hero band carries the escaped copy
- AND the first action is the primary button and the second is the ghost
  button
- AND the discover link points at the surfaces band

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theHeroRendersTheBandAndEscapesItsCopy

#### Scenario: The segment band renders text and bullets

- GIVEN a `segment` placeholder with a label, title, text and two bullets
- WHEN the block expands
- THEN the label and title are in the band
- AND the text is a paragraph and the bullets are a list

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theSegmentRendersTextAndBullets

#### Scenario: The surfaces band lights the first cell

- GIVEN a `surfaces` placeholder with a label and two cells
- WHEN the block expands
- THEN the first cell is active and the second is not
- AND the band carries the surfaces anchor

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theSurfacesBandLightsTheFirstCell

#### Scenario: The stacks band numbers its panels

- GIVEN a `stacks` placeholder with an explicit number and one without
- WHEN the block expands
- THEN the explicit number is kept
- AND the second panel is numbered `02`

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theStacksBandNumbersItsPanels

#### Scenario: The columns band renders each column

- GIVEN a `columns` placeholder with two titled columns
- WHEN the block expands
- THEN both columns are in the band with their titles and text

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theColumnsBandRendersEachColumn

#### Scenario: The accordion opens the first item

- GIVEN an `accordion` placeholder with two items
- WHEN the block expands
- THEN the first item is open and the second is closed
- AND each item carries its own id and aria attributes

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theAccordionOpensTheFirstItem

#### Scenario: The compare band renders a ruled table

- GIVEN a `compare` placeholder with a header row and one data row
- WHEN the block expands
- THEN the table carries the roles its role requires
- AND the two sides carry their yes and no modifiers

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theCompareBandRendersARuledTable

#### Scenario: The split band renders its notes and link

- GIVEN a `split` placeholder with a link and two notes
- WHEN the block expands
- THEN the left column carries the link
- AND the right column carries both notes

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theSplitBandRendersItsNotesAndLink

#### Scenario: The principles band renders quotes

- GIVEN a `principles` placeholder with two quotes
- WHEN the block expands
- THEN both quotes are in the band with their captions

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::thePrinciplesBandRendersQuotes

#### Scenario: The cta band renders its actions

- GIVEN a `cta` placeholder with a title, accent and two actions
- WHEN the block expands
- THEN the first action is the primary button and the second is the ghost
  button

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theCtaBandRendersItsActions

#### Scenario: An unknown kind is left untouched

- GIVEN a placeholder whose kind is not one of the ten
- WHEN the block expands
- THEN the placeholder is returned byte-identical
- AND one log line names the unknown kind

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::anUnknownKindIsLeftUntouchedAndLogged

#### Scenario: An empty block renders nothing

- GIVEN a known kind with no usable content
- WHEN the block expands
- THEN nothing is rendered
- AND one log line explains the refusal

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::anEmptyBlockRendersNothingAndLogsOneLine

### Requirement: Block links use only safe targets

A link target in a Boson block SHALL be a root-relative path without a
traversal segment or an absolute http(s) URL with a host. Any other target
SHALL NOT become an `href`.

#### Scenario: Unsafe link targets are skipped

- GIVEN a `cta` placeholder with a script URL, a protocol-relative URL, a
  traversal path and one safe path
- WHEN the block expands
- THEN only the safe path is a link

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::unsafeLinkTargetsAreNotRendered

### Requirement: The block travels through the Markdown seam

The block SHALL be discovered by `MarkdownBlockRegistry` from a grouped theme
module without a registration list, and `MarkdownRenderer` SHALL expand a
placeholder that stands on its own line without wrapping the block in a
paragraph.

#### Scenario: The renderer leaves a placeholder bare

- GIVEN a paragraph consisting only of a Boson block placeholder
- WHEN `MarkdownRenderer::render()` renders the document
- THEN the expanded band is not inside a paragraph

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theRendererLeavesABlockPlaceholderBare

#### Scenario: The registry discovers the block

- GIVEN the installed tree
- WHEN `MarkdownBlockRegistry::all()` runs
- THEN it contains the `boson` block

- PINS: modules/Themes/Boson/tests/BosonBlockTest.php::theRegistryDiscoversTheBlock
