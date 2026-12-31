# Boot 140: Tooling catalog, registry and installer refusals

New direct tests cover the malformed registry index and lock validation, the
refusal matrix of update, rollback and install, the scanner route-expression
branches and the invalid-name checks of the installer. Tooling rises to 86.20%
lines and 58.20% methods. No runtime source changed.

## What changed

- `tests/Modules/ModuleCatalogCoverageTest.php`: installed manifest lookup and
  refusals, missing roots, grouped and invalid names, route expression
  branches (self constant, positional, escaped quote, nested arguments,
  unterminated quote, unknown constant, empty path) and malformed
  `module.json`.
- `tests/Modules/ModuleRegistryEntriesTest.php`: 14 invalid index shapes, 12
  invalid lock shapes, relative archive resolution, available/update/rollback
  state, update and rollback refusals, install refusals, offline transport
  refusal and `fromEnv()` opt-in.
- `tests/Modules/ModuleInstallerRefusalTest.php`: invalid names on add,
  reinstall and installAll, missing dependency on add and unknown module on
  add.
- `bin/build/core-coverage.php`: Tooling floors rise from 8066/4754/1666 to
  8620/5819/1666 basis points.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite without `.env`:

- Tooling: 1431/1660 lines (86.20%, floor 86.20%), 71/122 methods (58.20%,
  floor 58.19%), 1/6 classes (16.67%, floor 16.66%).
- Core, Database and KernelTheme keep their Boot 137 to 139 values.
- Full suite: 2822 tests, 20602 assertions, 2 skipped.

## Verification

- New test files: exit 0 (42 tests, 89 assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry` and
  `composer rector-dry`: each exit 0.
- `php bin/build/core-coverage.php --clover /tmp/core-now7.xml`: exit 0.
