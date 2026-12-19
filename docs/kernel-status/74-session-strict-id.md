# Boot 109: an inbound session ID is checked against the store and its lifetime

`session.use_strict_mode=1` made PHP refuse an unknown session ID, but PHP's
native file handler does not check the file's age. An expired file that the
garbage collector had not yet removed could still resume a session.
`config/session.php` now refuses an unknown, malformed or expired cookie before
PHP opens the session.

## What changed

- `config/session.php`: before the legacy serializer conversion, the inbound
  cookie is matched against `storage/sessions/sess_<id>`. A malformed ID, an ID
  with no stored file, or a file whose mtime is older than the configured
  `SESSION_LIFETIME` clears `$_COOKIE[$sessionName]`, so PHP treats the request
  as cookieless and generates a new ID. An expired file is removed with
  `@unlink()` before the cookie is cleared. A stored file inside its lifetime
  keeps the cookie and proceeds to the existing serializer conversion.
- `tests/Boot/SessionStrictIdTest.php`: 5 tests. The cases cover the strict-mode
  pin, a stored session within its lifetime resuming with the same ID and value,
  an expired file being removed and replaced by a new ID, an unknown ID being
  cleared and replaced, and a malformed cookie being cleared and replaced. Each
  boot runs in a child PHP process with a temporary `APP_BASE_PATH` and a short
  `SESSION_LIFETIME`.
- `docs/marko-vs-nativa.md`: row SE5 and candidate 2 name the implementation and
  point at this record.

## Measured shape

- The native store is `storage/sessions/sess_<id>`, written by PHP's file
  handler. `FileSessionHandler` still has no caller and keeps its own
  `<hex>.sess` format, so this round changes the active native path only.
- `storage/sessions/` on this checkout held 825 files, and 0 of them were
  older than the default 1209600 second lifetime when measured.
- `config/session.php` validates the cookie before the legacy migration block,
  so an expired legacy file is removed rather than converted.

## Verification

- `php -l config/session.php` and `php -l tests/Boot/SessionStrictIdTest.php`:
  no syntax errors.
- `vendor/bin/phpunit tests/Boot/SessionStrictIdTest.php
  tests/Boot/SessionSerializerTest.php tests/Content/EmDashContractTest.php
  tests/Architecture/DocsReferenceContractTest.php
  tests/Architecture/KernelShapeTest.php
  tests/Architecture/NameOwnershipContractTest.php`: 20 tests, 59 assertions,
  OK.
- `composer test`: 2457 tests, 16496 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit` and `git diff --check`: each exit 0.

## What the round did not close

- The lifetime check reads the file mtime, which is last activity, not a
  separate `last_activity` field. A write at shutdown refreshes it.
- `FileSessionHandler` remains an unused alternative store with no lifetime
  check; a future custom handler round (SE4 and SE7) must carry the same rule.
- The host's `php.ini` on the serving SAPI was not checked; the gates do not
  see the interpreter configuration.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
