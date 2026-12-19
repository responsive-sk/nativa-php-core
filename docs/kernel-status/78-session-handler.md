# Boot 113: a session writes only when it changed and the cookie rides on the response

The Marko comparison named two session rules (`docs/marko-vs-nativa.md`, SE4
and SE7). PHP's native file handler wrote the session file at shutdown for
every started session, and it emitted the session cookie and cache limiter
headers itself. The tree now registers its own file handler and the session
cookie is attached to the Response.

## What changed

- `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`:
  implements `SessionHandlerInterface` and
  `SessionUpdateTimestampHandlerInterface`. A new empty session writes no file.
  An unmodified resumed session only calls `updateTimestamp()`, which touches
  the file and leaves its bytes unchanged. Modified data is written. Session
  files use the native `sess_<id>` name, `validateId()` checks the ID shape,
  storage and lifetime, and `gc()` removes only expired `sess_` files.
- `config/session.php`: registers the handler with shutdown enabled, turns
  `session.use_cookies` off and clears `session.cache_limiter`, so PHP emits
  neither the cookie nor forced cache headers. The validated inbound cookie
  becomes the session ID PHP opens lazily on the first `session_start()`.
- `src/Modules/Core/Infrastructure/Http/Response.php`: cookies travel beside
  the named headers as a separate list. `setCookie()` replaces one by name;
  `getCookies()` and `getCookie()` read it; `send()` writes each as its own
  `Set-Cookie` header.
- `src/Modules/Core/Interfaces/HTTP/Kernel.php`: after the pipeline, an active
  session puts its cookie on the response with the configured path, domain,
  secure, HttpOnly, SameSite and lifetime options. A destroyed session with a
  browser cookie clears it with an expired date. A request that never starts
  its session carries no cookie.
- `modules/Users/Application/Services/AuthService.php`: logout no longer calls
  `setcookie()` for the session cookie. `session_destroy()` leaves the clear
  to the kernel response. The remember-me cookie is unchanged.
- `tests/Boot/SessionHandlerTest.php` and `tests/Http/SessionCookieTest.php`:
  11 new tests for the handler rules, the config flags, the PHP engine save
  paths and the response cookie cases.

## Measured shape

- `php bin/nativa module:reinstall Users` copied 56 files; `module:show Users`
  reports `drift: identical`.
- Focused new tests: 11 tests, 56 assertions, OK.
- `composer test`: 2492 tests, 16662 assertions, 19 skipped, OK.
- `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`,
  `make mago-lint`, `make lint` and `make security-audit`: each exit 0.
- Kernel shape unchanged in file and type counts: 570 392 B / 120 files, Core
  20 interface / 72 concrete, `MAX_APPROVED` 69 (`make kernel-size`).
- The total rose 563 776 -> 570 392 B for the three changed kernel files; no
  class was added.

## What the round did not close

- The remember-me cookie in Users still uses `setcookie()`; only the session
  cookie moved to the response.
- `Response::send()` header formatting was not exercised through a real SAPI
  or browser; tests inspect the response object and child processes.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
