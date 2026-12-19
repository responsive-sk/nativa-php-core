# Boot 103: the Jednotka masthead fits a 390 px phone

Boot 100 measured the `jednotka` theme at 390 px and left its masthead fault
open: the header widened the page past the viewport on pages that carry two
locale links. On this checkout the before read was 405 px. The sign-in label
was the last flexible piece in a row that already
held the brand, the locale links, the theme toggle and the burger, so the
bar now hides that label below 47.99em and keeps the icon and its
accessible name.

## What changed

- `Frontend/packages/jednotka/src/jednotka/shell.css`: inside the existing
  narrow block added `.je-login-btn__text { display: none; }` and tightened
  the brand margin to `var(--je-space-2)`. The `.je-login-btn` link already
  carries `aria-label` and `title`, so the hidden span is only the visible
  copy of the name. Above the breakpoint nothing moves.
- `modules/Themes/Jednotka/tests/JednotkaThemeTest.php`: removed
  `je-login-btn__text` from the unstyled-by-design list, because the built
  sheet now styles it, and added
  `theNarrowHeaderHidesTheLoginLabelButKeepsItsName`. That test checks the
  built rule and pins that the link still carries its accessible name and
  the label span.
- `config/page-budget.json`: the `jednotka` ceilings moved 44166 -> 44248
  on page, home and listing, and 51110 -> 51192 on article, with the
  decision recorded beside the other theme rows.
- Rebuilt the `jednotka` bundle. `public/dist/jednotka/assets/` now carries
  `main-Nem_kGIC.css` at 44 248 bytes (+82); the two scripts are unchanged
  at 22 754 and 12 236 bytes.
- Reinstalled `Jednotka`: 4 files copied.

## Measured shape

Read in headless Chromium at 390 x 844 with the active theme temporarily set
to `jednotka`; the settings row was restored to `boson` afterwards.

Before the change, `/` and `/blog` had document `scrollWidth` 405 px against
a 390 px viewport. The header inner box ran from 24 to 366 px, the brand
measured 83 px, the actions cluster 225.7 px (locale 110, toggle 34,
sign-in 57.7 with a 35.5 px label), and the burger label ended at 404.7 px.

After the change, `/`, `/blog`, `/en/blog/flow-and-adr-mindset`,
`/referencie`, `/blog/nativa-php-core` and `/docs` all answer 200 with
`scrollWidth` 390 px and the header inner right edge at 366 px. The
`.je-login-btn__text` computed style is `display: none` at 390 px and
`display: block` at 1280 px, where the sign-in link measures 100.4 px and
`scrollWidth` is 1280 px with no overflowing element. At 360 px the
document still stays at 360 px wide.

## Verification

- Focused PHPUnit over `JednotkaThemeTest`, `PageAssetBudgetTest`,
  `EmDashContractTest`, `NameOwnershipContractTest`,
  `DocsReferenceContractTest` and `NoCssJsInPhpTest`: 43 tests, 252
  assertions, OK.
- `composer test`: 2440 tests, 16405 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit`, `make dependency-audit`: each exit 0.
- `bin/build/check-theme-bundles.sh`: 8 themes, 0 missing.
- `git diff --check`: clean.

## What the round did not close

- At 320 px the header still widens a two-locale page to 349 px; the
  reported fault was measured at 390 px, so that narrower width stays open.
- `make modules-install`, `make mark-smoke`, the full `make assets` run,
  `make core-export-check` and `make resp-export-check` were not run for
  this round.
- The browser read measured geometry and computed styles; no screenshot
  review was made at either width.
