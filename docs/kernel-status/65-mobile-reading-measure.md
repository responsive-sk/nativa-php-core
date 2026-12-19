# Boot 100: the phone keeps its column and the landing keeps its floor

A phone read the site through a column that spent 32 to 82 px of a 390 px
screen on a gutter chosen by whichever sheet matched last, and one inline
`code` sample 604 px wide made the article page scroll sideways.
The landing copy was the second half of the complaint: a narrow column turns
one sentence into five stubs.
The fix gives each fact one owner and adds a floor under the landing's
sentences.

The layout work landed in two commits on 2026-12-08, `0c52851b` and
`5723b890`.
The sentence floor landed on 2026-12-19, after the `Site` module retired in
`2300a873` in favour of the Pages home page.

## What changed

- One `<main>` per page: the six `$this->pageWrap(` calls in `IskraTheme` and
  the seven in `ErikTheme` were removed, so `FrontendLayout::render` is the
  only caller and the layout owns the landmark.
- One width owner in `iskra.css`: the column width moved to `.is-main`, and
  the five nested blocks lost their repeated `width: min(...)`.
  `--is-gutter` is `3rem` wide and `2rem` below `40rem`, one token and one
  reader.
- Erik's phone padding dropped to `0.625rem` each side, and its article sheet
  gained the `40rem` block that halves the double gutter.
- A word breaker in every theme sheet and in the kernel's `base.css`:
  `body { overflow-wrap: break-word }`.
  A `pre` block keeps its own `overflow-x: auto`.
- The sentence floor: `storage/pages/home.md` and `storage/pages/en/home.md`
  are read as Boson band prose by
  `tests/Content/LandingSentenceFloorTest.php::everyLandingSentenceKeepsAFloor`.
  Every sentence holds 8 to 45 words, and the median of each locale is at
  least 11.
  The hero and segment first sentence in both locales, both short principles
  in Slovak and the first principle in English were lengthened; nothing else
  in the copy changed.
- `bin/export/core/phpunit.exclude` lists the floor test, because the export
  replaces `storage/pages` with its own plain Markdown starter landing.

## Measured shape

Read in headless Chromium on 2026-12-08.
The headless window would not go below 500 px, so the 390 px numbers were
read with a 390 px layout viewport forced through the harness, and the 500 px
read is labelled as such.

Before at 500 px:

| surface | element | width | inset |
|---|---|---|---|
| `/blog/nativa-rust-pre-deti-diel-4-rebrik` | outer `<main>` | 437 px | 24 px |
| the same page | inner `<main>` | 389 px | 48 px |
| the same page | `<article>` | 341 px | 72 px |
| the same page | paragraph | 341 px, about 41 characters | 72 left, 87 right |
| `/` | lede | 327 px, about 42.5 characters | |
| `/blog`, `/docs` | `<main>` | 437 px | 24 px |

The document measured `scrollWidth` 699 px on the 500 px viewport because an
inline `code` token measured 604 px.

Before at 390 px, the gutter took 32 to 82 px and the prose sat in 280 to
358 px.

After at 390 px, article column:

| theme | column | scrollWidth |
|---|---|---|
| boson | 351 px | viewport |
| erik | 348 px | viewport |
| griffe | 348 px | viewport |
| iskra | 358 px | viewport |
| jednotka | 342 px | 481 px (header fault, left open) |
| mono | 358 px | viewport |
| nativa | 350 px | viewport |
| ohniva | 280 px | viewport |

A line holds 31 to 42 characters at the `1.05rem` body on 390 px.
Reaching 45 would need 15 px text, so the delta spec asks for at least 30
characters and records the measured range instead.

Ohniva keeps the narrowest column, 280 px at 390 px.
Its phone sheet sets `margin: 0 16px` on `.oh-content` and keeps its own
panel padding inside it, so the extra inset is that theme's own rule rather
than a second column width; the 280 px column was left as measured.

## Sheet bytes

Measured on the `5723b890` commit against its parent with `wc -c`:

| sheet | before | after | delta |
|---|---|---|---|
| `modules/Themes/Iskra/assets/critical/iskra.css` | 10 054 | 10 730 | +676 |
| `modules/Themes/Erik/assets/critical/erik.css` | 10 163 | 10 532 | +369 |
| `modules/Themes/Erik/assets/critical/erik-article.css` | 2 669 | 3 048 | +379 |
| `src/Modules/Core/Interfaces/HTTP/assets/critical/base.css` | 2 853 | 3 175 | +322 |

The other theme sheets and the Frontend package sources grew 325 to 370 B
each for the word breaker: `boson.css` 30 445 to 30 814, `griffe.css` 10 068
to 10 437, `mono.css` 33 679 to 34 048, `nativa.css` 14 435 to 14 804 and
`ohniva.css` 24 415 to 24 784.
`config/page-budget.json` recorded the 2026-12-08 ceilings: 25 to 30 bytes
for the breaker, 76 for Iskra's token and column rule, and 130 more on Erik's
article surface for its `40rem` block.

## Sentence floor

Measured on 2026-12-19 over the prose values of the Boson bands in both home
pages:

| locale | sentences | shortest | longest | median |
|---|---|---|---|---|
| Slovak | 17 | 9 words | 13 words | 11 |
| English | 17 | 8 words | 16 words | 12 |

## Tests

- `tests/Theme/ThemeSingleMainTest.php`:
  `noThemeWrapsItsOwnContent` and `everyInstalledThemeRendersOneMain`.
- `tests/Theme/ThemeTokenBreakTest.php`:
  `everyThemeBreaksATokenRatherThanWideningThePage`.
- `modules/Themes/Iskra/tests/IskraThemeTest.php`:
  `theColumnHasOneOwner` and `thePhoneGutterIsTwoRem`.
- `tests/Content/LandingSentenceFloorTest.php`:
  `everyLandingSentenceKeepsAFloor`.

## Verification

- `make lint`: exit 0.
- `composer phpstan`: no errors, exit 0.
- `composer test`: 2436 tests, 16340 assertions, 19 skipped, OK.
- `composer cs-fix-dry`: 0 of 265 files need fixing, exit 0.
- `composer rector-dry`: OK, exit 0.
- `make mago-guard`: 0 issues, exit 0.
- `make mago-lint`: 0 issues, exit 0.
- `make security-audit`: clean, exit 0.
- `make dependency-audit`: no advisories, exit 0.
- `openspec validate mobile-reading-measure --strict`: valid, exit 0.

## What the round did not close

- Jednotka's 481 px header still widens its article page past the 390 px
  viewport; that is a separate fault and was left open.
- Ohniva keeps a 280 px column at 390 px, by its own phone sheet.
- The plan's 414 px read has no preserved numbers; this record holds the
  500 px and 390 px reads it names.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  record.
