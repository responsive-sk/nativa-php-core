# Boot 141: Database dialect fallbacks and Tooling refusal edges

New tests drive the server-dialect branches of `SqlDialect` and
`SessionSettings` through a recording PDO fake, check the manager's name and
prefix validations before any connection, and add direct build refusals for
the catalogue index and installer. Database rises to 87.52% lines, 81.25%
methods and 56.00% classes; Tooling rises to 87.53% lines and 62.30% methods.
No runtime source changed.

## What changed

- `tests/Support/Fakes/FakePdo.php` and `FakePdoStatement.php`: a PDO handle
  that records `exec()` calls, returns canned rows or `false` from `prepare()`
  and `query()`, and exposes the driver name and server version.
- `tests/Database/SqlDialectFallbackTest.php`: unnamed driver refusal,
  MariaDB and PostgreSQL `columnNames`, `columnTypes` with the `tinyint(1)`
  boolean rewrite, `supportsReturning`, `tableNames`, `foreignKeys`,
  `identityColumns`, `resetIdentity`, `overridingIdentity` and the unsupported
  MariaDB interval unit.
- `tests/Database/SessionSettingsTest.php`: MariaDB UTC and serializable
  session statements, PostgreSQL read-only and schema statements, SQLite
  read-only, and the logged WAL refusal.
- `tests/Database/DatabaseTargetProbeTest.php`: SQLite refusal and the PDO
  failure of an unreachable PostgreSQL or MariaDB target.
- `tests/Database/DatabaseConnectionValidationTest.php`: statement class
  override, replica weights and empty entries, close cleanup, MariaDB prefix
  and database name validation, override target, PostgreSQL schema name
  validation.
- `tests/Modules/ModuleCatalogueIndexTest.php`: direct `build()` with a kernel
  and an uncatalogued dependency, invalid UTF-8 encode refusal and the write
  failure.
- `tests/Modules/ModuleInstallerRefusalTest.php`: invalid name on
  `addWithDependencies` and `remove`, kernel removal refusal and an installed
  module on `addWithDependencies`.
- `tests/Modules/ModuleRegistryEntriesTest.php`: the uninstall handle without
  transport, invalid and unknown names on `forget`.
- `bin/build/core-coverage.php`: Database floors rise from 7699/7135/4800 to
  8751/8125/5600 basis points; Tooling floors rise from 8620/5819/1666 to
  8753/6229/1666 basis points.

## Waived defensive lines

- `DatabaseTargetProbe` query and count branches after a successful connect
  need a live PostgreSQL or MariaDB server.
- `DatabaseConnectionManager` schema creation, MariaDB database creation and
  relative SQLite replica resolution need a server or a writable base path.
- `ModuleCatalogueIndex::relativePath()` outside-root refusal and the
  impossible `source === null` branch stay uncovered.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite without `.env`:

- Database: 1227/1402 lines (87.52%, floor 87.51%), 156/192 methods (81.25%,
  floor 81.25%), 14/25 fully covered classes (56.00%, floor 56.00%).
- Tooling: 1453/1660 lines (87.53%, floor 87.53%), 76/122 methods (62.30%,
  floor 62.29%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2849 tests, 20676 assertions, 2 skipped.

## Verification

- Focused test files: exit 0 (69 tests, 168 assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0 after the fake
  docblocks were added.
- Em dash, name ownership and toolchain registry contract tests: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/core-now8.xml`: exit 0.
