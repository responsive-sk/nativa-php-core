# Boot 155: Boson fence highlight and the resp artifact

The third benchmark article shows the lab Dockerfile, the PHP-FPM pool,
the nginx and the Apache config in fenced blocks.
The Boson highlighter had no rules for those fence types, so the blocks
rendered in one colour.
This round adds the four rule tables to the Boson script and rebuilds the
responsive.sk artifact from the same commit.

## What changed

- `modules/Themes/Boson/assets/scripts/boson.js` gains the rule arrays
  `DOCKERFILE`, `INI`, `NGINX` and `APACHE` and registers them as
  `dockerfile`, `ini`, `nginx` and `apache` in `RULES`.
  The lookup lowercases the fence language, so a `DOCKERFILE` fence reaches
  the table.
- `config/page-budget.json`: the boson `js` ceiling rises from 23418 to
  25216 bytes on page, home, listing and article, 1798 bytes more, with a
  decision note dated 2027-01-02.
  The shared highlighter in the other theme packages already carried the
  same four tables and their notes.
- `themes/gallery`: the code highlighter mirror is synced from the theme
  packages in commit `4c276873`, so `make gallery-build` stays green.
- `modules/Blog`: the hosting-WAF body guard now covers the public inline
  editor on the article page (`POST /blog/{slug}/inline`) as well. The guard
  script encodes every `textarea[name="body"]` into `body_b64`,
  `BlogInlineEditor` renders it, and `BlogInlineEditAction` reads the body
  through `ArticleFormPayload::guardedBody()` with the plain `body` fallback.
  The panel forms already had the guard; the inline editor posted the plain
  body, so the third article's config and shell fences would trip the WAF
  there.
- `dist/resp`: rebuilt as the four-directory production artifact from commit
  `f22cdb3c`.
  The procedure is: export the `resp` profile to a temporary directory, run
  `make assets` in that export, run `bin/build/build-dist.sh --skip-assets`
  in it, then move its `dist/` to `dist/resp`.
  The raw export tree is not the artifact.

## Measured

- Node tokenizer check on the Boson script: `FROM` becomes `tok-keyword`,
  `${PHP_IMAGE}` becomes `tok-variable` and `[www]` becomes `tok-tag`.
- `vendor/bin/phpunit tests/Theme/PageAssetBudgetTest.php
  modules/Themes/Boson/tests`: 72 tests, 487 assertions, exit 0.
- `vendor/bin/phpunit modules/Blog/tests`: 71 tests, 641 assertions, exit 0;
  `composer cs-fix-dry`: 0 of 346 files.
- Build gates after the highlight change: `make typecheck`, `pnpm build`,
  `bin/build/check-theme-bundles.sh` for 8 themes and `make gallery-build`
  (91 pages, 0 broken) each exit 0.
- `make resp-export-check`: 2370 tests, 117 skipped, exit 0.
- `dist/resp` from `f22cdb3c`: top level `config public src storage`,
  1546 files, 17M, `config/.build-info` carries `COMMIT=f22cdb3` and
  `VENDOR=absent`, `config/seed` is present, the migrated databases sit
  under `storage/data`, and
  `public/dist/boson/assets/boson-trTtmJ1x.js` is present and carries the
  `dockerfile` table.
- Build smoke passed on `/`, `/docs`, `/health`, `/sitemap.xml`,
  `/robots.txt` and `/favicon.svg`, with 404 on `/nope`.
- Not deployed.
