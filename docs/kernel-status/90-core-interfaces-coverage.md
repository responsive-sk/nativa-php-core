# Boot 125: Core Interfaces, CLI and fallback theme coverage

Milestone 6 of the Core coverage plan covers the remaining Interfaces layer
of `Modules\Core` and the kernel fallback theme. Four new test files and four
extended ones pin the answers of command option parsing, the empty migrator
tree, the discovery manifest publisher fallback, the homepage and shell
fallback with no installed module, theme discovery edges, middleware discovery
and prime edges, the layout head and session edges and the fallback theme
surfaces. No runtime source changed.

## What changed

- `tests/Cli/CommandOptionsTest.php`: covers the unknown short option refusal,
  a flag carrying a value, a bare optional value option, both value forms, an
  alias and `value()` for string, flag and missing entries.
- `tests/Theme/KernelFallbackThemeTest.php`: covers the metadata methods, the
  header, footer and wrapper escaping, every page surface including the tags
  and categories branches, the article body pass-through, `articleTail()` and
  `relatedArticles()`.
- `tests/Boot/DatabaseMigratorTest.php`: hides the installed migrator files for
  one run and asserts that `run()` reports the empty answer and restores the
  files in the same test.
- `tests/Http/DiscoveryManifestTest.php`: covers an unparseable `Host` header
  and asserts the publisher falls back to `localhost`.
- `tests/Http/HomepageFallbackTest.php`: temporarily hides the installed shell
  providers and homepage surfaces, asserts the kernel default title, canonical
  URL and main element, and restores the files in tearDown.
- `tests/Theme/ThemeRegistryCoverageTest.php`: covers an unknown theme name, a
  constructor that throws after discovery, a declaration that never runs, a
  file outside the autoloader, an empty theme name and a discovery-time
  constructor throw with its log line.
- `tests/Discovery/MiddlewareRegistryCoverageTest.php`: covers a middleware
  file outside the autoloader, a dormant declaration, a class without the
  marker, a constructor requiring arguments, and `prime()` skipping a class
  that throws or is not middleware.
- `tests/Theme/FrontendLayoutCoverageTest.php`: covers the non-stylesheet name
  guard, blank head stylesheet URLs, a search form without `name="q"`, a
  relative font URL, the missing shared theme-init script, the signed-in
  session read and the `e()` number and fallback branches.

## Measured per class

Measured on 2026-12-25 with the suite run without `.env`:

- `Interfaces/CLI/CommandOptions.php`: 37/37 lines, 2/2 methods.
- `Interfaces/CLI/Support/DatabaseMigrator.php`: 56/56 lines, 7/7 methods.
- `Interfaces/HTTP/Actions/DiscoveryManifestAction.php`: 40/40 lines, 3/3
  methods.
- `Interfaces/HTTP/Actions/HomepageAction.php`: 35/35 lines, 1/1 methods.
- `Interfaces/HTTP/FrontendLayout.php`: 296/296 lines, 33/33 methods.
- `Interfaces/HTTP/ThemeRegistry.php`: 72/72 lines, 7/7 methods.
- `Interfaces/HTTP/ThemeKernel.php`: 3/4 lines, 0/1 methods, one waived line.
- `Interfaces/HTTP/Theme/KernelFallbackTheme.php`: 28/28 lines, 21/21 methods.
- `Interfaces/HTTP/Middleware/MiddlewareRegistry.php`: 60/62 lines, 7/8
  methods, two waived lines.
- `Interfaces/HTTP/Middleware/CsrfMiddleware.php`: 60/63 lines, 12/13 methods,
  three waived lines.

## Waivers

New in this round:

- `src/Modules/Core/Interfaces/HTTP/ThemeKernel.php:43`: the `class_exists()`
  fallback for a stale registry entry. Discovery only registers classes it
  loaded and PHP keeps a loaded class for the process lifetime, so the guard
  needs a hand-corrupted registry or reflection. Owner: Boot 125.
- `src/Modules/Core/Interfaces/HTTP/Middleware/MiddlewareRegistry.php:49` and
  `:55`: the two `glob()` false guards. The patterns are fixed and a readable
  tree returns arrays, so the false branch needs a filesystem error. Owner:
  Boot 125.
- `src/Modules/Core/Interfaces/HTTP/Middleware/CsrfMiddleware.php:114`, `:120`
  and `:122`: the empty, gigabyte and kilobyte branches of the
  `post_max_size` parser. `post_max_size` is `PHP_INI_PERDIR` and cannot be
  changed in-process, so the suite sees the 8M setting and only the megabyte
  branch runs. Owner: Boot 125.

The earlier waivers stay open with their owners: `Request.php:405`,
`Kernel.php:72` and `Router.php:466` (Boot 122), and
`AttributeContributorScan.php:90` and `InlineCss.php:134-136` (Boot 123).

## Still open

Milestone 7 remains. The only executable lines outside the waived set are in
Infrastructure: `Env.php` (:37, :48, :150, :169, :203), `AppPaths.php`
(:115, :142, :177) and `FileSessionHandler.php` (:31, :56, :79, :83, :84,
:139, :198). The final ratchet and waiver review belong to that milestone.

## Clean-tree measurement

The gate run hid `.env` in a temporary move with a restore trap, then ran:

    XDEBUG_MODE=coverage php vendor/bin/phpunit --no-progress \
      --exclude-group postgres --exclude-group mariadb \
      --coverage-clover /tmp/core-clover-noenv.xml

The run measured 2649 tests, 19 297 assertions and 2 skipped in 2m48s. The
raw PHPUnit exit was 0, and `php bin/build/core-coverage.php --clover
/tmp/core-clover-noenv.xml` exited 0.

The totals on that report:

- Lines: 2697 of 2724, 99.01%, floor 9900 bp (99.00%).
- Methods: 412 of 432, 95.37%, floor 9537 bp (95.37%).
- Fully covered classes: 58 of 69, 84.06%, floor 8405 bp (84.05%).

The floors are the integer truncations of this clean-tree run. The floors rose
from 9695, 8842 and 7391 basis points.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Cli/CommandOptionsTest.php
  tests/Theme/KernelFallbackThemeTest.php
  tests/Boot/DatabaseMigratorTest.php
  tests/Http/DiscoveryManifestTest.php
  tests/Theme/ThemeRegistryCoverageTest.php
  tests/Discovery/MiddlewareRegistryCoverageTest.php
  tests/Theme/FrontendLayoutCoverageTest.php
  tests/Http/HomepageFallbackTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0 (60 tests, 221 assertions).
- `php bin/build/core-coverage.php --clover /tmp/core-clover-noenv.xml`:
  exit 0 with the raised floors.
- `make core-export-check` and `make resp-export-check`: each exit 0.
- `openspec validate core-interfaces-coverage --type change --strict --json
  --no-interactive --no-color`: exit 0.
