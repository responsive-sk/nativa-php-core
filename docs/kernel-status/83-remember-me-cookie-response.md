# Boot 118: the remember-me cookie rides on the response

Boot 113 moved the session cookie onto the Response and left one gap open in
its record: the remember-me cookie in Users still called `setcookie()` from
`AuthService`. A service that emits headers itself bypasses the Response
cookie seam, so the login and logout responses could not carry it beside the
other cookies or let a test inspect it. Both cookies now travel on the
Response.

## What changed

- `modules/Users/Application/Services/AuthService.php`: `login()` returns a
  `rememberCookie` descriptor (name, value and options) or null, and
  `logout()` returns the descriptor that clears the cookie. `setcookie()` is
  gone from the service, `REMEMBER_COOKIE` is a public constant so the test
  reads the owner, and the stored token is still only its SHA-256 hash.
- `modules/Users/Interfaces/HTTP/Actions/Auth/LoginAction.php`: a successful
  login attaches the returned cookie to the redirect Response.
- `modules/Users/Interfaces/HTTP/Actions/Auth/LogoutAction.php`: logout
  attaches the cleared cookie to the redirect Response.
- `modules/Users/tests/RememberCookieTest.php`: three tests cover a remembered
  login (a 64-character hex token, 30-day expiry, path `/`, HttpOnly, Secure
  from `Env::isHttps()`, and one stored hash row), a login without remember
  (no cookie, no row), and a logout (an expired empty cookie on the Response
  and the row deleted).
- `docs/name-ownership.md` and
  `tests/Architecture/NameOwnershipContractTest.php`: the literal ceiling
  moves 728 to 729 for the login form's `remember` field word in the new
  test; the cookie name is read from `AuthService::REMEMBER_COOKIE`.

## Measured shape

- `php bin/nativa module:reinstall Users`: 57 files copied, `module:show`
  reports `drift: identical`.
- Focused `modules/Users/tests/RememberCookieTest.php`: 3 tests, 21
  assertions, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `make kernel-size` was not run: no kernel file changed.
- Full `composer test`: 2503 tests, 16 731 assertions, 19 skipped, OK.
- `make core-export-check` and `make resp-export-check` were not run for this
  round.
