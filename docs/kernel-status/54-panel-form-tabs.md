# Boot 89: the panel's long forms in tabs

Boot 88 gave the slide form four tabs and measured them.
The article editor and the page editor were the panel's other two long
forms: eleven and ten fields, a twenty-row body each, one column from top
to bottom.
This round gives them the same shape, from one component rather than a
second copy of the bar, and measures the result at 1280 and 390 px.

## One component, three editors

`MarkTabs` in `Cardboard` owns the bar, the panel and the switch script.
`MarkTabs::render()` emits `m-tabs__bar` with `m-tabs__btn` buttons and a
`<section data-tab-panel role="tabpanel">` per tab, `MarkTabs::active()`
picks the opening tab and falls back when the refused key is not rendered,
and `MarkTabs::script()` inlines `mark-tabs.js` with the CSP nonce.
The container carries `data-mark-tabs`, which is how the script finds it.

Every editor passes its tabs and nothing else re-spells the markup:

| editor | tabs |
|---|---|
| slide | Slide, Media, Layout, and Cells on a grid slide |
| article | Article, Cover, Publishing, Content |
| page | Page, SEO, Cover, Content |

The slide editor's private `stage()` and `tabBar()` and its
`slide-tabs.js` are gone; the slide form now calls the shared component.
The article and page forms keep every field in the document, so the POST
reads the same payload whichever tab is open.
The tab key for the first panel is `details`, not `article` or `page`:
`PageSurface` owns those words, and a second spelling would be a second
owner of a value the kernel already names.

A refused save opens the tab that holds the refused field: an empty title
or date opens Article or Page, an empty body opens Content, and a refused
page slug opens Page.

## What the browser found

The first build used `m-tab-panel` as the default panel class.
The theme ships `.m-tab-panel { display: none; }` until its own script
adds `m-tab-panel--active`, so every panel was hidden, including the open
one; the tests passed because they read markup, not computed style.
The default is now `mark-tab-panel`, a class with no rule, and the script
hides the panels behind the open tab.
`MarkTabsTest` pins the absence of `class="m-tab-panel"`, because a page
with no script has to show every field.

## What the measurements say

The pages were read in Chromium with the viewport 900 px tall, so a height
of 900 means the content fits the window and does not scroll.
The article was `nativa-rust-pre-deti-diel-4-rebrik` and the page was
`referencie`, both in `sk`.

| editor | 1280 before | 1280 after | 390 before | 390 after |
|---|---|---|---|---|
| article | 1 471 | 900 | 1 532 | 900 |
| page | 1 318 | 900 | 1 365 | 900 |

The form inside the page at 1280 px is 676 px for the article and 494 px
for the page, measured at `[data-mark-tabs]`'s form.
The before numbers were read by writing the HEAD version of each action
into the installed copy, then restoring it and confirming `module:show`
reported no drift.

With script execution disabled, both editors rendered all four panels and
the body grew to 1 685 px for the article and 1 518 px for the page, which
is the no-script fallback the tabs must not remove.

Clicking the second button left exactly one panel visible and wrote the
tab into the URL: `?stage=cover` for the article, `?stage=seo` for the
page, with the page still at 900 px and `scrollWidth` 390 at 390 px.

## Checks

- 9 new tests: 4 in `MarkTabsTest`, 3 in `ArticleEditorTabsTest`, 2 in
  `PageEditorTabsTest`.
- `vendor/bin/phpunit modules/Cardboard/tests modules/Blog/tests
  modules/Pages/tests modules/Presentations/tests`: 275 tests,
  2 210 assertions.
- `composer test`: 2 075 tests, 14 495 assertions, 19 skipped.
- `make lint` and `php -l` on the changed PHP files.
- Cardboard, Blog, Pages and Presentations were reinstalled with
  `module:remove --force` and `module:add`; all four report no drift.
- `modules/catalogue.json` regenerated after the module edits.

The ownership ceiling did not move: the new tab keys and the test guards
were written without adding a literal that an existing constant owns.
