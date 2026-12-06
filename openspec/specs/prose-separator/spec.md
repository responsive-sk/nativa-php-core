# prose-separator Specification

Canonical spec for how prose is written and rendered in this tree: a line ends
where the reader should see a line end, the written form is measured, and the
`>` survives only as the shape of a prefixed heading.

The glyph was a training control for the rhythm, and it was retired on
2026-11-08. The reasoning and the measurement live in `docs/prose-rhythm.md`,
and `AGENTS.md` (rule 13) carries the writing rule. What this spec names is the
behaviour: the renderer breaks where a sentence ends, wraps everywhere else, and
the heading split still reads the character the author wrote.

## Purpose

A writer hard-wraps prose at about 76 characters, and the browser sees one
paragraph where the source has many lines. The renderer's job is to keep the
part of that shape a reader benefits from: a finished sentence starts on its own
line on the page. The part the reader does not benefit from, a wrap in the
middle of a sentence, joins with a space.

A heading is one line, so the prefix split stays inline: `## Časť I > Title`
becomes a prefix span, the glyph and a title span.

The wrapped-file list in `ProseRhythmContractTest` only grows: a file joins it
once its prose is converted, never leaves it. The check cannot judge where a
sentence may be cut, so the examples are the model: verb and object stay
together, a noun keeps its attribute, and a longer line is preferred to a broken
phrase.

```text
the kernel therefore owns the **port**
an interface in `src/Modules/Core/`
and a module owns the implementation.
```

The phase targets that `nativa-minimal` measured stay advice, because the
corpus here already contains those defects, and a gate on the whole tempo would
enforce a rule this repository does not satisfy. `docs/prose-rhythm.md` names
the numbers and says which half is a gate.

## Requirements

### Requirement: A line ends where the reader should see a line end

A source line that ends its sentence SHALL render a break (`<br>`) and start
the next line below it, and a blank line after it SHALL still end the paragraph
as usual. A line that ends on a colon SHALL render the same break, because the
colon introduces what the next line says. Any other break inside a sentence
SHALL join with a space. The same rule SHALL hold inside a list item.

#### Scenario: A sentence that ended starts its line on the page

- GIVEN two sentences on their own source lines, the first ending with a period
- WHEN `MarkdownRenderer::render()` runs
- THEN the output breaks between them (`<br>`)

- PINS: modules/Markdown/tests/MarkdownBlockParagraphTest.php::aParagraphOfProseIsUnaffected

#### Scenario: A soft wrap joins with a space

- GIVEN a sentence broken across two source lines with no sentence end between
- WHEN the renderer runs
- THEN the two lines join with a single space and no break
- AND no glyph is printed, because there is none in the source

- PINS: modules/Markdown/tests/MarkdownBlockParagraphTest.php::aSoftWrapJoinsWithASpace

#### Scenario: A blank line still ends the paragraph

- GIVEN a sentence, a blank line and another sentence
- WHEN the renderer runs
- THEN the two sentences are two paragraphs, each keeping its own shape

- PINS: modules/Markdown/tests/MarkdownBlockParagraphTest.php::aParagraphOfProseIsUnaffected

#### Scenario: A wrapped list item keeps its lines inside the item

- GIVEN a list item whose sentence wraps onto an indented line
- WHEN the renderer runs
- THEN the item is one `<li>` carrying the whole sentence
- AND no paragraph is left beside the list holding the wrapped text

- PINS: modules/Markdown/tests/MarkdownListTest.php::aWrappedItemKeepsItsContinuationInsideTheListItem

### Requirement: A quote line and a list keep their shape

A line that OPENS with `>` and carries text SHALL stay a blockquote. A block
written under the last item of a list SHALL end the list instead of being
swallowed by it.

#### Scenario: A block under the last item ends the list

- GIVEN a list item that is still mid-sentence and a heading under it
- WHEN the renderer runs
- THEN the heading renders as a heading
- AND the item does not carry the heading's text

- PINS: modules/Markdown/tests/MarkdownListTest.php::aHeadingUnderAnItemIsNotSwallowed

#### Scenario: A line that opens with the glyph is still a quote

- GIVEN the Markdown `> quoted line`
- WHEN the renderer runs
- THEN the output is a `<blockquote>`, not a break

- PINS: modules/Markdown/tests/MarkdownBlockParagraphTest.php::aLineOpeningWithAGlyphIsStillAQuote

### Requirement: A list keeps its items and its depth

A blank line between two items of the same list SHALL NOT end it.
An ordered list keeps counting from the item the source wrote, instead of
starting a second `<ol>` at 1. A marker indented under an item SHALL render as
a list inside that item's `<li>`, and a marker at the list's own indentation
SHALL render as the next sibling, whichever shape (`ul` or `ol`) its own marker
names.

#### Scenario: A loose list keeps counting

- GIVEN an ordered list written `1.`, a blank line, `2.`, a blank line, `3.`
- WHEN the renderer runs
- THEN the page carries one `<ol>` with three items
- AND no item restarts the numbering at 1

- PINS: modules/Markdown/tests/MarkdownListTest.php::aBlankLineBetweenItemsKeepsTheListCounting

#### Scenario: An indented marker nests inside its item

- GIVEN a list item with a deeper marker under it
- WHEN the renderer runs
- THEN the nested list renders inside the parent `<li>`
- AND the item after it stays at the parent level

- PINS: modules/Markdown/tests/MarkdownListTest.php::anIndentedListNestsInsideItsParentItem

### Requirement: A heading carries the split inline and keeps its markup

A level-2 heading written `## <prefix> > <title>` SHALL split into a prefix, the
glyph and a title, inlining each part on its own so a title carrying `code`
keeps it. The renderer SHALL NOT emit an em dash of its own: the glyph it prints
is the one the author wrote.

#### Scenario: A prefixed heading splits into three parts

- GIVEN the Markdown `## Časť I > Prvý krok`
- WHEN the renderer runs
- THEN the heading carries the prefix, the glyph and the title as separate spans
- AND the table of contents still reads the whole heading

- PINS: modules/Markdown/tests/MarkdownHeadingTest.php::aPrefixedHeadingIsSplitIntoAPrefixAndATitle

#### Scenario: The renderer never injects an em dash

- GIVEN a heading split on the separator
- WHEN the renderer runs
- THEN the HTML carries no `—`

- PINS: modules/Markdown/tests/MarkdownHeadingTest.php::theRendererNeverInjectsAnEmDash

#### Scenario: A title carrying inline code keeps it

- GIVEN the Markdown `` ## Časť IV > `invalid-method-access`: 313 → 0 ``
- WHEN the renderer runs
- THEN the title span contains the `<code>` element and the rest of the title
- AND the prefix span holds only `Časť IV`

- PINS: modules/Markdown/tests/MarkdownHeadingTest.php::aTitleWithInlineMarkupIsInlinedOnItsOwn

### Requirement: The written form is checked as far as a machine can

Prose in a wrapped file SHALL carry no em dash, and SHALL start each sentence on
its own line. No line that continues a sentence SHALL end on a function word (a
preposition, a conjunction, an auxiliary), because that is the mechanical shadow
of a phrase cut in the wrong place, and no line SHALL run past 100 characters.
A prefix split inside a heading is the one place the glyph is still written.

#### Scenario: A new sentence starts its own line

- GIVEN a paragraph of two sentences
- WHEN the written form is applied
- THEN the first sentence ends its line, and the second starts the next one

- PINS: tests/Content/ProseRhythmContractTest.php::everySentenceStartsItsOwnLine

#### Scenario: A converted file carries no em dash

- GIVEN a file listed as wrapped
- WHEN the rhythm check reads it
- THEN it contains no `—`

- PINS: tests/Content/ProseRhythmContractTest.php::noWrappedFileCarriesAnEmDash

#### Scenario: A continuation line does not end mid-phrase

- GIVEN a line that continues its sentence
- WHEN the rhythm check reads the word before the break
- THEN a preposition, a conjunction or an auxiliary is reported

- PINS: tests/Content/ProseRhythmContractTest.php::noLineEndsOnAFunctionWord

#### Scenario: A line may run long, but not forever

- GIVEN a converted file
- WHEN the rhythm check measures its lines
- THEN every line stays within 100 characters

- PINS: tests/Content/ProseRhythmContractTest.php::noLineExceedsTheWidth

### Requirement: A colon ends its line

A colon in prose SHALL close the line it appears on, and the text it introduces
SHALL start on the next line. The number of colons that keep their text on the
line SHALL only fall: the corpus carries them, and the conversion pass lowers
them one file at a time.

```text
popis musí byť v tabuľke:
`hl.bind(keys, action, { description = "..." })`.
```

#### Scenario: The text after a colon starts on the next line

- GIVEN a sentence that introduces a list, a value or an explanation
- WHEN the text follows the colon on the same line
- THEN the line is reported, and the next line is where the text belongs

- PINS: tests/Content/ProseRhythmContractTest.php::aColonEndsItsLine

### Requirement: Tempo is measured, and its counts only fall

The rhythm check SHALL measure the sentence tempo of every wrapped file, and
SHALL hold three shapes: the middle sentence of a file SHALL stay between 5 and
25 words, a file SHALL contain at least one sentence under 10 words, and the
counts below SHALL never rise above the value frozen for that file.

- a sentence over 40 words,
- a run of five sentences whose lengths stay within five words of each other,
- a paragraph of four or more sentences with no sentence under 10 words.

#### Scenario: The middle sentence stays inside the envelope

- GIVEN a wrapped file
- WHEN the rhythm check measures the length of its sentences
- THEN a median below 5 or above 25 words is reported

- PINS: tests/Content/ProseRhythmContractTest.php::tempoStaysInsideTheEnvelope

#### Scenario: A file keeps one short sentence

- GIVEN a wrapped file
- WHEN the rhythm check looks for its shortest sentence
- THEN a file whose shortest sentence is over 10 words is reported

- PINS: tests/Content/ProseRhythmContractTest.php::tempoStaysInsideTheEnvelope

#### Scenario: A new metronome run fails the build

- GIVEN a file with frozen tempo counts
- WHEN an edit adds a sentence over 40 words, a run of five, or a paragraph
  without a short beat
- THEN the count above the frozen value is reported

- PINS: tests/Content/ProseRhythmContractTest.php::tempoDoesNotRegress

#### Scenario: A newly wrapped file needs its own counts

- GIVEN a file added to the wrapped list
- WHEN the rhythm check looks for its frozen counts
- THEN a missing baseline row is reported

- PINS: tests/Content/ProseRhythmContractTest.php::tempoDoesNotRegress
