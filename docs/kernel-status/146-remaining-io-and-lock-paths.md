# Boot 146: remaining I/O and lock paths

This round covers the filesystem refusal paths of the database transfer, the
relative SQLite replica path, unreadable scanner input and lifecycle lock
collisions. No runtime source changed.

## What was added

- `tests/Database/DatabaseConfigFileTest.php`: writing under a read-only
  storage directory refuses the configuration and names the missing directory.
- `tests/Database/DatabaseConnectionValidationTest.php`: a relative SQLite
  replica path resolves against the project root and opens.
- `tests/Database/DatabaseTransferValidationTest.php`: export refuses a
  read-only directory, an unreadable directory and an uncreatable directory;
  import refuses an unreadable manifest.
- `tests/Modules/ModuleCatalogCoverageTest.php`: the scanner skips an
  unreadable PHP file, reads a binary string literal as no constant, and
  ignores a symlinked directory during drift.
- `tests/Modules/ModuleReinstallTest.php`: a directory at the lifecycle lock
  path refuses the operation, and a read-only installed tree refuses staging
  before anything is created.
- `tests/Modules/ModuleRegistryTest.php`: install refuses an archive that is
  not a tar.gz, an archive with no files, a lock directory under a file and a
  lock path occupied by a directory.
- `bin/build/core-coverage.php`: Database floors rise from 9564/9114/7600 to
  9607/9322/8000 basis points, and Tooling floors from 9548/7622/1666 to
  9608/7868/1666 basis points.

## Waived defensive lines

- The remaining `DatabaseTransfer` import and export failures need a
  filesystem fault between two steps, and the timestamp conversion branches
  need a live PostgreSQL or MariaDB server.
- The PostgreSQL and MariaDB connection, probe and schema creation lines need
  a live server. The Core fallback branches in `InlineCss`, `Request`,
  `Kernel`, `Router`, `AttributeContributorScan`, `ThemeKernel` and
  `MiddlewareRegistry` remain defensive.
- The remaining `ModuleCatalog` guards need an invalid token stream or a
  failed `preg_match_all` call. The remaining `ModuleInstaller` lines need a
  fault between two renames or a chmod refusal.
- The `ModuleRegistry` extraction wrapper catches non-runtime errors after the
  common phar failures are rethrown; the remaining archive symlink and unsafe
  path checks, lock encode failures and catalogue swap renames need a crafted
  archive or a filesystem fault between two steps.
- `KernelTheme` keeps the locale fallback without ContentLocale and the
  non-scalar escape fallback uncovered.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Database: 1347/1402 lines (96.08%, floor 96.07%), 179/192 methods (93.23%,
  floor 93.22%), 20/25 fully covered classes (80.00%, floor 80.00%).
- Tooling: 1595/1660 lines (96.08%, floor 96.08%), 96/122 methods (78.69%,
  floor 78.68%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2919 tests, 20901 assertions, 2 skipped.

## Verification

- `php bin/build/core-coverage.php --clover /tmp/clover-full8.xml`: exit 0.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership, toolchain registry and kernel shape contract tests:
  exit 0.
