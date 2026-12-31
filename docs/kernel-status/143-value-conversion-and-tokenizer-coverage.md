# Boot 143: value conversion and tokenizer coverage

The round after Boot 142 targets the remaining branches in the Database
snapshot converter, the configuration file errors and the Tooling manifest
scanner. No runtime source changed.

## What was added

- `tests/Database/DatabaseTransferValidationTest.php`: export reads the boolean
  spellings `yes` and `off`, a timestamp fraction with an offset and an
  unparseable timestamp, and orders two tables whose foreign keys form a cycle.
  Import converts a boolean into a text column, binds a float into a real
  column, rejects an array value in a scalar column and rejects an array as a
  boolean.
- `tests/Database/DatabaseConfigFileTest.php`: the filesystem failure branches
  for an unwritable directory, an existing directory at the file path, an
  unlink refusal and an unreadable file, skipped when the test user is root.
- `tests/Database/UnitOfWorkTest.php`: a transaction with `LOG_LEVEL=info` does
  not enter the debug log path.
- `tests/Modules/ModuleCatalogCoverageTest.php`: a fixture with truncated,
  non-string and unclosed class declarations, interpolated strings, array and
  multiple constants, malformed constants and a dynamic route path exercises
  the scanner token edge branches.
- `tests/Modules/ModuleRegistryEntriesTest.php`: `updateAll()` reports a
  dependency failure found while preparing the archive before a download.
- `bin/build/core-coverage.php`: Database floors rise from 9308/8593/7200 to
  9493/9010/7600 basis points; Tooling floors rise from 8771/6311/1666 to
  8849/6803/1666 basis points.

## Waived defensive lines

- `InlineCss` with `@layer` and no `{` or `;` reaches a strip loop whose regex
  matches nothing, so a test would hang; the branch stays uncovered.
- `DatabaseTransfer` `mkdir` failure and `DatabaseConfigFile` `mkdir` failure
  raise a PHP warning that PHPUnit turns into an ErrorException before the
  named RuntimeException line; the guarded lines stay uncovered.
- `DatabaseTransfer` identity reset, zoned timestamp offset and non-SQLite
  import branches need a PostgreSQL or MariaDB server.
- `ModuleCatalog` unreadable file branches, a missing directory in a private
  call and the impossible regex failure are not reachable through the public
  API.
- `ModuleRegistry` lock race rechecks and rollback restoration failure need a
  concurrent writer or a filesystem fault.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Database: 1331/1402 lines (94.94%, floor 94.93%), 173/192 methods (90.10%,
  floor 90.10%), 19/25 fully covered classes (76.00%, floor 76.00%).
- Tooling: 1469/1660 lines (88.49%, floor 88.49%), 83/122 methods (68.03%,
  floor 68.03%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2873 tests, 20777 assertions, 2 skipped.

## Verification

- Focused test files: exit 0 (74 tests, 216 assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership and toolchain registry contract tests: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/clover-full4.xml`: exit 0.
