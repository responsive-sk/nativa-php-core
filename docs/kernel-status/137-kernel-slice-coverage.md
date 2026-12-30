# Boot 137: kernel slice coverage gate

The coverage gate now measures all four kernel slices, not only `Core`, and
each slice carries its own floor. New tests close reachable paths in
`KernelTheme`, the small `Database` value objects and `ModuleManifest`.

## What changed

- `bin/build/core-coverage.php`: evaluates `Core`, `Database`, `Tooling` and
  `KernelTheme` separately, prints one line per slice and fails when any slice
  falls below its own line, method or fully covered class floor. The slice list
  is a method rather than a constant so the name-ownership ratchet does not
  grow.
- `toolchain.json`: the `core-coverage` gate question names all four slices.
- `tests/Architecture/CoreCoverageGateTest.php`: synthetic reports add the
  three non-Core kernel slices so the pass and failure fixtures stay valid.
- `tests/Theme/KernelThemeTest.php`: pins metadata, render methods, nested
  navigation and the locale switcher; `KernelTheme` reaches 94/96 lines and
  26/28 methods with two defensive waivers (the short locale prefix when
  `ContentLocaleServices` is absent, and the empty string from `e()` for a
  typed caller).
- `tests/Database/ConnectionSummaryTest.php`, `ConstraintFailureTest.php`,
  `DriverSeamTest.php` and `ReadWriteConnectionTest.php`: cover non-PDO
  failures, shadowing and DSN redaction, an existing charset, the empty
  replica list and weighted selection.
- `tests/Modules/ModuleManifestTest.php`: pins the SQLite filename, declared
  dependencies and closure.

## Measured clean-tree run

Measured on 2026-12-30 with the full suite without `.env`:

- Core: 2715/2724 lines (99.67%, floor 99.66%), 425/432 methods (98.38%, floor
  98.37%), 62/69 classes (89.86%, floor 89.85%).
- Database: 1028/1404 lines (73.22%, floor 73.21%), 120/192 methods (62.50%,
  floor 62.50%), 11/25 classes (44.00%, floor 44.00%).
- Tooling: 1320/1660 lines (79.52%, floor 79.51%), 57/122 methods (46.72%,
  floor 46.72%), 1/6 classes (16.67%, floor 16.66%).
- KernelTheme: 94/96 lines (97.92%, floor 97.91%), 26/28 methods (92.86%, floor
  92.85%), 0/1 classes (0.00%, floor 0.00%).

## Verification

- `vendor/bin/phpunit tests/Architecture/CoreCoverageGateTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Database/ReadWriteConnectionTest.php`: exit 0 (31 tests, 105
  assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `php bin/build/core-coverage.php --clover /tmp/core-now4.xml`: exit 0.
- Full suite without the Postgres and MariaDB groups: 2765 tests, 20463
  assertions, 2 skipped, exit 0.
