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

## Follow-up: deployed, page cache still off

After the rebuilt `dist/resp` was deployed on 2026-12-27, live headers read
with `Accept-Encoding: gzip` showed `/` at 13 880 bytes and
`/dist/boson/assets/boson-Gde3UEXm.js` at 8 412 bytes, both with
`Content-Encoding: gzip` and `Vary: Accept-Encoding`; the JS also carries
`Cache-Control: public, max-age=31536000, immutable`. The gzip fix is live.

Lighthouse 13.9.1 on mobile against the live homepage scored 0.99 with
simulated FCP/LCP 0.9 s. The observed document response was 1 670 ms and the
only red rows were `server-response-time` and `document-latency-insight`
(estimated saving 1 570 ms). Lighthouse 12 with all four categories on the
same page scored 1.00 in performance, accessibility, best practices and SEO
when the document answered fast. Across 40 sequential `GET /` requests one
second apart, 36 answered 200 with a TTFB of 1.47 to 2.63 s and four answered
200 after 6.2 to 10.6 s. Separate probes saw sporadic host 503 pages from
`is.inetadmin.eu/pages/503/` on `/` and `/health`; when the app answered,
`/health` returned 200 with every check healthy.

`bin/build/warm-page-cache.sh https://responsive.sk` printed `X-Cache: MISS`
for `/`, `/blog`, `/en` and `/en/blog` after two requests each, and no live
response carried `X-Cache`. The artifact has the PageCache wiring, so the
production `.env` at the site root is still not enabling it, or its
`storage/cache/pages` is not writable. A copy of the live page behind a 2 s,
3 s and 5 s document delay scored 0.99, 0.97 and 0.93 in Lighthouse 13.9.1;
`/kontakt` with a 4 260 ms live TTFB scored 0.94. Server response time is the
remaining lever.

## PSI report: 9 427 ms document response

A PageSpeed Insights mobile report for `https://responsive.sk` captured
2026-12-27 19:01 with Lighthouse 13.9.0 showed FCP 0.9 s, LCP 0.9 s, TBT 0 ms,
CLS 0 and Speed Index 13.8 s. The only red insight was Document request
latency with an estimated saving of 9 330 ms: the server responded slowly
(observed 9 427 ms). Compression is already live: `/` answers
`Content-Encoding: gzip` at 13 879 bytes.

Re-probing the live site between 18:03 and 18:12 GMT:

- 25 interleaved probes of `/` and static `/favicon.svg`: static stayed 0.09
to 0.24 s on every probe, while `/` alternated between 0.22 to 0.32 s and
stalls of 2.1 to 2.4 s, 8.1 to 8.2 s, 9.4 s and 10.8 to 11.2 s; one probe got
the host 503 page.
- PHP routes that render no page stall the same way: `/this-page-does-not-exist`
(404) took 2.3 s, 10.9 s and 11.0 s in a ten-request series, and `/health`
once took 2.1 s while its fast answers were 0.14 to 0.20 s.
- No response carried `X-Cache`, so the page cache is still off.
- `www.responsive.sk` answered the host 503 page; the `http://` to `https://`
redirect answered in 0.07 s.

Because the stalls show up before routing (404 and `/health` stall too) and
never on static files, the page cache alone cannot remove them: a cache hit
still boots PHP and passes the rate limiter. The common path includes a SQLite
write in the rate limiter and the discovery fingerprint walk over
`src/Modules`. The reliable levers are an edge cache for HTML or a host with
stable PHP workers; the 503 page comes from `is.inetadmin.eu`.

## Follow-up: rate limiter sweep off the request path

Every dynamic request passes the kernel's `RateLimitMiddleware`, which builds
`Modules\Security\Application\Services\RateLimiter` and calls
`isAllowed()`. That method ran `pruneExpired()` (a `DELETE`) before its atomic
upsert, so each anonymous request took two SQLite write transactions: the
sweep and the count. On a shared host a slow disk or a queued writer behind
`busy_timeout` would wait on both.

`isAllowed()` now sweeps expired rows only when `crc32($key) % 100 === 0`; the
rest issue the upsert and the read-back alone. `pruneExpired()` stays public
for an explicit sweep, and `RateLimiter::PRUNE_KEY_MODULUS` is the one owner
of the 100. Counting, the 60 requests/minute limit and the loopback exemption
are unchanged. A new `modules/Security/tests/RateLimiterTest.php` pins the
gated sweep and the explicit prune contract.

Measured locally: the focused Security and kernel rate-limit tests pass, and
the source was re-installed to `src/Modules/Security`. The live site was not
deployed or re-probed, so the effect on the 2 to 11 s stalls is not measured
here.

## Export from commit 00519679

Exported the `resp` profile from commit `00519679` to a temporary directory:
2692 files, marker commit `00519679`, 30 installed slices identical to the
catalogue. Rebuilt `dist/resp` in that export with `make assets` and
`bin/build/build-dist.sh --skip-assets`:

- Top level `config public src storage`, 17M and 1535 files.
- `config/.build-info` carries `COMMIT=0051967` and `VENDOR=absent`.
- `dist/resp` carries the gated rate-limiter sweep (`PRUNE_KEY_MODULUS = 100`),
the `text/javascript` DEFLATE entry and the inline theme stylesheet.
- The build smoke passed and the error log was clean. Did not deploy.

## Follow-up: deployed, stalls persist

After the site owner uploaded `dist/resp` to responsive.sk on 2026-12-27,
live checks read:

- `/` answers 200 with gzip 13 881 bytes and no `X-Cache`; the built JS
`boson-Gde3UEXm.js` answers 200 as `text/javascript`, gzip 8 412 bytes.
- 20 calls to `/`: 18 took 0.23 to 0.28 s, two took 2.312 s and 2.320 s.
- A 14-path series: `/favicon.svg` 0.09 to 0.10 s, `/blog` 0.64 s, `/en`
0.24 s, `/en/blog` 0.52 s, `/health` 0.15 to 0.16 s, a 404 0.20 to 0.21 s,
while one `/` took 11.044 s and another answered the host 503 page.

So the per-request expired-row DELETE was not the cause of the stalls: they
still hit PHP-only paths while static files stay fast. The page cache is still
off on the live site (no `X-Cache`). The remaining lever is the host PHP layer
or an edge cache for HTML.

## Still open

- Production still needs `PAGE_CACHE=true` and `PAGE_CACHE_TTL=3600` in the
  site root `.env`, which the deploy keeps, then
  `bin/build/warm-page-cache.sh https://responsive.sk`. A cache hit cuts the
  render from 0.22 s to about 0.07 s, but it still boots PHP, so this helps
  the normal path and not the 2 to 11 s stalls. Verify with `X-Cache: HIT`.
- The host returned sporadic 503 error pages and PHP-only 2 to 11 s stalls on
  2026-12-27 while static files stayed around 0.1 s; `/health` is healthy when
  reached, so the cause sits in the hosting PHP layer. Raise it with the
  provider with these numbers. If the live `.env` uses SQLite, every anonymous
  request still writes one `rate_limits` upsert row, so a slow host disk can
  also block that write; the per-request expired-row DELETE is now gone. Check
  `DB_DRIVER` and `storage/logs/php-error.log` for WAL or lock messages.
- PageSpeed Insights could not be re-run from here: the public API answered
  quota exceeded on 2026-12-27. The browser cache of CSS across navigations is
  still given up in exchange for the inline first paint.
