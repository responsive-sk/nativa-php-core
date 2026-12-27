# Nativa ResP

**This tree is generated.** Every file here is exported from
[`responsive-sk/nativa-php-core`](https://github.com/responsive-sk/nativa-php-core)
at a recorded commit; `.nativa-resp-export.json` names it. A hand edit here is
overwritten by the next export. Change the source repository instead.

## What it is

The responsive.sk site, as a runnable client port:

- The kernel slices `Modules\Core`, `Modules\Database`, `Modules\Tooling` and
  `Modules\KernelTheme`, plus the kernel's own presentation in `src/Modules/Core/Interfaces/HTTP/Theme`.
- The site module set: `Audit`, `Auth`, `Blocks`, `Blog`, `Boson`, `Cardboard`,
  `Comments`, `ContentLocale`, `Docs`, `Forms`, `Glossary`, `Health`, `Locales`,
  `Markdown`, `Media`, `Navigation`, `Notifications`, `Outbox`, `PageCache`,
  `Pages`, `Pagination`, `Presentations`, `Questions`, `Queue`, `RestApi`,
  `Security`, `Settings`, `Uploads`, `Users` and `Validation`.
- Installed slices under `src/Modules/`. The catalogue under `modules/` is the
  source the slices were copied from; the two are identical when the export is
  published, and `php bin/nativa module:show` reports the drift.
- A content seed under `storage/pages`, `storage/blog`, `storage/blog-images`
  and `storage/glossary`.

The boundary rule is one sentence: a kernel file may not import a module, and a
module may import the kernel. `make mago-guard` fails on the other direction.

## Run it

```sh
php bin/nativa migrate
php bin/nativa db:import config/seed --force
php bin/nativa settings:profile
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

`migrate` seeds the kernel defaults. `db:import config/seed --force` writes
the responsive.sk header menu (Domov, Články, Nativa PHP and Kontakt), the
contact form in both locales and the presentation decks from the portable
snapshot in `config/seed`. `settings:profile` applies `config/deploy.php` once,
so a fresh clone boots as `responsive.sk` with Boson and the
`Europe/Bratislava` timezone. Do not run `db:import --force` or
`settings:profile` on an update: they would overwrite the menu, forms and
settings an operator changed in `/mark`.

The snapshots keep only the tables the site seed owns: `menu_items` in
`config`, `forms` in `forms` and all three presentation tables. A forced
import therefore leaves settings, design tokens and form submissions alone.
The presentation seed is five decks and 53 slides, read from the live site on
2026-12-04. Six of the slides were laid out as a grid of sections on
2026-12-05 (`2x2`, `2x1` and `1x2`, in both locales), and one more on
2026-12-06 as a single heading covering a whole `2x2`, so a fresh import shows
a grid, a span and a split side by side. Re-running it replaces the decks an
editor changed in `/mark`.

`vendor/` is not needed. The runtime has zero Composer packages: `src/init.php`
installs a PSR-4 fallback loader, and `composer install` is development tooling
only. `/mark` redirects to `/login`; create the first administrator with
`php bin/nativa user:operator`.

The first migrate builds the SQLite files under `storage/data/`. They are
runtime state and are never committed.

## Content and uploads

The repository carries a **seed**, not the live site. `storage/` on a server is
where the site lives: `storage/pages/`, `storage/blog/`, `storage/blog-images/`,
`storage/glossary/`, `storage/uploads/` and one database file per module under
`storage/data/`.
An update replaces the code and never `storage/`.

Uploads are written by the running site and are not in this repository. A
deployment snapshots them before an update and restores them after a rollback.

## Build the theme

```sh
make assets     # pnpm workspace → public/dist/boson
```

`make assets` needs pnpm and network access for the first install. It builds
`public/dist/boson` from `Frontend/packages`, and the production artifact ships
that bundle. A deployment does not build it; `public/dist/moonshine` is
committed for the panel.

## Production build

```sh
bin/build/build-dist.sh
```

The build runs `make assets` first and fails when pnpm is missing, so the
artifact carries `public/dist/boson`. When the bundle is already built,
`bin/build/build-dist.sh --skip-assets` uses it.

The artifact lands in `dist/`. Its top level is exactly `config/`, `public/`,
`src/` and `storage/`; provenance is `config/.build-info`, the environment
template is `config/.env.example` and the MIT notice is `config/LICENSE`. The
build applies `config/seed`, migrates the databases, applies `config/deploy.php`
and runs the smoke test. `bin/build/dist-check.sh` asserts the four-directory
shape, the metadata paths and the clean error log.

## Page cache and deploy warm

The deployment `.env` at the site root, the directory that holds `config/`,
`public/`, `src/` and `storage/`, turns the page cache on and chooses its
lifetime:

```sh
PAGE_CACHE=true
PAGE_CACHE_TTL=3600
```

`config/.env.example` is a template and is never read at runtime; the deploy
keeps the target's root `.env`. `PAGE_CACHE_TTL` is bounded to 60 through
86,400 seconds and defaults to 300. Content writes still invalidate the paths
they changed, so a longer lifetime only affects pages nobody edited. After a
deploy, warm the public paths so the first visitor does not pay the cold
render:

```sh
bin/build/warm-page-cache.sh https://responsive.sk
```

The script requests `/`, `/blog`, `/en` and `/en/blog` by default and prints
the status plus `X-Cache` for each path. Add paths after the base URL to warm a
different set. Each path is requested twice: the first request stores a cold
page, the second confirms it. A `HIT` means the page is now cached; a `MISS`
after both requests means the page is not cacheable, for example because it
carries a form, and does not fail the run. A second `MISS` for `/` or `/blog`
means the cache is off or cannot write: check the root `.env` and that
`storage/cache/pages` is writable by the PHP user. To check one response:

```sh
curl -sS -D - -o /dev/null -H 'Accept-Encoding: gzip' https://responsive.sk/ | grep -i x-cache
```

## Gates

```sh
make gates                # every pin and gate, from toolchain.json
make lint                 # every PHP file parses
composer phpstan          # types over the kernel scope
make test                 # migrate, then PHPUnit: tests/ plus modules/*/tests/
make mago-guard           # the kernel-to-module dependency rule
make mago-lint            # curated lint rules, ceiling zero
make assets               # the Boson bundle builds and resolves
make dist-check           # a clean clone builds a green artifact
make security-audit       # no tracked .env, no secret-shaped literal
make dependency-audit     # no high or critical advisory in either lockfile
```

`make test` migrates first because the slices are installed: the module tests
query real tables instead of skipping for a missing schema.

## License

MIT. See `LICENSE`.
