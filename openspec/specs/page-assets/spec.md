# page-assets Specification

Canonical spec for the CSS and scripts a page carries: the surface it declares,
the assets the shell serves for that surface, and the recorded ceiling that
keeps a page from growing past it.

## Purpose

A page carries the CSS and the script of the surface it is, and nothing that
belongs to another surface. The surface is declared by the code that composes
the page, the shell serves the base assets plus that surface's entries (linked
built stylesheets, or inlined authored files when no build exists), and a
recorded ceiling turns a heavier page into a failing check.

## Requirements

### Requirement: A page declares its surface

The shell SHALL accept a surface key from the composing action and SHALL treat
an absent key as `page`, the key that means the theme's complete sheet. Every
key SHALL come from `Modules\Core\Domain\PageSurface`.

#### Scenario: An article page carries only the article assets

- GIVEN the blog article action composes a page
- WHEN the shell renders it
- THEN the CSS the page carries equals the base sheet followed by the article sheet
- AND the tagged scripts are the base script plus the article script
- PINS: tests/Theme/PageAssetBudgetTest.php::anArticlePageCarriesOnlyTheArticleAssets

#### Scenario: A listing carries no contents rail

- GIVEN the blog index action composes a page
- WHEN the shell renders it
- THEN no contents-rail or comment rule is carried
- AND no rail script is tagged
- PINS: tests/Theme/PageAssetBudgetTest.php::aListingPageCarriesNoContentsRail

### Requirement: The homepage carries no article rules

The homepage SHALL carry the shared kernel files and the homepage rules only.
The contents-rail, comment and member stylesheets SHALL NOT appear in its
document, inlined or linked.

#### Scenario: The homepage is rendered with its own assets

- GIVEN the homepage action composes a page
- WHEN the shell renders it
- THEN the CSS the page carries names no article sheet
- AND the document contains no article-only script
- PINS: tests/Theme/PageAssetBudgetTest.php::theHomepageCarriesNoArticleRules

### Requirement: A missing surface entry keeps the theme's page

When the build emits no entry for a declared surface, the shell SHALL carry the
theme's own stylesheet and tag the theme's own script. A theme that declares no
surface SHALL render the bytes it renders today, in both files and scripts.

#### Scenario: A single-sheet theme keeps its page

- GIVEN a theme whose package emits one CSS entry and one script entry
- WHEN a page of that theme renders with any surface key
- THEN the CSS the page carries and the script tags are byte-identical to the
  page rendered without a surface
- PINS: tests/Theme/PageAssetBudgetTest.php::aThemeWithoutSurfaceEntriesKeepsItsPage

### Requirement: Every surface has a ceiling and stays under it

`config/page-budget.json` SHALL own a CSS ceiling, a tagged-JS ceiling and an
inline-JS ceiling per theme and surface, plus an inline-JS ceiling for the
module-owned landing body. The suite SHALL fail when a declared surface has no
ceiling, when a rendered page exceeds the ceiling of its theme and surface, and
when the landing inlines more script than its recorded row.

#### Scenario: A surface without a ceiling fails

- GIVEN a surface key that a theme declares
- WHEN the suite runs
- THEN the budget test fails and names the missing theme and surface
- PINS: tests/Theme/PageAssetBudgetTest.php::everySurfaceHasACeiling

#### Scenario: A heavier page fails

- GIVEN a surface sheet has grown by one rule
- WHEN the suite runs
- THEN the budget test fails and names the theme, the surface, the ceiling and
  the actual bytes
- PINS: tests/Theme/PageAssetBudgetTest.php::noPageExceedsItsInlinedCeiling

#### Scenario: A heavier landing fails

- GIVEN the module-owned landing inlines one more script
- WHEN the suite runs
- THEN the budget test fails and names the theme, the landing and the actual
  bytes
- PINS: tests/Theme/PageAssetBudgetTest.php::theLandingInlineScriptsStayUnderTheirCeiling

#### Scenario: The compiled chunk is the measured page

- GIVEN the Iskra build carries a `critical` row
- WHEN the budget test measures an Iskra page
- THEN it measures the inlined `<style>` block as the page renders it
- AND the recorded Iskra row equals those bytes, so a stale row fails on growth
- PINS: tests/Theme/PageAssetBudgetTest.php::noPageExceedsItsInlinedCeiling

### Requirement: The head can carry a module stylesheet

`FrontendLayout::render()` SHALL accept an optional list of stylesheet URLs and
SHALL emit one `<link rel="stylesheet" href="...">` per URL, after the theme's
stylesheets and in the given order. An empty list SHALL leave the document
byte-identical to a render that never passed the argument.

#### Scenario: A page links its compiled module sheet

- GIVEN a composed page whose module has a built stylesheet URL
- WHEN the shell renders it with that URL
- THEN the head carries the link after the theme block
- AND the link is same-origin with no nonce
- PINS: tests/Shell/HeadStylesheetsTest.php::oneLinkPerUrlAfterTheThemeBlock

#### Scenario: A page without the argument is unchanged

- GIVEN the same page rendered without the argument
- WHEN the two documents are compared
- THEN the only difference is the absence of the link row
- PINS: tests/Shell/HeadStylesheetsTest.php::anEmptyListRendersTheSameDocument

### Requirement: A built stylesheet is linked

When a theme's build resolves the stylesheets for the page's surface and
carries no compiled `critical` entry, the shell SHALL emit one
`<link rel="stylesheet">` per stylesheet URL in manifest order and SHALL NOT
inline those bytes in a `<style>` block. The webfonts the linked stylesheets
declare SHALL be preloaded once before the first stylesheet row.

#### Scenario: A built page links its theme stylesheets

- GIVEN a theme whose built manifest names stylesheets for the surface
- WHEN the shell renders a page of that theme
- THEN the head carries one same-origin link per stylesheet URL in manifest
  order
- AND the head carries no inline `<style>` block for the theme
- AND the declared webfonts are preloaded before the first stylesheet row
- PINS: tests/Theme/BuiltStylesheetLinkTest.php::aBuiltThemeLinksItsStylesheetsInsteadOfInliningThem

### Requirement: The critical entry is inlined

When a theme's build carries a `critical` entry, the shell SHALL inline that
entry's CSS in the page's `<style>` block and that entry's script in the
pre-paint `<script>` block, the script body matching the file apart from the
indentation the shell applies. The shell SHALL NOT fall back to the authored
critical files on that page, and the CSS and the script SHALL come from the
same manifest row.

#### Scenario: An Iskra page carries the compiled chunk

- GIVEN the Iskra bundle is built and its manifest carries a `critical` row
- WHEN the shell renders any Iskra page
- THEN the `<style>` body equals the CSS file the row names
- AND the pre-paint script body equals the script file the row names
- AND neither block carries the authored module file's bytes
- PINS: tests/Theme/CompiledCriticalChunksTest.php::theInlineStyleIsTheBuiltCriticalChunk
- PINS: tests/Theme/CompiledCriticalChunksTest.php::thePrePaintScriptIsTheBuiltCriticalChunk

### Requirement: A build-less tree keeps the authored bytes

When the manifest is absent or carries no `critical` row, the shell SHALL inline
the theme's `criticalCss()` files and its pre-paint script exactly as it does
today. The fallback SHALL be byte-identical to the render before the entry
existed.

#### Scenario: The kernel-only tree renders unchanged

- GIVEN a tree with no `public/dist/iskra/` directory
- WHEN the shell renders an Iskra page
- THEN the `<style>` body is the concatenation of the four module sheets
- AND the pre-paint script is the authored shared script
- PINS: tests/Theme/CompiledCriticalChunksTest.php::aTreeWithoutTheBuildInlinesTheAuthoredFiles
