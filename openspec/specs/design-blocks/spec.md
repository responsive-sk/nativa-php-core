# design-blocks Specification

## Purpose

A page or an article can place a designed content block in its Markdown body
without editing a theme or a template. A module owns the placeholder that
expands the block and carries the stylesheet the block is drawn with.

## Requirements

### Requirement: Design blocks expand inside rendered content

A class marked `#[AsMarkdownBlock]` in the `Blocks` module SHALL own the
`{{block:<kind>|...}}` placeholder and SHALL expand the kinds `cards`, `steps`,
`quote` and `cta` after Markdown is rendered. Every text value SHALL be escaped
on output. The module stylesheet SHALL be inlined once per rendered document
with the CSP nonce placeholder. An unknown kind SHALL be logged and left
byte-identical.

#### Scenario: Cards render a heading and escaped items

- GIVEN a `cards` placeholder with a heading and two items
- WHEN the block expands
- THEN the heading and two cards are in the markup
- AND markup in an item is escaped
- AND an item with a link makes its label an anchor

- PINS: modules/Blocks/tests/DesignBlockTest.php::cardsRenderEscapedItems

#### Scenario: Steps render an ordered path

- GIVEN a `steps` placeholder with a heading and two items
- WHEN the block expands
- THEN the two items are an ordered list

- PINS: modules/Blocks/tests/DesignBlockTest.php::stepsRenderAnOrderedPath

#### Scenario: A quote renders its text and optional author

- GIVEN a `quote` placeholder with and without an author
- WHEN the block expands
- THEN the text is a blockquote
- AND the author is a caption only when it is written

- PINS: modules/Blocks/tests/DesignBlockTest.php::aQuoteRendersTextAndOptionalAuthor

#### Scenario: A call to action renders its links

- GIVEN a `cta` placeholder with a heading, text and two links
- WHEN the block expands
- THEN the first link is the primary button
- AND the second link is the ghost button

- PINS: modules/Blocks/tests/DesignBlockTest.php::aCallToActionRendersItsLinks

#### Scenario: The stylesheet travels once per document

- GIVEN two blocks in one rendered document
- WHEN both expand
- THEN the stylesheet is inlined once
- AND the style tag carries the CSP nonce placeholder

- PINS: modules/Blocks/tests/DesignBlockTest.php::theStyleTravelsOncePerDocument

#### Scenario: An unknown kind is left untouched

- GIVEN a placeholder whose kind is not one of the four
- WHEN the block expands
- THEN the placeholder is returned byte-identical
- AND one log line names the unknown kind

- PINS: modules/Blocks/tests/DesignBlockTest.php::anUnknownKindIsLeftUntouchedAndLogged

#### Scenario: An empty block renders nothing

- GIVEN a known kind with no usable content
- WHEN the block expands
- THEN nothing is rendered
- AND one log line explains the refusal

- PINS: modules/Blocks/tests/DesignBlockTest.php::anEmptyBlockRendersNothingAndLogsOneLine

### Requirement: Block links use only safe targets

A link target in a design block SHALL be a root-relative path without a
traversal segment or an absolute http(s) URL with a host. Any other target
SHALL NOT become an `href`.

#### Scenario: Unsafe link targets are skipped

- GIVEN a `cta` placeholder with a script URL, a protocol-relative URL, a
  traversal path and one safe path
- WHEN the block expands
- THEN only the safe path is a link

- PINS: modules/Blocks/tests/DesignBlockTest.php::unsafeLinkTargetsAreNotRendered

### Requirement: The block travels through the Markdown seam

The block SHALL be discovered by `MarkdownBlockRegistry` from the `Blocks`
module without a registration list, and `MarkdownRenderer` SHALL expand a
placeholder that stands on its own line without wrapping the block in a
paragraph.

#### Scenario: The renderer leaves a placeholder bare

- GIVEN a paragraph consisting only of a design block placeholder
- WHEN `MarkdownRenderer::render()` renders the document
- THEN the expanded block is not inside a paragraph

- PINS: modules/Blocks/tests/DesignBlockTest.php::theRendererLeavesABlockPlaceholderBare

#### Scenario: The registry discovers the block

- GIVEN the installed tree
- WHEN `MarkdownBlockRegistry::all()` runs
- THEN it contains the `blocks` block

- PINS: modules/Blocks/tests/DesignBlockTest.php::theRegistryDiscoversTheBlock
