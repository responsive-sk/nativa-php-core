# blog Specification

## Purpose

An article is written in the panel at `/mark/articles/<slug>/edit` and read at
`/blog/<slug>`. This capability records the panel's article editor, which is
where an operator writes one.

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
