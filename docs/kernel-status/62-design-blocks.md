# Boot 97: design blocks in page content

A page or an article can now place a designed block in its Markdown body
without editing a theme or a template. The new `Blocks` module owns
`{{block:<kind>|...}}` through the existing `#[AsMarkdownBlock]` seam, so
Pages, Blog and the Markdown renderer keep no module import. The kinds are
`cards`, `steps`, `quote` and `cta`; each renders theme-neutral `blk-` markup
and the module inlines one stylesheet per rendered document with the CSP
nonce placeholder.

## What changed

- `modules/Blocks/Interfaces/HTTP/Markdown/DesignBlock.php`: the block
  expander. It parses pipe segments, escapes every value, keeps only safe
  link targets (root-relative without `..` or absolute http(s)), leaves an
  unknown kind byte-identical with one log line, renders nothing for an empty
  known kind with one log line, and inlines the sheet once per document.
- `modules/Blocks/Interfaces/HTTP/assets/styles/blocks.css`: the shared
  theme-neutral sheet for the four kinds. It uses `currentColor`, a neutral
  surface and one warm accent, so no theme file or `ThemeModule` changed.
- `modules/Blocks/tests/DesignBlockTest.php`: 11 tests covering each kind,
  escaping, unsafe link targets, one stylesheet per document, unknown and
  empty kinds, untouched HTML without the placeholder, the bare-placeholder
  rule in `MarkdownRenderer` and discovery in `MarkdownBlockRegistry`.
- `lekalo/modules/blocks/module.yaml`: the model slice for the new catalogue
  entry, required by `ModelCatalogueContractTest`.
- `openspec/specs/design-blocks/spec.md`: 8 pinned scenarios over 3
  requirements.
- `docs/modules.md`: the placeholder syntax, the four kinds, escaping, link
  safety and the stylesheet rule.
- `modules/catalogue.json`: regenerated to 44 modules; `Blocks` requires
  `Markdown`.
- `bin/export/resp/profile.json`: the client port now ships `Blocks`.
- `MAX_DECLARATIONS` moved 396 -> 397 for the test's `MODULE` guard; no new
  constant name entered the tree, so `MAX_NAMES` did not move.

## Measured shape

- `vendor/bin/phpunit` over `DesignBlockTest`,
  `ScenarioTestBindingContractTest`, `ModelCatalogueContractTest`,
  `ModuleCatalogueShapeTest`, `NoCssJsInPhpTest`, `NameOwnershipContractTest`,
  `EmDashContractTest`, `DocsReferenceContractTest` and
  `ThemeClassOwnershipTest`: OK (49 tests, 233 assertions).
- `php bin/nativa module:show Blocks`: installed, closure `Markdown`, drift
  `identical to modules/Blocks/ (3 file(s) on both sides)`.
- `php bin/build/module-catalogue.php --write`: 44 modules.
- No theme file, theme bundle, `Frontend/` package or kernel file changed.

## Verification

- `make lint`: exit 0.
- `composer phpstan`: no errors, exit 0.
- `composer cs-fix-dry`: 0 of 264 files need fixing, exit 0.
- `composer rector-dry`: OK, exit 0.
- `make mago-guard`: 0 issues, exit 0.
- `make catalogue-check`: up to date, 44 modules, exit 0.
- `openspec validate design-blocks --type spec --strict --no-interactive
  --no-color`: valid, exit 0.
- `composer test`: 2 415 tests, 16 077 assertions, 19 skipped. Thirteen
  `SampleInstallerTest` cases fail with `install-sample: modules/catalogue.json
  at HEAD differs from the working tree; commit the index or export the same
  state`, because the regenerated catalogue index is not committed yet; the
  remaining 2 402 tests pass.
- HTTP check with `php -S`: `/` and `/en/` answer 200, carry the three blocks
  and no `{{block:` placeholder, inline the block sheet once with the response
  nonce, and keep the CTA links `/kontakt` and `/referencie`.
- Visual check with headless Chromium at 1280 and 390 pixels wide: the cards
  grid, the numbered steps and the CTA panel render without a theme rule
  overriding them; the mobile cards stack in one column.

## Home page

`storage/pages/home.md` and `storage/pages/en/home.md` now use `cards`,
`steps` and `cta` in place of the plain Markdown lists and closing paragraph.
The copy, the front matter and the `form: "contact"` embed stay as they were.
The block sheet prefixes every selector with `.blk-block.blk-block` so the
Boson article rules (`.bo-article__body h2`, `.bo-article__body a` and the
home anchor rule) cannot outrank the block on specificity alone, and the CTA
button keeps its white label on the orange accent.

## What the round did not close

- No other page or article was moved onto a block yet.
- `make modules-install`, `make mark-smoke` and the export checks were not
  run.
