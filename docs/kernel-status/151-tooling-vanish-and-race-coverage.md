# Boot 151: Tooling directory-vanish guards

This round closes the three Tooling guards that fire when a directory
disappears between listing and lookup. A test seam over `is_dir()` in the
Tooling namespace supplies the missing directory state, so no production
behaviour changed.

## What was added

- `tests/Support/Fakes/ToolingFs.php`: an `is_dir()` proxy that delegates to
  the real function when no override is active.
- `tests/Modules/ModuleCatalogCoverageTest.php`: `importedBy()` skips an
  installed directory that the listing saw and the lookup no longer finds.
- `tests/Modules/ModuleCatalogueIndexTest.php`: `build()` refuses a catalogued
  module whose directory vanishes after its manifest is read.
- `tests/Modules/ToolingBuiltinCoverageTest.php`: `prepareInstall()` refuses a
  planned dependency that leaves the catalogue before the staging loop.
- `bin/build/core-coverage.php`: Tooling floors rise to 9963/9836/8333 basis
  points.

## Waived defensive lines

- `DatabaseConnectionManager` lines 279 to 282, 336 and 420 to 421 need a live
  PostgreSQL or MariaDB connection.
- `DatabaseTargetProbe` lines 44 to 85 need a live server to answer the probe.
- `ReplicaSelector` line 68 is unreachable while positive weights sum to the
  ticket total.
- `ModuleRegistry` lines 1108, 1132, 1142, 1149, 1150 and 1177 need a
  handcrafted archive symlink, unsafe path or a non-runtime extraction error.
  `PharData` filters unsafe paths and reports no symlink entries in the
  archives it parses.
- `KernelTheme` line 341 runs in a child process but the parent coverage report
  does not see child-process lines, so the recorded floor stays unchanged.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Core: 2722/2722 lines (100.00%, floor 100.00%), 432/432 methods (100.00%,
  floor 100.00%), 69/69 fully covered classes (100.00%, floor 100.00%).
- Database: 1378/1402 lines (98.29%, floor 98.28%), 186/192 methods (96.88%,
  floor 96.87%), 22/25 fully covered classes (88.00%, floor 88.00%).
- Tooling: 1652/1658 lines (99.64%, floor 99.63%), 120/122 methods (98.36%,
  floor 98.36%), 5/6 fully covered classes (83.33%, floor 83.33%).
- KernelTheme: 95/96 lines (98.96%, floor 98.95%), 27/28 methods (96.43%,
  floor 96.42%), 0/1 fully covered classes (0.00%, floor 0.00%).
- Full suite: 2963 tests, 20985 assertions, 2 skipped.

## Verification

- Focused changed test files: exit 0 (29 tests, 92 assertions).
- `php bin/build/core-coverage.php --clover /tmp/clover-full14.xml`: exit 0.
