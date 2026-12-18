# pages Specification

## Purpose

A page is authored in the panel at `/mark/pages/<slug>/edit` and read at its
own address. This capability records the page as the panel writes it and the
address it answers: its create form, its title, its language pair and its
body. The sitemap rows a page contributes are owned by `seo`.

## Requirements

### Requirement: The panel's page editor stages its fields

The panel's page form SHALL present the page's own fields, its search fields,
its cover and its body as four labelled tabs in that order: Page, SEO, Cover
and Content. The bar SHALL switch them without navigating, so an open form
keeps what was typed. Every field SHALL stay in the document whichever tab is
open, and a page with no script SHALL show the panels stacked rather than
hidden. Every field name and refusal SHALL stay as it is.

#### Scenario: The editor opens on Page

- GIVEN a page whose edit screen renders
- WHEN its form is read
- THEN the tabs appear as Page, SEO, Cover and Content
- AND the form opens on Page
- AND every panel is in the document
- AND each tab keeps a field of its own
- PINS: modules/Pages/tests/PageEditorTabsTest.php::thePageEditorIsFourTabs

#### Scenario: A refused body opens the Content tab

- GIVEN a page whose edit form posts an empty body
- WHEN the form re-renders with its errors
- THEN the response is a 400 carrying the message
- AND the Content tab is the active one
- PINS: modules/Pages/tests/PageEditorTabsTest.php::aRefusedBodyOpensTheContentTab

### Requirement: The create form makes a page or says why it cannot

`GET|POST /mark/pages/create` SHALL create a page from a title and a body.
An empty slug field SHALL take the slug derived from the title rather than
fail. A slug that a live page or one of its aliases already answers SHALL be
refused with a 400 naming the collision, and the page already there SHALL be
unchanged. A created page SHALL redirect to the index.

#### Scenario: A title with no slug gets a derived one

- GIVEN a create form posted with a title, a body and no slug
- WHEN it is submitted
- THEN the response redirects to the index
- AND the page exists under the slug derived from the title
- PINS: modules/Pages/tests/PageCreateFormTest.php::aTitleWithNoSlugGetsADerivedOne

#### Scenario: A slug another page answers is refused

- GIVEN a published page and a slug one of its aliases answers
- WHEN the create form posts either slug
- THEN the response is a 400
- AND it names the slug as already in use
- AND the page already there keeps its title
- PINS: modules/Pages/tests/PageCreateFormTest.php::aSlugAPageOrAliasAlreadyAnswersIsRefused

### Requirement: The page form keeps its validation messages

The page form SHALL require a title and a body in create and edit alike, and
SHALL answer the same two messages in the same order. An optional
`translation` slug SHALL match `^[a-z0-9][a-z0-9_-]*$` or be refused, and an
empty one SHALL pass.

#### Scenario: A complete payload passes

- GIVEN a title and a body
- WHEN either the create or the edit form validates it
- THEN no message is returned
- PINS: modules/Pages/tests/PagesValidationTest.php::validPayloadPasses

#### Scenario: The messages keep their order

- GIVEN a form with an empty title and body
- WHEN it validates
- THEN it answers `Title is required.` and then
  `Content is required.`
- PINS: modules/Pages/tests/PagesValidationTest.php::missingFieldsReportLegacyMessagesInOrder

#### Scenario: A translation slug must be URL-safe

- GIVEN a translation of `No Good!`
- WHEN the form validates
- THEN `Translation slug must be URL-safe.` is the answer
- AND `dobre-ano_1` and an empty value both pass
- PINS: modules/Pages/tests/PagesValidationTest.php::translationSlugMustBeUrlSafe

### Requirement: A page's title names the site

The `<title>` of a page SHALL carry the page's own title followed by the
shell's separator and the configured site name. When no site name is stored
the kernel's name SHALL take its place rather than leave a dangling
separator. A page found in another language SHALL declare that language in
`<html lang>` and in `og:locale`.

#### Scenario: The title ends with the configured site name

- GIVEN `site_name` is `responsive.sk` and the page title is `About us`
- WHEN the page renders
- THEN its `<title>` ends with the stored name
- PINS: modules/Pages/tests/PageTitleBrandTest.php::thePageTitleEndsWithTheConfiguredSiteName

#### Scenario: No stored name falls back to the kernel name

- GIVEN no `site_name` is stored
- WHEN the page renders
- THEN its `<title>` ends with the kernel default
- PINS: modules/Pages/tests/PageTitleBrandTest.php::thePageTitleFallsBackToTheKernelNameWhenNoSiteNameIsConfigured

#### Scenario: A page declares the language it was found in

- GIVEN a page saved in the other locale
- WHEN it renders
- THEN `<html lang>` carries that locale's language
- AND `og:locale` names the same language
- PINS: modules/Pages/tests/PageTitleBrandTest.php::anEnglishPageDeclaresItsOwnLanguage

### Requirement: A page answers its paired slug in the other language

A page asked for under a language it was not saved in SHALL answer 301 to the
slug its `translation:` pair names there, not to the prefixed canonical slug.
A pair that is unpublished SHALL answer 404 without a `Location`, and a page
with no pair SHALL not exist in the other language at all.

#### Scenario: The canonical slug moves to its translated slug

- GIVEN a published Slovak page paired with a published English slug
- WHEN the Slovak slug is requested under English
- THEN the response is a 301
- AND `Location` is the English prefix and the paired slug
- PINS: modules/Pages/tests/PageLocaleRedirectTest.php::theCanonicalSlugRedirectsToItsTranslatedSlug

#### Scenario: An unpublished translation is not advertised

- GIVEN a pair whose other-language page is a draft
- WHEN the canonical slug is requested there
- THEN the response is a 404
- AND it carries no `Location`
- PINS: modules/Pages/tests/PageLocaleRedirectTest.php::anUnpublishedTranslationIsNotAdvertised

#### Scenario: A page without a pair does not exist there

- GIVEN a page with no `translation:`
- WHEN its slug is requested in the other language
- THEN the response is a 404
- PINS: modules/Pages/tests/PageLocaleRedirectTest.php::aPageWithoutAPairStillDoesNotExistThere

### Requirement: An image in a page body reaches the reader

An image written in a page body SHALL render as an `<img>` with its alt text
and lazy loading, not as a literal `!` beside a link. A source with an unsafe
scheme SHALL stay visible as text and become neither an image nor a link.

#### Scenario: The body carries the photo

- GIVEN a page body with a Markdown image under `/storage/`
- WHEN the page renders
- THEN the photo is an `<img>` with its alt text
- AND no `!` sits before an anchor
- PINS: modules/Pages/tests/PageImageTest.php::anImageInAPageBodyRendersAsAnImage

#### Scenario: An unsafe source stays literal

- GIVEN an image whose source is `javascript:`
- WHEN the page renders
- THEN the source is neither a `src` nor an `href`
- AND it stays visible as text
- PINS: modules/Pages/tests/PageImageTest.php::anUnsafeImageSourceInAPageStaysLiteral

### Requirement: The panel escapes every value it re-emits

The pages table SHALL escape the locale it repeats into row URLs, so an admin
parameter cannot become an element on the panel surface.

#### Scenario: A hostile locale stays text in a row

- GIVEN a table row whose locale carries markup
- WHEN the row renders
- THEN the markup is escaped
- AND no element is created from it
- PINS: modules/Pages/tests/MarkEscapeTest.php::rowNeutralizesHostileLocale

### Requirement: A page may switch its reader questions off

A page's `questions: false` in its front matter SHALL keep the
reader-questions block out of its rendered body. A missing key SHALL keep the
block, and a value that is not the boolean false SHALL be read as the default.
The panel's Page tab SHALL carry the toggle, and saving the form SHALL write
`false` when it is unticked and remove the key when it is ticked.

#### Scenario: A page says no to the questions box

- GIVEN a published page whose front matter carries `questions: false`
- WHEN it renders
- THEN no questions block is in the body
- PINS: modules/Pages/tests/PageQuestionsToggleTest.php::aPageCanTurnItsQuestionsOff

#### Scenario: A page that says nothing keeps the box

- GIVEN a published page with no `questions` key
- WHEN it renders
- THEN the questions block is in the body
- PINS: modules/Pages/tests/PageQuestionsToggleTest.php::aPageWithoutTheKeyKeepsItsQuestions

#### Scenario: The editor carries the toggle

- GIVEN a page whose questions are off
- WHEN its edit screen renders
- THEN the toggle is present and unticked
- AND the form carries the marker that makes an unticked box an answer
- PINS: modules/Pages/tests/PageEditorTabsTest.php::theEditorOffersTheQuestionsToggle

### Requirement: The page editor offers the installed form definitions

The embedded-form field SHALL be a picker over the definitions the Forms module
holds for the page's locale, with None as an explicit answer. A slug the list
no longer carries SHALL stay a selected option. When no installed module
answers the field, the editor SHALL keep a text input, so a kernel-only tree
still edits a page.

#### Scenario: The editor picks from the definitions

- GIVEN Forms defines `contact` in the page's locale
- WHEN the editor opens a page that embeds it
- THEN the field is a select and `contact` is the selected option
- PINS: modules/Pages/tests/PageFormPickerTest.php::theEditorPicksFromTheFormDefinitions

#### Scenario: The create form offers the same picker

- GIVEN Forms defines `contact` in the page's locale
- WHEN the new-page form opens
- THEN the embedded-form field is the same select
- PINS: modules/Pages/tests/PageFormPickerTest.php::theCreateFormOffersTheSamePicker

#### Scenario: A slug the locale no longer defines stays selected

- GIVEN a page whose form slug the locale no longer defines
- WHEN the editor opens it
- THEN the slug is still a selected option
- PINS: modules/Pages/tests/PageFormPickerTest.php::aSlugTheListNoLongerCarriesStaysSelected

#### Scenario: Nothing answering the picker leaves the text input

- GIVEN no installed module offers choices for the field
- WHEN the editor opens a page
- THEN the field is a text input holding the page's form slug
- PINS: modules/Pages/tests/PageFormPickerTest.php::withoutASourceTheFieldStaysATextInput

### Requirement: The landing keeps one opening band

When a module fills the opening band through `homepage-sections`,
`PagesHomepageSurface` SHALL let that band replace a hero the page body
opens with, and the rest of the body SHALL follow it.

#### Scenario: A module hero replaces the body opening band

- GIVEN a published home page whose body opens with its own hero and a
  module that fills the opening band
- WHEN the root is rendered
- THEN the module band is the first element
- AND the page's own hero band is not rendered
- AND the rest of the body follows it
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::aModuleHeroReplacesTheBodyOpeningBand

### Requirement: A published home page answers the site root

`PagesHomepageSurface` SHALL answer `/` with the published `home` page's
body when no higher-priority surface claims the root. It SHALL NOT render
the reader-questions block and SHALL NOT add a form of its own, so a body
without an embedded form stays cacheable. A missing or unpublished home
page SHALL fall back to the theme's homepage. `/home` SHALL answer 301 to
the locale root, and the sitemap SHALL NOT list the home slug.

#### Scenario: The home page answers the root

- GIVEN a published page with the slug `home`
- WHEN the root is rendered
- THEN its body is on the page
- AND no questions block or form token is
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::aPublishedHomePageAnswersTheRoot

#### Scenario: A body that opens with its own hero owns the landing

- GIVEN a published home page whose body opens with a section carrying its
  own `h1`
- WHEN the root is rendered
- THEN the body is the whole landing
- AND the page title band and the theme's section wrapper are not added
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::aBodyThatOpensWithItsOwnHeroOwnsTheLanding

#### Scenario: A missing home page falls back to the theme

- GIVEN no page with the slug `home`
- WHEN the root is rendered
- THEN the theme's homepage is the answer
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::aMissingHomePageFallsBackToTheTheme

#### Scenario: The home slug moves to the root

- GIVEN a published page with the slug `home`
- WHEN `/home` is requested
- THEN the response is a 301 to the locale root
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::theHomeSlugRedirectsToTheRoot

#### Scenario: The sitemap does not list the home slug

- GIVEN a published page with the slug `home`
- WHEN the sitemap is built
- THEN `/home` is not a row
- PINS: modules/Pages/tests/PagesHomepageSurfaceTest.php::theSitemapSkipsTheHomeSlug
