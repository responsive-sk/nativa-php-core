# Boot 122: Core HTTP request, response and error coverage

Milestone 3 of the Core coverage plan covers the HTTP seam under
`Modules\Core`. Five new test files under `tests/Http/` pin the observable
answers of `Request`, `Response`, `Router`, `Kernel`, `ErrorPageRenderer`
and `RateLimitMiddleware`. Two existing HTTP tests gain one case each:
`ResponseSendTest` adds a blank-option cookie to its wire probe, and
`CsrfMiddlewareTest` pins the quiet refusal when debug logging is off.
No runtime source changed.

## What changed

- `tests/Http/RequestTest.php`: covers `createFromGlobals()` with string
  and non-string superglobals, headers and arrays, the typed accessors,
  `absoluteUrl()` and `isSameOrigin()` with the trusted-host allowlist,
  the NATIVELLA internal marker, and the client IP branches for an empty
  peer, forwarded hops, `X-Real-IP`, exact proxy entries and CIDR masks.
- `tests/Http/ResponseTest.php`: covers cookie lookup and replacement,
  headers and content, the HTML, XML and redirect factories, and one
  in-process `send()` under `ob_start()` with every cookie shape.
  `ResponseSendTest` now also sends a cookie with an empty domain and an
  empty SameSite value and asserts the bare `third=v3` Set-Cookie line.
- `tests/Http/RouterTest.php`: covers cache writing and directory creation,
  cache hydration, the non-array cache fallback, trailing-slash redirects
  for static and parameterized routes with and without a query string, the
  405 marker for both route classes and a symlinked action outside the
  action directory.
- `tests/Http/KernelCoverageTest.php`: drives a manual-mode `Kernel` for a
  405 with `Allow`, a scalar result as HTML, an unsupported result as a
  contextual 500, a missing constructor dependency as a contextual 500, and
  the session cookie for an active session with an expiry and for a
  destroyed session that clears the browser cookie.
- `tests/Http/ErrorPageRendererTest.php`: covers the styled page for a null
  path and a resolved path, the theme resolver fallback and the layout
  fallback to the bare escaped page. The failing provider is a temporary
  slice under `src/Modules` that `tearDown()` removes.
- `tests/Http/RateLimitMiddlewareTest.php`: covers the loopback pass, a
  junk factory product, an allowed request, a refusal without a sink or
  cache, a cache miss, a cache hit with `X-Cache: HIT`, a counting sink and
  a throwing sink with the captured error line.
- `tests/Http/CsrfMiddlewareTest.php`: the new quiet-refusal case sets
  `LOG_LEVEL` itself, so the log-level branch in `CsrfMiddleware` no longer
  depends on whether the checkout carries a `.env`.

## Measured per class

Measured on 2026-12-24 with the suite run without `.env`:

- `Infrastructure/Http/Request.php`: 119/120 lines, 30/31 methods.
- `Infrastructure/Http/Response.php`: 53/53 lines, 17/17 methods.
- `Interfaces/HTTP/Router.php`: 190/191 lines, 18/19 methods.
- `Interfaces/HTTP/Kernel.php`: 118/119 lines, 14/15 methods.
- `Interfaces/HTTP/ErrorPageRenderer.php`: 40/40 lines, 7/7 methods.
- `Interfaces/HTTP/Middleware/RateLimitMiddleware.php`: 31/31 lines,
  6/6 methods.

## Waivers

Each remaining uncovered line is a defensive guard that no test can reach
without reflection or a PCRE failure. The line also leaves its enclosing
method short of full Clover method coverage.

- `src/Modules/Core/Infrastructure/Http/Request.php:405`: the
  `fullBytes >= strlen($ipBin)` guard. The earlier prefix bound returns
  false when `prefix > maxBits`, and a nonzero remainder means
  `prefix < maxBits`, so the guard cannot run. Owner: Boot 122.
- `src/Modules/Core/Interfaces/HTTP/Kernel.php:72`: the `!is_string($name)`
  guard after `session_name()`. PHP returns a string from a no-argument
  `session_name()` call, so the guard cannot run. Owner: Boot 122.
- `src/Modules/Core/Interfaces/HTTP/Router.php:466`: the `null === $regex`
  guard after `preg_replace_callback()`. The pattern is fixed and valid, so
  a null result needs a PCRE failure. Owner: Boot 122.

## Clean-tree measurement

The gate run hid `.env` in a temporary move with a restore trap, then ran:

    XDEBUG_MODE=coverage php vendor/bin/phpunit --no-progress \
      --exclude-group postgres --exclude-group mariadb \
      --coverage-clover storage/cache/core-clover-noenv.xml

The run measured 2576 tests, 19 056 assertions and 2 skipped in 2m48s.
The raw PHPUnit exit was 1 because the operator-state watcher saw the
Clover report written under `storage/cache`; the report itself was
complete. `php bin/build/core-coverage.php --clover
storage/cache/core-clover-noenv.xml` exited 0, and `make core-coverage`
with the checkout's `.env` present measured the same totals and exited 0.

The totals on that report:

- Lines: 2511 of 2724, 92.18%, floor 9218 bp (92.18%).
- Methods: 352 of 432, 81.48%, floor 8148 bp (81.48%).
- Fully covered classes: 35 of 69, 50.72%, floor 5072 bp (50.72%).

The floors are the integer truncations of this clean-tree run. The floors
rose from 8773, 7523 and 4637 basis points.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry` and `make mago-lint`: each exit 0.
- `vendor/bin/phpunit tests/Http
  tests/Theme/KernelThemeTest.php tests/Boot/KernelOnlyBootTest.php
  tests/Architecture/NameOwnershipContractTest.php
  tests/Architecture/ToolchainRegistryContractTest.php
  tests/Content/EmDashContractTest.php`: exit 0.
- `make core-coverage`, `make core-export-check` and
  `make resp-export-check`: each exit 0.
- `openspec validate core-http-coverage --type change --strict --json
  --no-interactive --no-color`: exit 0.
