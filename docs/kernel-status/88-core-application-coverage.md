# Boot 123: Core Application services and registry coverage

Milestone 4 of the Core coverage plan covers the Application layer of
`Modules\Core`. Five new test files and five extended ones pin the observable
answers of the disposal registry, the contributor scan, the discovery cache,
the homepage and shell registries, the layout slot registry, the view path
helpers, the asset reader and the homepage structured data. No runtime source
changed.

## What changed

- `tests/Application/DisposalRegistryTest.php`: covers registration, count,
  ordered `disposeAll()` with the triggering error, clearing after disposal and
  a throwing disposer that is logged without stopping the next one.
- `tests/Application/AttributeContributorScanTest.php`: uses a temporary
  `src/Modules/TempScanProbe` slice for valid contributors in both scanned
  layers, priority ordering, a file without the marker, a file without a class
  declaration, a ghost class that cannot load, a class that does not implement
  the port, a missing attribute, a constructor with required arguments and a
  parse error that is caught and logged.
- `tests/Application/DiscoveryCacheFailureTest.php`: covers the world-writable
  cache refusal, each malformed payload field, a missing scan directory, a
  blocked cache directory, an unwritable temporary file under `/proc`, a failed
  publish rename and a clear that cannot unlink the file.
- `tests/Assets/AssetManagerCssOnlyEntryTest.php`: uses a temporary
  `public/dist/TempCssProbe` bundle for a CSS-only manifest row and a row
  whose file is missing.
- `tests/Theme/ViewAssetPathTest.php`: covers `Paths::overrideBase()` and
  `Paths::moduleFile()` direct, non-module, grouped, empty-tail and missing
  resolutions, plus `InlineCss::file()` stripping comments, `@charset`,
  `@import`, the `@layer` statement form and the nested `@layer` block form.
- `tests/Discovery/HomepageSectionRegistryTest.php`: adds a candidate without
  a class declaration, a ghost class that cannot load and a blank section name.
- `tests/Discovery/HomepageSurfaceRegistryTest.php`: adds a candidate without
  the marker, a candidate without a class declaration and a ghost class.
- `tests/Discovery/ShellContextCopyMergeTest.php`: adds the `themeSettings()`
  per-key merge rule and unusable provider candidates for each load rejection
  branch.
- `tests/Shell/LayoutSlotTest.php`: adds the missing marker, missing class
  declaration, ghost class, deferred load, missing attribute, required
  constructor arguments, invalid path, throwing attribute instantiation and
  root path branches.
- `tests/Http/HomepageJsonLdTest.php`: adds the organization logo branch.

## Measured per class

Measured on 2026-12-24 with the suite run without `.env`:

- `Application/Services/AssetManager.php`: 82/82 lines, 14/14 methods.
- `Application/Services/AttributeContributorScan.php`: 63/64 lines, 5/6
  methods.
- `Application/Services/DiscoveryCache.php`: 104/104 lines, 10/10 methods.
- `Application/Services/DiscoveryEntryRegistry.php`: 24/24 lines, 6/6 methods.
- `Application/Services/DisposalRegistry.php`: 15/15 lines, 5/5 methods.
- `Application/Services/HomepageSectionRegistry.php`: 51/51 lines, 7/7 methods.
- `Application/Services/HomepageSurfaceRegistry.php`: 44/44 lines, 6/6 methods.
- `Application/Services/LayoutSlotRegistry.php`: 86/86 lines, 10/10 methods.
- `Application/Services/PreferenceVote.php`: 12/12 lines, 1/1 methods.
- `Application/Services/ShellContextProviderRegistry.php`: 127/127 lines,
  20/20 methods.
- `Application/Services/SitemapContributorRegistry.php`: 24/24 lines, 6/6
  methods.
- `Application/Services/WebsiteStructuredData.php`: 28/28 lines, 1/1 methods.
- `Application/Services/View/InlineCss.php`: 48/50 lines, 3/4 methods.
- `Application/Services/View/InlineJs.php`: 19/19 lines, 2/2 methods.
- `Application/Services/View/Paths.php`: 16/16 lines, 3/3 methods.
- `Application/Services/View/ViewRenderer.php`: 15/15 lines, 1/1 methods.

Every Application class in Core is at 100% lines and methods except the two
waived methods below.

## Waivers

Each remaining uncovered line is a guard that no test can reach without
changing production code. The line also leaves its enclosing method short of
full Clover method coverage.

- `src/Modules/Core/Application/Services/AttributeContributorScan.php:90`:
  the `if (!is_array($directories))` guard after `glob(..., GLOB_ONLYDIR)`.
  With a readable directory tree `glob()` returns an array, so the false
  branch needs a filesystem error. Owner: Boot 123.
- `src/Modules/Core/Application/Services/View/InlineCss.php:134-136`: the body
  of the `false === $open` fallback inside `stripForbiddenAtRules()`. When
  `@layer` has neither a brace nor a semicolon, the branch calls
  `preg_replace('/@layer[^;]*;/', ...)` on a string with no semicolon and then
  repeats the loop without progress. No test can execute it without hanging.
  This is a latent production defect, reported here and not fixed in this
  test-only change. Owner: Boot 123.

## Clean-tree measurement

The gate run hid `.env` in a temporary move with a restore trap, then ran:

    XDEBUG_MODE=coverage php vendor/bin/phpunit --no-progress \
      --exclude-group postgres --exclude-group mariadb \
      --coverage-clover /tmp/core-clover-noenv.xml

The run measured 2599 tests, 19 165 assertions and 2 skipped in 2m48s.
The raw PHPUnit exit was 0 because the Clover report was written outside
`storage/cache`, and `php bin/build/core-coverage.php --clover
/tmp/core-clover-noenv.xml` exited 0. `make core-coverage` with the
checkout's `.env` present measured the same totals and exited 0.

The totals on that report:

- Lines: 2620 of 2724, 96.18%, floor 9618 bp (96.18%).
- Methods: 375 of 432, 86.81%, floor 8680 bp (86.81%).
- Fully covered classes: 44 of 69, 63.77%, floor 6376 bp (63.76%).

The floors are the integer truncations of this clean-tree run. The floors
rose from 9218, 8148 and 5072 basis points.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Application
  tests/Assets/AssetManagerCssOnlyEntryTest.php
  tests/Theme/ViewAssetPathTest.php
  tests/Discovery/HomepageSectionRegistryTest.php
  tests/Discovery/HomepageSurfaceRegistryTest.php
  tests/Discovery/ShellContextCopyMergeTest.php
  tests/Shell/LayoutSlotTest.php tests/Http/HomepageJsonLdTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0.
- `make core-coverage`, `make core-export-check` and
  `make resp-export-check`: each exit 0.
- `openspec validate core-application-coverage --type change --strict --json
  --no-interactive --no-color`: exit 0.
