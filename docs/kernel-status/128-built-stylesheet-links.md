# Boot 128: built theme stylesheets are linked

The production artifact served Boson's built CSS as a `<style>` block on every
page. The shell now links the built stylesheets as files, so the browser caches
the hashed assets and the HTML no longer carries their bytes. The compiled
`critical` entry (Iskra) stays inline and a tree without a build keeps the
authored fallback inline.

## What changed

- `FrontendLayout::styleTag()`: a theme whose build resolves stylesheets for
  the surface emits one `<link rel="stylesheet">` per URL through
  `headStylesheetTags()`, after the webfont preloads derived from their CSS
  bytes. The `critical` entry returns through the new `inlineStyle()` writer,
  and the authored `criticalCss()` fallback stays inline when no build exists.
- `tests/Theme/BuiltStylesheetLinkTest.php`: asserts that an installed built
  theme without a compiled critical row links its stylesheets in manifest order
  and emits no theme `<style>` block.
- `tests/Theme/PageAssetBudgetTest.php`, `tests/Theme/FontPreloadTest.php` and
  `tests/Theme/ThemeShellOffsetTest.php`: measure the CSS the page carries
  (inline `<style>` plus linked `/dist/` CSS file bytes) instead of assuming
  every byte is inline.
- `tests/Theme/ThemeBundleDiscoveryTest.php` and the tests of Erik, Griffe,
  Jednotka, Nativa and Ohniva: assert the stylesheet link and read the linked
  CSS where the test checks theme rules.
- `openspec/specs/page-assets/spec.md`, `openspec/specs/theme-ohniva/spec.md`,
  `docs/themes.md` and `config/page-budget.json`: describe the linked route
  and the inline fallback. The budget ceilings did not move.

## Measured before and after

Source tree, built Boson, before the change:

- `GET /` returned 67 812 bytes with 48 197 bytes of built CSS in one
  `<style>` block (`boson-DyFk97wC.css` 31 074 bytes plus
  `boson-home-Sk4Z8ehA.css` 17 122 bytes).
- The production artifact's `GET /` returned 89 517 bytes with the same
  48 197 bytes inline.

After the change:

- Source tree `GET /` returns 19 705 bytes and links
  `/dist/boson/assets/boson-DyFk97wC.css` and
  `/dist/boson/assets/boson-home-Sk4Z8ehA.css`.
- Source tree `GET /blog` returns 13 417 bytes and links the base sheet plus
  `/dist/boson/assets/boson-listing-Dp8mebsK.css`.
- The production artifact `GET /` returns 41 410 bytes and links the same two
  CSS files; `GET /blog`, `/docs`, `/glossary`, `/en`, `/kontakt`, `/login` and
  `/404` return 200 (404 for `/404`) and each links the base sheet.
- All three CSS files answer 200 from the artifact server: base 31 074 bytes,
  home 17 122 bytes, listing 2 419 bytes.
- One inline `<style>` remains on the home page for a module-owned `.pr-hero`
  block; no Boson theme bytes are inline.

## Artifact and verification

Rebuilt `dist/resp` from commit `bf49f7f` by exporting the `resp` profile to a
temporary directory, running `make assets` in that export and running
`bin/build/build-dist.sh --skip-assets` in it:

- Top level of `dist/resp`: `config public src storage`.
- `config/.build-info` carries `COMMIT=bf49f7f` and `VENDOR=absent`.
- The artifact is 17M and holds 1535 files after the build purges runtime
  state; the smoke check answered 200 on `/`, `/docs`, `/health`, `/sitemap.xml`,
  `/robots.txt` and `/favicon.svg`, 404 on `/nope`.
- `make lint`, `composer phpstan`, `composer test` (2682 tests, 19 skipped),
  `composer cs-fix-dry`, `composer rector-dry` and `make mago-lint`: each
  exit 0.
