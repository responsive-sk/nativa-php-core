# Boot 145: HTTP transport and installer failures

This round covers the HTTP registry transport against a loopback server, the
copy and delete failure paths of the module installer, and the remaining
catalogue and rollback branches in the registry. No runtime source changed.

## What was added

- `tests/Modules/CurlRegistryTransportTest.php`: a local `php -S` server covers
  a successful response, a redirect, the response size limit, HTTP 500, a
  redirect without a location, a redirect to a non-local host, a redirect loop,
  connection failures over HTTP and HTTPS, and the HTTPS policy path.
- `tests/Modules/ModuleCopyTreeTest.php`: a missing source, a destination under
  a file, a nested directory and file conflict, a symlink whose destination
  exists, `removeTree()` on a missing path and `deleteTree()` with a read-only
  parent directory.
- `tests/Modules/ModuleReinstallTest.php`: a previous slice that cannot be
  moved aside and a stray copy whose cleanup fails leave a named leftover.
- `tests/Modules/ModuleRegistryTest.php`: one shared dependency walked once, a
  catalogued dependency closure, installing a catalogued module without a
  download, a catalogue entry that appears during the download, an update
  restore failure under a read-only catalogue directory and a rollback restore
  failure when both catalogue copies are invalid.
- `bin/build/core-coverage.php`: Tooling floors rise from 9048/7049/1666 to
  9548/7622/1666 basis points.

## Waived defensive lines

- `CurlRegistryTransport` `curl_init()` returning `false` is unreachable while
  the curl extension is loaded.
- Database server probe queries, PostgreSQL and MariaDB connection setup and
  non-SQLite transfer conversions need a live server.
- Remaining `ModuleInstaller` chmod and symlink failure lines need a fault the
  public API cannot reach between two steps.
- Remaining `ModuleRegistry` temp file, lock encoding and catalogue swap rename
  failures need a filesystem fault between two renames.
- `KernelTheme` locale fallback without ContentLocale and the non-scalar escape
  fallback stay uncovered in this tree.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Tooling: 1585/1660 lines (95.48%, floor 95.48%), 93/122 methods (76.23%,
  floor 76.22%), 1/6 fully covered classes (16.67%, floor 16.66%).
- Database, Core and KernelTheme keep their earlier floors and measurements.
- Full suite: 2907 tests, 20873 assertions, 2 skipped.

## Verification

- Focused test files: exit 0 (57 tests, 262 assertions) and the copy/reinstall
  tests (26 tests, 74 assertions).
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership and toolchain registry contract tests: exit 0.
- `php bin/build/core-coverage.php --clover /tmp/clover-full6.xml`: exit 0.
