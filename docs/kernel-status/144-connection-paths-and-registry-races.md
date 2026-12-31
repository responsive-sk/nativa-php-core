# Boot 144: connection paths and registry races

This round covers the Database connection checks that run before a server
connection is opened, the installer sweep failure paths and the registry
branches that run after a download or during backup. No runtime source
changed.

## What was added

- `tests/Database/DatabaseConnectionValidationTest.php`: a PostgreSQL replica
  resolves the shared module schema before the PDO connection fails, a MariaDB
  replica derives the module database before connecting, and a MariaDB shared
  primary enters the module database creation path.
- `tests/Modules/ModuleInstallerSweepTest.php`: the sweep unlinks a stale file,
  logs an undeletable staging directory and logs a reinstall backup whose
  restore rename fails.
- `tests/Modules/ModuleRegistryTest.php`: dependency staging cleanup after a
  checksum mismatch, occupied catalogue target cleanup, catalogue refresh
  failure during an install refusal, installed and catalogued dependency
  handling, backup directory and catalogue backup failures, plus five
  post-download rechecks (lock gone, installed slice gone, catalogue gone,
  checksum already current, dependency gone).
- `tests/Modules/ModuleRegistryEntriesTest.php`: an unreadable registry lock
  file is refused.
- `bin/build/core-coverage.php`: Database floors rise from 9493/9010/7600 to
  9564/9114/7600 basis points; Tooling floors rise from 8849/6803/1666 to
  9048/7049/1666 basis points.

## Waived defensive lines

- Database connection manager schema creation, MariaDB CREATE DATABASE and
  relative replica resolution need a live server or a writable base path.
- `DatabaseTransfer` identity reset and non-SQLite timestamp conversion need a
  server; export and import write failures need filesystem faults.
- Remaining `ModuleInstaller` rename and symlink failures need a concurrent
  writer or a filesystem fault that the test process cannot create without
  hiding the error.
- Remaining `ModuleRegistry` lock encoding, temp file and catalogue swap
  failures need a filesystem fault at a point the public API cannot reach
  between two renames.
- `KernelTheme` locale fallback without ContentLocale and the non-scalar
  escape fallback stay uncovered in this tree.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Database: 1341/1402 lines (95.65%, floor 95.64%), 175/192 methods (91.15%,
  floor 91.14%), 19/25 fully covered classes (76.00%, floor 76.00%).
- Tooling: 1502/1660 lines (90.48%, floor 90.48%), 86/122 methods (70.49%,
  floor 70.49%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2891 tests, 20832 assertions, 2 skipped.

## Verification

- Focused Database and Tooling files: 81 tests after one catalogue error
  assertion fix; the re-run registry tests plus name ownership gate passed
  (35 tests, 208 assertions) and the full coverage run was green.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership and toolchain registry contract tests: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/clover-full5.xml`: exit 0.
