# Boot 154: Docker benchmark lab

This round measures the published PHP comparison on a pinned Docker stack:
three database engines, nginx and Apache, seven routes and a separate
page-cache pass. The host lab and its article stay in place as the no-Docker
fallback, and the new Docker results are the second part of the series.

## Method and environment

The full run used `bin/lab/benchmark-docker.sh` from commit
`3ff8fd4460c55d674759a6a0a22db3a31cb30046` with a clean tracked worktree.
The six engine and server passes and the two page-cache passes ran as separate
invocations between 2027-01-01T20:26:43Z and 2027-01-01T22:59:39Z.
All eight passes exited 0 and each recorded `dirty=false` in its
`environment.txt`.

The host had 16 logical CPUs (AMD Ryzen 9 5900HX, Linux 7.3.9) and Docker
Engine with Compose v2.
Images were pinned to `php:8.5.12-fpm-bookworm`, `nginx:1.27.4-bookworm`,
`httpd:2.4.63-bookworm`, `mariadb:11.4.5`, `postgres:17.2`,
`composer:2.8.3` and `php:8.5.12-cli-bookworm` for `oha 1.17.0`.
The recorded runtime versions were PHP 8.5.12, nginx 1.22.1, Apache 2.4.72,
SQLite 3.40.1, MariaDB 11.4.5, PostgreSQL 17.2, Laravel framework v13.50.0
and Symfony framework v8.2.3.
Each app container was limited to 1 CPU and 512 MB, each database container
to 512 MB and the load generator to 1 CPU and 256 MB.
PHP-FPM ran 4 static workers, nginx 2 worker processes and Apache event MPM
4 workers with 16 threads.
Load was saturation with 4 concurrent connections, 5 s warm-up and 7 rounds
of 10 s per side and route, with interleaved side and route order.

The seven routes were `/api/ping`, `/bench`, `/db`, `/api/echo`, `/session`,
`/page` and `/api/items`.
The page-cache pass measured only `/bench` with `PAGE_CACHE=true` and TTL
3600 for nginx and Apache.
Every result directory kept raw `oha` JSON, `result-table.tsv`, `runs.tsv`,
`memory.tsv`, `sizes.tsv` and `environment.txt` under
`/tmp/php-bench-docker/docker/`.

## Results

Median requests per second for the six engine and server passes:

| pass | nativa /bench | symfony /bench | laravel /bench | nativa /db | symfony /db | laravel /db |
|---|---:|---:|---:|---:|---:|---:|
| sqlite + nginx | 4 677.2 | 3 117.4 | 1 343.6 | 3 722.2 | 2 614.6 | 1 221.8 |
| sqlite + apache | 3 642.3 | 2 544.2 | 1 144.8 | 3 241.2 | 2 278.8 | 1 097.1 |
| mariadb + nginx | 4 173.8 | 2 639.3 | 1 144.5 | 1 753.4 | 1 583.4 | 967.5 |
| mariadb + apache | 3 634.4 | 2 534.0 | 1 191.5 | 1 725.7 | 1 565.3 | 986.6 |
| pgsql + nginx | 4 354.9 | 2 721.8 | 1 202.6 | 307.6 | 288.0 | 252.8 |
| pgsql + apache | 3 446.2 | 2 351.6 | 1 103.3 | 303.2 | 289.2 | 250.8 |

Page-cache `/bench` medians:

| server | nativa /bench | symfony /bench | laravel /bench |
|---|---:|---:|---:|
| nginx | 3 681.7 | 2 906.0 | 1 266.6 |
| apache | 3 037.3 | 2 490.1 | 1 157.6 |

The detailed seven-route table for MariaDB and nginx, the compact engine and
server tables, the full page-cache table and the cgroup memory and size
tables with charts are published in
`storage/blog/nativa-php-benchmark-docker.md`.
The MariaDB and nginx pass had CV from 1.7 to 77.7 percent, with the widest
spread on `/api/items` (50.8 to 77.7 percent).
The page-cache passes had CV from 1.3 to 2.8 percent.
The cgroup peak memory in the MariaDB pass ranged from 38 400 KB for Nativa
on nginx to 327 192 KB for Laravel on nginx.

## What changed

- `bin/lab/benchmark-docker.sh`, `bin/lab/docker/` and
  `bin/lab/bench/docker/` define the pinned Compose stack, the seven-route
  manifest, dialect seeds, preflight, rotating rounds, page-cache pass and
  result files.
- `bin/lab/bench/versions.env` owns the image tags and framework version
  defaults, sourced by both lab scripts; `bin/lab/bench/lib.sh` owns the
  shared statistics.
- The Nativa, Laravel and Symfony fixtures implement the seven routes; the
  Apache pass uses event MPM with 16 threads and a FastCGI proxy to PHP-FPM.
- `storage/blog/nativa-php-benchmark-docker.md` is the second part of the
  series and owns the published Docker numbers; the first part now carries
  the matching series front matter.
- `docs/runtime.md` links the Docker article and keeps
  `bin/lab/php-benchmark.sh` as the no-Docker fallback.
- `tests/Lab/DockerBenchmarkTest.php` covers option validation, fixture and
  route contracts without Docker, and its path is excluded from the four
  export suites because `bin/lab` is pruned.

## Verification

```sh
vendor/bin/phpunit tests/Lab \
  tests/Content/ProseRhythmContractTest.php \
  tests/Architecture/SlovakProseContractTest.php \
  tests/Architecture/NameOwnershipContractTest.php \
  tests/Export/ExportProfileContractTest.php
php -l tests/Content/ProseRhythmContractTest.php
```

- The focused suite exited 0 with 45 tests and 4117 assertions.
- `php -l tests/Content/ProseRhythmContractTest.php` reported no syntax errors.
- The eight full Docker passes exited 0 and their result files were read back
  to build the article tables and this record.
- The full test suite, static gates and export checks were not run in this
  round.
