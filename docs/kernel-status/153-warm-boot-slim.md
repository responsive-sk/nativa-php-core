# Boot 153: Warm boot trimming

This round removes repeated per-request allocations from the warm HTTP boot
while keeping routing, header snapshots, error pages, CSP output,
environment precedence and cache invalidation unchanged.
Boot 152 removed the warm discovery and route-table work; the remaining costs
were small allocations repeated on every request along the boot path.

## Method and environment

The single-side rows were built and measured with
`LAB_ROOT=/tmp/nativa-boot-slim/<side> bin/lab/php-benchmark.sh nativa`
using the default lab settings: PHP 8.5.14 (cli), Linux 7.3.9-1-cachyos
x86_64, AMD Ryzen 9 5900HX, `php -S` with 16 workers, Xdebug disabled, opcache
enabled, 5 s warmup, 7 runs of 10 s, concurrency 16, saturation load, and
rotating side and route order.
The baseline ran at 2027-01-01T09:15:47Z from HEAD
`22810f96bb656f5f38e7d0d711afb506b5d0d9c2`.
The after row was built and measured from a temporary
`/tmp/nativa-boot-slim/after-repo` tree of HEAD with the eight changed
production files overlaid and committed there (temp commit
`ce1bc6b78bec743b25ffef5cd467fec2a7131108`) at 2027-01-01T09:20:19Z.
Both runs exited 0, preflight passed every route, and each result table has
one row per route with 21 raw round JSON files plus 3 warmup files.

The two single-side runs were affected by host load drift, so a controlled
interleaved comparison started both built artifacts at once on ports 8170
and 8171 with the same PHP flags and 16 workers, the same warmup and round
settings, and rotating side and route order.
That run completed at 2027-01-01T09:42:14Z and stored 42 raw round JSON files
plus 6 warmup files under `/tmp/nativa-boot-slim/interleaved`.
Both artifacts passed preflight on `/api/ping`, `/bench` and `/db`, returned
identical status, body and headers (with the per-request CSP nonce masked)
for all three routes, a missing path, a method mismatch and a trailing-slash
redirect, and reused a warm `storage/cache/discovery.php`.

## Single-side results

Baseline, 2027-01-01T09:15:47Z:

| side | route | median rps | min rps | max rps | stddev rps | CV | p50 ms | p95 ms | p99 ms |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| nativa | /api/ping | 16643.39 | 14767.45 | 17140.66 | 934.39 | 0.0561 | 0.827 | 1.471 | 1.981 |
| nativa | /bench | 16383.59 | 14525.93 | 17093.52 | 952.85 | 0.0582 | 0.840 | 1.496 | 2.023 |
| nativa | /db | 13689.19 | 12341.15 | 14650.66 | 816.01 | 0.0596 | 1.002 | 1.827 | 2.500 |

After, 2027-01-01T09:20:19Z:

| side | route | median rps | min rps | max rps | stddev rps | CV | p50 ms | p95 ms | p99 ms |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| nativa | /api/ping | 14517.68 | 14003.90 | 15549.49 | 494.97 | 0.0341 | 0.950 | 1.684 | 2.255 |
| nativa | /bench | 14346.58 | 13860.40 | 15221.82 | 461.19 | 0.0321 | 0.961 | 1.702 | 2.282 |
| nativa | /db | 12139.22 | 11675.30 | 12818.89 | 373.94 | 0.0308 | 1.129 | 2.051 | 2.794 |

The after medians were 11.3 to 12.8 percent below the baseline
(14517.68 against 16643.39 on `/api/ping`, 14346.58 against 16383.59 on
`/bench` and 12139.22 against 13689.19 on `/db`) while CV was lower
(0.0308 to 0.0341 against 0.0561 to 0.0596).
Host load changed between the two runs, so these rows do not isolate the
change.

## Controlled interleaved results

Before and after in one run, 2027-01-01T09:42:14Z:

| side | route | median rps | min rps | max rps | stddev rps | CV | p50 ms | p95 ms | p99 ms |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|
| before | /api/ping | 11963.92 | 10800.81 | 14779.46 | 1188.47 | 0.0993 | 1.147 | 2.064 | 2.778 |
| before | /bench | 11779.22 | 10182.48 | 13546.35 | 981.86 | 0.0834 | 1.166 | 2.097 | 2.824 |
| before | /db | 9998.02 | 8632.09 | 11160.02 | 757.46 | 0.0758 | 1.370 | 2.519 | 3.434 |
| after | /api/ping | 12798.09 | 11043.62 | 14954.21 | 1115.74 | 0.0872 | 1.076 | 1.916 | 2.574 |
| after | /bench | 12586.56 | 10862.93 | 14013.78 | 946.86 | 0.0752 | 1.093 | 1.953 | 2.611 |
| after | /db | 10601.85 | 9079.08 | 11660.44 | 792.55 | 0.0748 | 1.294 | 2.363 | 3.190 |

The after median was 6.0 to 7.0 percent above before on every route:
12798.09 against 11963.92 on `/api/ping` (1.070x), 12586.56 against 11779.22
on `/bench` (1.069x) and 10601.85 against 9998.02 on `/db` (1.060x).
All seven paired rounds stayed above before: 1.0118x to 1.0703x on
`/api/ping`, 1.0345x to 1.0706x on `/bench` and 1.0448x to 1.0645x on `/db`.
CV did not rise: 0.0993 to 0.0872 on `/api/ping`, 0.0834 to 0.0752 on
`/bench` and 0.0758 to 0.0748 on `/db`.
The sampled peak RSS sum was 642832 KB before and 646076 KB after, within
the 0.5 s sampler noise; the single-side rows were 682148 KB before and
664868 KB after.

## What changed

- `src/init.php` checks `Modules\` and `Templates\` with direct prefix
  checks, converts namespace separators with `strtr` and returns early for
  other prefixes instead of building a prefix map per lookup.
- `Env::loadImmutable()` collects valid pairs into one batch with first-wins
  duplicate handling and calls `Env::apply()` once; a file with no pairs
  applies nothing.
- `AppPaths::join()` filters empty segments with a loop instead of an
  `array_filter` closure.
- `Router::__construct()` applies the `is_dir` action-directory filter only
  when discovery is enabled, so `fromEntries()` keeps its given directories.
- `Request` stores the server snapshot and parses headers from it on the
  first `header()` or `getHeaders()` call; a value added to `$_SERVER` after
  `fromGlobals()` is not visible.
- `Kernel` constructs the default `ErrorPageRenderer` lazily, assigns
  discovered middleware from `MiddlewareRegistry::all()` in one step, and
  instantiates constructorless actions directly without reflection.
  Constructor actions keep reflection and dependency resolution.
- `SecurityHeadersMiddleware` builds the CSP header from one `CSP_TEMPLATE`
  string with one nonce substitution.
- `DiscoveryCache::fingerprint()` reads `config/.build-info` with one
  `@file_get_contents()` call and falls back to the tree fingerprint when
  the read returns no string.
- `tests/Http/SecurityHeadersMiddlewareTest.php` is new;
  `tests/Boot/EnvTest.php`, `tests/Http/RequestTest.php` and
  `tests/Http/KernelCoverageTest.php` add the duplicate-key, empty-file,
  late-header, custom-renderer and zero-argument constructor cases.

## What stayed unchanged

- Discovery cache version 4, payload shape and invalidation rules.
- Routing precedence, duplicate refusal, 405 handling and trailing-slash
  redirects.
- Environment precedence across `$_ENV`, `$_SERVER` and `.env`, and the
  immutable loader's one-run rule.
- Error page markup and the custom renderer seam.
- CSP directive list, nonce substitution in HTML bodies and production HSTS.
- Session configuration, middleware wiring and boot diagnostics.
- No runtime dependency or environment variable was added.

## Verification

```sh
vendor/bin/phpunit tests/Boot/EnvTest.php tests/Http/RequestTest.php \
  tests/Http/KernelCoverageTest.php \
  tests/Http/SecurityHeadersMiddlewareTest.php tests/Http/RouterTest.php \
  tests/Discovery tests/Architecture/SlovakProseContractTest.php \
  tests/Content/ProseRhythmContractTest.php \
  tests/Architecture/NameOwnershipContractTest.php tests/Lab
make lint
make mago-lint
make mago-guard
composer test
make core-coverage
openspec validate nativa-warm-boot-slim --type change --strict \
  --json --no-interactive --no-color
```

- Focused suites: exit 0 (108 tests, 679 assertions, 1 skipped).
- `make lint`, `make mago-lint` and `make mago-guard`: exit 0.
- `composer test`: exit 0 (2998 tests, 21087 assertions, 19 skipped).
- Core coverage gate from a full-suite Clover report written under
  `XDEBUG_MODE=coverage` with a 512M memory limit (the default 128M CLI
  limit runs out while PHPUnit writes the report): exit 0.
  Core is 2761/2761 lines, 433/433 methods and 69/69 classes; Database is
  98.29% lines, 96.88% methods and 88.00% classes; Tooling is 99.64% lines,
  98.36% methods and 83.33% classes; KernelTheme is 98.96% lines, 96.43%
  methods and 0.00% classes; the run had 2981 tests, 21087 assertions and
  2 skipped.
- `openspec validate nativa-warm-boot-slim --type change --strict --json
  --no-interactive --no-color`: exit 0.
- `composer phpstan`, `composer cs-fix-dry` and `composer rector-dry` fail
  only on untracked lab files outside the allowed surface
  (`tests/Lab/BenchmarkFixturesTest.php`, `tests/Lab/OhaMetricsTest.php`,
  `bin/lab/bench/laravel/routes.php` and `bin/lab/bench/oha-metrics.php`);
  scoped runs on the twelve changed and new PHP files exit 0.
