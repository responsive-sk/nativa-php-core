# Boot 119: Response::send() reaches the wire through a real SAPI

Boot 113 moved the session cookie onto the Response and left one item open in
its record: the header formatting of `Response::send()` was checked on the
response object and in child processes, never through a real SAPI. This test
boots the built-in PHP server, calls `send()` from a router script and reads
the raw HTTP bytes, so the status line, named headers and separate Set-Cookie
lines are measured on the wire.

## What changed

- `tests/Http/ResponseSendTest.php`: starts `php -S` on a reserved loopback
  port with opcache disabled and a temporary router that calls `send()`. One
  request returns status 201 with `Content-Type`, `X-Probe` and two cookies,
  one with every option and one with a short set; the other returns a 302
  redirect. The test sends a raw HTTP request over a socket and asserts the
  status code, the named headers, the exact encoded cookie values, the GMT
  expiry format, the cookie attributes, each cookie as its own Set-Cookie
  header, and the redirect Location with an empty body.
- No runtime source changed: `Response::send()` already emits each cookie with
  `header('Set-Cookie: ...', false)` and the status through
  `http_response_code()`. The round records that shape, it does not alter it.

## Measured shape

- Focused `tests/Http/ResponseSendTest.php`: 2 tests, 11 assertions, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `make kernel-size` was not run: no kernel file changed.
- Full `composer test`: 2505 tests, 16 742 assertions, 19 skipped, OK.
- `make core-export-check` and `make resp-export-check` were not run for this
  round.
