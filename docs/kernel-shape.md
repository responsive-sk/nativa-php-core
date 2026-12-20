# Kernel shape > the inventory

Measured: 2026-10-15 · Baseline: **338 192 B / 79 files** (10 interface / 67 concrete, Core)

Every `.php` file under `src/Modules/Core`, classified. This is the table the
implementation plan, `make kernel-size` and `tests/Architecture/KernelShapeTest`
all read from — one source, so the three cannot drift into different stories.

Reproduce any row with `make kernel-size` for the totals; the per-file numbers
are `stat -c%s` plus one grep per file, which is why they are written down here
rather than recomputed on every read.

**The `Bucket` column is the approval record `KernelShapeTest` points at.**
A concrete file that is not `contract`, `runtime`, `tooling` or `dead` — or that
is not in the table at all — has no business being in `src/Modules/Core`: the
test fails with the path, the layer and this file's name until the row is
written and `ALLOW_LIST` carries the path.

## Buckets

| Bucket | Means | Count | Bytes |
|---|---|---:|---:|
| `contract` | An interface, a discovery attribute, or a Domain value object — what modules program against. Carries no behaviour the kernel executes. | 20 | 21 878 |
| `runtime` | A concrete class the kernel runs: boot, dispatch, render, cache, middleware. Includes the published surface modules import. | 51 | 269 996 |
| `tooling` | Module management — imported by `bin/nativa` and tests, never by a request. Leaves `Modules\Core` in Phase 4. | 3 | 26 167 |
| `dead` | Proven unreferenced: no `new`, no `::`, no import anywhere. Deleted in Phase 3. | 3 | 8 682 |
| **Total** | | **77** | **326 723** |

`src/Modules/Database` adds 2 concrete files (11 469 B) to reach the 79-file
baseline; it ships no interfaces and no buckets — it is all runtime.

## What the table says

- **27 of 77 files have `Importers = 0`** — nothing outside Core names them.
  They are the pool the refactor draws from. All three `dead` files sit inside
  it; none of the `tooling` three do — `bin/nativa` and three tests import them,
  which is exactly why they move rather than go.
- **The published surface is 39 edges.** `use Modules\Core\…` in the committed
  catalogue (`modules/`), counted as distinct statements. `Importers` counts
  *files* across catalogue, themes, tests, `bin/`, `public/`, `config` and
  `src/init.php`, and matches any qualified mention rather than only `use`
  lines — which is why `Request` reads 71 rather than 68. It is the wider,
  more pessimistic number on purpose: an FQCN that moves breaks a qualified
  mention just as hard as an import.
- **`Importers` counts `bin/nativa`, which has no `.php` extension.** It is a PHP
  program with five kernel `use` statements, and a `--include='*.php'` filter
  drops it silently: that filter is what produced the "30 files" figure the plan
  was first written with. Counting it drops the total to 27 and moves
  `ModuleCatalog`, `ModuleManifest` and `DatabaseMigrator` out of the
  unreferenced pool — they are not unreferenced, they are consumed by the module
  tool.
- **`.phtml` templates are not importers.** They mention kernel classes as
  fully-qualified calls (`ViewRenderer::…`), never as `use` statements — zero
  templates carry one. They are excluded on that basis, not on file extension.
- **`Importers` excludes installed slices** under `src/Modules/<Name>`: they are
  gitignored operator state, so counting them would double every catalogue edge.
  They break all the same when an FQCN moves — that is why Constraint 3 of the
  plan forbids moving published names.
- **`src/composition.php` is not in this table, and that is deliberate.**
  It is kernel-owned (`wire_module_handlers()`, the one place the module
  pairings are declared — `src/http.php` and `bin/nativa` both call it) but it
  lives in `src/`, not in `src/Modules/Core`, and it declares **no class**, so
  it has no `Bucket` to be approved into and `KernelShapeTest` cannot see it.
  This inventory measures `Core` + `Database`; a file outside those trees needs
  a row somewhere else or it is in none. Recorded here so the gap is a
  decision on the page rather than an omission somebody re-discovers. If the
  measurement is ever widened to `src/`, this is the first row.
- **`DiscoveryCache` is `runtime`, not `tooling`.** `src/http.php` boots with
  it, unlike the three `tooling` classes only `bin/nativa` calls. This settles open
  question 2 of the plan.
- **Every `dead` row was verified by grep, not inferred**: `ServiceContainer` and
  `EventDispatcher` reference only each other; `AuthProviderRegistry` is named
  only by a docblock in `AsAuthProvider.php` and by prose in
  `docs/kernel-status.md`.

## Movement

The baseline above does not move — a baseline that tracks the tree measures
nothing. The after-state is appended as dated rows instead, and the Inventory
table keeps its baseline rows even where the tree no longer holds the file:
five rows are deleted code and three moved to `src/Modules/Tooling`, which is
exactly the movement the table exists to record.

| Date | Total | Delta vs baseline | Note |
|---|---:|---:|---|
| 2026-10-15 | 338 192 B / 79 files | — | Baseline, before the refactor |
| 2026-10-15 | 301 231 B / 71 files | −36 961 B | After Phases 3-4: 11 793 B deleted outright (3 dead + 2 dead-CLI files) and 26 167 B relocated to `Modules\Tooling` — the slice keeps those 26 KB, so only the `Core` figure drops. Offset by +999 B of comment and docblock edits the same phases made (`Router::mayDeclareRoute()`, `AsAuthProvider`, `RateLimitMiddleware`). Core types: 10 interface / **59 concrete** (was 67). Source: `make kernel-size`, 2026-10-15. |
| 2026-10-16 | 317 447 B / 72 files | −20 745 B | After the auth-provider discovery round (`#[AsAuthProvider]` gets a reader again): `Application/Services/AuthProviderRegistry.php` is **resurrected at its former path** — 9 948 B, bucket `runtime`, importers **5** (`public/index.php`, `tests/Boot/KernelOnlyBootTest.php`, `tests/Discovery/AuthProviderRegistryTest.php`, `modules/Users/tests/AdminAccessControlTest.php`, `modules/Users/Interfaces/HTTP/UsersAuthProvider.php`) — but rebuilt on the CURRENT registry shape, not on its old body: declaration-start `resolveFqcn()` (the deleted copy resolved a type named `says` out of a docblock sentence, Boot 23) and `PreferenceVote::select()` for same-priority contention. **The baseline Inventory row for that path stays exactly as it is** (`dead`, 5366 B): the baseline does not move, and a resurrection is movement, so THIS row is its record — not an edit to the row above. Deleted on the module side instead: `modules/Users/Interfaces/HTTP/AuthWiring.php` (the explicit wiring helper, one `class_exists` and two lines) and the provider's move `Domain` → `Interfaces/HTTP` so the registry's published file-name glob finds it, which also inverts a `Domain → Interfaces\HTTP` import. Core types: 10 interface / **60 concrete** (59 → 60 is the one-line `MAX_APPROVED` raise the shape test makes visible in review). The rest of the delta is the audit rounds' two Core files (`Request.php`, `CsrfMiddleware.php`). Source: `make kernel-size`, 2026-10-16. |
| 2026-10-15 | 302 089 B / 71 files | −36 103 B | After the `/mark` access-control fix (plan fix-mark-access-control): `RateLimitMiddleware.php` 5853 → **7118 B** — `blockedResponse()` lost the contract type-hint that fatalled every structurally-valid limiter with a TypeError on the first refused request (500 instead of 429) and every 429 branch gained `Retry-After`; `Contracts/RateLimiter.php` net unchanged (docblock edit reverted with the `implements` it justified). Importers moved with the new edges, all in the catalogue/composition root: `AuthMiddleware` 0 → **1** (`modules/Users/Interfaces/HTTP/AuthWiring.php`), `RateLimitMiddleware` 0 → **2** (`public/index.php`, `modules/Security/tests/RateLimitMiddlewareTest.php`), `AuthProvider`, `AuthIdentity`, `AsAuthProvider` 0 → **1** each (all `modules/Users/Domain/UsersAuthProvider.php`). Inventory rows stay at their baseline values on purpose (see above); reproduce live numbers with `stat -c%s`. Core types unchanged: 10 interface / 59 concrete. Source: `make kernel-size`, 2026-10-15. |
| 2026-10-23 | 398 193 B / 80 files | +60 001 B | After the boolean-result round (`docs/boolean-vocabulary.md`): `Domain/SubmitResult.php` (3515 B) is added, bucket `contract` — the `ok`/`errors` answer four services used to spell as an array, with "`ok` ⇒ no errors" moved into its constructors, and importers **4** (`CommentsService`, `MediaFolderService`, `MediaFolderDeleteAction`, `PasswordResetService`). The second new file is `Domain/Contracts/Mailer.php` (1895 B, `contract`), which landed with the operator-notification round after the row above was measured — it is recorded here rather than by editing that row. `DocsCatalog` grew 95 B for the new guide entry. `MAX_APPROVED` 64 → 65 together with the one Inventory row. Source: `make kernel-size`, 2026-10-23. |
| 2026-10-23 | 392 690 B / 78 files | +54 498 B | After the per-theme settings contract (plan feature-theme-settings-nav-icon): `Domain/ThemeSetting.php` (3220 B) and `Domain/ThemeSettingValues.php` (5021 B) are added, both bucket `contract` — a declared field, and the storage-prefix/validation rule the admin form, the save path and the renderer share. The port `ShellContextProvider` gained `themeSettings()` (interface, free shape) and `ShellContext::from()` gained an optional `themeSettings` map, so no existing theme fixture moved. `MAX_APPROVED` 62 → 64 together with the two Inventory rows; the raise is this round and nothing else. Source: `make kernel-size`, 2026-10-23. |
| 2026-11-09 | 397 311 B / 78 files | +59 119 B | After the Docs module extraction (plan slim-nativa-core-round3): `DocsCatalog` (16 152 B), `DocsSearchService` (7 526 B), `DocsIndexAction` (12 250 B) and `DocsPageAction` (6 026 B) moved to `modules/Docs`, so the kernel no longer owns a route or a publication boundary it does not serve. `MAX_APPROVED` 67 → 63 together with the four rows leaving the allow-list. The Markdown renderer, the reader layout and `DocsPageTheme` stay: Blog, Pages and every theme use them. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 378 460 B / 73 files | +40 268 B | After the shared-surface round (plan slim-nativa-core-round4, phases 1–3): `LocalStorageProvider` (8 309 B) moved to `Uploads`, while `NavBadgeContract` (2 374 B), `AsNavBadge` (864 B) and `NavBadgeRegistry` (5 490 B) moved to `Navigation`. `Mailer` (1 895 B) moved to `Users`, its only consumer. Core types: 10 interface / **61 concrete**; `MAX_APPROVED` 63 → 60 with the three concrete allow-list rows removed. The kernel keeps `Markdown` for the next phase, and no kernel file imports any of the new modules. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 346 540 B / 68 files | +8 348 B | After the Markdown phase (`slim-nativa-core-round4`): `MarkdownRenderer` (20 202 B), `MarkdownBlockContext` (3 939 B), `MarkdownBlockInterface` (1 247 B), `MarkdownBlockRegistry` (5 817 B) and `AsMarkdownBlock` (715 B) moved to `modules/Markdown`. Jednotka takes the slug from the module owner through `nativa-themes`. Core types: 9 interface / **57 concrete**; `MAX_APPROVED` 60 → 56 with the four concrete rows leaving the allow-list. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 298 995 B / 61 files | -25 797 B | After the PageCache phase (`slim-nativa-core-round6`): `PageCacheService` (10 512 B), `CacheInvalidator` (1 306 B) and `PageCacheMiddleware` (1 624 B) moved to `modules/PageCache`. The kernel keeps only `Domain/Contracts/PageCacheReader.php`, the read port `RateLimitMiddleware` uses for its 429 fallback. Core types: 9 interface / **50 concrete**; `MAX_APPROVED` 52 -> 49 with the three concrete rows leaving the allow-list. Tooling keeps its own base-relative cache path because it ships without the module. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 294 208 B / 61 files | -4 787 B | After the structured-data ownership round (`slim-nativa-core-round7`): the article, listing, category and author JSON-LD builders moved to `modules/Blog/Application/Services/StructuredDataService.php`, because Blog is their only consumer. The kernel keeps `WebsiteStructuredData` (2 095 B) for the home's own Organization + WebSite block, which Pages also shows. Core types stay 9 interface / **50 concrete**, and `MAX_APPROVED` stays 49: one runtime file replaced another. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 288 590 B / 59 files | -5 618 B | After the ContentLocale phase (`slim-nativa-core-round8`): `ContentLocaleMapper` (4 366 B) and `ContentServices` (1 551 B) moved to `modules/ContentLocale`. Every content module and theme now calls `ContentLocaleServices::mapper()`; the kernel home and sitemap read the shell port directly, so no kernel file imports the module. Core types: 9 interface / **48 concrete**; `MAX_APPROVED` 49 -> 48. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 266 093 B / 53 files | -22 497 B | After the Themes-namespace phase (`slim-nativa-core-round9`): `ThemeResolver` (2 953 B), `ThemeRegistry` (7 813 B), `ThemeKernel` (1 798 B), `ThemePreference` (1 523 B), `ThemeSetting` (3 207 B) and `ThemeSettingValues` (4 981 B) moved from `src/Modules/Core` to the kernel-owned `src/Themes` namespace. The theme contract (`ThemeModule`, `ThemeSettings`, `KernelFallbackTheme`) already lived there; the runtime and its three value objects were the only theme code left in the Core module, where every module that ships a theme had to import it. No module or theme API was narrowed: the classes keep their names, only the namespace and the owning directory change. Core types: 9 interface / **42 concrete**; `MAX_APPROVED` 48 -> 42. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 249 691 B / 48 files | -16 402 B | After the View phase (`slim-nativa-core-round10`): `ViewRenderer` (2 040 B), `Paths` (2 198 B), `InlineCss` (4 233 B) and `InlineJs` (1 346 B) moved to the new kernel-owned `src/View` namespace, and `AssetManager` (6 275 B) moved to `src/Themes` beside the theme contract it reads. Templates, layouts and theme modules still render through them; none of the five is an HTTP kernel member. `composer.json`, `phpstan.neon`, `mago.toml` and `NameOwnershipContractTest` gained the new root. Core types: 9 interface / **37 concrete**; `MAX_APPROVED` 42 -> 37. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 324 792 B / 63 files | -13 400 B | After the Auth phase (`slim-nativa-core-round5`): `AuthProviderRegistry` (9 986 B), `AuthMiddleware` (6 442 B), `AuthProvider` (3 280 B), `AsAuthProvider` (1 051 B) and `AuthIdentity` (989 B) moved to `modules/Auth`. The kernel keeps `AdminUnavailableMiddleware` and `MarkRoutePolicy`: without the module the admin prefix is 404, never an unguarded 200. Core types: 8 interface / **53 concrete**; `MAX_APPROVED` 56 -> 52 with the four concrete rows leaving the allow-list. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 209 629 B / 47 files | -128 563 B | After the public-shell phase (`slim-nativa-core-round11`): `FrontendLayout` (39 623 B) moved from `Core` to the kernel-owned `Themes` namespace, with the nine critical CSS sheets and two inline scripts it reads (27 398 B) following it to `src/Themes/assets/`. Every public action, content module and theme now imports `Themes\FrontendLayout`; the class and method names are unchanged, and no autoload root was added because `Themes` already ships. `KernelShapeTest` lost the layout's allow-list row; `bin/build/kernel-divergence.txt` records the old Core file and the ten upstream assets as `DROPPED`. Core types: 9 interface / **36 concrete**; `MAX_APPROVED` 37 → 36. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 173 675 B / 41 files | -164 517 B | After the shell-port phase (`slim-nativa-core-round12`): `ShellContextProviderRegistry` (14 837 B), `ShellContextProvider` (5 534 B), `PageContext` (10 998 B), `ShellContext` (2 677 B), `ShellNavItem` (1 048 B) and `AsShellContextProvider` (808 B) moved from `Core` to the new kernel-owned `Shell` namespace. Modules still answer through the port; Core keeps the HTTP kernel and the admin boundary. `composer.json`, `src/init.php`, PHPStan, PHP CS Fixer, `mago.toml` and `NameOwnershipContractTest` gained the new root. Core types: 8 interface / **31 concrete**; `MAX_APPROVED` 36 → 31. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 170 284 B / 40 files | -167 908 B | After the Docs-module phase (`slim-nativa-core-round13`): `LlmsTxtAction` (3 589 B) moved to `modules/Docs/Interfaces/HTTP/Actions`, because `/llms.txt` is documentation discovery and a kernel-only tree serves no `/docs`. `RobotsAction` grew by 198 B to ask the router whether `/llms.txt` exists before advertising it. Core types: 8 interface / **30 concrete**; `MAX_APPROVED` 31 → 30. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 155 832 B / 38 files | -182 360 B | After the Discovery phase (`slim-nativa-core-round14`): `DiscoveryCache` (12 567 B) and `PreferenceVote` (1 885 B) moved from `Modules\Core\Application\Services` to the kernel-owned `Discovery` namespace. The scan cache and the provider contention rule are how the kernel discovers and arbitrates answers, not HTTP dispatch members, and neither imports a module. The Auth catalogue file now imports `Discovery\PreferenceVote` and was reinstalled. Core types: 8 interface / **28 concrete**; `MAX_APPROVED` 30 -> 28. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-09 | 154 346 B / 37 files | -1 486 B | After the SEO data-boundary round (Boot 61): `WebsiteStructuredData` (2 095 B) moved from `Core/Application/Services` to the kernel-owned `src/Seo` root, and `SitemapAction` grew by 639 B as it became the consumer of `Seo\SitemapContributor` instead of a kernel-side module enumeration. Blog and Pages now contribute their published rows; `Settings` supplies `siteDescription` through the shell port and `FrontendLayout` resolves it before its literal fallback. Core types: 8 interface / **27 concrete**; `MAX_APPROVED` 28 -> 27. Source: `make kernel-size`, 2026-11-09. |
| 2026-11-10 | 184 616 B / 47 files | -153 576 B | After the read/write connection contract: nine files in `Modules\Database` behind a repository-facing `ConnectionInterface` and `StatementInterface` (3 interface, 6 concrete), plus `ReadWriteConnection`, `ReplicaSelector` and `StatementIntent` for routing, and `ReadException` for a replica that failed. The kernel slice is untouched (8 interface / 28 concrete, `MAX_APPROVED` 28): the files are the database layer's own, and `bin/build/kernel-divergence.txt` records all nine as `OWNED`. `Audit` is the pilot module; the other fourteen still take `\PDO`, and the two-stage `StatementHelperContractTest` keeps that split visible. Source: `make kernel-size`, 2026-11-10. |
| 2026-11-10 | 184 903 B / 47 files | -153 289 B | After moving `Users` and `UnitOfWork` onto the connection contract: `Users`' two repositories, `AuthService`, `PasswordResetService`, both metrics, `EnsureOperatorCommand` and its wiring take `ConnectionInterface`, and `UnitOfWork` hands its callback the contract instead of a raw `\PDO`. Its nesting key is now the database name from `ConnectionInterface::name()` rather than the handle, because `connect()` puts a decorator in front of the handle; `PdoConnection::pdo()` went with the last consumer that wanted it. `StatementHelperContractTest` pins `CONTRACT_MODULES = ['Audit', 'Users']`; the remaining thirteen modules still take `\PDO`. `UnitOfWork` is recorded in `bin/build/kernel-divergence.txt` as `DIVERGED` from upstream. Core types unchanged (8 interface / 28 concrete, `MAX_APPROVED` 28); Database 3 interface / 8 concrete. Source: `make kernel-size`, 2026-11-10. |
| 2026-11-11 | 203 318 B / 50 files | -134 874 B | The retry, moved into the contract where it belongs: `ConnectionInterface::transaction($callback, $attempts, $backoff)` runs the transaction again on a `TransactionConflictException` (SQLSTATE 40001/40P01, MySQL 1213, SQLite `database is locked`), and `TransactionRetry` (5 891 B) is the policy while `UnitOfWork` hands it the outermost scope and keeps savepoints for the nested ones. Two types, no interface: Database reads 3 interface / 11 concrete. Core unchanged at 8 interface / 28 concrete, `MAX_APPROVED` 28. Source: `make kernel-size`, 2026-11-11. |
| 2026-11-11 | 189 778 B / 48 files | -148 414 B | After the failover addendum: a comparison against Marko's `ReadWriteConnection` showed that the failover guarded only `query()`, which is 52 of the 434 read call sites on this tree (`Statement::prepare` is 382), because a prepared read had its replica chosen before `execute()` could fail. `FailoverStatement` (3 899 B) defers the choice to `execute()` and replays the bindings on the retry, and `reset()` replaced `resetSticky()` so it rolls back a transaction a queue job left open before it drops the flags. No call site moved and no type changed. Core types unchanged (8 interface / 28 concrete, `MAX_APPROVED` 28); Database 3 interface / 9 concrete. Source: `make kernel-size`, 2026-11-11. |
| 2026-11-10 | 185 219 B / 47 files | -152 973 B | The series' last measure, taken after the `execute()` fix: `PdoStatement` grew 316 B when `execute()` without arguments stopped forwarding an empty binding list, because to PDO an argument means "bind exactly these" and `AuditLogRepository::recent()` binds its LIMIT with `bindValue()`. The suite never executed a bound-value statement through the wrapper, so the drop passed every gate and `/mark/audit` answered 500 until the admin smoke run; the bytes are the guard and the test that pins both call shapes. No type moved. Core types unchanged (8 interface / 28 concrete, `MAX_APPROVED` 28); Database 3 interface / 8 concrete. Source: `make kernel-size`, 2026-11-10. |
| 2026-11-27 | 495 767 B / 100 files | +157 575 B | After the kernel-roots round (`kernel-roots-in-core`): the five kernel-owned roots `Discovery`, `Seo`, `Shell`, `Themes` and `View` were folded back into `Modules\Core`, 36 files in all, because `README.md` declares that everything outside the kernel is a module and `src/` is now only `Modules` plus the three entry files. The pre-round-9 paths were restored where this table records them (21 target rows already existed); 15 files created after those rounds gained rows here, and the 9 concrete ones joined `ALLOW_LIST`. `MAX_APPROVED` 27 -> **56** with the 29 concrete files: 28 original approvals plus one row the list had room for, now used. `ThemeRegistry` skips `Modules\Core` so the moved `KernelFallbackTheme` stays the fallback instead of becoming a discovered theme named `kernel`, and the ten critical sheets plus three scripts moved from `src/Themes/assets` to `Modules/Core/Interfaces/HTTP/assets`. Core types: 15 interface / **57 concrete** (the counter sees one more concrete than the allow-list approves; `KernelShapeTest` finds 56). Source: `make kernel-size`, 2026-11-27. |
| 2026-12-02 | 503 150 B / 102 files | +164 958 B | After agent discovery: `DiscoveryManifestAction.php` (2 241 B) is added, bucket `runtime`, importers **2** (`FrontendLayout` and `RobotsAction`); `Domain/DiscoverySpec.php` (411 B) is an enum and needs no approval. The action serves `/.well-known/ard.json` and its predecessor, the shell carries `rel="ard"`, robots carries `Agentmap`, and the Boson search forms carry WebMCP annotations. Core types: 15 interface / **59 concrete**; `MAX_APPROVED` 56 -> 57. Source: `make kernel-size`, 2026-12-02. |
| 2026-12-03 | 511 041 B / 106 files | +172 849 B | After the homepage-section port: `HomepageSectionRegistry` (5 493 B) is a `runtime` row and `AsHomepageSection` (723 B) is a `contract` row, with `Domain/Contracts/HomepageSection.php` (882 B) the free interface between them. The landing asks the registry for `hero` and keeps its own band when the answer is null, empty or throws, so a module can fill one band of `/` without owning the page. Core types: 16 interface / **62 concrete**; `MAX_APPROVED` 58 -> 60. Source: `make kernel-size`, 2026-12-03. |
| 2026-12-02 | 503 922 B / 103 files | +165 730 B | After the WebMCP follow-up: `Domain/AgentSearchTool.php` (772 B) is added, bucket `runtime`, no kernel importer; its six readers are themes, which may import the kernel. It owns the tool name, the description and the parameter description the search forms declare, so Boson keeps only its mobile name and the other five catalogue themes read the same vocabulary. Core types: 15 interface / **60 concrete**; `MAX_APPROVED` 57 -> 58. Source: `make kernel-size`, 2026-12-02. |
| 2026-12-10 | 541 692 B / 113 files | +203 500 B | After the glossary surface: `Domain/Slug.php` (3 695 B) is added, bucket `contract`. It owns the diacritics fold and the URL segment, which three surfaces need and two of them cannot read from a module: the blog's taxonomy links, the themes' tag cloud and the site homepage's stack list. `MarkdownRenderer::slugify()` delegates to it and its folding table moved here rather than being copied, which is the duplicate this file would otherwise record. Importers **8**: `Blog/Application/Services/TaxonomyUrl.php`, `Glossary/Domain/Term.php`, `Glossary/Interfaces/HTTP/Actions/GlossaryTermAction.php`, `Markdown/Application/Services/MarkdownRenderer.php`, `Site/Interfaces/HTTP/SiteHomepageSurface.php` and the Boson, Jednotka and Ohniva themes. `MAX_APPROVED` 64 -> 65 together with the one Inventory row. Source: `make kernel-size`, 2026-12-10. |
| 2026-12-09 | 537 064 B / 112 files | +198 872 B | After the manifest entries: `Domain/DiscoveryEntry.php` (4 056 B) and `Infrastructure/Attributes/AsDiscoveryContributor.php` (638 B) are `contract` rows, `Application/Services/DiscoveryEntryRegistry.php` (2 915 B) and `Application/Services/AttributeContributorScan.php` (6 415 B) are `runtime` rows, and `Domain/Contracts/DiscoveryContributor.php` (704 B) plus `Domain/Contracts/ContributorAttribute.php` (673 B) are free interfaces. The scan is the sitemap registry's walk lifted out, so `/sitemap.xml` and the manifest share one definition of a declaration; `SitemapContributorRegistry` fell 6 397 -> 2 709 B and `AsSitemapContributor` grew 469 -> 557 B for the marker interface it now implements. `DiscoveryManifestAction` grew 2 241 -> 4 226 B because its entries are now built from the request rather than answered empty. Core types: 18 interface / **66 concrete**; `MAX_APPROVED` 60 -> 64 with the four approvals. Source: `make kernel-size`, 2026-12-09. |
| 2026-12-15 | 554 568 B / 118 files | +216 376 B | After the layout-slots round: `src/Modules/Core/Domain/LayoutSlot.php` (814 B) is a backed enum and `src/Modules/Core/Domain/Contracts/LayoutSlotProvider.php` (535 B) is an interface, both free shape. `src/Modules/Core/Application/Services/LayoutSlotRegistry.php` (8310 B) is a `runtime` row, while `src/Modules/Core/Infrastructure/Attributes/AsLayoutSlot.php` (918 B) and `src/Modules/Core/Interfaces/HTTP/LayoutSlotContext.php` (814 B) are `contract` rows. `FrontendLayout` places the four slots around the theme chrome and still returns the same bytes when no provider matches. Core types: 19 interface / 71 concrete; `MAX_APPROVED` 65 -> 68. Source: `make kernel-size`, 2026-12-15. |
| 2026-12-19 | 563 776 B / 120 files | +225 584 B | After the error-context round (Boot 111): `src/Modules/Core/Kernel/Contracts/ContextualError.php` (1076 B) is an interface, free shape, and `src/Modules/Core/Kernel/Contracts/KernelException.php` (1323 B) is a `runtime` row. The kernel's own throws (boot, routing, dispatch, render, migrator discovery) use `KernelException`, which carries a context array and one suggestion; `ErrorPageRenderer::diagnostic()` renders the message, context and suggestion for a debug page and the error log. Core types: 20 interface / 72 concrete; `MAX_APPROVED` 68 -> 69. Source: `make kernel-size`, 2026-12-19. |
| 2026-12-19 | 570 392 B / 120 files | +232 200 B | After the session-handler round (Boot 113): `FileSessionHandler` grew to 4676 B for `SessionUpdateTimestampHandlerInterface`, shared path and ID validation, timestamp-only updates and empty-session skipping; `Response` grew to 5280 B for the cookie list and `Set-Cookie` formatting; `Kernel` grew to 12319 B for attaching or clearing the session cookie. No file or type was added: Core types stay 20 interface / 72 concrete and `MAX_APPROVED` 69. Source: `make kernel-size`, 2026-12-19. |
| 2026-12-19 | 571 383 B / 120 files | +233 191 B | After the session ID creator fix (Boot 115): `FileSessionHandler` grew to 5667 B for `create_sid()`, required in PHP 9.0 and deprecated when missing in PHP 8.4 and newer. No file or type was added: Core types stay 20 interface / 72 concrete and `MAX_APPROVED` 69. Source: `make kernel-size`, 2026-12-19. |
| 2026-12-20 | 572 015 B / 120 files | +233 823 B | After the stale migration marker fix (Boot 116): `Bootstrapper::isMigrated()` now checks the marker against every current migrator and rejects zero-byte databases, so a deployment that keeps the marker no longer skips a module added since. No file or type was added: Core types stay 20 interface / 72 concrete and `MAX_APPROVED` 69. Source: `make kernel-size`, 2026-12-20. |
| 2026-12-20 | 572 411 B / 120 files | +234 219 B | After the review follow-up to Boots 115-116: the `Bootstrapper` docblocks record that the marker check still discovers the current migrators and only skips their DDL, and state the current-migrator and non-empty SQLite database rules; the session handler test adds the 5-bit, 6-bit and out-of-range fallback cases. `Bootstrapper.php` grew 396 B and no file or type was added: Core types stay 20 interface / 72 concrete and `MAX_APPROVED` 69. Source: `make kernel-size`, 2026-12-20. |

## Inventory

| Path | Bytes | Layer | Type | Importers | Bucket |
|---|---:|---|---|---:|---|
| `src/Modules/Core/Application/Events/EventDispatcher.php` | 1069 | Application | concrete | 0 | dead |
| `src/Modules/Core/Application/Services/AssetManager.php` | 6398 | Application | concrete | 5 | runtime |
| `src/Modules/Core/Application/Services/AttributeContributorScan.php` | 6415 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Application/Services/AuthProviderRegistry.php` | 5366 | Application | concrete | 0 | dead |
| `src/Modules/Core/Application/Services/CacheInvalidator.php` | 1306 | Application | concrete | 31 | runtime |
| `src/Modules/Core/Application/Services/ContentLocaleMapper.php` | 4360 | Application | concrete | 0 | runtime |
| `src/Modules/Core/Application/Services/DiscoveryCache.php` | 12570 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Application/Services/DiscoveryEntryRegistry.php` | 2915 | Application | concrete | 3 | runtime |
| `src/Modules/Core/Application/Services/DisposalRegistry.php` | 2295 | Application | concrete | 3 | runtime |
| `src/Modules/Core/Application/Services/DocsCatalog.php` | 15865 | Application | concrete | 0 | runtime |
| `src/Modules/Core/Application/Services/DocsSearchService.php` | 6912 | Application | concrete | 1 | runtime |
| `src/Modules/Core/Application/Services/HomepageSectionRegistry.php` | 5493 | Application | concrete | 4 | runtime |
| `src/Modules/Core/Application/Services/HomepageSurfaceRegistry.php` | 5045 | Application | concrete | 3 | runtime |
| `src/Modules/Core/Application/Services/LayoutSlotRegistry.php` | 8310 | Application | concrete | 4 | runtime |
| `src/Modules/Core/Application/Services/MarkdownRenderer.php` | 17425 | Application | concrete | 12 | runtime |
| `src/Modules/Core/Application/Services/ModuleCatalog.php` | 13453 | Application | concrete | 1 | tooling |
| `src/Modules/Core/Application/Services/ModuleInstaller.php` | 8494 | Application | concrete | 4 | tooling |
| `src/Modules/Core/Application/Services/ModuleManifest.php` | 4220 | Application | concrete | 1 | tooling |
| `src/Modules/Core/Application/Services/PageCacheService.php` | 10512 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Application/Services/PreferenceVote.php` | 1885 | Application | concrete | 1 | runtime |
| `src/Modules/Core/Application/Services/ServiceContainer.php` | 2247 | Application | concrete | 0 | dead |
| `src/Modules/Core/Application/Services/ShellContextProviderRegistry.php` | 11429 | Application | concrete | 6 | runtime |
| `src/Modules/Core/Application/Services/SitemapContributorRegistry.php` | 6397 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Application/Services/View/InlineCss.php` | 4260 | Application | concrete | 6 | runtime |
| `src/Modules/Core/Application/Services/View/InlineJs.php` | 1373 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Application/Services/View/Paths.php` | 1121 | Application | concrete | 0 | runtime |
| `src/Modules/Core/Application/Services/View/ViewRenderer.php` | 2074 | Application | concrete | 16 | runtime |
| `src/Modules/Core/Application/Services/WebsiteStructuredData.php` | 2095 | Application | concrete | 2 | runtime |
| `src/Modules/Core/Domain/AgentSearchTool.php` | 772 | Domain | concrete | 0 | runtime |
| `src/Modules/Core/Domain/AuthIdentity.php` | 989 | Domain | concrete | 0 | contract |
| `src/Modules/Core/Domain/Contracts/AuthPageTheme.php` | 2880 | Domain | interface | 3 | contract |
| `src/Modules/Core/Domain/Contracts/AuthProvider.php` | 3280 | Domain | interface | 0 | contract |
| `src/Modules/Core/Domain/Contracts/ContributorAttribute.php` | 673 | Domain | interface | 3 | contract |
| `src/Modules/Core/Domain/Contracts/DiscoveryContributor.php` | 704 | Domain | interface | 5 | contract |
| `src/Modules/Core/Domain/Contracts/DocsPageTheme.php` | 2705 | Domain | interface | 4 | contract |
| `src/Modules/Core/Domain/Contracts/HomepageSurface.php` | 1345 | Domain | interface | 1 | contract |
| `src/Modules/Core/Domain/Contracts/NavBadgeContract.php` | 2374 | Domain | interface | 1 | contract |
| `src/Modules/Core/Domain/Contracts/RateLimiter.php` | 1042 | Domain | interface | 0 | contract |
| `src/Modules/Core/Domain/Contracts/ShellContextProvider.php` | 2700 | Domain | interface | 3 | contract |
| `src/Modules/Core/Domain/Contracts/SitemapContributor.php` | 569 | Domain | interface | 4 | contract |
| `src/Modules/Core/Domain/Contracts/ThemeModule.php` | 3645 | Domain | interface | 10 | contract |
| `src/Modules/Core/Domain/Contracts/ThemeSettings.php` | 1356 | Domain | interface | 8 | contract |
| `src/Modules/Core/Domain/DiscoveryEntry.php` | 4056 | Domain | concrete | 6 | contract |
| `src/Modules/Core/Domain/Homepage.php` | 1107 | Domain | concrete | 1 | contract |
| `src/Modules/Core/Domain/LocalizedNav.php` | 3127 | Domain | concrete | 1 | contract |
| `src/Modules/Core/Domain/MarkRoutePolicy.php` | 8285 | Domain | concrete | 0 | contract |
| `src/Modules/Core/Domain/PageSurface.php` | 2377 | Domain | concrete | 14 | contract |
| `src/Modules/Core/Domain/Permissions.php` | 2724 | Domain | concrete | 0 | contract |
| `src/Modules/Core/Domain/ShellNavItem.php` | 1048 | Domain | concrete | 9 | contract |
| `src/Modules/Core/Domain/SitemapEntry.php` | 3607 | Domain | concrete | 7 | contract |
| `src/Modules/Core/Domain/Slug.php` | 3695 | Domain | concrete | 8 | contract |
| `src/Modules/Core/Domain/SubmitResult.php` | 3515 | Domain | concrete | 4 | contract |
| `src/Modules/Core/Domain/ThemePreference.php` | 1536 | Domain | concrete | 2 | contract |
| `src/Modules/Core/Domain/ThemeSetting.php` | 3220 | Domain | concrete | 4 | contract |
| `src/Modules/Core/Domain/ThemeSettingValues.php` | 5021 | Domain | concrete | 5 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsAuthProvider.php` | 766 | Infrastructure | concrete | 0 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsDiscoveryContributor.php` | 638 | Infrastructure | concrete | 4 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsHomepageSection.php` | 723 | Infrastructure | concrete | 4 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsHomepageSurface.php` | 508 | Infrastructure | concrete | 2 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsLayoutSlot.php` | 918 | Infrastructure | concrete | 4 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsMarkdownBlock.php` | 715 | Infrastructure | concrete | 0 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsMiddleware.php` | 602 | Infrastructure | concrete | 0 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsMigrator.php` | 567 | Infrastructure | concrete | 10 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsNavBadge.php` | 864 | Infrastructure | concrete | 1 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsShellContextProvider.php` | 808 | Infrastructure | concrete | 3 | contract |
| `src/Modules/Core/Infrastructure/Attributes/AsSitemapContributor.php` | 469 | Infrastructure | concrete | 3 | contract |
| `src/Modules/Core/Infrastructure/Bootstrap/Bootstrapper.php` | 10099 | Infrastructure | concrete | 1 | runtime |
| `src/Modules/Core/Infrastructure/Env.php` | 4560 | Infrastructure | concrete | 8 | runtime |
| `src/Modules/Core/Infrastructure/Http/JsonResponse.php` | 625 | Infrastructure | concrete | 0 | runtime |
| `src/Modules/Core/Infrastructure/Http/Request.php` | 10965 | Infrastructure | concrete | 71 | runtime |
| `src/Modules/Core/Infrastructure/Http/Response.php` | 2277 | Infrastructure | concrete | 60 | runtime |
| `src/Modules/Core/Infrastructure/Paths/AppPaths.php` | 3926 | Infrastructure | concrete | 23 | runtime |
| `src/Modules/Core/Infrastructure/Registry/NavBadgeRegistry.php` | 5490 | Infrastructure | concrete | 1 | runtime |
| `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php` | 2606 | Infrastructure | concrete | 0 | runtime |
| `src/Modules/Core/Infrastructure/Storage/LocalStorageProvider.php` | 8309 | Infrastructure | concrete | 7 | runtime |
| `src/Modules/Core/Interfaces/CLI/CliOutput.php` | 577 | Interfaces | interface | 17 | contract |
| `src/Modules/Core/Interfaces/CLI/Command/MigrateCommand.php` | 921 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/CLI/Command/ServeCommand.php` | 2190 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/CLI/CommandOptions.php` | 4713 | Interfaces | concrete | 6 | runtime |
| `src/Modules/Core/Interfaces/CLI/MigratorInterface.php` | 779 | Interfaces | interface | 10 | contract |
| `src/Modules/Core/Interfaces/CLI/Support/DatabaseMigrator.php` | 4870 | Interfaces | concrete | 1 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/DiscoveryManifestAction.php` | 2241 | Interfaces | concrete | 2 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/DocsIndexAction.php` | 5041 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/DocsPageAction.php` | 6026 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/HomepageAction.php` | 2195 | Interfaces | concrete | 1 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/LlmsTxtAction.php` | 2830 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/RobotsAction.php` | 1902 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Actions/SitemapAction.php` | 2665 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Attributes/Route.php` | 711 | Interfaces | concrete | 55 | contract |
| `src/Modules/Core/Interfaces/HTTP/ContentServices.php` | 1551 | Interfaces | concrete | 28 | runtime |
| `src/Modules/Core/Interfaces/HTTP/ErrorPageRenderer.php` | 3948 | Interfaces | concrete | 2 | runtime |
| `src/Modules/Core/Interfaces/HTTP/FrontendLayout.php` | 29154 | Interfaces | concrete | 19 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Kernel.php` | 7339 | Interfaces | concrete | 4 | runtime |
| `src/Modules/Core/Interfaces/HTTP/LayoutSlotContext.php` | 814 | Interfaces | concrete | 5 | contract |
| `src/Modules/Core/Interfaces/HTTP/Markdown/MarkdownBlockContext.php` | 1309 | Interfaces | concrete | 2 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Markdown/MarkdownBlockInterface.php` | 1247 | Interfaces | interface | 0 | contract |
| `src/Modules/Core/Interfaces/HTTP/Markdown/MarkdownBlockRegistry.php` | 5779 | Interfaces | concrete | 1 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/AuthMiddleware.php` | 4980 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/CsrfMiddleware.php` | 3024 | Interfaces | concrete | 8 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/MarkUnavailableMiddleware.php` | 1960 | Interfaces | concrete | 3 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/MiddlewareInterface.php` | 373 | Interfaces | interface | 1 | contract |
| `src/Modules/Core/Interfaces/HTTP/Middleware/MiddlewareRegistry.php` | 6847 | Interfaces | concrete | 3 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/PageCacheMiddleware.php` | 1624 | Interfaces | concrete | 1 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/RateLimitMiddleware.php` | 5853 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Middleware/SecurityHeadersMiddleware.php` | 4343 | Interfaces | concrete | 0 | runtime |
| `src/Modules/Core/Interfaces/HTTP/PageContext.php` | 10998 | Interfaces | concrete | 12 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Router.php` | 13405 | Interfaces | concrete | 5 | runtime |
| `src/Modules/Core/Interfaces/HTTP/ShellContext.php` | 2216 | Interfaces | concrete | 7 | runtime |
| `src/Modules/Core/Interfaces/HTTP/Theme/KernelFallbackTheme.php` | 3908 | Interfaces | concrete | 1 | runtime |
| `src/Modules/Core/Interfaces/HTTP/ThemeKernel.php` | 1844 | Interfaces | concrete | 9 | runtime |
| `src/Modules/Core/Interfaces/HTTP/ThemeRegistry.php` | 7821 | Interfaces | concrete | 9 | runtime |
| `src/Modules/Core/Interfaces/HTTP/ThemeResolver.php` | 2991 | Interfaces | concrete | 13 | runtime |
| `src/Modules/Core/Kernel/Contracts/ContextualError.php` | 1076 | Kernel | interface | 3 | contract |
| `src/Modules/Core/Kernel/Contracts/ErrorRendererInterface.php` | 357 | Kernel | interface | 0 | contract |
| `src/Modules/Core/Kernel/Contracts/KernelException.php` | 1323 | Kernel | concrete | 7 | runtime |
| `src/Modules/Core/Kernel/Contracts/RouterInterface.php` | 543 | Kernel | interface | 0 | contract |
