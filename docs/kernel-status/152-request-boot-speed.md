# Boot 152: Warm HTTP boot speed

This round shortens the warm HTTP boot path without changing routing,
migrations, cache invalidation or response behavior.
The measured defect was `DiscoveryCache` fingerprinting every PHP file under
`src/Modules` on each warm request, even when a built artifact carried
`config/.build-info`.

## Method and environment

The lab row for each side was built and measured with
`LAB_ROOT=<dir> bin/lab/php-benchmark.sh nativa` using the default task 1.1
settings: PHP 8.5.14 (cli), Linux 7.3.9-1-cachyos x86_64, AMD Ryzen 9 5900HX,
`php -S` with 16 workers, Xdebug disabled, opcache enabled, 5 s warmup, 7 runs
of 10 s, concurrency 16, saturation load and interleaved round order.
The baseline ran at 2026-12-31T23:02:06Z from HEAD
`0032adf68a76cea33d176c8c9feff1b48a1b0481`.
`bin/lab/php-benchmark.sh` exports HEAD, so the after row was built and
measured from a temporary `/tmp/nativa-request-speed/after-repo` copy of HEAD
with only the five changed production files overlaid and committed there
(temp commit `379876e7b8c70b41218d67ceed39e40921862b0a`).
The tracked repository stayed at HEAD with its uncommitted work; the after
benchmark ran at 2026-12-31T23:29:55Z.
Both runs exited 0, preflight returned HTTP 200 for `/api/ping`, `/bench` and
`/db`, each result table has one row per route and each side has 24 raw JSON
files under `/tmp/nativa-request-speed/{before,after}/`.

## Phase probe

Before any source edit, a temporary probe outside the tracked tree measured 10
warm requests per tree and wrote only under `/tmp`.
The lab artifact carried no migrator (`migrators=0`) and had a readable
`config/.build-info`; the source tree carried 16 migrators and no build-info
file.
Both trees emitted 4 boot diagnostic log lines per request.
The source tree's 16 migrators were audit, blog, comments, config, events,
forms, locales, media, notifications, outbox, presentations, questions, queue,
reservations, restapi and users.

| phase (median ms) | artifact | source |
|---|---:|---:|
| require | 2.7992 | 10.3879 |
| discovery | 1.2091 | 13.4534 |
| bootstrapper | 0.5079 | 1.0525 |
| router | 1.0804 | 1.8022 |
| middleware | 0.9658 | 1.3340 |
| kernel | 0.8793 | 0.9161 |
| handle | 1.9491 | 3.9962 |
| boot total | 7.4417 | 28.9461 |

The artifact's dominant phase was `require` at 2.7992 ms; the source tree's
dominant phase was `discovery` at 13.4534 ms.

## What changed

- `DiscoveryCache` version 4 accepts an optional build-info path.
  `fromAppPaths()` passes `config/.build-info`; when that file is readable its
  SHA-256 content hash is the freshness stamp, and a source checkout without
  it keeps the tree fingerprint fallback using a pathname iterator and `stat`.
  The class docblock states both validation rules.
- The discovery payload owns a sorted `migrators` string-to-string map built
  by `DatabaseMigrator::migrators()`, and both build and load validation check
  its shape. `DatabaseMigrator::run()` accepts that map, and
  `Bootstrapper::isMigrated()`, `migrate()` and `boot()` accept it while
  keeping the marker, database and output rules unchanged.
- `src/http.php` builds discovery once before migrations, passes the cached
  migrator map to the bootstrapper and hydrates the router and middleware
  after migrations. A discovery build, hydration or priming failure keeps the
  existing `[discovery] cache fallback to direct scan:` log and direct rescan,
  and the bootstrapper fallback still uses live discovery.
- `Router` indexes routes by exact path for duplicate refusal and static
  matching, and walks only parameterized routes in the pattern pass. Pattern
  scoring, first-seen ties, 405 responses, trailing-slash redirects and
  duplicate refusal on hydration are preserved.

## What stayed unchanged

- Response semantics, routing precedence, 405 handling and trailing-slash
  redirects are unchanged.
- Migration marker checks, database selection and migrator output rules are
  unchanged.
- Atomic cache writes, world-writable cache refusal and cache version
  invalidation remain in `DiscoveryCache`.
  A direct source edit inside a built artifact escapes through a rebuild, a
  deploy or removing `storage/cache/discovery.php`; module commands also
  clear the cache.
- Boot diagnostics still emit the same 4 log lines per request; session
  configuration and middleware wiring are unchanged.
- Module install and remove still invalidate discovery through the cache
  fingerprint and module lifecycle.
- No runtime dependency was added.

## Benchmark results

Baseline, 2026-12-31T23:02:06Z:

| side | route | median rps | min rps | max rps | stddev rps | CV | p50 ms | p95 ms | p99 ms |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| nativa | /api/ping | 4304.63 | 3707.59 | 5874.43 | 709.45 | 0.1648 | 3.242 | 6.280 | 7.537 |
| nativa | /bench | 4206.66 | 3659.94 | 5618.36 | 648.81 | 0.1542 | 3.303 | 6.426 | 8.024 |
| nativa | /db | 3953.19 | 3397.92 | 4900.31 | 492.32 | 0.1245 | 3.551 | 6.894 | 8.171 |

After, 2026-12-31T23:29:55Z:

| side | route | median rps | min rps | max rps | stddev rps | CV | p50 ms | p95 ms | p99 ms |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| nativa | /api/ping | 9858.29 | 8469.99 | 13017.84 | 1438.05 | 0.1459 | 1.388 | 2.618 | 3.378 |
| nativa | /bench | 9284.82 | 8396.64 | 10646.51 | 841.18 | 0.0906 | 1.476 | 2.715 | 3.744 |
| nativa | /db | 7839.52 | 7147.27 | 9960.13 | 978.95 | 0.1249 | 1.742 | 3.225 | 4.370 |

Median throughput rose 2.29x on `/api/ping`, 2.21x on `/bench` and 1.98x on
`/db`.
CV did not rise: 0.1648 to 0.1459 on `/api/ping`, 0.1542 to 0.0906 on `/bench`
and 0.1245 to 0.1249 on `/db`.
The run is conclusive, so no repeat was needed.

## Migrator path

The lab artifact and the after artifact both carried 0 migrators, so the lab
benchmark measures the build-stamp fast path, the discovery payload reuse and
the route index, not migrator caching.
The source-tree phase probe carried 16 migrators, and the focused suites cover
the migrator path: `DiscoveryCacheTest` builds and reloads the cached map,
`DiscoveryCacheFailureTest` rejects malformed maps, `DatabaseMigratorTest`
runs from a precomputed map without scanning, and
`BootstrapperMarkerTest::cachedMigratorListKeepsTheMarkerDecision` keeps the
marker decision from the cached list.

## Verification

```sh
vendor/bin/phpunit tests/Content/ProseRhythmContractTest.php \
  tests/Architecture/SlovakProseContractTest.php \
  tests/Architecture/NameOwnershipContractTest.php
vendor/bin/phpunit tests/Discovery \
  tests/Application/DiscoveryCacheFailureTest.php \
  tests/Modules/BootstrapperMarkerTest.php \
  tests/Boot/DatabaseMigratorTest.php \
  tests/Http/RouterTest.php tests/Http/RouteConflictTest.php \
  tests/Http/RoutePrecedenceTest.php
make lint
composer phpstan
composer cs-fix-dry
composer rector-dry
make mago-lint
make mago-guard
composer test
openspec validate nativa-request-speed --type change --strict \
  --json --no-interactive --no-color
```

- Prose, article language and name ownership terms: exit 0 (14 tests, 235
  assertions).
- Focused discovery, migrator and router suites: exit 0 (97 tests, 434
  assertions, 1 skipped).
- `make lint`, `make mago-lint` and `make mago-guard`: exit 0.
- `composer test`: exit 0 (2991 tests, 21056 assertions, 19 skipped).
- `openspec validate nativa-request-speed --type change --strict --json
  --no-interactive --no-color`: exit 0 with the change valid.
- `composer phpstan`: exit 1 only on 3 errors in untracked
  `tests/Lab/BenchmarkFixturesTest.php` (line 30) and
  `tests/Lab/OhaMetricsTest.php` (lines 26 and 42), outside the allowed
  surface; the 10 changed PHP files pass a scoped PHPStan run.
- `composer cs-fix-dry`: exit 8 only on untracked
  `bin/lab/bench/laravel/routes.php` and `bin/lab/bench/oha-metrics.php`,
  outside the allowed surface; the 10 changed PHP files pass a scoped CS
  Fixer dry run.
- `composer rector-dry`: exit 2 only on untracked
  `bin/lab/bench/laravel/routes.php`, outside the allowed surface.

Those three gate failures belong to pre-existing untracked lab files and are
reported rather than edited.
