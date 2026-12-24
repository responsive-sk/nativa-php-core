# Boot 124: Core Domain value object coverage

Milestone 5 of the Core coverage plan closes the remaining Domain lines of
`Modules\Core`. Four new test files and three extended ones pin the answers of
the permission vocabulary, the navigation item, the submission result, the
theme settings field, the mark route permit rule, the sitemap image rules and
the unacceptable-default log line. No runtime source changed.

## What changed

- `tests/Domain/PermissionsTest.php`: covers `all()` in seed order and
  `adminOnly()`.
- `tests/Domain/ShellNavItemTest.php`: covers `hasChildren()` and
  `withLabel()` preserving the href, flags, children and translation key.
- `tests/Domain/SubmitResultTest.php`: covers `success()` with context, a
  single-message and a list failure, `error()` for the first message or the
  empty string, and the refusal of an empty error list.
- `tests/Domain/ThemeSettingTest.php`: covers a select field with trimmed
  input, option labels for known and unknown values, an unacceptable default
  falling back to the first option, and a text field with an empty default
  falling back to the empty string and accepting trimmed text up to 200
  characters.
- `tests/Architecture/MarkRoutePolicyTest.php`: covers `permits()` for an
  allowed content path, a denied permission, an unmapped path outside the
  admin area and a user object without `hasPermission()`.
- `tests/Seo/SitemapEntryTest.php`: covers root-relative image paths with a
  cache-buster query, http and https image URLs, and unsafe images rejected
  for empty, missing leading slash, protocol-relative, traversal, fragment,
  raw space and control byte forms.
- `tests/Theme/ThemeSettingValuesTest.php`: covers a schema field whose
  default is not accepted, asserts the first-option fallback and the logged
  substitution line through `CapturedErrorLog`.

## Measured per class

Measured on 2026-12-25 with the suite run without `.env`:

- `Domain/DiscoveryEntry.php`: 37/37 lines, 3/3 methods.
- `Domain/Homepage.php`: 1/1 lines, 1/1 methods.
- `Domain/LocalizedNav.php`: 21/21 lines, 3/3 methods.
- `Domain/MarkRoutePolicy.php`: 53/53 lines, 10/10 methods.
- `Domain/PageSurface.php`: 5/5 lines, 3/3 methods.
- `Domain/Permissions.php`: 2/2 lines, 2/2 methods.
- `Domain/ShellNavItem.php`: 10/10 lines, 3/3 methods.
- `Domain/SitemapEntry.php`: 35/35 lines, 4/4 methods.
- `Domain/Slug.php`: 4/4 lines, 3/3 methods.
- `Domain/SubmitResult.php`: 9/9 lines, 4/4 methods.
- `Domain/ThemePreference.php`: 2/2 lines, 2/2 methods.
- `Domain/ThemeSetting.php`: 14/14 lines, 7/7 methods.
- `Domain/ThemeSettingValues.php`: 35/35 lines, 5/5 methods.

Every Domain class in Core is at 100% lines and methods. `AgentSearchTool`,
`DiscoverySpec`, `LayoutSlot` and the contract interfaces carry no executable
statements.

## Waivers

None. Every remaining Domain line is reachable through public behavior.

## Clean-tree measurement

The gate run hid `.env` in a temporary move with a restore trap, then ran:

    XDEBUG_MODE=coverage php vendor/bin/phpunit --no-progress \
      --exclude-group postgres --exclude-group mariadb \
      --coverage-clover /tmp/core-clover-noenv.xml

The run measured 2618 tests, 19 221 assertions and 2 skipped in 2m47s.
The raw PHPUnit exit was 0 because the Clover report was written outside
`storage/cache`, and `php bin/build/core-coverage.php --clover
/tmp/core-clover-noenv.xml` exited 0. `make core-coverage` with the
checkout's `.env` present is run in the verification below.

The totals on that report:

- Lines: 2641 of 2724, 96.95%, floor 9695 bp (96.95%).
- Methods: 382 of 432, 88.43%, floor 8842 bp (88.42%).
- Fully covered classes: 51 of 69, 73.91%, floor 7391 bp (73.91%).

The floors are the integer truncations of this clean-tree run. The floors
rose from 9618, 8680 and 6376 basis points.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Domain
  tests/Architecture/MarkRoutePolicyTest.php tests/Seo/SitemapEntryTest.php
  tests/Theme/ThemeSettingValuesTest.php tests/Shell/LocalizedNavTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0.
- `make core-coverage`, `make core-export-check` and
  `make resp-export-check`: exit 0.
- `openspec validate core-domain-coverage --type change --strict --json
  --no-interactive --no-color`: exit 0.
