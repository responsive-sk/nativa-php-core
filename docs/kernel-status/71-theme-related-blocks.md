# Boot 106: related articles in each theme's listing idiom

Boot 105 rendered the related block as the Boson blog card on every theme.
This round gives the markup back to the active theme: `ThemeModule` declares
`relatedArticles()`, each working theme renders its own blog listing idiom,
and a theme that returns `null` lets the Blog provider keep the neutral
`.blog-related` card grid.

## What changed

- `src/Modules/Core/Domain/Contracts/ThemeModule.php`: new
  `relatedArticles(array $articles, string $heading, string $moreLabel, string $locale): ?string`
  contract. `KernelFallbackTheme`, `KernelTheme` and `BosonTheme` return
  `null`, so Boson keeps the neutral card fallback already measured in
  Boot 105.
- `modules/Blog/Interfaces/HTTP/BlogRelatedLayoutSlot.php`: calls
  `ThemeKernel::for($context->theme)->relatedArticles(...)` with the related
  list, resolved heading, read label and active locale. A non-null answer is
  returned as is; a null answer runs the existing fallback card renderer and
  inlines `related.css`.
- Theme renderers:
  - Jednotka: `je-unit je-blog-index` header plus `grid()`, reusing the blog
    index `st-blog-index__card` grid.
  - Erik: `er-section` with `er-section__title` and `er-list` links.
  - Griffe: `gr-cases` with `gr-section__title` and `gr-list` links. The blog
    index and author profile now use the same list too; the dead `caseCards`
    helper and its `gr-case` markup were removed.
  - Iskra: `is-section` via `listing()`, the dated `is-list` rows.
  - Mono: `mo-features-section` with `mo-card-grid--cols-3` and text-only
    `mo-card` cards.
  - Nativa: `na-section` with `na-grid` and `na-card` cards.
  - Ohniva: `oh-panel` with `oh-card` rows, the blog listing's panel and
    card shape.
- The locale-aware helpers now accept the active locale in Erik `links()`,
  Griffe `links()`, Iskra `listing()`, Mono `cards()` and `cardSection()`,
  and Nativa `cardsFor()`. Related links follow the active locale prefix.
- Ohniva article fixes found while measuring: `toc()` now carries
  `aria-label="On this page"`, so `FrontendLayout::readerLayout()` leaves the
  theme's own TOC and layout alone instead of wrapping it in a second reader
  grid; the meta wrapper is a `div` instead of a `p`, so
  `.oh-stage p img { width: 570px }` no longer stretches the 20 px author
  avatar. No CSS or built bundle changed.
- Tests: each of the seven implementing theme tests gained
  `relatedArticlesUseTheBlogListingsIdiom()`. It asserts the listing classes,
  the heading, the `/en/blog/alpha` link and the empty-list `null` answer.
- `openspec/specs/blog/spec.md`: the related-articles requirement now states
  that the active theme owns the markup and that `null` selects the fallback
  grid; the first scenario names the fallback theme.
- The changed modules were reinstalled with `module:reinstall`; Ohniva was
  reinstalled again after the TOC and meta edits.

## Measured shape

Playwright Chromium read a temporary copy of `config.db` with the tested
theme selected, at 390 and 1280 px, on `/blog/nativa-php-core` (the related
block) and `/blog` (the listing).

| theme | related markup | related items | covers | listing match |
|---|---|---|---|---|
| Boson | `.blog-related` fallback | 3 cards | 3 | `.bo-card`: 383.7 x 667.7, padding 42.5 px at 1280; same card |
| Jednotka | `je-blog-index` + `st-blog-index__card` | 3 cards | 3 | non-lead card 306.7 px wide, padding 16px 16px 28px 0, 17 px text; lead listing card spans 2 columns |
| Erik | `er-section` + `er-list` | 1 list, 3 links | 0 | same list padding 0 0 0 40px, 16 px text |
| Griffe | `gr-cases` + `gr-list` | 1 list, 3 links | 0 | same grid list, 24 px left padding, 17 px text; listing now uses the list too |
| Iskra | `is-section` + `is-list` | 1 list, 3 dated rows | 0 | same list, 16 px text |
| Mono | `mo-features-section` + `mo-card-grid--cols-3` | 3 cards | 0 | same `.mo-card`, white, 12 px radius, 16 px text |
| Nativa | `na-section` + `na-grid` + `na-card` | 3 cards | 3 | same card colour and 28 px padding, 16 px text; first listing card is the two-column lead |
| Ohniva | `oh-panel` + `oh-card` | 3 cards | 3 | same panel and card, background rgb(47, 51, 54); article column 920 px, listing column 600 px beside its rail |

- All eight themes read `documentElement.scrollWidth === clientWidth` at both
  390 and 1280 px. Before the Ohniva fix the article page read 1438 px because
  the author avatar stretched to 570 px; it now reads 1280 px.
- Ohniva after the TOC marker: no `[data-docs-reader]` wrapper, article and
  TOC are 920 px wide, and the avatar is 20 x 20 px.
- Related block screenshots at 390 and 1280 px were reviewed for all eight
  themes, plus the first Ohniva article panel. No clipped card or list content
  was seen.

## Verification

- Focused PHPUnit over `BlogRelatedLayoutSlotTest`, the seven changed theme
  tests, `ScenarioTestBindingContractTest`, `NameOwnershipContractTest` and
  `ThemeClassOwnershipTest`: 180 tests, 1498 assertions, 1 skipped, OK.
- `composer test`: 2448 tests, 16460 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit` and `git diff --check`: each exit 0.

## What the round did not close

- Griffe's `gr-section__title` stays white on white on both its blog listing
  and the related block: the frozen bundle's global heading rule reads
  `--color-text`, which resolves to `rgba(255, 255, 255, 0.9)` from the docs
  stylesheet. The round kept listing parity and did not touch the bundle.
- Only `/blog/nativa-php-core` and `/blog` were measured in the browser; an
  English article page and the home surfaces were not. The theme tests prove
  the English related links.
- A custom theme outside the eight shipped themes keeps the neutral fallback
  until it implements `relatedArticles()`.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make dependency-audit`, `make core-export-check` and
  `make resp-export-check` were not run for this round.
