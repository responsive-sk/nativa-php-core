# Boot 104: the Jednotka masthead fits the smallest phones

Boot 103 closed the 390 px fault and left 320 px open. A follow-up read
showed a second gap on the way: at 360 px the document width was already
the viewport, but the sign-in control had been squeezed to 22.2 px and its
SVG icon to 0 px. The smallest phones now get their own tightening block up
to 384 px, while 390 px and wider stay as Boot 103 measured them.

## What changed

- `Frontend/packages/jednotka/src/jednotka/shell.css`: a new
  `@media (max-width: 24em)` block adds six rules: the header inner gutter
  becomes `var(--je-space-3)` (16 px), the brand margin becomes `0`, the
  decorative unit number is hidden, the locale box padding becomes
  `var(--je-space-1)` (4 px), the action gaps become `var(--je-space-1)`
  (4 px), and the locale link minimum width becomes `2.5rem` (40 px).
  The 40 x 40 locale targets remain above the 24 px WCAG minimum, and the
  sign-in icon keeps its 16 px width instead of shrinking.
- `modules/Themes/Jednotka/tests/JednotkaThemeTest.php`: added
  `theSmallestPhoneTightensTheHeaderIntoItsViewport`, which pins the
  breakpoint and each of the six rules in the built stylesheet.
- `config/page-budget.json`: the `jednotka` ceilings moved 44248 -> 44506
  on page, home and listing, and 51192 -> 51450 on article, a growth of
  258 bytes on every surface. The decision entry records the reason.
- Rebuilt the `jednotka` bundle. `public/dist/jednotka/assets/` now carries
  `main-BOxkrSVa.css` at 44 506 bytes; the two scripts are unchanged at
  22 754 and 12 236 bytes.
- Reinstalled `Jednotka`: 4 files copied.

## Measured shape

Read in headless Chromium at 320, 360, 375, 384, 390 and 1280 px with the
active theme temporarily set to `jednotka`; the settings row was restored to
`boson` afterwards.

Before this change, two-locale pages at 320 px had `scrollWidth` 349 px
against a 320 px viewport, with the burger label ending at 349.2 px. At
360 px the page width was 360 px, but the sign-in link measured 22.2 px and
its SVG 0 px: the flex row was still 13.2 px wider than its inner box.

After the change:

| width | `scrollWidth` | inner box | locale links | sign-in | icon | unit |
|---|---|---|---|---|---|---|
| 320 px | 320 px | 16 to 304 px | 40 x 40 px | 38.2 px | 16 px | hidden |
| 360 px | 360 px | 16 to 344 px | 40 x 40 px | 38.2 px | 16 px | hidden |
| 375 px | 375 px | 16 to 359 px | 40 x 40 px | 38.2 px | 16 px | hidden |
| 384 px | 384 px | 16 to 368 px | 40 x 40 px | 38.2 px | 16 px | hidden |
| 390 px | 390 px | 24 to 366 px | 44 x 40 px | 38.2 px | 16 px | visible |
| 1280 px | 1280 px | 24 to 1256 px | 44 x 40 px | 100.4 px | 16 px | visible |

At every width, on `/`, `/blog`, `/blog/nativa-php-core` and `/docs`, the
header produced no element outside the viewport and the toggle label ended
at the inner right edge or inside it.

## Verification

- Focused PHPUnit over `JednotkaThemeTest`, `PageAssetBudgetTest`,
  `EmDashContractTest`, `NameOwnershipContractTest`,
  `DocsReferenceContractTest` and `NoCssJsInPhpTest`: 44 tests, 258
  assertions, OK.
- `composer test`: 2441 tests, 16411 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit`, `make dependency-audit`: each exit 0.
- `bin/build/check-theme-bundles.sh`: 8 themes, 0 missing.
- `git diff --check`: clean.

## What the round did not close

- The 44 x 40 px locale target shrinks to 40 x 40 px below 385 px; it stays
  above the 24 px WCAG minimum, and the 385 px and wider layout keeps the
  original 44 x 40 px target.
- `make modules-install`, `make mark-smoke`, the full `make assets` run,
  `make core-export-check` and `make resp-export-check` were not run for
  this round.
- The browser read measured geometry and computed styles; no screenshot
  review was made at any width.
