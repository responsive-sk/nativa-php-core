# Boot 129: built theme stylesheets are inlined again

A PageSpeed Insights report for `https://responsive.sk` on 2026-12-27 named
three costs: the document responded in 2 080 ms (estimated savings 1 980 ms),
two Boson stylesheets were render-blocking (estimated savings 130 ms), and the
critical path was 2 278 ms with the HTML followed by the two CSS files. The
linked-stylesheet output of Boot 128 produced the second and third rows; the
live site's page cache is off, which produced the first.

## What changed

- Reverted the style route of commit `bf49f7f5` in
  `FrontendLayout::styleTag()`: a built theme's stylesheets are inlined again
  in one nonced `<style>` block through `InlineCss::urls()`. The compiled
  `critical` entry (Iskra) and the authored fallback keep their existing
  routes; a page's module stylesheets still link after the theme block.
- Deleted `tests/Theme/BuiltStylesheetLinkTest.php` and restored the tests,
  theme assertions, `config/page-budget.json`, `docs/themes.md` and the
  `page-assets` and `theme-ohniva` specs to the inline contract.
- `bin/build/theme-gates-no-build.sh`: the no-build allow-list is back to the
  five classes that need a bundle.
- `bin/export/resp/README.md`: added the "Page cache and deploy warm" section
  that the ohniva-show README already carries, with `PAGE_CACHE=true`,
  `PAGE_CACHE_TTL=3600` and `bin/build/warm-page-cache.sh https://responsive.sk`.
  The deployment `.env` is operator state and is not in this repository.

## Measured before and after

Source tree with the built Boson bundle, 2026-12-27:

- Before (Boot 128): `GET /` returned 19 705 bytes and linked
  `boson-DyFk97wC.css` (31 074 bytes) and `boson-home-Sk4Z8ehA.css`
  (17 122 bytes).
- After: `GET /` returns 67 812 bytes with one `<style>` block holding 48 197
  bytes of built CSS and no theme stylesheet link; the gzip size is 13 915
  bytes. `GET /blog` returns 46 818 bytes (10 847 gzipped).
- Local server with `PAGE_CACHE=true`: first `GET /` 0.246 s, second 0.070 s
  with `X-Cache: HIT`.
- Live `https://responsive.sk` on 2026-12-27: no `X-Cache` header on `/` or
  `/blog`; `/` TTFB alternated between about 0.18 s and 2.24 s, matching the
  2 080 ms PSI row. `/health` answered 200. The cache is not enabled on the
  live deployment.

## Verification

- `composer test`: 2681 tests, 19 349 assertions, 19 skipped, exit 0.
- `vendor/bin/phpunit tests/Theme modules/Themes tests/Architecture/ScenarioTestBindingContractTest.php`:
  336 tests, 2513 assertions, exit 0.
- `bin/build/theme-gates-no-build.sh`: exit 0 (80 tests, 17 skipped, 21
  theme test classes).
- `composer phpstan`: no errors; `composer cs-fix-dry`: 0 of 311 files;
  `composer rector-dry`: exit 0.
- `make resp-export-check`: 2055 tests, 8080 assertions, 117 skipped, exit 0.

## Export and artifact

- Exported the `resp` profile from commit `4b39b828` to a temporary directory:
  2690 files, marker commit `4b39b828`.
- Rebuilt `dist/resp` in that export with `make assets` and
  `bin/build/build-dist.sh --skip-assets`: top level `config public src
  storage`, 17M and 1535 files, `config/.build-info` carries `COMMIT=4b39b82`
  and `VENDOR=absent`.
- Artifact check: `/` answers 200 with one theme `<style>` block of 48197
  bytes and no theme stylesheet link; `/blog` answers 200. The build smoke
  passed `/`, `/sitemap.xml`, `/robots.txt`, `/docs`, `/nope` 404,
  `/favicon.svg` and `/health`.
- Did not deploy.

## Follow-up: gzip for the built JS

A HAR report for live `https://responsive.sk` on 2026-12-27 measured grade
A99, 104.0 KB, 869 ms and 6 requests, with one suggestion left: compress
components with gzip (B89). Live headers read with `Accept-Encoding: gzip`:

- `/` (13 881 bytes), `/blog`, `/ard.json` and `/favicon.svg` answered with
  `Content-Encoding: gzip` and `Vary: Accept-Encoding`.
- `/dist/boson/assets/boson-Gde3UEXm.js` answered `Content-Type:
text/javascript`, 23 418 bytes, with no `Content-Encoding` and no `Vary`.

Apache 2.4 maps `.js` to `text/javascript`, while `public/.htaccess` listed
only `application/javascript` in `AddOutputFilterByType DEFLATE`. Added
`text/javascript` beside it. `dist/resp` was rebuilt from the commit that
carries the change; the live site was not deployed.

## Still open

- Production needs `PAGE_CACHE=true` and `PAGE_CACHE_TTL=3600` in its `.env`,
  then `bin/build/warm-page-cache.sh https://responsive.sk` after the deploy;
  until then the 2 s cold render stays.
- PageSpeed Insights was not re-run; the browser cache of CSS across
  navigations is given up in exchange for the inline first paint.
- The gzip fix for the built JS needs the rebuilt `dist/resp` deployed to
  `https://responsive.sk`; the JS was still uncompressed on the live site on
  2026-12-27.
