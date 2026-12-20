# Boot 115: the session handler creates its own IDs

The deployed responsive.sk site logged a fatal `ErrorException` from
`FileSessionHandler.php:20`: the class implements `SessionHandlerInterface`
and has no `create_sid()` method. PHP 8.4 and newer emit a deprecation for
that missing method, PHP 9.0 will require it, and the kernel error handler
turns `E_DEPRECATED` into an exception when debug reporting is on. The class
now carries the method.

## What changed

- `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`:
  `create_sid()` returns a fresh ID of `session.sid_length` characters from
  the alphabet of `session.sid_bits_per_character` (4, 5 or 6), with 32 hex
  characters as the fallback. Every returned ID passes `isValidId()`, so the
  stored file path stays inside the session directory.
- `tests/Support/Fakes/InMemorySessionHandler.php`: the fake implements
  `create_sid()` too, so the test double matches the interface.
- `tests/Boot/SessionHandlerTest.php`: focused tests check that two calls
  return different valid IDs, that the 5-bit and 6-bit alphabets produce IDs
  of the configured length, and that an out-of-range `session.sid_length` or
  unknown `session.sid_bits_per_character` falls back to 32 hex characters.
  PHP's INI layer rejects `session.sid_length` outside 22..256 and
  `session.sid_bits_per_character` outside 4..6, so the fallback case runs in
  a child process with a namespaced `ini_get()` fake; the same child first
  proves a valid override reaches the handler.

## Measured shape

- Focused test: 12 tests, 69 assertions, OK.
- `composer phpstan` and `composer cs-fix-dry`: each exit 0.
- `make kernel-size`: 571 383 B / 120 files, +991 B from Boot 113; Core
  types stay 20 interface / 72 concrete and `MAX_APPROVED` 69.
- Local PHP 8.5.13 did not reproduce the deprecation in a bare class or in a
  registered handler, so the fix was verified by the method and the test,
  not by observing the warning disappear.
- The full `composer test`, `composer rector-dry`, `make mago-lint` and the
  exports were not run for this round.
