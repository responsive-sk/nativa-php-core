# Boot 102: the first real layout slot consumer

Boot 61 added the four layout slots and pinned that the shell places a
provider, but no module filled a slot. The Blog module now fills the
article's `content-after` slot with up to three related articles, which also
gives the existing `BlogArticleHelper::related()` its first caller.

## What changed

- `modules/Blog/Interfaces/HTTP/BlogRelatedLayoutSlot.php`: a provider
  discovered by the registry's file scan, attributed to the `content-after`
  slot on the article surface under `/blog` at priority 50. It reads the
  active locale the article action set, finds the current article by slug,
  asks `BlogArticleHelper::related()` for articles sharing a tag, and renders
  the block or returns an empty string. Its own sheet
  `modules/Blog/Interfaces/HTTP/assets/styles/related.css` is inlined with
  the CSP nonce placeholder, and the markup uses inherited colour and a
  neutral top rule, so no theme carries a rule for it.
- `modules/Locales/Infrastructure/Persistence/SeedData.php`: one seed row for
  the heading, `blog.related_title` in Slovak and English. A tree whose
  locales database predates the row still renders through the provider's
  locale-aware default.
- `modules/Blog/tests/BlogRelatedLayoutSlotTest.php`: three tests over
  temporary databases and five temporary article files. They pin the block
  after the body and before the close of main, the locale-aware links, the
  date order, the absence of the current and unrelated articles, the absence
  of the block and its sheet on an article with no shared tag, and the
  absence of the block on a listing.
- `openspec/specs/blog/spec.md`: one requirement and three pinned scenarios
  for the consumer.
- `docs/modules.md`: the layout slots section names the Blog provider as the
  first real consumer.
- The `Blog` and `Locales` slices were reinstalled from their catalogue
  entries.

## Measured shape

- `php -S 127.0.0.1:8137 -t public bin/dev/dev-server-router.php` returned
  200 for `/blog/nativa-php-core` with 70 776 B and one `blog-related`
  section holding three links in date order, with the Slovak heading
  `Súvisiace články` and one inlined `.blog-related` rule set.
- The same server returned 200 for `/en/blog/flow-and-adr-mindset` with
  58 760 B and no related block. The only other published English article is
  members-only, so an anonymous reader shares no visible tag with it.
- `/blog` and `/en/blog` returned 200 with no related block.
- Focused PHPUnit over the new test, `LayoutSlotTest`,
  `ScenarioTestBindingContractTest`, `NameOwnershipContractTest`,
  `EmDashContractTest`, `NoCssJsInPhpTest` and `ArticleImageTest`:
  37 tests, 121 assertions, OK.
- `composer test`: 2439 tests, 16402 assertions, 19 skipped, OK.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit`, `make dependency-audit`: each exit 0.
- `git diff --check`: clean.

## What the round did not close

- The block was not looked at in a browser at 390 or 1280 px; only the HTTP
  response and its markup were checked.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
- The new seed row reaches an existing locales database only after the
  migrator seeds missing keys; until then the provider falls back to its own
  locale-aware heading.
