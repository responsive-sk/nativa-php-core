# Boot 142: Transfer refusals, failover statement accessors and installer sweep

New tests cover the Database snapshot validation matrix, the deferred prepared
read on its own, command failure reporting, the default retry backoff over
several attempts and the installer's stale backup sweep. Database rises to
93.08% lines, 85.94% methods and 72.00% classes; Tooling rises to 87.71% lines
and 63.11% methods. No runtime source changed.

## What changed

- `tests/Database/DatabaseTransferValidationTest.php`: export refusals for an
  empty or invalid database list and a non-empty or non-directory target; import
  refusals for a missing or unsupported manifest, malformed database entries,
  invalid tables and columns, a target without its table or column, truncated
  snapshots, non-object rows and a constraint failure wrapped with rollback.
- `tests/Database/FailoverStatementTest.php`: accessors before execute raise
  `LogicException`, accessors after execute delegate, every failed replica is
  named in `ReadException`, and a second execute re-prepares after its handle
  throws.
- `tests/Database/DriverSeamTest.php`: a `lastInsertId()` that returns `false`
  raises a `RuntimeException`.
- `tests/Database/DatabaseConfigFileTest.php`: `remove()` reports whether a file
  existed and deletes it.
- `tests/Database/TransactionRetryTest.php`: default jittered backoff doubles
  across four failed attempts.
- `tests/Database/DatabaseTransferTest.php`: export and import commands report a
  transfer failure with exit code 1.
- `tests/Modules/ModuleCatalogCoverageTest.php`: the manifest scanner reads
  migrators, middleware, nav badges, markdown blocks, shell providers, theme
  modules, grouped imports and assets; a group name has no catalogue path.
- `tests/Modules/ModuleInstallerSweepTest.php`: a remove sweeps an invalid and a
  completed `.reinstall-` sibling and reports a kept Frontend package in the
  leftovers.
- `bin/build/core-coverage.php`: Database floors rise from 8751/8125/5600 to
  9308/8593/7200 basis points; Tooling floors rise from 8753/6229/1666 to
  8771/6311/1666 basis points.

## Waived defensive lines

- `DatabaseTargetProbe` query and count branches after a successful connect
  need a live PostgreSQL or MariaDB server.
- `DatabaseConnectionManager` schema creation, MariaDB database creation and
  relative SQLite replica resolution need a server or a writable base path.
- `DatabaseTransfer` identity reset and write failures need a server or
  filesystem faults.
- `CurlRegistryTransport` request and redirect branches need a live HTTP
  registry.
- `ModuleRegistry` update lock race rechecks and archive staging failures need
  a concurrent writer or filesystem faults.
- `KernelTheme` locale fallback without the ContentLocale module and the
  non-scalar escape fallback stay uncovered in this tree.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite without `.env`:

- Database: 1305/1402 lines (93.08%, floor 93.08%), 165/192 methods (85.94%,
  floor 85.93%), 18/25 fully covered classes (72.00%, floor 72.00%).
- Tooling: 1456/1660 lines (87.71%, floor 87.71%), 77/122 methods (63.11%,
  floor 63.11%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2867 tests, 20749 assertions, 2 skipped.

## Verification

- Focused test files: exit 0 (19 tests, 79 assertions) plus the sweep test
  (1 test, 6 assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership and toolchain registry contract tests: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/clover-full3.xml`: exit 0.
