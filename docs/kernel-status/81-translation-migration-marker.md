# Boot 116: a stale migration marker no longer hides a new migrator

The deployed responsive.sk site logged `PDOException` from
`PdoConnection.php:73`: `SQLSTATE[HY000]: General error: 1 no such table:
translations`. The database file existed, and the first-request migration
was skipped. The marker in `storage/cache/.migrations-applied` named the module
set from an earlier deployment, which did not include `locales`, and
`Bootstrapper::isMigrated()` trusted it because every database file the marker
named was still on disk. A module added by a deployment never went through
`ModuleInstaller::add()` or `ModuleInstaller::remove()`, so nothing called
`invalidateMigrations()`.

## What changed

- `src/Modules/Core/Infrastructure/Bootstrap/Bootstrapper.php`: the marker is
  trusted only when it names every module that currently ships a migrator, and
  every named database file is non-empty. A zero-byte SQLite file has no
  schema, so it cannot carry the tables the marker claims. The class and
  `isMigrated()` docblocks now say the check still discovers the current
  migrators (one glob plus `class_exists` and `ReflectionClass` per migrator
  file) and only skips their DDL, and state the current-migrator, zero-byte
  and server-database rules.
- `tests/Modules/BootstrapperMarkerTest.php`: the trusted-marker test now
  writes one byte to each module database and uses the current module list.
  One new test proves an old marker is ignored and the migration runs. One new
  test proves a zero-byte database is ignored.
  `aMarkerWithoutItsDatabasesIsIgnored` now writes the full current migrator
  list and keeps only one database file absent, then creates that file and
  asserts the same marker becomes trusted, so the test reaches the
  missing-file rule instead of stopping at the migrator-set check.

## Measured shape

- Focused `tests/Modules/BootstrapperMarkerTest.php`: 7 tests, 26 assertions,
  OK.
- `composer phpstan`, `composer cs-fix-dry` and `composer rector-dry`: each
  exit 0.
- `make kernel-size`: 572 411 B / 120 files, +234 219 B vs baseline;
  `Bootstrapper.php` grew 396 B for the docblock correction, Core types stay
  20 interface / 72 concrete and `MAX_APPROVED` 69.
- The full `composer test`, `composer rector-dry`, `make mago-lint` and the
  exports were not run for this round.
