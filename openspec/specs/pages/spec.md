# pages Specification

## Purpose

A page is authored in the panel at `/mark/pages/<slug>/edit` and read at its
own address. This capability records the panel's page editor, which is where
an operator writes one.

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
