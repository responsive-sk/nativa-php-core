# Boot 139: Database config shapes and Tooling catalogue coverage

New cases cover invalid database config shapes, export and import command
argument validation, and direct `ModuleCatalogueIndex` build and drift
branches. Database rises to 76.99% lines and Tooling to 80.66%. No runtime
source changed.

## What changed

- `tests/Database/DatabaseConfigFileTest.php`: invalid JSON shapes, numeric
  keys, non-string or empty values, an invalid `updated_at` and an unknown
  driver all fail with the documented message.
- `tests/Database/DatabaseTransferTest.php`: export and import commands
  refuse a wrong argument count, an unknown option and an empty database
  list.
- `tests/Modules/ModuleCatalogueIndexTest.php`: a direct build asserts source
  paths and dependencies, `encode()` emits schema version 1, and `drift()`
  reports missing, extra, changed and identical-module-set answers.
- `bin/build/core-coverage.php`: Database floors rise from 7549/7031/4800 to
  7699/7135/4800 basis points and Tooling floors from 7951/4672/1666 to
  8066/4754/1666.

## Measured clean-tree run

Measured on 2026-12-30 with the full suite without `.env`:

- Database: 1081/1404 lines (76.99%, floor 76.99%), 137/192 methods (71.35%,
  floor 71.35%), 12/25 classes (48.00%, floor 48.00%).
- Tooling: 1339/1660 lines (80.66%, floor 80.66%), 58/122 methods (47.54%,
  floor 47.54%), 1/6 classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their Boot 137 and 138 values.
- Full suite: 2780 tests, 20513 assertions, 2 skipped.

## Verification

- `vendor/bin/phpunit tests/Architecture/NameOwnershipContractTest.php
  tests/Content/EmDashContractTest.php tests/Database/DatabaseConfigFileTest.php
  tests/Database/DatabaseTransferTest.php
  tests/Modules/ModuleCatalogueIndexTest.php`: exit 0 (28 tests, 129
  assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry` and
  `composer rector-dry`: each exit 0.
- `php bin/build/core-coverage.php --clover /tmp/core-now6.xml`: exit 0.
