# blog Specification

## Purpose

An article is written in the panel at `/mark/articles/<slug>/edit`, stored as
a Markdown file under `storage/blog`, and read at `/blog/<slug>`. This
capability records the article as the panel writes it and the surfaces around
it: its cover, its author, its taxonomy and its body. The sitemap rows an
article contributes are owned by `seo`.

## Requirements

### Requirement: The panel's article editor stages its fields

The panel's article form SHALL present the article's own fields, its cover,
its publishing flags and its body as four labelled tabs in that order:
Article, Cover, Publishing and Content. The bar SHALL switch them without
navigating, so an open form keeps what was typed. Every field SHALL stay in
the document whichever tab is open, and a page with no script SHALL show the
panels stacked rather than hidden. Every field name and refusal SHALL stay as
it is.

#### Scenario: The editor opens on Article

- GIVEN an article whose edit screen renders
- WHEN its form is read
- THEN the tabs appear as Article, Cover, Publishing and Content
- AND the form opens on Article
- AND every panel is in the document
- PINS: modules/Blog/tests/ArticleEditorTabsTest.php::theArticleEditorIsFourTabs

#### Scenario: Every field survives the split

- GIVEN an article whose edit screen renders
- WHEN the form is read
- THEN every field of the article is in the document
- AND the POST reads the same payload whichever tab was open
- PINS: modules/Blog/tests/ArticleEditorTabsTest.php::everyFieldStaysInTheDocument

#### Scenario: A refused field opens its own tab

- GIVEN an article form that posts an empty body
- WHEN the form re-renders with its errors
- THEN the Content tab is the active one
- AND an empty title opens Article instead
- PINS: modules/Blog/tests/ArticleEditorTabsTest.php::aRefusedBodyOpensTheContentTab

### Requirement: Deleting an article takes only the cover it owns

Deleting an article SHALL remove its Markdown file and the generated cover it
owns, flat or under its language directory. A cover another article's
`image:` names SHALL survive, and so SHALL the cover of the same slug in
another language, because the flat file may be that language's own. A missing
article SHALL answer false. The full locale code the panel passes SHALL
resolve the same cover as the short one.

#### Scenario: The delete removes the article and its cover

- GIVEN an article with a generated cover, flat or under its language
- WHEN the article is deleted
- THEN the Markdown file is gone
- AND the generated cover is gone
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::deletingAnArticleRemovesItsFlatCover
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::deletingAnArticleRemovesItsLocaleQualifiedCover

#### Scenario: A cover another article points at survives

- GIVEN two articles where the second carries the first one's cover in
  `image:`
- WHEN the first is deleted
- THEN the second article is untouched
- AND its cover file still exists
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::aCoverAnotherArticlePointsAtSurvivesTheDelete

#### Scenario: The other language keeps its cover

- GIVEN the same slug in two languages, each with its own cover
- WHEN the Slovak article is deleted
- THEN the English article and its cover stay
- AND the flat cover stays as well
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::theOtherLocalesSameSlugCoverSurvivesAndSoDoesTheFlatOne

#### Scenario: The panel's full locale code still removes the cover

- GIVEN the admin passes `sk_SK`, not `sk`
- WHEN the article is deleted
- THEN the article file and its flat cover are both gone
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::theDeleteWorksWithTheFullLocaleCodeTheAdminActuallyPasses

#### Scenario: A missing article answers false

- GIVEN a slug no article uses
- WHEN the delete runs
- THEN it answers false and writes nothing
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::deletingAnArticleThatIsNotThereIsStillFalse

### Requirement: A shared slug reads its cover in its own language

When two languages share a slug and each has a cover under its language
directory, the cover SHALL resolve in the language the page is rendered in,
not from the flat file, so one page cannot show the other language's image.

#### Scenario: The same slug resolves two different covers

- GIVEN a Slovak and an English article with the same slug and one cover each
  under `blog-images/sk/` and `blog-images/en/`
- WHEN each page resolves its cover
- THEN the Slovak page gets the Slovak file
- AND the English page gets the English file
- PINS: modules/Blog/tests/ArticleCoverDeletionTest.php::aCollidingSlugResolvesTheCoverInItsLanguageDirectory

### Requirement: The article form keeps its validation messages

The article form SHALL require a title, a date and a body in create and edit
alike, and SHALL answer the same three messages in the same order. A body of
whitespace SHALL count as no body.

#### Scenario: A complete payload passes

- GIVEN a title, a date and a body
- WHEN either the create or the edit form validates it
- THEN no message is returned
- PINS: modules/Blog/tests/ArticleValidationTest.php::validPayloadPasses

#### Scenario: The messages keep their order

- GIVEN a form with an empty title, date and body
- WHEN it validates
- THEN it answers `Title is required.`, `Date is required.` and
  `Content is required.`, in that order
- PINS: modules/Blog/tests/ArticleValidationTest.php::missingFieldsReportLegacyMessagesInOrder

#### Scenario: A whitespace body is not content

- GIVEN a title, a date and a body of spaces
- WHEN the form validates
- THEN `Content is required.` is the only answer
- PINS: modules/Blog/tests/ArticleValidationTest.php::blankBodyIsRejected

### Requirement: An author's avatar is a URL or nothing

A stored avatar path SHALL become a public `/storage/uploads/` URL, a media
library URL SHALL be accepted when its file exists, and an absolute URL SHALL
be kept as it is. A missing file, an empty value or no value at all SHALL
answer null, so the caller renders a placeholder instead of a broken image.

#### Scenario: A stored path becomes a public URL

- GIVEN an avatar stored at `2026/10/09/abc.jpg`
- WHEN its URL is read
- THEN it is `/storage/uploads/2026/10/09/abc.jpg`
- PINS: modules/Blog/tests/AuthorAvatarUrlTest.php::aStoredAvatarBecomesAPublicStorageUrl

#### Scenario: A media library URL is accepted

- GIVEN an avatar already spelled as `/storage/uploads/<path>`
- WHEN its URL is read
- THEN it is that path, unchanged
- PINS: modules/Blog/tests/AuthorAvatarUrlTest.php::aMediaLibraryUrlIsAcceptedWhenItsFileExists

#### Scenario: An absolute URL is kept

- GIVEN an avatar on a CDN
- WHEN its URL is read
- THEN the absolute address comes back unchanged
- PINS: modules/Blog/tests/AuthorAvatarUrlTest.php::aCdnUrlIsAccepted

#### Scenario: A missing avatar has no URL

- GIVEN a path whose file is gone, an empty string or no value
- WHEN its URL is read
- THEN the answer is null
- PINS: modules/Blog/tests/AuthorAvatarUrlTest.php::aMissingAvatarHasNoUrl

### Requirement: Member since is UTC on disk and the display zone on screen

`users.created_at` SHALL be read as UTC and shown as a `Y-m-d` date in the
display timezone, under the label `Member since`. The process timezone SHALL
not move the day, a timestamp with an offset SHALL keep the instant it names,
and an absent stamp SHALL render nothing rather than a dangling label.

#### Scenario: The stored stamp is the display date

- GIVEN a member who joined at `2026-11-16 23:20:47` UTC
- WHEN the profile renders
- THEN `Member since` carries the date in the display timezone
- PINS: modules/Blog/tests/AuthorMemberSinceTest.php::theStoredStampIsShownAsTheDisplayDate

#### Scenario: The process clock does not move the day

- GIVEN the same stamp and a process timezone of UTC+14
- WHEN the profile renders
- THEN the date is the one the default process timezone produced
- PINS: modules/Blog/tests/AuthorMemberSinceTest.php::theProcessTimezoneDoesNotMoveTheDate

#### Scenario: An offset keeps the instant

- GIVEN the column read back as `TIMESTAMPTZ` with an offset attached
- WHEN the profile renders
- THEN the date is the same one the plain stamp produced
- PINS: modules/Blog/tests/AuthorMemberSinceTest.php::aTimestamptzStampKeepsTheSameInstant

#### Scenario: An absent stamp renders nothing

- GIVEN a member with no stored stamp
- WHEN the profile renders
- THEN the label is an empty string
- PINS: modules/Blog/tests/AuthorMemberSinceTest.php::anAbsentStampIsEmptyRatherThanADanglingLabel

### Requirement: The blog's listings announce themselves

`/blog` SHALL carry CollectionPage and BreadcrumbList JSON-LD naming the
blog's label and its own URL, with a trail that runs Home then the blog and
leaves the last crumb without a link. A category listing SHALL announce
itself as a collection under the locale-aware blog path, by the slug it was
routed with. A search result list SHALL carry no JSON-LD, because one corpus
answers every prefix.

#### Scenario: The index announces the blog and its trail

- GIVEN the blog index
- WHEN it renders
- THEN it carries CollectionPage and BreadcrumbList
- AND the trail's crumbs are Home and the blog label, numbered 1 and 2
- AND the last crumb carries no `item`
- PINS: modules/Blog/tests/BlogStructuredDataTest.php::theIndexAnnouncesTheBlogAndItsPlaceInTheSite
- PINS: modules/Blog/tests/BlogStructuredDataTest.php::theTrailRunsHomeThenBlog

#### Scenario: A search result list announces nothing

- GIVEN `/blog?q=linux`
- WHEN it renders
- THEN no `application/ld+json` block is in the document
- PINS: modules/Blog/tests/BlogStructuredDataTest.php::aResultListAnnouncesNothingBecauseItIsNotTheIndex

#### Scenario: A category listing is a collection under the blog

- GIVEN an article with a category
- WHEN its listing renders
- THEN it carries CollectionPage and BreadcrumbList
- AND its name is the category's slug
- AND its trail parent is the locale-aware blog path
- PINS: modules/Blog/tests/BlogStructuredDataTest.php::aCategoryListingAnnouncesItselfAsACollectionUnderTheBlog

### Requirement: A cover's alternative text describes it

A generated cover's alt text SHALL name the article's category and at most
three of its tags, in the reader's language, and SHALL still exist when the
article carries neither.

#### Scenario: The alt names the category and at most three tags

- GIVEN a category and four tags
- WHEN the Slovak alt is built
- THEN it names the category and the first three tags
- AND the fourth tag is absent
- PINS: modules/Blog/tests/CoverAltTest.php::itNamesTheCategoryAndAtMostThreeTags

#### Scenario: The English locale gets an English label

- GIVEN the same metadata read in English
- WHEN the alt is built
- THEN its label is the English one
- PINS: modules/Blog/tests/CoverAltTest.php::theEnglishLocaleGetsAnEnglishLabel

#### Scenario: A cover without metadata still has an alt

- GIVEN an article with no category and no tags
- WHEN the alt is built
- THEN it is the bare label
- PINS: modules/Blog/tests/CoverAltTest.php::aCoverWithoutMetadataStillHasAnAlt

### Requirement: The cover generator reports what it did

`bin/nativa generate-images` SHALL render one cover for the slug given as
`--slug` or `-s`, exit 0 and report how many it wrote, omitting the title and
showing at most three tags. A slug matching no article, an unknown template,
colour or option, or a quality outside 1 to 100 SHALL exit 1 with the reason
named, so a bulk run cannot report success while rendering nothing. The
command SHALL extend nothing and import no Symfony class, because a
production tree has no `vendor/`.

#### Scenario: One slug renders one file and exits zero

- GIVEN an article and its slug
- WHEN the command runs with `--slug`
- THEN the cover file exists
- AND the exit code is 0
- AND the summary names one generated image
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::aSlugRendersOneFileAndExitsZero

#### Scenario: The cover does not repeat the title

- GIVEN an article whose title is `Test Cover`
- WHEN its cover is rendered
- THEN the title is not in the SVG
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::theCoverDoesNotRepeatTheArticleTitle

#### Scenario: At most three tags reach the cover

- GIVEN an article with four tags
- WHEN its cover is rendered
- THEN the first three are in the SVG
- AND the fourth is not
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::theCoverShowsAtMostThreeTopicTags

#### Scenario: The short flag is the long one

- GIVEN the same slug posted with `-s`
- WHEN the command runs
- THEN the cover file is written
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::theShortFormSlugIsTheSameAsTheLongOne

#### Scenario: A slug that matches nothing exits one

- GIVEN a slug no article uses
- WHEN the command runs
- THEN the exit code is 1
- AND the summary says no image was generated
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::aSlugThatMatchesNothingExitsOne

#### Scenario: A bad template or colour lists the valid ones

- GIVEN an unknown template or an unknown colour
- WHEN the command runs
- THEN the exit code is 1
- AND the message names the bad value
- AND the valid choices are listed
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::anUnknownTemplateExitsOneAndListsTheValidOnes
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::anUnknownColourExitsOneAndListsTheValidOnes

#### Scenario: A quality outside the range is refused

- GIVEN `--quality 0`
- WHEN the command runs
- THEN the exit code is 1
- AND the message names the accepted range
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::aQualityOutsideTheRangeIsRefused

#### Scenario: An unknown option is named

- GIVEN a misspelled flag
- WHEN the command runs
- THEN the exit code is 1
- AND the message names the flag
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::anUnknownOptionExitsOneAndNamesIt

#### Scenario: The command needs no Composer package

- GIVEN the command class
- WHEN it is inspected
- THEN it extends no class
- AND its source imports nothing from Symfony
- PINS: modules/Blog/tests/GenerateImagesCommandTest.php::theCommandExtendsNothingAndNeedsNoComposerPackage

### Requirement: An image in an article body reaches the reader

An image written in an article body SHALL render as an `<img>` with its alt
text and lazy loading, not as a literal `!` beside a link. A source with an
unsafe scheme SHALL stay visible as text and become neither an image nor a
link.

#### Scenario: The body carries the photo

- GIVEN an article body with a Markdown image under `/storage/`
- WHEN the article renders
- THEN the photo is an `<img>` with its alt text
- AND no `!` sits before an anchor
- PINS: modules/Blog/tests/ArticleImageTest.php::anImageInAnArticleBodyRendersAsAnImage

#### Scenario: An unsafe source stays literal

- GIVEN an image whose source is `javascript:`
- WHEN the article renders
- THEN the source is neither a `src` nor an `href`
- AND it stays visible as text
- PINS: modules/Blog/tests/ArticleImageTest.php::anUnsafeImageSourceInAnArticleStaysLiteral

### Requirement: Blog images are served only when the bytes match the name

`/storage/blog-images/{path}` SHALL serve a raster or SVG file whose bytes
match the extension, with the detected `Content-Type` and a long immutable
cache. A file whose bytes are not the image its extension promises, and an
extension the route does not accept, SHALL answer 404 rather than download.

#### Scenario: A JPEG is served with its detected type

- GIVEN a real JPEG under `blog-images/pages/`
- WHEN its URL is requested
- THEN the response is 200
- AND its `Content-Type` is `image/jpeg`
- AND it is cacheable as immutable
- PINS: modules/Blog/tests/ServeBlogImageActionTest.php::aJpegPageImageIsServedWithItsDetectedType

#### Scenario: Bytes that are not an image are not served

- GIVEN a `.jpg` file carrying HTML
- WHEN its URL is requested
- THEN the response is 404
- PINS: modules/Blog/tests/ServeBlogImageActionTest.php::aRasterFileMustMatchTheImageItsExtensionPromises

#### Scenario: An unsupported extension is not served

- GIVEN a `.txt` file under `blog-images/`
- WHEN its URL is requested
- THEN the response is 404
- PINS: modules/Blog/tests/ServeBlogImageActionTest.php::aFileWithAnUnsupportedExtensionIsNotFound

### Requirement: The panel escapes every value it re-emits

The articles table SHALL escape the locale and the slug it repeats into row
URLs, and the inline save notice SHALL escape the translation it renders, so
a stored or translator-controlled value stays text on the admin surface.

#### Scenario: A hostile locale and slug stay text

- GIVEN a table row whose locale and slug carry markup
- WHEN the row renders
- THEN the markup is escaped
- AND no element is created from it
- PINS: modules/Blog/tests/MarkEscapeTest.php::tableNeutralizesHostileLocaleAndSlug

#### Scenario: The save notice escapes its translation

- GIVEN a `blog.saved` translation carrying markup
- WHEN the inline editor answers with its notice
- THEN the markup is escaped
- PINS: modules/Blog/tests/MarkEscapeTest.php::inlineSaveNoticeEscapesTheTranslation

### Requirement: A category only the registry knows can be renamed and deleted

A category that exists only in `storage/data/blog-taxonomy.json` SHALL still
be renameable and deletable. A rename SHALL match its source without regard
to case, SHALL merge into an existing target rather than duplicate it, and
SHALL refuse an empty source, an empty target, an identical name or an
unknown one without writing. A delete SHALL drop the entry once.

#### Scenario: A rename moves the registry entry

- GIVEN a registry with `Alpha` and no article using it
- WHEN it is renamed to `Beta`
- THEN the registry holds `Beta`
- PINS: modules/Blog/tests/TaxonomyRegistryTest.php::renameMovesARegistryOnlyCategory

#### Scenario: A rename matches case-insensitively

- GIVEN a registry entry `Alpha`
- WHEN `alpha` is renamed
- THEN the entry becomes the new name
- PINS: modules/Blog/tests/TaxonomyRegistryTest.php::renameMatchesCaseInsensitively

#### Scenario: A rename onto an existing name merges

- GIVEN the entries `Alpha` and `Beta`
- WHEN `Alpha` is renamed to `beta`
- THEN one entry `beta` survives
- PINS: modules/Blog/tests/TaxonomyRegistryTest.php::renameOntoAnExistingEntryMergesInsteadOfDuplicating

#### Scenario: A refused rename changes nothing

- GIVEN an empty source, an empty target, an identical name or an unknown
  source
- WHEN the rename runs
- THEN it answers false
- AND the registry is unchanged
- PINS: modules/Blog/tests/TaxonomyRegistryTest.php::renameRefusesEmptyIdenticalAndUnknownNames

#### Scenario: A delete drops the entry once

- GIVEN the entries `Alpha` and `Beta`
- WHEN `alpha` is deleted
- THEN only `Beta` remains
- AND a second delete answers false
- PINS: modules/Blog/tests/TaxonomyRegistryTest.php::deleteDropsARegistryOnlyCategory

### Requirement: Related articles fill the article's content-after slot

An article page SHALL show up to three related articles that share a tag with
the current article, rendered by the Blog module through the public shell's
`content-after` layout slot. The active theme SHALL own the markup through
`ThemeModule::relatedArticles()` and SHALL use its own blog listing idiom,
whether cards with cover images, a dated list or a themed link list. A theme
that returns `null` SHALL use the neutral card grid with a cover image, meta
line, title, excerpt and read link. The block SHALL render on the article
surface under `/blog` only, SHALL link each related article in the active
locale, and SHALL add nothing when no article shares a tag.

#### Scenario: Related articles follow the article content

- GIVEN an article, two other articles sharing a tag with it and a theme
  without its own related block
- WHEN the article page renders through the content-after slot
- THEN the block lists the two related articles in the fallback card grid
  with cover images in date order
- AND it appears inside the page's main element before its close
- PINS: modules/Blog/tests/BlogRelatedLayoutSlotTest.php::theRelatedArticlesFillTheContentAfterSlot

#### Scenario: An article without a shared tag carries no block

- GIVEN an article whose tag no other article shares
- WHEN the article page renders
- THEN the document carries no related block and no related stylesheet
- PINS: modules/Blog/tests/BlogRelatedLayoutSlotTest.php::anArticleWithoutASharedTagCarriesNoRelatedBlock

#### Scenario: A listing renders no related block

- GIVEN the blog listing page
- WHEN it renders
- THEN no related block is in the document
- PINS: modules/Blog/tests/BlogRelatedLayoutSlotTest.php::aListingCarriesNoRelatedBlock
