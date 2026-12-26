# Nativa Ohniva

**This tree is generated.** Every file here is exported from
[`responsive-sk/nativa-php-core`](https://github.com/responsive-sk/nativa-php-core)
at a recorded commit; `.nativa-ohniva-show-export.json` names it. A hand edit
here is overwritten by the next export. Change the source repository instead.

## What it is

The ohniva-show.sk site, as a runnable client site:

- The kernel slices `Modules\Core`, `Modules\Database`, `Modules\Tooling` and
  `Modules\KernelTheme`, plus the kernel's own presentation in
  `src/Modules/Core/Interfaces/HTTP/Theme`. SEO lives in `Modules\Core`.
- The site module set: `Audit`, `Auth`, `Blog`, `Cardboard`,
  `ContentLocale`, `Forms`, `Locales`, `Markdown`, `Media`, `Navigation`,
  `Notifications`, `Ohniva`, `Outbox`, `PageCache`, `Pages`, `Pagination`,
  `Queue`, `Reservations`, `Security`, `Settings`, `Uploads`, `Users` and
  `Validation`.
- Ohniva is the public theme. Cardboard is the `/mark` panel.
- A content seed under `storage/pages`, `storage/blog` and
  `storage/blog-images`: 30 pages, 5 blog posts and 141 local images copied
  from the live site on 2026-11-27, plus 16 show pages and their images
  imported from kaukliar.sk on 2026-11-28. The seed belongs to this client;
  it is not the responsive.sk archive.
- Installed slices under `src/Modules/`. The catalogue under `modules/` is the
  source the slices were copied from; the two are identical when the export is
  published, and `php bin/nativa module:show` reports the drift.

The boundary rule is one sentence: a kernel file may not import a module, and a
module may import the kernel. `make mago-guard` fails on the other direction.

## Run it

```sh
make dev
```

On a checkout that has never been seeded, `make dev` runs the three first-run
steps and then serves `http://127.0.0.1:8000`. The same steps by hand:

```sh
php bin/nativa migrate
php bin/nativa db:import config/seed --force
php bin/nativa settings:profile
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

`make dev` checks the seed's marker row first: an initialised site is served
untouched, and a site that already holds a submission or a reservation is not
re-seeded, because the import's `--force` would replace rows an operator edited.

`migrate` seeds the kernel defaults. `db:import` writes the site's header and
footer menus and five form definitions from the portable snapshot in
`config/seed`: the contact form and four order forms for the fire show, the
jester, the party and chodule show, and the battle show. `settings:profile`
applies `config/deploy.php` once, so a fresh clone boots as `ohniva-show.sk`
with Ohniva and the `Europe/Bratislava` timezone. Do not run `db:import
--force` or `settings:profile` on an update: they would overwrite the menu,
forms, galleries and settings an operator changed in `/mark`. A gallery import
does not touch the media library itself.

The header menu is Domov, Info, Blog, Akcie, Časté otázky, Galéria and Kontakt.
The footer repeats Info, Akcie, Blog and Časté otázky. Service pages are linked
from Info and the homepage; they are not a second dropdown.

Order form submissions are copied to `/mark/reservations`, where an organizer
confirms or cancels the order. The submission stays in Forms; the reservation
is a business record and outlives the form definition.

`vendor/` is not needed. The runtime has zero Composer packages: `src/init.php`
installs a PSR-4 fallback loader, and `composer install` is development tooling
only. `/mark` redirects to `/login`; create the first administrator with
`php bin/nativa user:operator`.

The first migrate builds the SQLite files under `storage/data/`. They are
runtime state and are never committed.

## Content and uploads

The repository carries a content seed and a portable database seed, not the
live database. `config/seed` is the one-time menu, form and gallery bootstrap:
a small NDJSON snapshot with a manifest, imported by `db:import`. It carries
the contact form and the order forms `objednavka-ohnova`, `objednavka-saso`,
`objednavka-party` and `objednavka-bojova`, plus four galleries holding the 23
photos on `/galeria`. The media part carries only `media_galleries` and
`media_gallery_items`, so a forced import replaces the galleries and leaves
`assets`, `media_folders` and `media_tags` untouched. The source repository's
`bin/export/ohniva-show/curate-media-seed.php` is the only path from a full
media export to this seed: a full entry would delete the library rows.
`storage/` on a server is where the site lives: `storage/pages/`,
`storage/blog/`, `storage/blog-images/`, `storage/uploads/` and one database
file per module under `storage/data/`. An update replaces the code and never
`storage/`.

Page and article images use `/storage/blog-images/...`, so they are served by
the Blog module's read-only route and survive a deployment without a separate
upload step. Replacing an image means replacing the file and keeping its name;
the route answers with a long cache lifetime.

Uploads are written by the running site and are not in this repository. A
deployment snapshots them before an update and restores them after a rollback.

## Build the theme

```sh
make assets     # pnpm workspace, public theme bundle
```

`make assets` needs pnpm and network access for the first install. A deployment
does not: the theme's critical CSS and script travel in the module and
`public/dist/moonshine` is committed for the panel.

## Production build

```sh
bin/build/build-dist.sh
```

The artifact lands in `dist/`. Its top level is exactly `config/`, `public/`,
`src/` and `storage/`, and provenance is `config/.build-info`. It builds the
Ohniva bundle, migrates the artifact's databases, applies `config/deploy.php`
and imports `config/seed`, so the menus, the five forms and the four galleries
are present before the smoke test runs. The artifact carries no `vendor/` and
the runtime stays dependency-free.

## Page cache and deploy warm

The deployment `.env` turns the page cache on and chooses its lifetime:

```sh
PAGE_CACHE=true
PAGE_CACHE_TTL=3600
```

`PAGE_CACHE_TTL` is bounded to 60 through 86,400 seconds and defaults to 300.
Content writes still invalidate the paths they changed, so a longer lifetime
only affects pages nobody edited. After a deploy, warm the public paths so the
first visitor does not pay the cold render:

```sh
bin/build/warm-page-cache.sh https://nativa.ohniva-show.sk
```

The script requests `/`, `/blog`, `/en` and `/en/blog` by default and prints
the status plus `X-Cache` for each path. Add paths after the base URL to warm a
different set. Each path is requested twice: the first request stores a cold
page, the second confirms it. A `HIT` means the page is now cached; a `MISS`
after both requests means the page is not cacheable, for example because it
carries a form, and does not fail the run.

## Gates

```sh
make gates                # every pin and gate, from toolchain.json
make lint                 # every PHP file parses
composer phpstan          # types over the kernel scope
make test                 # migrate, then PHPUnit: tests/ plus modules/*/tests/
make mago-guard           # the kernel-to-module dependency rule
make mago-lint            # curated lint rules, ceiling zero
make assets               # the public theme bundle builds and resolves
make dist-check           # a clean clone builds a green artifact
make security-audit       # no tracked .env, no secret-shaped literal
make dependency-audit     # no high or critical advisory in either lockfile
```

`make test` migrates first because the slices are installed: the module tests
query real tables instead of skipping for a missing schema.

## License

MIT. See `LICENSE`.
