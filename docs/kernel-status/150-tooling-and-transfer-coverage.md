# Boot 150: Tooling builtins and transfer guards

This round reaches the remaining DatabaseTransfer branches with a fake PDO
and the Tooling filesystem and curl failure paths with namespaced test seams.
No production behaviour changed except the removal of a duplicate module name
guard that the catalogue manifest already owns.

## What was added

- `tests/Support/Fakes/ToolingFs.php`: namespaced proxies for `glob()`,
  `chmod()`, `tempnam()`, `rename()`, `file_put_contents()` and `mkdir()` in
  `Modules\Tooling`; each delegates to the real function without an override.
- `tests/Support/Fakes/ToolingCurl.php`: a namespaced `curl_init()` proxy.
- `tests/bootstrap.php`: loads both proxies before the first test.
- `tests/Support/Fakes/FakePdo.php`: transaction state for `beginTransaction()`,
  `inTransaction()`, `commit()` and `rollBack()`.
- `tests/Database/DatabaseTransferValidationTest.php`: export column and select
  query failures, import count and prepare failures, a negative row count that
  fails after its loop, and PostgreSQL identity sequence resets over a fake PDO.
- `tests/Modules/ToolingBuiltinCoverageTest.php`: a failed `curl_init()`,
  `flushPageCache()` with a failed glob, the `stage()` temp-file, archive-write
  and directory failures, the `writeLock()` temp-file and write failures, and
  the catalogue trash restore when the staging rename fails.
- `tests/Modules/ModuleCopyTreeTest.php`: file and directory mode failures.
- `tests/Modules/ModuleReinstallTest.php`: a failed swap restore and a failed
  swap where the backup cannot be restored either.
- `tests/Modules/ModuleCatalogCoverageTest.php`: the private token helpers at
  their input bounds return false and null.
- `tests/Theme/KernelThemeTest.php`: the locale-link fallback is verified in a
  child process without ContentLocale loaded.
- `src/Modules/Tooling/ModuleInstaller.php`: removes the duplicate invalid-name
  guard after `manifest()` has already refused the name.
- `bin/build/core-coverage.php`: Database floors rise to 9828/9687/8800 basis
  points and Tooling floors rise to 9921/9590/5000 basis points.

## Waived defensive lines

- `DatabaseConnectionManager` lines 279 to 282, 336 and 420 to 421 need a live
  PostgreSQL or MariaDB connection.
- `DatabaseTargetProbe` lines 44 to 85 need a live server to answer the probe.
- `ReplicaSelector` line 68 is unreachable while positive weights sum to the
  ticket total.
- `ModuleCatalog` line 455 needs a directory to vanish between listing and
  lookup.
- `ModuleCatalogueIndex` line 63 needs the catalogue to disappear during the
  same build call.
- `ModuleRegistry` lines 823 to 827 are unreachable because `plan()` already
  guarantees a staged entry or a local catalogue copy; lines 1108, 1132, 1142,
  1149, 1150 and 1177 need a handcrafted archive symlink, unsafe path or a
  non-runtime extraction error.
- `KernelTheme` line 341 runs in a child process but the parent coverage report
  does not see child-process lines, so the recorded floor stays unchanged.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Core: 2722/2722 lines (100.00%, floor 100.00%), 432/432 methods (100.00%,
  floor 100.00%), 69/69 fully covered classes (100.00%, floor 100.00%).
- Database: 1378/1402 lines (98.29%, floor 98.28%), 186/192 methods (96.88%,
  floor 96.87%), 22/25 fully covered classes (88.00%, floor 88.00%).
- Tooling: 1645/1658 lines (99.22%, floor 99.21%), 117/122 methods (95.90%,
  floor 95.90%), 3/6 fully covered classes (50.00%, floor 50.00%).
- KernelTheme: 95/96 lines (98.96%, floor 98.95%), 27/28 methods (96.43%,
  floor 96.42%), 0/1 fully covered classes (0.00%, floor 0.00%).
- Full suite: 2960 tests, 20981 assertions, 2 skipped.

## Verification

- Focused changed test files: exit 0 (139 tests, 522 assertions).
- Em dash, name ownership, toolchain registry and kernel shape contract tests:
  exit 0 (18 tests, 77 assertions with the builtin coverage test).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `php bin/build/core-coverage.php --clover /tmp/clover-full13.xml`: exit 0.
