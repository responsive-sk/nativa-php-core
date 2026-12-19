# Boot 105: related articles as blog cards

Boot 102 filled the article's content-after slot with a plain text list.
The request was to give the related list the same card form as the blog
index. The block now renders up to three related articles as ruled cards
with a cover image, a meta line, a title, an excerpt and a read link.

## What changed

- `modules/Blog/Interfaces/HTTP/BlogRelatedLayoutSlot.php`: each related
  article renders as `article.blog-related__card` inside a
  `div.blog-related__grid`. The card carries the resolved cover
  (`img.blog-related__cover`, 720x360, lazy), the date, category and author
  meta line, the title as a heading link, the excerpt and the read link from
  the `home.read_article` label (`Čítať článok` or `Read article`) with the
  arrow. The section heading keeps the existing `blog.related_title` label.
- `modules/Blog/Interfaces/HTTP/assets/styles/related.css`: the text-row
  rules are replaced by the blog index card rules: a 320 px minimum grid
  inside the theme's content width, 196 px covers, 2.5em card padding
  (1.75em below 900 px) and one column on phones. The values read the
  theme's `--bo-*` tokens when present and keep neutral fallbacks.
- `modules/Blog/tests/BlogRelatedLayoutSlotTest.php`: new assertions pin two
  cards and two covers for the two related fixtures, the resolved cover URL,
  and the meta and read-link classes.
- `openspec/specs/blog/spec.md`: the related-articles requirement and its
  first scenario now name the cards and their covers.
- Reinstalled `Blog`: 73 files copied; page cache flushed.

## Measured shape

- `php -S 127.0.0.1:8138 -t public bin/dev/dev-server-router.php` returned
  200 for `/blog/nativa-php-core` with 74 036 B (Boot 102: 70 776 B), one
  `blog-related` section and three cards, three covers, three meta lines and
  three read links.
- The same server returned 200 for `/blog` with 44 970 B and four `bo-card`
  articles; the listing is unchanged. The running `localhost:8000` server
  also returned the three card markers.
- Headless Chromium at 390 and 1280 px: `scrollWidth` equals the viewport
  (390 and 1280), so the block adds no horizontal scroll. The related grid
  measured the same as the blog index grid: 351 px wide with one 350 px
  column at 390 px, and 1152 px wide with three 383.7 px columns at 1280 px.
  Card padding measured 29.75 px at 390 (blog card 29.75 px) and 42.5 px at
  1280 (blog card 42.5 px); covers measured 196 px high in both. All three
  covers loaded at 720x360 after scrolling the block into view.
- Screenshots of the block at 390 and 1280 px were reviewed; no overflow or
  clipped card content was seen. The cover boxes stay empty until lazily
  loaded near the fold.

## Verification

- Focused PHPUnit over `BlogRelatedLayoutSlotTest`, `LayoutSlotTest`,
  `ScenarioTestBindingContractTest`, `NameOwnershipContractTest`,
  `EmDashContractTest` and `NoCssJsInPhpTest`: 35 tests, 119 assertions, OK.
- `composer test`: 2441 tests, 16416 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit`, `git diff --check`: each exit 0.

## What the round did not close

- The card rules live in the module sheet because the article surface does
  not inline `boson-listing.css`. They follow the Boson blog card and keep
  fallbacks for other themes, but other themes' own card geometries are not
  matched individually.
- Only `/blog/nativa-php-core` was measured in the browser; an English
  article and a theme other than Boson were not rendered.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for
  this round.
