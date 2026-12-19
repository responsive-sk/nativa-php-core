# Boot 101: the landing uses its compare and split bands

Boot 98 shipped ten Boson bands, but the home pages used eight of them.
The `compare` and `split` kinds stayed unused because the landing had no
comparison or split content.
Both home pages now place a compare band after the accordion and a split band
before the principles, in both locales.

## What changed

- `storage/pages/home.md` and `storage/pages/en/home.md`: a `compare` band
  (`Prečo my` / `Why us`) with four rows on ownership, price changes, preview
  before launch and what follows after launch, and a `split` band
  (`Čo máte v ruke` / `What you hold`) with one text, a contact link and four
  notes on code ownership, boundaries, previews and measurement.
  Both sit between the accordion and the principles, the order the theme's
  own default landing uses.
- `tests/Content/LandingSentenceFloorTest.php`: the prose extraction now reads
  the split band's left text and note texts as well. The compare band is a
  table of short phrases and headings, so its cells are not measured; the
  docblock and the reading-measure delta spec say so.
- No theme or module code changed, so no slice needed a re-install.

## Measured shape

- `php -S 127.0.0.1:8137 -t public bin/dev/dev-server-router.php` returned 200
  for `/` with 67 812 B and for `/en/` with 67 708 B.
  Both documents carry one `bo-compare` section with a header and four data
  rows, and one `bo-split` section with four notes.
  The Slovak titles `Menej krokov, jasnejšie hranice` and
  `Počas stavby aj po nasadení` render as the two band headings.
- `storage/pages/home.md` grew from 2 297 to 3 331 B (+1 034) and
  `storage/pages/en/home.md` from 2 180 to 3 182 B (+1 002).
- Sentence floor: 22 sentences per locale.
  Slovak runs 9 to 18 words with a median of 11; English runs 8 to 21 words
  with a median of 14.

## Verification

- Focused `vendor/bin/phpunit` over `LandingSentenceFloorTest`,
  `BosonBlockTest` and `PagesHomepageSurfaceTest`: 28 tests, 285 assertions,
  OK.
- `composer test`: 2436 tests, 16380 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit`, `make dependency-audit`: each exit 0.
- `openspec validate mobile-reading-measure --strict`: valid, exit 0.
- `git diff --check`: clean.

## What the round did not close

- The two bands were not looked at in a browser at 390 or 1280 px; only the
  HTTP response and its markup were checked.
- The new copy is site content, and the sentence floor guards length and
  median rather than tone.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
