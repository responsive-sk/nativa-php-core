# layout-slots Specification

## Purpose

The public shell has four fixed places a module can fill without editing a
theme. A module declares one provider with an attribute; the shell places its
bytes at the slot position on the pages its surface and path match.

## Requirements

### Requirement: The public shell owns four named layout slots

The shell SHALL own four slot names in the backed enum `LayoutSlot`:
`body-start`, `content-before`, `content-after` and `body-end`.
`FrontendLayout::render()` SHALL place `body-start` after `<body>` and
before the theme header, both content slots inside the theme's `pageWrap()`
around the page content, and `body-end` after the theme footer.

#### Scenario: Each slot renders at its fixed position

- GIVEN providers fill all four slots for a page
- WHEN `FrontendLayout::render()` renders that page with the kernel theme
- THEN `body-start` is between `<body` and the header
- AND `content-before` and `content-after` are inside `<main>` around the page
  content
- AND `body-end` is after `</footer>`

- PINS: tests/Shell/LayoutSlotTest.php::theShellPlacesEachSlotAtItsFixedPosition

#### Scenario: An empty shell renders the same document

- GIVEN no provider is discovered for any slot
- WHEN `FrontendLayout::render()` renders a page
- THEN the document is byte-identical to the same render before this change

- PINS: tests/Shell/LayoutSlotTest.php::anEmptyShellRendersTheSameDocument

### Requirement: A module claims a slot with an attribute

The kernel SHALL discover a class under
`Modules/<Name>/Interfaces/HTTP/*LayoutSlot.php` that carries
`#[AsLayoutSlot]` and implements `LayoutSlotProvider`, with no registration
list. A candidate without the port, the attribute or a zero-argument
constructor SHALL be skipped with one log line.

#### Scenario: An installed module supplies a provider

- GIVEN a module file marks a provider with `#[AsLayoutSlot]`
- WHEN `FrontendLayout::render()` renders a matching page
- THEN the provider output appears in the claimed slot

- PINS: tests/Shell/LayoutSlotTest.php::anInstalledModuleSuppliesAProvider

#### Scenario: A class without the contract is skipped

- GIVEN a `*LayoutSlot.php` class carries the attribute but not the port
- WHEN the registry scans installed modules
- THEN the class is skipped
- AND one log line names the class and the reason

- PINS: tests/Shell/LayoutSlotTest.php::aClassWithoutTheContractIsSkipped

### Requirement: Matching uses the page surface and path

`#[AsLayoutSlot]` SHALL accept an optional `surface` from `PageSurface` and
an optional `path`. A null filter SHALL match every page. A path SHALL match
an exact path or a segment prefix, so `/blog` matches `/blog` and
`/blog/post` but not `/blogger`. Both filters SHALL match when both are set.
An unknown surface SHALL be skipped with one log line.

#### Scenario: A surface provider renders only on its surface

- GIVEN a provider targets the `article` surface
- WHEN an article page and a listing page render
- THEN the provider renders on the article page only

- PINS: tests/Shell/LayoutSlotTest.php::aProviderRendersOnlyOnItsSurface

#### Scenario: A path filter matches segment boundaries only

- GIVEN a provider targets `/blog`
- WHEN the paths `/blog`, `/blog/post` and `/blogger` render
- THEN the provider renders on the first two paths only

- PINS: tests/Shell/LayoutSlotTest.php::aPathFilterMatchesSegmentBoundariesOnly

#### Scenario: Surface and path must both match

- GIVEN a provider targets the `listing` surface and `/blog`
- WHEN an article at `/blog/post` and a listing at `/blog` render
- THEN the provider renders on the listing page only

- PINS: tests/Shell/LayoutSlotTest.php::surfaceAndPathMustBothMatch

### Requirement: Slot providers render in a deterministic order

Providers in one slot SHALL render in ascending `priority`, with a
class-name tie-break. The shell SHALL insert each provider's string
unchanged, with no wrapper or separator, and an empty string SHALL add
nothing.

#### Scenario: Lower priority renders first

- GIVEN two providers target one slot with priorities 20 and 10
- WHEN a matching page renders
- THEN the priority 10 provider output precedes the priority 20 output

- PINS: tests/Shell/LayoutSlotTest.php::lowerPriorityRendersFirst

#### Scenario: A priority tie breaks by class name

- GIVEN two providers target one slot with the same priority
- WHEN a matching page renders
- THEN the provider whose class name sorts first renders first

- PINS: tests/Shell/LayoutSlotTest.php::aPriorityTieBreaksByClassName

#### Scenario: Provider bytes are inserted unchanged

- GIVEN a provider returns markup with an attribute and no trailing newline
- WHEN a matching page renders
- THEN the document contains that exact string with no wrapper or separator

- PINS: tests/Shell/LayoutSlotTest.php::providerBytesAreInsertedUnchanged

### Requirement: Slot providers do not change any theme

Every installed theme SHALL render the content slots through its existing
`ThemeModule::pageWrap()` method without a change to the contract or a theme
class. A tree with no provider SHALL keep every theme document
byte-identical.

#### Scenario: The kernel theme carries a slot inside its main

- GIVEN a provider fills `content-before` or `content-after`
- WHEN the kernel theme renders a page
- THEN the provider output appears inside the theme's `<main>`

- PINS: tests/Shell/LayoutSlotTest.php::theKernelThemeCarriesASlotInsideItsMain

#### Scenario: A provider that throws is not swallowed

- GIVEN a provider throws during `render()`
- WHEN a matching page renders
- THEN the exception reaches the caller

- PINS: tests/Shell/LayoutSlotTest.php::aProviderThatThrowsIsNotSwallowed
