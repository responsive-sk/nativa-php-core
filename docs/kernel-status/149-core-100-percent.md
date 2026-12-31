# Boot 149: Core reaches 100 percent

This round closes every uncovered Core line and removes one unreachable guard.

## What was added

- `tests/Support/Fakes/CoreGlob.php`: a namespaced `glob()` proxy for
  `AttributeContributorScan` and `MiddlewareRegistry`.
- `tests/Support/Fakes/KernelSessionName.php`: a namespaced `session_name()`
  proxy for the `Kernel` missing-name guard.
- `tests/Support/Fakes/InlineCssPreg.php`: a namespaced `preg_replace()` proxy
  that returns null for the unterminated `@layer` branch.
- `tests/bootstrap.php`: loads the three proxies before the first test.
- `tests/Application/AttributeContributorScanTest.php`: a failed directory
  glob skips the layer.
- `tests/Discovery/MiddlewareRegistryCoverageTest.php`: a failed outer glob
  returns no classes and a failed inner glob skips the file list.
- `tests/Http/KernelCoverageTest.php`: a missing session name leaves the
  response without a cookie.
- `tests/Theme/ViewAssetPathTest.php`: an unterminated `@layer` strips the
  remaining CSS after a null replacement.
- `src/Modules/Core/Infrastructure/Http/Request.php`: removes the unreachable
  `$fullBytes >= strlen($ipBin)` guard; the earlier bounds check and nonzero
  remainder guarantee `$fullBytes` is smaller than the address length.
- `bin/build/core-coverage.php`: Core floors rise to 10000/10000/10000 basis
  points; the other slice floors stay unchanged.

## Measured clean-tree run

Measured on 2026-12-31 with the full suite:

- Core: 2722/2722 lines (100.00%, floor 100.00%), 432/432 methods (100.00%,
  floor 100.00%), 69/69 fully covered classes (100.00%, floor 100.00%).
- Database: 1366/1402 lines (97.43%, floor 97.43%), 184/192 methods (95.83%,
  floor 95.83%), 21/25 fully covered classes (84.00%, floor 84.00%).
- Tooling: 1618/1660 lines (97.47%, floor 97.46%), 107/122 methods (87.70%,
  floor 87.70%), 1/6 fully covered classes (16.67%, floor 16.66%).
- KernelTheme: 95/96 lines (98.96%, floor 98.95%), 27/28 methods (96.43%,
  floor 96.42%), 0/1 fully covered classes (0.00%, floor 0.00%).
- Full suite: 2944 tests, 20944 assertions, 2 skipped.

## Verification

- `php bin/build/core-coverage.php --clover /tmp/clover-full12.xml`: exit 0.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Em dash, name ownership, toolchain registry and kernel shape contract tests:
  exit 0.
