# Boot 98: Boson landing bands in page content

The responsive.sk home page now uses the Boson theme's landing bands instead
of the theme-neutral cards, steps and CTA. The `Boson` theme module owns a
`{{boson:<kind>|...}}` Markdown block that emits the same `bo-` markup the
theme's own `homepage()` composes, so the bands are drawn by the theme's home
sheet and no second stylesheet is needed.

## What changed

- `modules/Themes/Boson/Theme/BosonBands.php`: the band markup moved out of
  `BosonTheme` into one owner. `BosonTheme::homepage()` and the Markdown block
  both call it, so the theme's default landing and a page written in Markdown
  cannot drift into two versions of the same band.
- `modules/Themes/Boson/Interfaces/HTTP/Markdown/BosonBlock.php`: the block
  expander for `hero`, `segment`, `surfaces`, `stacks`, `columns`, `accordion`,
  `compare`, `split`, `principles` and `cta`. Every value is escaped, link
  targets follow the same safe-target rule as the generic blocks, an unknown
  kind is logged and left byte-identical, and an empty known kind logs one
  line and renders nothing.
- `modules/Markdown/Interfaces/HTTP/Markdown/MarkdownBlockRegistry.php`: the
  scan now also reads `/*/*/Application/Markdown` and
  `/*/*/Interfaces/HTTP/Markdown`, so a grouped theme module can own a block
  without moving it into a feature module.
- `modules/Pages/Interfaces/HTTP/PagesHomepageSurface.php`: a body that opens
  with its own `<section>` carrying an `<h1>` owns the landing; the page title
  band and the theme's `.bo-section` wrapper are not added around it.
- `storage/pages/home.md` and `storage/pages/en/home.md`: the home pages now
  use `hero`, `segment`, `surfaces`, `stacks`, `columns`, `accordion`,
  `principles` and `cta` with the existing responsive.sk copy and links.
- `modules/Themes/Boson/tests/BosonBlockTest.php`: 16 tests covering every
  kind, escaping, unsafe link targets, unknown and empty kinds, untouched HTML,
  the bare-placeholder rule and discovery in `MarkdownBlockRegistry`.
- `modules/Pages/tests/PagesHomepageSurfaceTest.php`: one test for the
  block-led landing.
- `modules/Presentations/tests/PresentationHeroTest.php`: the draft-deck case
  compares the home page title against stripped text, because the Boson hero
  splits the two title lines into styled spans.
- `openspec/specs/boson-blocks/spec.md`: 15 pinned scenarios over 3
  requirements. `openspec/specs/pages/spec.md` gains one pinned scenario for
  the block-led landing.
- `docs/modules.md`: the placeholder syntax, the ten kinds, escaping, link
  safety and the home-sheet rule.
- `docs/name-ownership.md` and `tests/Architecture/NameOwnershipContractTest.php`:
  `MAX_LITERAL_PLACES` moved 717 to 720 for the block name in `BosonBlock`
  and its test. The existing owner of the theme name is a test constant, not
  a production class.
- `tests/Shell/LayoutSlotTest.php`: two `ini_set` calls now carry
  `@mago-expect lint:no-ini-set`, matching the other `error_log` captures in
  the tree, so `make mago-lint` stays at zero.
- `modules/catalogue.json`: regenerated; `Boson` now requires `Markdown` as
  well as `ContentLocale`.

## Measured shape

- Focused `vendor/bin/phpunit` over the new and affected suites:
  `BosonBlockTest`, `BosonThemeTest`, `PagesHomepageSurfaceTest`,
  `DesignBlockTest`, `PresentationHeroTest`, `LayoutSlotTest`,
  `ScenarioTestBindingContractTest`, `ModelCatalogueContractTest`,
  `ModuleCatalogueShapeTest`, `NoCssJsInPhpTest`, `NameOwnershipContractTest`,
  `EmDashContractTest`, `DocsReferenceContractTest` and
  `ThemeClassOwnershipTest`: OK.
- Full `vendor/bin/phpunit`: 2432 tests, 13 failures, 19 skipped. All 13
  failures are `SampleInstallerTest`, which refuses a `modules/catalogue.json`
  that differs from `HEAD`; the catalogue is deliberately modified in this
  uncommitted tree. No other test fails.
- `php bin/nativa module:show Boson`: installed, closure `ContentLocale,
  Markdown`, drift identical to `modules/Themes/Boson/`.
- `php bin/nativa module:show Markdown` and `module:show Pages`: installed,
  drift identical to their catalogue entries.
- `php bin/build/module-catalogue.php --write`: 44 modules.
- No theme CSS, theme bundle, `Frontend/` package or kernel file changed.

## Verification

- `make lint`: exit 0.
- `composer phpstan`: no errors, exit 0.
- `composer cs-fix-dry`: exit 0.
- `composer rector-dry`: exit 0.
- `make mago-lint`: 0 issues, exit 0.
- `make mago-guard`: 0 issues, exit 0.
- `make catalogue-check`: up to date, exit 0.
- `openspec validate boson-blocks --type spec --strict --no-interactive
  --no-color`: valid, exit 0.
- HTTP check with `php -S` and the dev router (`bin/dev/dev-server-router.php`):
  `/` and `/en/` answer 200, carry the Boson bands and no `{{boson:`
  placeholder, and keep the CTA links `/kontakt`, `/referencie`,
  `/en/contact` and `/en/references`.
- Visual check with headless Chromium at 1280 and 390 pixels wide: the hero
  orbit, the surfaces rail, the numbered stacks, the columns, the horizontal
  accordion, the principles and the closing band render; the mobile layout
  stacks the bands in one column. No console error, failed response, broken
  image or horizontal overflow on `/`.

## What the round did not close

- The `compare` and `split` kinds are available but the home page does not use
  them yet; the existing copy has no comparison or split content.
- `/en/` still opens with the `Presentations` hero flagged in the seed
  (`is_hero=1`) above the Boson hero, so that locale shows two opening bands.
  The fixture data was not changed.
- `make modules-install`, `make mark-smoke` and the export checks were not
  run.
