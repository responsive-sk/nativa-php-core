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
