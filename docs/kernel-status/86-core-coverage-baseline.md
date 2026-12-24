# Boot 121: Core coverage baseline and gate

`Modules\Core` had no tracked coverage command, floor or recorded baseline.
The new `make core-coverage` target runs the full PHPUnit suite with Xdebug
coverage, reads the Clover report in `bin/build/core-coverage.php`, and fails
when Core line, method or fully covered class coverage falls below the
recorded floors.

## What changed

- `bin/build/core-coverage.php`: owns the suite run, the Core-only Clover
  aggregation and the three basis-point floors. A `--clover <file>` mode
  evaluates an existing report for tests and negative controls.
- `tests/Architecture/CoreCoverageGateTest.php`: 8 synthetic Clover tests cover
  the Core path boundary, each floor alone, empty scope and malformed or
  missing reports.
- `Makefile`, `toolchain.json` and `.github/workflows/ci.yml`: add
  `make core-coverage`, register it as a failing `kernel` gate for the
  existing `modules` job, enable `coverage: xdebug`, and pass
  `--log-junit /tmp/modules-junit.xml` through the same suite run.
- No runtime source changed.

## Measured baseline

Measured on 2026-12-24 with `make core-coverage` on this checkout:

- Lines: 2300 of 2724 covered, 84.43%, floor 8443 bp (84.43%).
- Methods: 312 of 432 covered, 72.22%, floor 7222 bp (72.22%).
- Fully covered classes: 31 of 69, 44.93%, floor 4492 bp (44.92%).

The floors are integer truncations of the first gate run.
`bin/build/core-coverage.php` owns the live floors; the private floor method
avoids new `const` declarations because `NameOwnershipContractTest` holds the
declaration ceiling at 397.

## Clean-tree rerun and ratchet

The first CI run of the gate on a clean tree, with no `.env`, measured lines
2283 of 2724 (83.81%), methods 313 of 432 (72.45%) and classes 31 of 69
(44.93%) and failed the 8443 bp line floor. The local 2300 came from 17 lines
covered only when a checkout carries `.env`: the `Env::loadImmutable()` file
parser, the trusted-proxy branch of `Request::getClientIp()` and the DEBUG log
in `CsrfMiddleware::logMismatch()`.

Three tests now hold those paths without a `.env` file:

- `tests/Boot/EnvTest.php`: writes a temporary `.env` with comments, malformed
  lines, quoted values and an existing process value; asserts parsing,
  quote stripping and immutable precedence.
- `tests/Http/RequestClientIpTest.php`: sets `TRUSTED_PROXIES` itself and
  covers the ignore, exact-proxy, untrusted-peer, CIDR and malformed-CIDR
  branches.
- `tests/Http/CsrfMiddlewareTest.php`: one test at `LOG_LEVEL=debug` captures
  the cross-origin refusal line.

Re-measured without `.env` after the tests:

- Lines: 2337 of 2724 covered, 85.79%, floor 8579 bp.
- Methods: 317 of 432 covered, 73.38%, floor 7337 bp.
- Fully covered classes: 31 of 69, 44.93%, floor 4492 bp.

Those floors were the integer truncations of that clean-tree run.

## Bootstrap and process edge paths

The second milestone covers the bootstrap and migrator failure paths with no
temporary storage outside the install:

- `tests/Modules/BootstrapperMarkerTest.php`: nine new tests cover
  `ensureStorage()` on writable and unwritable storage, a tree without a
  marker, a server-backed database trusting the marker, `migrate()` and
  `boot()` skipping trusted work, a marker path that cannot be written, an
  unreadable marker and `invalidateMigrations()` failing to remove a marker.
  The test restores directory modes and the saved marker in `tearDown()`.
- `tests/Boot/DatabaseMigratorTest.php`: five tests write temporary probe
  slices under `src/Modules`, then remove them: a class that cannot be
  autoloaded, an unannotated file, an annotated class without
  `MigratorInterface`, a duplicate `#[AsMigrator]` module and a migrator whose
  `run()` throws (reported through the error line and re-thrown).

Re-measured on 2026-12-24 with the suite run without `.env`:

- Lines: 2390 of 2724 covered, 87.74%, floor 8773 bp.
- Methods: 325 of 432 covered, 75.23%, floor 7523 bp.
- Fully covered classes: 32 of 69, 46.38%, floor 4637 bp.

`Bootstrapper` is at 66/66 lines and 8/8 methods. `DatabaseMigrator` is at
55/56 lines and 7/7 methods; the remaining line is the "No migrators found"
message, reachable only in a tree with no migrator, which the full suite
always has.

The floors are the integer truncations of this clean-tree run.

## Verification

- `make core-coverage`: exit 0 in 170s, 2513 tests, 18769 assertions, 2
  skipped. The same run with JUnit passthrough exited 0 in 171s with 2513
  testcases and all 213 expected catalogue test classes present. The
  `modules` job timeout is 20 minutes.
- Negative controls: a Clover report with Core lines at 0% exited 1 with
  `Core coverage below floor: lines`; a report with no Core file exited 1
  with `Core scope is empty`. Both temporary fixtures were removed and no
  coverage file remained in the tree.
- `make core-export-check`: green, 1821 tests, 2062 assertions, 1333 skipped.
- `make resp-export-check`: green, 1896 tests, 7497 assertions, 117 skipped.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-lint`, the three focused test files and
  strict OpenSpec validation each exited 0.
