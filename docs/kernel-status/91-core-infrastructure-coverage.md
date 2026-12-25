# Boot 126: Core Infrastructure and final coverage closure

Milestone 7 of the Core coverage plan closes the remaining reachable
Infrastructure lines of `Modules\Core` and records the final ratchet. The
clean-tree run measures 99.56% lines, 98.15% methods and 88.41% fully covered
classes. Every remaining uncovered line belongs to one of twelve reviewed
waivers across eight classes. No runtime source changed.

## What changed

- `tests/Boot/EnvTest.php`: covers the ignored second load, an unreadable file
  through a temporary error handler, the `$_SERVER` read fallback, the `bool()`
  default, and `REQUEST_SCHEME=https` in `isHttps()`.
- `tests/Boot/AppPathsTest.php`: covers a relative `DB_<NAME>` override, the
  `sessions()` path and the empty module tail guard in `moduleFile()`.
- `tests/Boot/SessionHandlerTest.php`: covers the constructor lifetime read
  from `session.gc_maxlifetime`, `open()` creating a missing directory, `gc()`
  on a missing directory, `updateTimestamp()` writing a missing file, and
  `create_sid()` for the five-bit and six-bit alphabets plus the out-of-range
  length fallback.
- `tests/Support/Fakes/SessionIni.php`: adds a test-only namespaced `ini_get()`
  proxy with scoped overrides. Outside an override it delegates to the real
  function.
- `tests/bootstrap.php`: loads the proxy before any test so PHP's cached
  function resolution binds to it from the first `create_sid()` call.

## Measured per class

Measured on 2026-12-25 with the suite run without `.env`:

- `Infrastructure/Env.php`: 70/70 lines, 9/9 methods.
- `Infrastructure/Paths/AppPaths.php`: 42/42 lines, 16/16 methods.
- `Infrastructure/Session/FileSessionHandler.php`: 65/65 lines, 12/12 methods.

Every Infrastructure class in Core is now at 100% lines and methods.

## Waivers

No new waiver is added in this round. The twelve remaining uncovered lines are
the reviewed waivers recorded earlier:

- `Interfaces/HTTP/Request.php:405`, `Kernel/Kernel.php:72` and
  `Interfaces/HTTP/Router.php:466`: Boot 122.
- `Application/AttributeContributorScan.php:90` and
  `Interfaces/HTTP/InlineCss.php:134-136`: Boot 123.
- `Interfaces/HTTP/ThemeKernel.php:43`,
  `Interfaces/HTTP/Middleware/MiddlewareRegistry.php:49` and `:55`, and
  `Interfaces/HTTP/Middleware/CsrfMiddleware.php:114`, `:120` and `:122`:
  Boot 125.

Those twelve lines explain the gap between 2712 covered lines and 2724
statements, the 8 methods and the 8 classes that stay below full coverage.

## Clean-tree measurement

The gate run hid `.env` in a temporary move with a restore trap, then ran:

    XDEBUG_MODE=coverage php vendor/bin/phpunit --no-progress \
      --exclude-group postgres --exclude-group mariadb \
      --coverage-clover /tmp/core-clover-boot126.xml

The run measured 2662 tests, 19 324 assertions and 2 skipped in 2m48s. The raw
PHPUnit exit was 0, and `php bin/build/core-coverage.php --clover
/tmp/core-clover-boot126.xml` exited 0.

The totals on that report:

- Lines: 2712 of 2724, 99.56%, floor 9955 bp (99.55%).
- Methods: 424 of 432, 98.15%, floor 9814 bp (98.14%).
- Fully covered classes: 61 of 69, 88.41%, floor 8840 bp (88.40%).

The floors are the integer truncations of this clean-tree run. The floors rose
from 9900, 9537 and 8405 basis points.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Boot/EnvTest.php tests/Boot/AppPathsTest.php
  tests/Boot/SessionHandlerTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0 (38 tests, 164 assertions).
- `make core-coverage`, `make core-export-check` and
  `make resp-export-check`: exit 0.
- `openspec validate core-infrastructure-coverage --type change --strict
  --json --no-interactive --no-color`: exit 0.
