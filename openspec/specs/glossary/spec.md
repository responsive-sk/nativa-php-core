# glossary Specification

## Purpose

A glossary term is a definition a reader can link to: a markdown file under
`storage/glossary/` (Slovak, the default locale) or `storage/glossary/en/`
(English), served at `/slovnik/<slug>` and `/en/glossary/<slug>`. Each term is
indexable with its own canonical URL, an hreflang pair and a `DefinedTerm`
block, and every term contributes a sitemap row. The blog's tags are a filter
over articles and are owned by `blog`; a term is content with a definition and
is not a tag.

## Requirements

### Requirement: A term is named by its file and paired by its front matter

The catalog SHALL read one term per `*.md` file in the locale's directory, SHALL
take the slug from the file name, and SHALL read `term`, `aliases` and
`translation` from the front matter. An alias SHALL resolve to its term, and a
slug written with diacritics SHALL resolve to the folded slug rather than
answer 404. A locale whose directory is absent SHALL answer an empty glossary,
not an error.

#### Scenario: A term is read with its aliases and its pair

- GIVEN a term file whose front matter carries a name, an alias and a translation
- WHEN the catalog reads the locale
- THEN the term is found by its slug
- AND its definition is the first prose paragraph
- AND its aliases and translation are exposed
- PINS: modules/Glossary/tests/GlossaryCatalogTest.php::aTermIsReadWithItsAliasesAndItsPair

#### Scenario: An alias and a diacritic both resolve

- GIVEN a term with an alias
- WHEN the term is requested by its alias, or by a spelling carrying diacritics
- THEN the same term answers
- AND an unknown segment answers nothing
- PINS: modules/Glossary/tests/GlossaryCatalogTest.php::anAliasResolvesToTheTermAndADiacriticIsNotA404

#### Scenario: A missing directory is an empty glossary

- GIVEN a deployment with no `storage/glossary/` directory
- WHEN the catalog is read
- THEN it answers no terms
- AND it does not fail
- PINS: modules/Glossary/tests/GlossaryCatalogTest.php::aMissingDirectoryIsAnEmptyGlossaryRatherThanAnError

### Requirement: Each language answers on its own address

The Slovak glossary SHALL answer at `/slovnik` and the English one at
`/glossary` behind the `/en` prefix, with the locale prefix and the language
pair taken from the locale mapper rather than spelled in the action. An English
term SHALL be read from `storage/glossary/en/`.

#### Scenario: The two languages answer on their own paths

- GIVEN the two glossary surfaces
- WHEN their addresses are built
- THEN the default language answers at `/slovnik`
- AND the other language answers at `/en/glossary`
- PINS: modules/Glossary/tests/GlossaryCatalogTest.php::theTwoLanguagesAnswerOnTheirOwnPaths

### Requirement: The panel writes what the catalog reads

`GET /mark/glossary` SHALL list every term per language and SHALL offer one
form for create and edit. `POST /mark/glossary/save` SHALL write the file the
catalog reads, SHALL derive the slug from the name when the field is empty, and
SHALL refuse a slug another term already answers to without touching that
term's file. `POST /mark/glossary/delete` SHALL remove the file.

#### Scenario: A term is saved, listed and deleted

- GIVEN a term posted to the panel
- WHEN the list is requested
- THEN the saved term and its aliases render in the table
- AND a delete removes the file
- PINS: modules/Glossary/tests/MarkGlossaryTest.php::aTermIsSavedListedAndDeleted

#### Scenario: A taken slug is refused

- GIVEN a term whose slug another term already answers to
- WHEN the second save is posted
- THEN the response redirects with an error
- AND the first term's file is unchanged
- PINS: modules/Glossary/tests/MarkGlossaryTest.php::aSlugTakenByAnotherTermIsRefusedAndNothingIsWritten

### Requirement: An article links the first mention of a term

The article body SHALL link the FIRST mention of each term at most, pointing at
that language's glossary, and SHALL never link inside `a`, `code`, `pre`,
`script`, `style` or a heading. The Blog SHALL render without the module exactly
as before when Glossary is not installed.

#### Scenario: Only the first mention is linked

- GIVEN an article whose body mentions a term twice
- WHEN the body is rendered
- THEN exactly one glossary link is emitted
- PINS: modules/Glossary/tests/TermLinkerTest.php::onlyTheFirstMentionIsLinked

#### Scenario: Code, headings and existing links are left alone

- GIVEN a body with the term in a heading, in a code block and inside a link
- WHEN the body is linked
- THEN those three places are unchanged
- AND a prose mention becomes the one link
- PINS: modules/Glossary/tests/TermLinkerTest.php::codeHeadingsAndExistingLinksAreLeftAlone

#### Scenario: English terms live in their own directory

- GIVEN one term in each language, paired by front matter
- WHEN the English locale is read
- THEN the English term answers there
- AND the Slovak term's translation resolves to it
- PINS: modules/Glossary/tests/GlossaryCatalogTest.php::theEnglishTermsLiveInTheirOwnDirectory
