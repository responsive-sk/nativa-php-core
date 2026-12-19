# Boot 110: a duplicate route method and path fails the boot

Router registered routes in scan order and kept the first entry at equal
specificity, so two actions declaring the same method and path left one of
them unreachable without a word.
`Router::register()` now throws on that exact duplicate.

## What changed

- `src/Modules/Core/Interfaces/HTTP/Router.php`: `register()` compares the
  incoming route's methods with every stored route at the same path. Methods
  are split on `|`, trimmed and uppercased for the comparison. A shared method
  throws a `RuntimeException` naming the method, the path and both action
  classes. The check runs before the route list and the name index change, so
  a refused route leaves the router unchanged. Discovery and `fromEntries()`
  cache hydration both call `register()`, so a collision fails a cold and a
  warm boot alike.
- `tests/Http/RouteConflictTest.php`: 5 tests. A duplicate `GET` throws at
  registration; an overlapping `GET|POST` and `POST` pair throws; the same path
  with `GET` and `POST` coexists; a literal path beside a placeholder pattern
  registers and the literal still wins; duplicate entries from cache hydration
  throw.

## Measured shape

- The installed tree declares 216 routes and 238 distinct method and path
  pairs, and none of them duplicate.
- A literal path and a pattern with the same method are not duplicates. The
  existing precedence tests (`RoutePrecedenceTest` and the Pages catch-all
  case in `SetupActionTest`) pass unchanged.
- The installed tree also has no duplicate route names, but the gate does not
  check names. Router matching is unchanged.

## Verification

- `php -l src/Modules/Core/Interfaces/HTTP/Router.php` and `php -l
  tests/Http/RouteConflictTest.php`: no syntax errors.
- `vendor/bin/phpunit tests/Http/RouteConflictTest.php
  tests/Http/RoutePrecedenceTest.php tests/Discovery/DiscoveryCacheTest.php
  modules/Setup/tests/SetupActionTest.php`: 21 tests, 100 assertions, OK.
- `composer test`: 2462 tests, 16511 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint` and
  `make security-audit`: each exit 0.

## What the round did not close

- Route names are not checked for duplicates. Two routes can still share a
  `name`, and `url()` resolves it to the last registered entry.
- Patterns that match the same request are still resolved by specificity and
  first-entry order. The gate rejects only an identical path and method.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
