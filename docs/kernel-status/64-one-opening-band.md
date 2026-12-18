# Boot 99: one opening band on the landing

The English root rendered two opening bands: the flagged `Presentations`
deck hero followed by the Boson hero from the page body. The landing has one
hero band, and a module that fills it through `homepage-sections` replaces
the hero a page body opens with.

## What changed

- `modules/Pages/Interfaces/HTTP/PagesHomepageSurface.php`: when a module
  hero section renders and the body opens with its own `<section>` carrying
  an `<h1>`, the body's opening section is removed before composition and the
  rest of the body follows under the `#sluzby` anchor. The first `<section>`
  element and its matching close are found with a small depth count, and a
  leading stylesheet stays in place. `ownsOpeningBand()` and
  `withoutOpeningBand()` both read `openingBand()`, and the `<h1>` has to sit
  inside that opening section, so a body that starts with a band without a
  heading keeps it.
- `modules/Pages/tests/PagesHomepageSurfaceTest.php`: three tests: a module
  hero section replaces a block-led body's hero and the next band follows
  under `#sluzby`; a leading stylesheet stays and a nested section closes
  once; an opening band without an `<h1>` keeps its place.
- `openspec/specs/pages/spec.md`: one new requirement and one pinned scenario
  for the single opening band.
- `docs/modules.md`: the Boson landing band section records the replacement
  rule.

## Measured shape

- Focused `vendor/bin/phpunit` over `PagesHomepageSurfaceTest`,
  `PresentationHeroTest`, `BosonBlockTest` and
  `ScenarioTestBindingContractTest`: 49 tests, 234 assertions, OK.
- `vendor/bin/phpunit` over `EmDashContractTest`,
  `DocsReferenceContractTest` and `NameOwnershipContractTest`: 9 tests, 18
  assertions, OK.
- `php bin/nativa module:reinstall Pages`: 32 files copied.
- HTTP check with `php -S` and `dev-server-router.php`:
  - `/en/`: one hero band, `<section class="pr-hero pr-hero--split">`, then
    `<div id="sluzby">` and `<section class="bo-segment">`; no `bo-hero`.
    The deck has no hero media, so `pr-hero__media` stays `hidden` with no
    `src` and no broken image.
  - `/`: one hero band, `<section class="bo-hero">`, then `bo-segment`.

## Verification

- `make lint`: exit 0.
- `composer phpstan`: no errors, exit 0.
- `composer cs-fix-dry`: 0 of 264 files need fixing, exit 0.
- `composer rector-dry`: OK, exit 0.
- `make mago-lint`: 0 issues, exit 0.
- `make mago-guard`: 0 issues, exit 0.
- `make catalogue-check`: up to date, 44 modules, exit 0.
- `openspec validate pages --type spec --strict --no-interactive
  --no-color`: valid, exit 0.
- `git diff --check`: clean.

## What the round did not close

- The `compare` and `split` Boson kinds are still unused on the home page.
- `make modules-install`, `make mark-smoke`, `make assets` and the export
  checks were not run.
- Fixture data and the two home page files were not changed.
