# Boot 108: the session serializer is pinned to php_serialize

The session serializer was an ini default from the host, so stored payloads
depended on whatever `php.ini` the serving pool loaded. `config/session.php`
now pins `session.serialize_handler` to `php_serialize` and converts an
existing legacy `php` session file once before PHP opens the session.

## What changed

- `config/session.php`: `ini_set('session.serialize_handler', 'php_serialize')`
  is set with the other session ini values. Before PHP opens the session, the
  current request's file (`$_COOKIE[$sessionName]`,
  `storage/sessions/sess_<id>`) is read under `flock` only when it exists and
  does not start with `a:`. The legacy `key|serialized-value` payload is parsed
  (scalars, arrays, objects and enum values) and rewritten as one
  `serialize($array)` payload. Malformed input is left untouched for PHP to
  refuse rather than being overwritten. A file already in `php_serialize` form
  is skipped after its first two bytes, so a request pays one extra prefix read
  only when it carries a session cookie.
- `tests/Boot/SessionSerializerTest.php`: 4 tests, 11 assertions. The cases
  cover the boot pin (`ini_get('session.serialize_handler') ===
  'php_serialize'`), legacy conversion of strings, arrays, integers, booleans
  and null, the second boot leaving the converted file unchanged, another
  session file staying untouched, an existing `php_serialize` payload staying
  unchanged and a malformed legacy payload staying unchanged. Each conversion
  runs in a child PHP process with a temporary `APP_BASE_PATH`.
- `SECURITY.md`: the `CVE-2026-115560` row now says the tree pins
  `session.serialize_handler` to `php_serialize` in `config/session.php`
  instead of saying it never sets the setting.
- `deploy/php/99-nativa-session.ini`: the comment lists the pinned serializer
  among the session values that live in tracked code.
- `docs/marko-vs-nativa.md`: row SE6 and candidate 1 name the implementation
  and point at this record.

## Measured shape

- `storage/sessions/` on this checkout held 823 files before the change; 609
  were non-empty and all 609 were legacy `php` format (0 `php_serialize`
  files), with the keys `csrf_token`, `setup_engine`, `form_issued` and `auth`.
- Real copies of the `setup_engine`, `form_issued` and `auth` shapes were
  converted by the boot file and then read back by `session_start()` with the
  pinned handler: all three returned their values unchanged.
- After the change, `require src/init.php` in a CLI process prints
  `handler=php_serialize`; before the change the CLI ini value was `php`.

## Verification

- `php -l config/session.php`: no syntax errors.
- `vendor/bin/phpunit tests/Boot/SessionSerializerTest.php`: 4 tests, 11
  assertions, OK.
- `composer test`: 2452 tests, 16471 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit` and `git diff --check`: each exit 0.

## What the round did not close

- The migration converts only the current request's session file. A legacy
  file whose owner never sends its cookie again stays in `php` format until
  PHP's garbage collector removes it.
- Only the legacy `php` format is converted. A file written with `php_binary`
  (or another host serializer) is left untouched and PHP will refuse to decode
  it after the switch.
- The host's `php.ini` on the serving SAPI was not checked; the gates do not
  see the interpreter configuration.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
