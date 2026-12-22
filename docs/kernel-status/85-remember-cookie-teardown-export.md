# Boot 120: RememberCookieTest skips its tearDown without the module

The Boot 119 export check turned up a defect in the Boot 118 test: the
kernel-only core export pruned the Users module, `setUp()` skipped
`RememberCookieTest` as it should, and `tearDown()` still ran and touched
`AuthService::REMEMBER_COOKIE` before the module class was absent. PHPUnit
runs `tearDown()` after a skipped `setUp()`, so all three cases errored with
"Class Modules\Users\Application\Services\AuthService not found". The test
now returns before that line.

## What changed

- `modules/Users/tests/RememberCookieTest.php`: `tearDown()` restores the
  database environment, then returns to `parent::tearDown()` when `setUp()`
  never reached the temporary directory. The directory is set only after both
  module checks pass, so a skipped `setUp()` no longer touches `AuthService`.
  The installed Users slice was refreshed with
  `php bin/nativa module:reinstall Users`.
- No runtime source changed.

## Measured shape

- `php bin/nativa module:reinstall Users`: 57 files copied.
- Focused `modules/Users/tests/RememberCookieTest.php`: 3 tests, 21
  assertions, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- Full `composer test`: 2505 tests, 16 742 assertions, 19 skipped, OK.
- `make core-export-check` at commit `804aaf6f`: 1804 tests, 2048 assertions,
  1326 skipped, green; the same check failed before the fix with 3 errors.
- `make resp-export-check` at commit `804aaf6f`: 1862 tests, 7423 assertions,
  110 skipped, green.
- `make kernel-size` was not run: no kernel file changed.
