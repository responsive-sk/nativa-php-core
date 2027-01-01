# Runtime: two profiles, two clocks

Nativa PHP is one tree with two installations: a development clone that carries
the whole toolchain, and a production artifact that carries the runtime and
nothing else. It is also a tree with two clocks: the server moves with PHP, the
browser does not. This guide states both and points at the file that owns each
fact instead of repeating it.

## Two profiles

### Development

Development is a clone with `composer install`. The toolchain lives in
`require-dev` in `composer.json`: PHPUnit, PHPStan, Rector, php-cs-fixer,
symfony/console for `bin/nativa` and phpdotenv, plus the PHP extensions those
tools need. The same clone carries the whole test suite, the pnpm workspace
under `Frontend/` for the theme bundles and the module catalogue under
`modules/`, so a developer can install a slice and test it.

`composer install` is tooling, not a runtime dependency. `require` in
`composer.json` stays PHP and its extensions, and the tree boots without
`vendor/`. That is the claim the kernel-only CI job keeps honest.

### Production

Production is the artifact `bin/build/build-dist.sh` writes. Its top level is
exactly four directories: `public/`, `src/`, `config/` and `storage/`. The copy
list is an allow-list in that script. `config/` also carries the environment
template `config/.env.example`, the MIT notice `config/LICENSE` and the
provenance stamp `config/.build-info`. `storage/` starts with the five runtime
directories (`data`, `logs`, `cache`, `sessions`, `uploads`) and the content
families named in `CONTENT_DIRS`: `blog`, `blog-images`, `glossary` and `pages`.
`bin/nativa` is staged for `migrate`, the seed import and `settings:profile`,
then removed before the artifact is stamped.

The artifact carries no `vendor/`, no Composer run, no module catalogue, no
tests, no `docs/` and no `Frontend/` sources. "No tests" is one level deeper
than the top level: `src/` arrives wholesale and each slice keeps its `tests/`
beside its classes, so the build prunes every `tests/` directory and every
`*Test.php` file there, and `bin/build/dist-check.sh` fails if one returns.
It runs the installed slices under `src/Modules/` and the built theme bundles
under `public/dist/`. That is the minimal deploy: a smaller tree is a smaller
surface to copy, to check and to keep.

Two inputs are opt-in, for a client port rather than a kernel build. `--seed
<dir>` stages a portable snapshot as `config/seed` and imports it right after
`migrate`, and `--users-from <db>` copies the accounts (with their hashes and
roles) out of the named database, because the artifact has no console and
`user:operator` cannot run on the target. `--exclude-user <email>` leaves one
account out. A build without those flags ships no seed and an empty users
table, which is the kernel's own answer.

## Two clocks

### The server

The server runs the current PHP release. The minimum is the `require.php`
floor in `composer.json`: a deployment may run anything at or above it, and a
new release is the deployment's to take. The floor is a floor, not a target.
`composer.json` moves only when the tree stops supporting the old release.

The version is not written here on purpose. A version in prose is a second
copy of a fact `composer.json` owns, and it is wrong the day the next release
ships.

### The browser

The browser does not move on the server's schedule. A visitor may arrive on an
older Android phone or an older browser, so the theme bundles keep the fixed
baseline in ADR 0001, the file
`docs/adr/0001-theme-assets-build-with-vite.md`: one target, one manifest
contract, no CSS feature the baseline drops.

A newer browser feature is a decision with a date and an ADR, not a default.
The build is the place that enforces it, not the review.

## Where the speed comes from

The landing is one action and one theme sheet. The critical CSS is inline in
the HTML, the scripts load after the content, and the theme assets are built
once instead of assembled per request. A repeat visitor is served from the
file cache when the `PageCache` module is installed; a kernel-only checkout
has no cache and does not claim one. The cache skips the admin surface and
`/docs`, and it never stores a form carrying a visitor's token.

The claim is measured, not asserted. `bin/lab/psi-speed-index.sh` runs the
measurement against a served build and prints the numbers; the landing copy
quotes the median of that run. A number copied into this guide would age the
same way a version would, so the guide names the script and leaves the
measurement where it is.

PHP throughput against Laravel and Symfony is measured by
`bin/lab/benchmark-docker.sh` on a pinned Docker stack;
`bin/lab/php-benchmark.sh` is the no-Docker fallback. The current result and
its limits live in
[nativa-php-benchmark-docker](/blog/nativa-php-benchmark-docker), the lab code
is in [nativa-php-benchmark-docker-kod](/blog/nativa-php-benchmark-docker-kod);
the host lab is in [nativa-php-benchmark](/blog/nativa-php-benchmark).

The neighbouring contracts have one owner each:
[modules](modules.md) is the module contract,
[themes](themes.md) is the presentation contract,
and [kernel-status](kernel-status.md) is the measured log.
The browser baseline is ADR 0001, and the build is
`bin/build/build-dist.sh`.
