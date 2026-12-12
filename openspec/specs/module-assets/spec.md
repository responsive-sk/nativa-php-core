# module-assets Specification

## Purpose

A module that inlines CSS or JavaScript may own a build bundle, so its surfaces
carry compiled bytes while the authored files under `modules/<Name>/` stay the
only place a rule is edited. A tree without a build keeps the authored bytes.

## Requirements

### Requirement: A module names its own bundle

A module SHALL read its built entries through
`AssetManager::forBundle(<bundle>)`, which SHALL read
`public/dist/<bundle>/manifest.json` without the theme whitelist. The theme
constructor SHALL keep its current fallback for an unknown name.

#### Scenario: A module reads its manifest row

- GIVEN `public/dist/presentations/manifest.json` exists
- WHEN the module asks `forBundle('presentations')` for the `hero` entry
- THEN it gets that row's CSS URLs and its script bytes
- AND a missing bundle answers empty arrays and `null` rather than another
  bundle's files
- PINS: tests/Assets/BundleReaderTest.php::aModuleBundleIsReadByName

#### Scenario: An unknown theme name still falls back

- GIVEN a theme bundle name that is not discovered
- WHEN `new AssetManager(<name>)` resolves it
- THEN the reader falls back to the kernel bundle as before
- PINS: tests/Assets/BundleReaderTest.php::theThemeConstructorStillFallsBackToTheKernel

### Requirement: A surface carries compiled bytes when built

A module surface SHALL carry the compiled bytes of its entry when the bundle
exists, and the authored bytes otherwise. The fallback SHALL be byte-identical
to the render before the bundle existed.

#### Scenario: The built surface is compiled

- GIVEN the Presentations bundle is built
- WHEN the landing band, the deck document and the index page render
- THEN each carries its entry's compiled bytes or hashed URL
- AND no document carries the authored file's comment
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theLandingCarriesTheCompiledHeroBytes
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theDeckLinksAndScriptsTheHashedFiles
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::theIndexHeadLinksTheHashedSheetAndTagsNoScript

#### Scenario: The build-less surface is unchanged

- GIVEN a tree with no `public/dist/presentations/` directory
- WHEN the same three surfaces render
- THEN each carries the authored bytes exactly as today
- AND no `/dist/presentations/` URL appears
- PINS: modules/Presentations/tests/PresentationAssetsTest.php::withoutTheBuildEverySurfaceCarriesTheAuthoredBytes

### Requirement: One owner for built inline bytes

Built files SHALL be read through `InlineCss::urls()` and `InlineJs::url()`,
and those SHALL be the only implementation of the "exactly one newline after
each file" rule.

#### Scenario: The shell and a module inline the same way

- GIVEN one built stylesheet read by the shell and by a module
- WHEN both inline it
- THEN both produce the file's bytes with one trailing newline
- PINS: tests/Assets/BundleReaderTest.php::inlineUrlsJoinsWithExactlyOneNewline
