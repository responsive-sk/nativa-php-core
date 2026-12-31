# Boot 147: private branches and lock failures

This round reaches the remaining private guards that can be driven through a
fake PDO, reflection or a blocked filesystem path. No runtime source changed.

## What was added

- `tests/Database/DatabaseTransferValidationTest.php`: Postgres zoned timestamp
  import branches add a UTC offset, keep an explicit offset and leave an
  unparseable value alone.
- `tests/Database/DatabaseConnectionValidationTest.php`: `ensureSchema` reuses
  an existing schema, creates a missing schema and still creates it when the
  lookup statement cannot be prepared.
- `tests/Modules/ModuleCatalogCoverageTest.php`: missing directories return
  empty file lists, a failed route or import regex returns an empty list, and
  `importedBy` skips an unreadable PHP file.
- `tests/Modules/ModuleCatalogueIndexTest.php`: a path outside the catalogue
  root is refused with the root and the path in the message.
- `tests/Modules/ModuleLifecycleLockTest.php`: a regular file at the cache
  directory refuses lock directory creation.
- `tests/Modules/ModuleCopyTreeTest.php`: a non-symlink path is refused by the
  link copier.
- `tests/Modules/ModuleReinstallTest.php`: rollback cleanup ignores an absent
  slice and logs a slice that cannot be removed.
- `tests/Modules/ModuleRegistryTest.php`: locked update and install steps
  refuse an invalid module name, an unencodable lock is refused, a missing or
  symlinked extraction tree is refused, a regular file at the catalogue path
  refuses replacement and a failed cleanup is logged.
- `tests/Theme/ThemeRegistryCoverageTest.php`: a cached theme class that no
  longer exists falls back to the kernel theme.
- `tests/Theme/KernelThemeTest.php`: the escape helper returns an empty string
  for non-scalar input.
- `bin/build/core-coverage.php`: Core floors rise to 9970/9861/9130 basis
  points, Database to 9707/9531/8000, Tooling to 9734/8770/1666 and
  KernelTheme to 9895/9642/0.

## Waived defensive lines

- The remaining `DatabaseTransfer` false returns sit behind PDO exception mode
  or a filesystem race between two steps. An empty-column SQLite table cannot
  be created, the imported row count always equals the manifest count after the
  loop and the identity reset lines need a live PostgreSQL server.
- `DatabaseConnectionManager` and `DatabaseTargetProbe` still need a live
  PostgreSQL or MariaDB server for the remaining connection, probe and MariaDB
  creation lines.
- `ModuleCatalog` line 455 needs a directory to vanish between listing and
  lookup. Its scanner guards after an empty loop and the missing catalogue path
  check need a token stream or race that PHP cannot produce.
- `ModuleInstaller` keeps the chmod, reinstall rename and staging failures that
  need a filesystem fault between two operations.
- `ModuleRegistry` keeps the unreachable plan guard, handcrafted archive
  symlink and unsafe path checks, extraction outside its temporary directory,
  temporary lock write failures, catalogue move races and temporary cleanup
  guards.
- Core keeps the defensive `glob`, PCRE and session-name false returns, the
  malformed `@layer` no-terminator branch, and `KernelTheme` line 341 because
  ContentLocale is installed in this tree.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Core: 2716/2724 lines (99.71%, floor 99.70%), 426/432 methods (98.61%,
  floor 98.61%), 63/69 fully covered classes (91.30%, floor 91.30%).
- Database: 1361/1402 lines (97.08%, floor 97.07%), 183/192 methods (95.31%,
  floor 95.31%), 20/25 fully covered classes (80.00%, floor 80.00%).
- Tooling: 1616/1660 lines (97.35%, floor 97.34%), 107/122 methods (87.70%,
  floor 87.70%), 1/6 fully covered classes (16.67%, floor 16.66%).
- KernelTheme: 95/96 lines (98.96%, floor 98.95%), 27/28 methods (96.43%,
  floor 96.42%), 0/1 fully covered classes (0.00%, floor 0.00%).
- Full suite: 2935 tests, 20928 assertions, 2 skipped.

## Verification

- `php bin/build/core-coverage.php --clover /tmp/clover-full9.xml`: exit 0.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership, toolchain registry and kernel shape contract tests:
  exit 0.
