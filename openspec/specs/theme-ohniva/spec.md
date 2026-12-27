# theme-ohniva Specification

## Purpose

The ohniva theme carries the original `ohniva-show.sk` template into the
current kernel: a fixed 920 px stage, a rotating fire backdrop, the production
rail, the four order banners, the eight-photo gallery, textured panels, a serif
display face and a separate IE6 stylesheet, as the client's template had. It
exists so the client site keeps its identity after the move, not a flattened
resemblance of it.

## Requirements

### Requirement: Every surface speaks the theme's vocabulary

The theme SHALL be named `ohniva`, SHALL use bundle `ohniva`, JS key `ohniva`
and prefix `oh`, and every class its stylesheets define SHALL start with
`oh-`. Every `ThemeModule` surface SHALL render in that vocabulary, and the
theme SHALL NOT name a class owned by another theme.

#### Scenario: Each public surface renders

- GIVEN the ohniva theme is installed
- WHEN the homepage, blog index, search, article, taxonomy, author, auth and
  error surfaces are composed
- THEN each returns non-empty markup carrying `oh-`
- AND no surface returns another theme's class prefix
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::everyPublicSurfaceRendersInTheThemesVocabulary

#### Scenario: The stylesheet owns only prefixed classes

- GIVEN the three stylesheets the theme returns from `criticalCss()`
- WHEN every class selector is read
- THEN every class starts with `oh-`
- AND the vendored framework's classes carry the `oh-c-` namespace
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::everyClassTheStylesheetDefinesCarriesTheThemePrefix

### Requirement: The theme renders the template's page structure

The homepage SHALL render the template's page header, one welcome panel with a
header, a body and a footer strip, an eight-photo gallery, a right rail with
four production groups and four order banners. Every other page surface SHALL
render a page header and its content in the same panel vocabulary, with the
rail beside it unless the surface owns an aside. The rail and the banners
SHALL name seeded show pages, not placeholder links.

#### Scenario: The homepage carries the template's blocks

- GIVEN the homepage context
- WHEN the home surface is composed
- THEN the page header `h1` carries the bold second clause
- AND there is one welcome panel with a header, a body and a footer strip
- AND the gallery lists eight local thumbnails
- AND the rail holds four groups and nine show links
- AND four order banners link to their show page and form anchor
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theHomepageCarriesTheTemplateRailAndBanners

#### Scenario: The rail links resolve to seeded pages

- GIVEN `bin/export/ohniva-show/seed/pages/`
- WHEN every rail and banner slug is resolved
- THEN each names an existing page file
- AND each link takes the default-locale form `/slug`, the assumption the theme
  records because `pageWrap()` receives no locale
- AND the test skips when the seed is pruned, because the export carries no
  `bin/export`
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theTemplateLinksNameSeededPages

### Requirement: The theme ships its own IE6 stylesheet

The theme SHALL deliver a modern stylesheet with the template's look and a
second stylesheet for IE6. The modern sheet SHALL use `text-shadow`,
`box-shadow`, `border-radius`, a `position: fixed` backdrop, `rgba` and
transitions. The IE6 sheet's rules SHALL be scoped under `.oh-ie6`, and the
init script SHALL mark the document `oh-ie6`.

#### Scenario: The modern document gets the template's look

- GIVEN the modern theme stylesheet
- WHEN it is read
- THEN it declares the Lato and Latin Modern faces
- AND it uses a fixed backdrop, `text-shadow` and rounded corners
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theModernStylesheetKeepsTheTemplateLook

#### Scenario: The IE6 stylesheet stays inside the baseline

- GIVEN `ohniva-ie6.css`
- WHEN it is scanned for flexbox, grid, custom properties, `calc`, `clamp`,
  `@supports`, `:has`, pseudo-elements, `min-height`, `min-width`,
  `background-size`, `transform`, `transition` and `expression`
- THEN no forbidden construct is found
- AND every selector is scoped by `.oh-ie6`
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theIe6StylesheetStaysInsideTheIe6Baseline

#### Scenario: IE6 receives the HTML5 shiv

- GIVEN a document rendered with the ohniva theme
- WHEN its head is read
- THEN the theme init script creates the HTML5 elements
- AND it adds `oh-ie6` when the browser identifies as IE6
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theInitScriptShivsHtml5AndMarksIe6

### Requirement: The theme ships the template's imagery and type

Every slide, thumbnail, texture, logo variant, shadow and font face the theme
names SHALL resolve to a file under `public/themes/ohniva/`. The theme SHALL NOT
fetch an image, font or script from another host at runtime. The backdrop SHALL
carry all eight photographs and the gallery all eight thumbnails, and each
mirrored file SHALL record its source URL, licence and checksum.

#### Scenario: Every named asset is local

- GIVEN the rendered shell and the theme stylesheets
- WHEN every image and font path is resolved
- THEN each path names an existing local file
- AND no `http://` or `https://` URL appears
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::everyAssetTheThemeNamesIsShipped

#### Scenario: Every backdrop slide ships

- GIVEN the theme's slide constants
- WHEN each named file is resolved
- THEN the backdrop names eight photographs
- AND each one is a shipped local file
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theBackdropShipsEverySlide

#### Scenario: Every gallery thumbnail ships

- GIVEN the theme's gallery constants
- WHEN each named thumbnail is resolved
- THEN the gallery names eight 140 x 105 files
- AND each one is a shipped local file
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theGalleryShipsEveryThumbnail

### Requirement: The backdrop yields to a reader who asked for less motion

A reader whose system asks for reduced motion SHALL see a still backdrop. The
rotation SHALL start only when `prefers-reduced-motion: reduce` does not match,
and the modern stylesheet SHALL put its motion behind the same media query.

#### Scenario: Reduced motion keeps the first slide

- GIVEN a reader whose system reports `prefers-reduced-motion: reduce`
- WHEN the homepage loads
- THEN the backdrop shows the first slide and never advances
- AND the stylesheet's motion sits behind the same media query
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theBackdropStopsForReducedMotion

### Requirement: The backdrop keeps the header readable

The theme SHALL place a veil over the fixed backdrop and behind the header.
The veil SHALL darken the photograph, draw a fine grid and carry a stronger
dark gradient at the top. It SHALL be a real element inside the backdrop, not a
pseudo-element. The IE6 sheet SHALL hide it, because IE6 cannot draw `rgba()`
or a gradient.

#### Scenario: The menu reads over the brightest slide

- GIVEN the rendered shell and the modern stylesheet
- WHEN the backdrop markup and `.oh-backdrop__veil` are read
- THEN the veil follows the eight slides inside `.oh-backdrop`
- AND the modern sheet gives it a translucent dark background, a repeating
  linear gradient grid and a top gradient
- AND the IE6 sheet hides it under `.oh-ie6`
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theBackdropVeilKeepsTheHeaderReadable

### Requirement: The full stylesheet survives without a build

`criticalCss()` SHALL return the complete theme stylesheet set, so a tree
without `public/dist/ohniva/` renders the finished design. When the bundle
exists, the document SHALL link the built stylesheet instead of a second
inline copy.

#### Scenario: A tree without a build is fully styled

- GIVEN no `public/dist/ohniva/manifest.json`
- WHEN a page renders with the theme
- THEN all three module stylesheets are inlined
- AND the panel and header markers are present
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::noBuildPageStillCarriesTheFullStylesheet

#### Scenario: The build carries the same stylesheet

- GIVEN `make assets` has produced `public/dist/ohniva/`
- WHEN a page renders with the theme
- THEN the document links the built stylesheet
- AND the built file contains the theme's marker rules
- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::theBuiltBundleCarriesTheThemesStylesheet
