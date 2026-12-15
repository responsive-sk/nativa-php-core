# Boot 96: layout slots in the public shell

The public shell now owns four fixed places a module can fill without editing
a theme. The rule comes from Marko's layout slots and the shape follows the
tree's existing provider registries: kernel classes, one discovery attribute,
text-first scanning and no module import in a kernel file.

## What changed

New kernel files:

- `src/Modules/Core/Domain/LayoutSlot.php` (814 B): backed enum with
  `body-start`, `content-before`, `content-after` and `body-end`.
- `src/Modules/Core/Domain/Contracts/LayoutSlotProvider.php` (535 B): the port
  with `render(LayoutSlotContext $context): string`.
- `src/Modules/Core/Interfaces/HTTP/LayoutSlotContext.php` (814 B): readonly
  context with `currentPath`, `surface` and `theme`, plus `for()` applying
  `PageSurface::orPage()`.
- `src/Modules/Core/Infrastructure/Attributes/AsLayoutSlot.php` (918 B): class
  attribute with slot, optional surface, optional path and priority.
- `src/Modules/Core/Application/Services/LayoutSlotRegistry.php` (8310 B):
  narrow glob over installed modules, text-first FQCN resolution, port and
  attribute checks, zero-argument constructor check, surface and path
  validation with one log line per skip, static memoization and `reset()`.

`src/Modules/Core/Interfaces/HTTP/FrontendLayout.php` places `body-start`
before the theme header, the two content slots inside `pageWrap()` around the
page content, and `body-end` after the theme footer. Empty slots add no bytes.
`ThemeModule`, every theme class and every asset file are unchanged.

The test seam is `tests/Shell/LayoutSlotTest.php`, which writes a fixture module
under the gitignored `src/Modules/TempSlot/` and removes it in teardown. The
focused checks also updated `tests/Discovery/TextFirstFqcnTest.php` and
`tests/Architecture/KernelShapeTest.php`.

## Measured shape

- `make kernel-size`: 554 568 B / 118 files, delta +216 376 B against the
  baseline; Core reports 19 interface / 71 concrete (the script counts the
  `LayoutSlot` enum as concrete).
- `MAX_APPROVED`: 65 -> 68, with three new concrete classes approved in
  `KernelShapeTest` and classified in `docs/kernel-shape.md`.
- `NameOwnershipContractTest` stayed at its ceiling of 717 literal places.

## Verification

- Focused PHPUnit run over `LayoutSlotTest`, `TextFirstFqcnTest`,
  `KernelShapeTest`, `NameOwnershipContractTest`, `EmDashContractTest` and
  `DocsReferenceContractTest`: OK (37 tests, 186 assertions).
- `vendor/bin/phpunit tests/Theme tests/Shell tests/Content`: OK (96 tests,
  734 assertions).
- `composer phpstan`: no errors.
- `composer cs-fix-dry`: 0 of 264 files need fixing.
- `composer rector-dry`: OK.
- `openspec validate layout-slots --type change --strict --json
  --no-interactive --no-color`: valid true, exit 0.

## What the round did not close

- The full `composer test` suite was not run; only the focused files and the
  Theme, Shell and Content suites were measured.
- No browser was opened. Slot placement was measured by string positions in
  the rendered HTML, not by a visual review.
- No real consumer was moved into a slot. The seam is proved by fixture classes
  only.
- `make gates`, `mark-smoke`, `modules-install`, the asset build and the
  export checks were not run.
