# Boot 148: stream wrapper and guard failures

This round reaches the remaining export, import, catalogue and router failure
branches without a runtime source change.

## What was added

- `tests/Database/DatabaseTransferValidationTest.php`: an in-memory stream
  wrapper drives a failed row write, a failed snapshot hash, a failed manifest
  write and a missing database file after import validation. The wrapper lives
  in the test file and is unregistered in `finally`.
- `tests/Database/DatabaseTransferTest.php`: `ImportCommand` with no explicit
  databases runs the installed migrators, and an invalid `DB_DRIVER` returns
  exit 1 with the `db:import:` prefix.
- `tests/Modules/ModuleRegistryTest.php`: a catalogue path ending in `/.`
  makes the first rename fail, removes the staging copy and keeps the original
  catalogue directory.
- `tests/Http/RouterTest.php`: a low `pcre.backtrack_limit` makes the param
  regex callback return null and the private `matchPath` return no match.
- `bin/build/core-coverage.php`: Core floors rise to 9974/9884/9275 basis
  points, Database to 9743/9583/8400 and Tooling to 9746/8770/1666; the
  KernelTheme floors stay at 9895/9642/0.

## Waived defensive lines

- `InlineCss` keeps the unterminated `@layer` branch: reaching it without a
  semicolon in the pattern leaves the same string and loops; a PCRE limit did
  not turn the replacement into null in these probes.
- `ModuleRegistry` keeps the unreachable plan guard, handcrafted archive
  symlink and unsafe path checks, extraction outside its temporary directory,
  temporary lock write failures (including the `tempnam` wrapper fallback
  probe), catalogue move races and temporary cleanup guards.
- `DatabaseTransfer` keeps the empty-table, false import, row-count mismatch
  and identity reset lines; `DatabaseConnectionManager` and
  `DatabaseTargetProbe` still need a live PostgreSQL or MariaDB server for the
  remaining connection, probe and MariaDB creation lines.
- `ModuleCatalog` keeps the directory-vanish race, the scanner guards and the
  missing catalogue path check; `ModuleInstaller` keeps the chmod, reinstall
  rename and staging failures that need a filesystem fault.
- Core keeps the defensive `glob`, PCRE and session-name false returns, and
  `KernelTheme` line 341 because ContentLocale is installed in this tree.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Core: 2717/2724 lines (99.74%, floor 99.74%), 427/432 methods (98.84%,
  floor 98.84%), 64/69 fully covered classes (92.75%, floor 92.75%).
- Database: 1366/1402 lines (97.43%, floor 97.43%), 184/192 methods (95.83%,
  floor 95.83%), 21/25 fully covered classes (84.00%, floor 84.00%).
- Tooling: 1618/1660 lines (97.47%, floor 97.46%), 107/122 methods (87.70%,
  floor 87.70%), 1/6 fully covered classes (16.67%, floor 16.66%).
- KernelTheme: 95/96 lines (98.96%, floor 98.95%), 27/28 methods (96.43%,
  floor 96.42%), 0/1 fully covered classes (0.00%, floor 0.00%).
- Full suite: 2940 tests, 20938 assertions, 2 skipped.

## Verification

- `php bin/build/core-coverage.php --clover /tmp/clover-full10.xml`: exit 0.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership, toolchain registry and kernel shape contract tests:
  exit 0.
