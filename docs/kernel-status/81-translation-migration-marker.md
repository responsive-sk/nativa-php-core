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
  schema, so it cannot carry the tables the marker claims.
- `tests/Modules/BootstrapperMarkerTest.php`: the trusted-marker test now
  writes one byte to each module database and uses the current module list.
  One new test proves an old marker is ignored and the migration runs. One new
  test proves a zero-byte database is ignored.

## Measured shape

- Focused `tests/Modules/BootstrapperMarkerTest.php`: 7 tests, 25 assertions,
  OK.
- `composer phpstan` and `composer cs-fix-dry`: each exit 0.
- `make kernel-size`: 572 015 B / 120 files, +632 B from Boot 115; Core types
  stay 20 interface / 72 concrete and `MAX_APPROVED` 69.
- The full `composer test`, `composer rector-dry`, `make mago-lint` and the
  exports were not run for this round.
