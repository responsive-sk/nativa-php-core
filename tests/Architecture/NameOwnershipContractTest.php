<?php

declare(strict_types = 1);

namespace Tests\Architecture;

use FilesystemIterator;
use Modules\Tooling\ModuleCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * NameOwnershipContractTest — one name, one owner, measured instead of believed.
 *
 * Measured 2026-10-17, while a const audit asked the obvious question: is a
 * class constant a good way to hold a value that appears in more than one
 * place? The tree had 414 declarations for 203 names. That number is not a
 * defect — most constants are private invariants and are exactly right. The
 * defect is narrower and this test is shaped around it, not around the total.
 *
 * ## Three rules, and only one of them is absolute
 *
 * 1. **A string value must not be claimed by two names.** Absolute, with an
 *    allow-list of the two that exist today. A string is an identifier —
 *    `'users.manage'` written as `REQUIRED` instead of `USERS` means two
 *    owners for one permission and nothing reports the rename. Two
 *    exemptions is a list a person can hold in their head; the list also fails
 *    when an entry stops applying, so it cannot rot.
 * 2. **A value must not be spelled as a raw literal outside its owner.**
 *    A RATCHET, not a prohibition, and that is the measured conclusion rather
 *    than a compromise. 50 owned string values appear as literals on 404
 *    places across the tree. `'en'` alone is 54 of them, `'home'` 41 and
 *    `'/mark'` 30: a bare language code, a route slug and the panel's mount
 *    path, spelled in seed data, translations and URL tests, which is data and
 *    not a second owner. A gate with 404 exemptions is not a gate. 404 is a
 *    CEILING: every consolidation lowers it, and the gate refuses the 405th.
 * 3. **The declaration count must not rise.** Ratchet at 238/202. This is the
 *    rule that catches the cheapest wrong fix — "there are two names for this,
 *    let me add a third" — which is the complaint that started all of this.
 *
 * ## The counting definition is the test, not a comment in it
 *
 * A regex over this tree finds 6 constants, not 414, because the tree writes
 * typed constants (`private const string MARKER = '.migrations-applied';`). A regex is
 * also wrong in the other direction: it matches constants inside comments,
 * which this tree is full of because it documents its constants at length. So
 * this test tokenises. Two traps are encoded in `constantDeclarations()` and
 * both were found by measurement, not by reading:
 *
 *   - `array` is T_ARRAY, not T_STRING. A type detector that knows only
 *     T_STRING silently loses every `const array` — 88 here.
 *   - an UNTYPED `const NAME = …` has a name that is itself a T_STRING, so a
 *     loop that consumes T_STRING as "a type" walks past the name onto the `=`
 *     and drops the declaration.
 *
 * ## The scope is git-tracked files only, and that is not cosmetic
 *
 * `src/Modules/<Name>` is gitignored operator state: a kernel-only checkout
 * carries Core + Database and nothing else. Scoping this test at the whole
 * tree would make its result depend on which modules this checkout happens to
 * have installed — the exact defect `ModelCatalogueContractTest` was fixed for
 * two commits ago. So the roots below are the tracked surface, and the result
 * does not depend on which modules the checkout has installed (measured
 * 2026-10-27: 50 values on 385 places across 115 files).
 *
 * Deliberately cheap and deliberately dumb, like `KernelShapeTest` beside it:
 * file listings and a tokeniser, compared. What it protects is narrower than
 * "this codebase has good names" and is stated rather than implied.
 *
 * The ledger — every exemption with its reason, every ceiling with the
 * measurement behind it, and three ways the counting goes wrong — is
 * `docs/name-ownership.md`. The numbers live here, the reasons live there; a
 * ceiling raised without a reason in the commit message is not a reviewable
 * edit, it is a gate that has stopped working.
 *
 * @internal
 *
 * @coversNothing
 */
final class NameOwnershipContractTest extends TestCase
{
    /**
     * Tracked roots only. `public/dist` is build output — copied bytes, not
     * declarations. Every other `src/Modules/<Name>` is an installed slice and
     * is deliberately absent; see the class docblock.
     *
     * @var list<string>
     */
    private const array SCOPE = [
        'src/Modules/Core',
        'src/Modules/Database',
        'src/Modules/KernelTheme',
        'src/Modules/Tooling',
        'modules',
        'tests',
        'bin',
        'public',
    ];

    /** Rule 1 — string values that two names claim today, and why each stays. */
    private const array MULTI_NAME_EXEMPTIONS = [
        "'Cardboard'" => 'Two tests that each guard their OWN skip. KernelOnlyBootTest is in'
            . ' tests/Boot and must not statically name an optional module;'
            . ' SettingsThemeSelectTest lives in modules/Cardboard and imports nothing from'
            . ' tests/ — zero of the module\'s tests do, and the first would set a precedent'
            . ' KernelCouplingTest would then have to know about. Merging them would couple'
            . ' two files that are deliberately independent, and the name has no production'
            . ' owner to consolidate onto: nothing outside tests/ writes \'Cardboard\'.',
        "'article'" => 'TWO VOCABULARIES, ONE WORD. `Questions` SUBJECT_ARTICLE names who a'
            . ' question is FOR, and `Themes` ARTICLE names which page surface a stylesheet'
            . ' belongs to. Neither is a rename of the other and neither table can import the'
            . ' other (Questions is a module, PageSurface is kernel), so consolidating would'
            . ' make one concept carry the other\'s meaning.',
        "'page'" => 'The same split as \'article\': SUBJECT_PAGE is a question\'s audience and'
            . ' PageSurface::PAGE is the whole-sheet fallback a page with no declared surface'
            . ' gets. Two scales, no shared owner.',
        "'home'" => 'HOME is the landing page surface; GROUP in'
            . ' tests/Discovery/ShellContextCopyMergeTest is a label for a group of test'
            . ' cases. A test grouping is not a page surface, and the test file reads'
            . ' nothing from Themes on purpose - it guards the shell copy merge alone.',
        "'pending'" => 'THREE VOCABULARIES, ONE WORD. `Comment::STATUS_PENDING` and'
            . ' `Question::STATUS_PENDING` name a moderation queue;'
            . ' `FormSubmission::DERIVATION_PENDING` names a stored submission whose handlers'
            . ' have not run yet. Consolidating would make a derivation state import a'
            . ' moderation name (or the reverse) across a module boundary, and the two rows'
            . ' live in different databases. The word is shared; the fact is not.',
        "'203.0.113.7'" => 'RateLimitMiddlewareTest::CLIENT_IP (Security) and AuthServiceTest::REMOTE'
            . ' (Users) — TWO MODULES, and the earlier text naming'
            . ' AuthMiddlewareDenialTest::REMOTE was simply wrong: that constant does not'
            . ' exist, and this test file owns 203.0.113.9 instead. The value is an RFC 5737'
            . ' documentation address and each test uses it as a SCENARIO, not an'
            . ' identifier: PasswordResetServiceTest walks 203.0.113.1/.2/.3 to prove one'
            . ' address gets three attempts, which is what the octet MEANS here. A shared'
            . ' tests/Support constant would claim the two runs are the same run, and would'
            . ' be a cross-module import — tests/Support costs nothing at runtime'
            . ' (autoload-dev) so the argument against it is the dependency, not speed.',
    ];

    /**
     * The gate files, which neither rule 2's ceiling nor rule 3's counts
     * measure. One list, read by both: when they were separate the sibling
     * entry lived inline in rule 3 while rule 2 filtered nothing, and the only
     * way that shows up is a ceiling that rises while a reason is being
     * written down.
     */
    private const array GATE_FILES = [
        'tests/Architecture/NameOwnershipContractTest.php',
        // The documentation-reference gate. Its four constants are the suffix,
        // prefix and extension tables it compares prose against, and those
        // spellings ARE the subject of the test rather than duplication it
        // failed to notice. Counting them would let a docs edit move a ceiling
        // that exists to measure production spellings. Rule 1 still reads this
        // file.
        'tests/Architecture/DocsReferenceContractTest.php',
        'tests/Architecture/MetricRegistryResolutionTest.php',
        // Task 2.7's CSS gate. It needs the theme names to measure ownership
        // and a handful of constants to hold its exceptions; counting those
        // would let the next theme edit move a ceiling that exists to measure
        // PRODUCTION spellings. Rule 1 still reads this file.
        'tests/Theme/ThemeClassOwnershipTest.php',
        // The installer's contract gates. Their subject IS the catalogue's
        // module names and the overlay's key vocabulary; those spellings are
        // the input each test asserts, and counting them would let a catalogue
        // edit move a ceiling that exists to measure production spellings.
        // Rule 1 still reads these files.
        'tests/Export/SampleProfileContractTest.php',
        'tests/Export/ExportOverlayContractTest.php',
        'tests/Export/SampleInstallerTest.php',
        // The two export-selection gates. Each builds a fixture tree out of
        // theme names, so the names they spell are the LAYOUT they assert, not
        // a second owner for a production value: the asset gate proves that
        // only a present theme's package is built and the theme gate proves
        // that an absent one takes its slice with it. Counting them would let
        // a theme move raise a ceiling that exists to measure production
        // spellings. Rule 1 still reads both files.
        'tests/Export/ExportThemeSelectionTest.php',
        'tests/Assets/BuildAssetsSelectionTest.php',
        // The sticky-rail gate. It spells the two elements whose overflow it
        // measures (`html`, `body`), the declaration it looks for and the value
        // that breaks it — those spellings ARE the subject of the test, and
        // counting them would let a CSS edit move a ceiling that exists to
        // measure production spellings. Rule 1 still reads this file.
        'tests/Theme/ThemeStickyRailTest.php',
        // The catalogue-shape gate. It must spell the group name and the four
        // theme names to measure where they live, and those spellings are the
        // SUBJECT of the test rather than duplication it failed to notice.
        // Counting them would let a theme move inflate a ceiling that exists to
        // measure production spellings. Rule 1 still reads this file.
        'tests/Architecture/ModuleCatalogueShapeTest.php',
        // The Statement-helper gate. It must spell the thirteen module names
        // whose helper copies it holds to one shape, and `MODULES` is the
        // ratchet — those spellings are the SUBJECT of the test, not a duplicate
        // it failed to notice. Rule 1 still reads this file.
        'tests/Architecture/StatementHelperContractTest.php',
        // The export-profile gate. It spells the profile schema keys, the
        // content paths and the two visibility words to read the profiles as
        // data; those spellings are the SUBJECT of the test, not a second owner
        // for a production value. Rule 1 still reads this file.
        'tests/Export/ExportProfileContractTest.php',
        // The admin-class gate. It spells the module whose markup it reads
        // (`Cardboard`) and nothing else; that spelling is the SUBJECT of the
        // test, not a duplicate it failed to notice, and the module name has an
        // owner in the catalogue, which this file asks instead of guessing.
        'tests/Architecture/MarkClassContractTest.php',
        // The URL-segment gate. It spells the surface roots and the URL
        // prefixes to measure where a segment is built; those spellings are the
        // SUBJECT of the test, not a second owner for a production value.
        // Counting them would let a surface move raise a ceiling that exists to
        // measure production spellings. Rule 1 still reads this file.
        'tests/Architecture/TaxonomyLinkContractTest.php',
        // The drift gate beside the service it measures. It builds a fixture
        // catalogue out of temp directories, so it spells a group name, a theme
        // name and a flat module name — the layout it asserts, not a second
        // owner for those strings. Its `MODULE` guard constant exists for the
        // same reason every module test has one. Rule 1 still reads this file.
        'modules/Cardboard/tests/ModuleTreeStateDriftTest.php',
    ];

    /**
     * Rule 2 — measured 2026-10-17 on the tracked scope. A ceiling, not a list.
     *
     * Was 533, then 532 after `CardboardLayout::markCssLinks()` started reading
     * `ThemeResolver::ADMIN_THEME` instead of `'moonshine'` and moving
     * `MarkRoutePolicy` and `Permissions` into `Modules\Core\Domain` deleted
     * Cardboard's local copy of the admin permission table.
     *
     * Then 514, and that is work rather than an accounting change: task 2.2
     * made `QuestionsAction` read `Question::STATUS_*` in both count maps
     * and `CommentsMetric` plus `CommentsAction` read
     * `Comment::STATUS_*`, retiring 18 owned literals.
     *
     * Then 502: task 0.3 removed the two `ADMIN_PATH` constants and the three
     * call sites that retyped `'/mark'` beside them. `MarkRoutePolicy` still
     * declares the default (`DEFAULT_PREFIX`), so the value stays owned and
     * the remaining `/mark` literals are still counted — the gate must not
     * lose sight of a value just because its owner became configurable.
     *
     * Then 499: task 2.8 moved 130 admin redirects from path literals to route
     * names. Most of those spelled `/mark/<section>`, not the bare `/mark`
     * this rule owns, so the ceiling fell by the three that did spell it.
     *
     * Now 496: task 2.9 did the same for the HTML links and forms, and again
     * only the bare `/mark` occurrences are visible to this rule. The rest of
     * that work is held by `MarkRouteUrlNamesTest`, which scans `href`,
     * `action` and HTMX URLs as well.
     * Now 507: the boson theme is a whole new module, so it adds places
     * without duplicating an existing one — six in `BosonTheme` (`boson` three
     * times because name, bundle and jsKey are three declarations that happen
     * to share a spelling, and `Blog` in the chrome's labels and page heads)
     * and five in its test (`en` fixtures and a `Blog` assertion). The
     * direction stays down for existing code; a new surface is measured, not
     * exempted.
     *
     * Now 526: the demo renderer (`bin/build/render-theme-pages.php`) is a new
     * build surface, not a new spelling of an existing value. It names the
     * seven page surfaces (`home`, `article`, …) and the two themes it refuses;
     * those words are owned elsewhere only by accident — `home` by a shell-copy
     * test's group constant, `article` by `Question::SUBJECT_ARTICLE`, the theme
     * names by the theme tests' own `THEME` constants. Making the renderer read
     * the kernel's constants instead would give a build script a dependency it
     * has no use for, so the places stay and the ceiling is measured again.
     *
     * The number is measured, the direction is down, and the gate files' own
     * literals (the exemption reasons) are excluded from it.
     *
     * 526 → 384 with the locale decision: 132 counted places spelled `'sk_SK'`,
     * 84 of them in `Locales/…/SeedData.php` — which the failure message above
     * had been calling correct while the counter charged for it. A locale code
     * names a language, not this tree's default, so rule 2 skips it
     * (`isLocaleCode()`) and the ceiling drops by exactly those 132. Rule 1 still
     * holds the value to one name, so a second constant with the same code is
     * still reported.
     *
     * 384 → 385 with the shared paginator: the inbox is the first `/mark` list
     * paged by `modules/Pagination`, and its ONE counted place is
     * `NotificationsAction` reading `?page=` off the request. That is a URL key,
     * not a second name for `Question::SUBJECT_PAGE`; the two spellings are the
     * same word by accident, exactly like the renderer's `article` above, and no
     * constant can absorb it — a `PAGE_QUERY = 'page'` would be the second
     * name rule 1 exists to forbid.
     *
     * The first draft cost FIVE places (two in `OffsetPaginator::toArray()`, one
     * in the action, two in the page test) because the paginator took a
     * `(parameter name, value)` pair and every caller had to say `page`. The fix
     * was the design, not the number: the closure now takes the page value alone,
     * the action spells its own key once, and the test FOLLOWS the link the page
     * rendered instead of rebuilding it from a query array. A rise of one on a
     * new surface is the honest measurement; the four that went away were not.
     *
     * 385 → 404 with the Forms module: a whole new surface, not a second
     * spelling. The nine route attributes spell their own paths (that IS the
     * path's owner), `FormsBadge::NAV_HREF` carries the panel href the nav
     * reads, the two stored status words are declared once and read by the
     * repository, and the tests name the theme prefix and one bare `en`
     * fixture. Nineteen places across two tables and nine routes, measured
     * rather than exempted.
     *
     * The first draft of that module measured 610, and the rise was not the
     * new surface: `FormFieldType` declared `TEXT = 'text'` and `EMAIL =
     * 'email'`, so the gate charged every place in the tree that spells either
     * word. The fix was the vocabulary, an enum whose cases own their tokens,
     * not the ceiling.
     *
     * 404 → 410 with the Nativa theme, six places and no new duplicate. Three
     * are the theme's own name, once per method that answers with it (`name`,
     * `bundle`, `jsKey`) — the same three Jednotka, Mono and Griffe spell,
     * because a theme names itself rather than reading the resolver's default.
     * One is the key that enters the theme in `WITHOUT_HIGHLIGHT`: a gate that
     * exempts a theme has to name the theme it exempts, exactly as the `kernel`
     * entry does. The last two spell `Blog` as a page heading — the theme's
     * index heading and the test asserting it. That word is a module constant's
     * value by coincidence, the way the renderer's `article` is, and a theme
     * that imported the Blog module for the string would tie a presentation to
     * a feature module it must render without.
     */
    // 411 with RestApi, measured 2026-11-13: one place spells `/mark/rest`
    // outside the table row that owns it — the fallback nav href, which is what
    // makes the new surface findable. The route attribute did not add a second
    // place. A rise of one on a new surface is the honest measurement; the
    // ceiling stays measured rather than assumed.
    //
    // 427 with the RestApi spec layer (F2), measured 2026-11-13: the new
    // surface's own vocabulary, not a second name for a value that had one.
    // Six spellings are the three write verbs inside `ActionSet` — twice each,
    // once in `known()` and once in `writes()`, the allowlist that decides
    // whether a resource may write at all. Five are `page` (two in
    // `PaginationSpec`, three in the fixture documents), five are `create` in
    // those fixtures, and one is the upper-case `Blog` the id rule is fed to
    // prove it is refused. `page` and `create` are owned elsewhere by
    // coincidence — a question subject, an audit action — exactly as the
    // renderer's `article` is; a pagination strategy and a REST verb are the
    // words themselves, and a fixture that writes `['list', 'read', 'create']`
    // is the document an operator writes. One place left the count rather
    // than joining it: `ResourceSpec`'s `'page'` default now lives in
    // `PaginationSpec`, and the validator and repository read the model
    // instead of re-spelling the default beside it.
    //
    // 441 with the RestApi mapping layer (F3), measured 2026-11-13: the
    // protocol vocabulary of a new surface. Ten are `data` — the list key
    // `Envelope` tries, and eight fixture documents whose subject IS the
    // wrapper (`['data' => [...]]` is the shape under test). Four are `page`:
    // the query parameter `RequestFactory` sends, the one the Link-header
    // parser reads, and one fixture. `data` and `page` are owned elsewhere by
    // coincidence — a taxonomy file prefix and a question subject — exactly as
    // the renderer's `article` is; an envelope key is the word itself, and a
    // test that builds a protocol document is not renaming a constant.
    //
    // 478 with the panel (F4), measured 2026-11-13: +37 places, all of them
    // markup vocabulary the panel cannot get from anywhere else — `m-field`,
    // `m-table`, `m-btn`, the `POST`/`PATCH`/`DELETE` methods a write form
    // names, the `page`/`cursor` query keys the pager carries forward, and the
    // form field names (`name`, `path`, `actions`) that are the operator's own
    // vocabulary. No value is an owned budget, a URL, or a secret: a form
    // input's name is not a constant, it is the key the browser will submit.
    // 504 with MCP (F5), measured 2026-11-13: +26 places, and they are the
    // protocol's own words — `service_id`, `data`, `page`, `create`,
    // `update`, `delete`. British spelling counts too: the acceptance test
    // spells the action allowlist it is asserting. A tool schema's property
    // name is the key a client will send; renaming it to a constant would
    // change the wire contract, not deduplicate a value. No token, URL or
    // budget is among them.
    //
    // 515 with the RestApi scenario test (F6), measured 2026-11-13: +11
    // places, the vocabulary the path test has to spell to walk the path: the
    // service's display name `Blog`, the three write verbs of the action
    // allowlist (twice each, because the resource is saved once and then edited
    // with one more field), the `page` parameter the pager sends and the two
    // `data` envelopes the fake transport answers with. A fixture that builds
    // the document an operator writes is not renaming a constant, and an
    // assertion of the wire's method and envelope is the contract itself. No
    // token, URL or budget is among them.
    //
    // 518, measured 2026-11-13: +2 places for the tampered-form test and +1 for
    // the MCP equivalent. The request helpers state the default `page` strategy
    // the form falls back to, and both duplicate-action cases spell `list`
    // twice on purpose, because two identical entries are the input under test.
    // A helper that builds the request an operator sends is not renaming a
    // constant.
    //
    // 495, measured 2026-11-26: the extractor now claims a constant's value
    // only when the literal ends the declaration. Twenty-four places left the
    // count because a concatenated constant had claimed its first fragment:
    // `REGISTRY_FILE = 'data' . DIRECTORY_SEPARATOR . 'blog-taxonomy.json'`
    // owned `'data'` for the whole tree, and every storage-directory literal
    // spelling it counted against a value that constant never held. The parser
    // reads a value, not a prefix; the ceiling fell with the measurement.
    //
    // 496, measured 2026-11-27: the Ohniva theme adds one place, its entry in
    // `ThemeAssetCompletenessTest::WITHOUT_HIGHLIGHT`. The name itself is
    // `OhnivaTheme::NAME`, so no production spelling moved the ceiling.
    //
    // 551 with Events (2026-11-27), measured by this gate: the new module's
    // route names, status words, mail-kind labels and their test literals are
    // new surface, not a rename of an existing value. The declarations below
    // name the eight constants behind them.
    //
    // 551 with mail delivery (2026-11-27): the test literals that spelled the
    // five setting keys, the four `MAIL_*` fallbacks and the default sendmail
    // path now read `MailConfiguration`'s constants, so the new surface did
    // not raise this ceiling.
    //
    // 553 with the date field (2026-11-28): two validation cases assert the
    // `invalid` key the validator returns, the same spelling the existing cases
    // use. The date branch and its copy add no literal; the two places are the
    // new test surface, not a second name for an existing value.
    //
    // 644 with the spam guard and derivation (2026-11-30): four new owned words
    // (`done`, `failed`, `skipped`, `spam`) were ordinary English in the tree
    // before they had an owner, and owning them makes 91 existing literals
    // countable. `pending` is the fifth derivation state and is an exempted
    // second vocabulary, so it adds no places. The rise is the vocabulary
    // becoming nameable, not a rename that moved a duplicate.
    //
    // 645 with the empty-value marker (2026-12-01): `CardboardLayout::EMPTY_VALUE`
    // owns the word an admin table prints when a row has no value. `n/a` was
    // already spelled in `bin/ops/lekalo-reports.php`, so owning it makes that
    // one existing literal countable. The twelve table sites that used to print
    // a dash now read the constant and add no place.
    //
    // 682 with the Svelte theme (2026-12-08): `IskraThemeTest` renders the
    // locale switcher with a two-language site, so the fixture spells `en`
    // once; `DocsCatalog::LANGUAGE` owns that word and a theme test has no
    // business importing the Docs module to borrow it. The theme's own
    // vocabulary adds nothing: its `Articles` label and `is` prefix are its
    // own names, and the literal `Iskra` lives only where it is measured.
    //
    // 683 with the blog 404 gate (2026-12-08): `BlogNotFoundThemeTest` reads the
    // module's installed marker at `src/Modules/Blog`, so it spells `Blog`, the
    // name the module owns. It cannot borrow that name from the module: the
    // gate's whole job is to answer when the module is absent, which is the
    // case its skip branch covers, and importing it would make the guard the
    // thing it guards.
    // 698 with the first-run wizard (2026-12-12): one new public surface whose
    // two forms name the six setting keys, its three route paths, the three
    // engines and the session word that carries the step. The keys have no
    // owner to import (the panel's Settings tab and the seed rows spell them
    // too), so the surface is measured rather than exempted.
    // 702 with the same surface (2026-12-12): the reflection case that pins
    // the three routes spells the four path words it asserts, which is the
    // point of that case.
    // 715 with the module step of the same wizard (2026-12-13): the third form
    // of that surface. Seven of the thirteen read the form's own field word,
    // `_token`, whose owner is `CsrfMiddleware::TOKEN_KEY` and is private on
    // purpose, so a test cannot import it and the other HTTP tests spell it
    // too. Six read `theme`, the row's marker that this catalogue entry is a
    // theme; `ThemeResolver::THEME_SETTING` owns the same word for a different
    // fact, the stored setting, and importing it here would make the marker
    // claim to be the setting. Both are the surface's vocabulary measured
    // rather than exempted, and no consolidation lowers them.
    // 717 with the Pages homepage (2026-12-13): `HomePageSlug::slug()` owns
    // `home` through a method rather than a constant, so the gate counts that
    // one spelling; the homepage-section test must also spell the `hero`
    // attribute its fixture claims. Both are the new surface's vocabulary,
    // not a second name for an existing value.
    // 720 with the Boson landing bands (2026-12-18): `BosonBlock` spells its
    // block name in the attribute and in `name()`, and its test spells the
    // same name once. The theme name is the theme's own identity and the one
    // existing owner is a constant in a test file, not a production class.
    // 728 with the shared test fakes (2026-12-19): InMemoryQueue mirrors the
    // Queue status words `pending` and `failed` in its rows and result, and
    // the fake's test plus the QueueServices swap test assert those same two
    // words. The owners live in optional modules (Comments, Questions, Forms,
    // Events), so a shared fake in tests/ cannot import them without making a
    // kernel test depend on a module. Measured surface, not a second name.
    // 729 with the remember-me cookie test (2026-12-22): RememberCookieTest
    // spells the login form's `remember` field word once. The only constant
    // holding that word is `SecurityEvents::OUTCOME_REMEMBER`, which names a
    // different fact, the auth outcome; importing it would make a form field
    // claim to be an event outcome. Measured surface, not a second name.
    // 731 with the article quiz stopword table (2026-12-28): the Slovak
    // opener list spells `je`, the word a sentence opens with, and the locale
    // check spells `en`, the language code the mapper hands out in `en_US`.
    // `je` is the Jednotka theme prefix in a test file and `en` is
    // `DocsCatalog::LANGUAGE`; neither names the same fact, and importing a
    // theme test or the Docs module for a stopword would make the word claim
    // their identity. Measured surface, not a second name.
    // 739 with the stored article quizzes (2026-12-28): `QuizStorageInboxTest`
    // spells `/mark/questions` five times in its route stub and assertions, and
    // `QuestionsAction`'s quiz button helper spells the `delete` action word
    // three times beside the existing moderation form. The path and the action
    // word belong to the route table and the action's own branches; importing
    // either into a module test would make the test claim the route owner.
    // Measured surface, not a second name. Raised to 745 for the new inbox
    // edit/delete route assertions and action words; see
    // docs/name-ownership.md.
    private const int MAX_LITERAL_PLACES = 745;

    /**
     * Rule 3 — measured 2026-10-17 on the tracked scope.
     *
     * 241 → 242 for `ModuleTreeState::IGNORED`, the list of directory prefixes
     * excluded from a drift comparison; then down to 240 when the gate files
     * left the count. Then 239: the theme gate's `UNPREFIXED_ALLOWED`
     * list was deleted when PHPStan showed it was an empty array no value
     * could ever match. Removing a constant that guarded nothing is the same
     * direction this ratchet exists to enforce.
     *
     * Now 238: task 0.3 deleted `ADMIN_PATH` from the Settings provider (and
     * its installed slice) and `MarkRoutePolicy` added `DEFAULT_PREFIX` in
     * its place — one default for one panel, not two spellings of one name.
     *
     * 242 with the boson theme: `BosonTheme::DEFAULT_COPY` and `::WORKS` are
     * the theme's two tables (copy and reading order), and `MODULE`/`THEME`
     * are the module-test idiom every theme test already declares. Four
     * declarations for a new theme, not four spellings of an existing value.
     *
     * 246 with the demo renderer: `LOCALES` (locale → directory and fixture),
     * `SURFACES` (surface → the theme method that renders it), and the two
     * refusal tables (`NOT_RENDERED`, `REFUSED`). Four tables of a new build
     * surface, not four spellings of a name that already had an owner.
     *
     * 250 with the operator notification: `HANDLER` (`notify.admin`, pushed by
     * two producers and looked up by one registry), `EXCERPT_LIMIT` and
     * `PAYLOAD_EXCERPT_LIMIT` (the mail body and the queue row are different
     * surfaces with different budgets) and `WORK_LIMIT` (the batch the panel may
     * run inside one request). `HttpTransport::TIMEOUT_SECONDS` moved here from
     * the reset mailer rather than being added, so it is not part of the four:
     * the transport the two mailers share was the reason it was extracted.
     * None of the four is a second name for a value that already had one; the
     * duplicate this feature first introduced — a hardcoded `/mark/questions`
     * beside `QuestionsBadge::NAV_HREF` — was removed by carrying the panel
     * path in the payload, which is why rule 2 stayed at 526.
     *
     * 260 with the Clickhouse module: its seven module tests carry the
     * `MODULE` guard every module test in the tree declares, `NAME_PATTERN` is
     * the one regex the bridge validates a prefix and a name with, and
     * `MAX_ATTEMPTS`/`BASE_DELAY_MS` are the retry numbers the transport owns
     * (the same two names `CloudinaryApi` already declares, for the same
     * reason). The six command option-name arrays and the transport's retry
     * status list were inlined rather than made constants, and the test's
     * prefix stopped being a constant once the gate showed that owning
     * `nativa_` charged ten places for it. 261 with `SqliteJournalTest`: its
     * guard is the same `MODULE` constant every module test declares, and the
     * name already existed, so only the declaration count moves.
     *
     * 266 with the docs search: `DocsSearchService` owns four numbers for four
     * different surfaces — `MAX_QUERY_LENGTH` (what one field may carry),
     * `MAX_TOKENS` (six words is a sentence, not a search), `SNIPPET_LIMIT` (how
     * much of a matched line a card shows) and `TITLE_WEIGHT` (how many body
     * hits one title hit is worth). `DocsSearchTest::THEME` is the theme-test
     * idiom that already names `boson` in `BosonThemeTest`, not a second name
     * for it. None of the five is a second spelling of a value that already had
     * one, which is the rise this ratchet refuses.
     *
     * 269 with the Cloudinary library: four values its new surfaces own —
     * `MAX_IDS` (how many public ids one delete may carry, checked in both
     * callers), `THUMB_SIZE` (the 68px square a 34px tile asks the CDN for)
     * and the preview cache's own `TTL` and `FILE`. None is a second spelling
     * of a value that already had one: the cache writes its own file, and a
     * folder glance's five minutes is not the page cache's staleness rule.
     *
     * 284 with the Forms module: fifteen declarations, every one a value the
     * module is the owner of. `FormSchema` carries the seven limits its own
     * design table states (20 fields, 10 options of 80, a 120-character label,
     * a 5 000 ceiling, a 500 default and the three keys the form itself uses),
     * `FormSubmission` names its two stored states, and `FormsBadge::NAV_HREF`,
     * `FormResultsService::WINDOW`, the two `PATTERN`s and the submit action's
     * `RATE_LIMIT`/`RATE_WINDOW` own one fact each. Four of those names the
     * tree already held (`PATTERN` twice, `RATE_LIMIT`, `RATE_WINDOW`), which
     * is why the distinct-name count moved by eleven rather than fifteen.
     *
     * 287 with the Nativa theme: `JS_BUDGET` and `CSS_BUDGET` are the
     * freeze-test idiom every bundle already spends on its own two numbers, and
     * `THEME` is the name each theme test builds — Boson, Mono and
     * DocsSearchTest already hold that spelling for the same fact. None of the
     * three is a second name for a value that had one, which is why the
     * distinct-name ceiling did not move with them.
     */
    // 292 = 287 + the five constants the `src/Seo` sitemap primitives need:
    // two public policy defaults, one private list, the registry-test fixture
    // name, and `FrontendLayout::DEFAULT_DESCRIPTION`.
    //
    // 293 with the read/write connection: `StatementIntent::READ_KEYWORDS` is
    // the one list that decides which prepared statement a fail-closed router
    // may send to a replica. It has to live in the class, and it names three
    // statements no other module's constant names.
    // 294 with RestApi: its module test carries the `MODULE` guard every
    // module test in the tree declares. The name already existed, so only the
    // declaration count moves.
    //
    // 302 with the RestApi transport (F1): `BLOCKED_RANGES` and
    // `MAX_BODY_BYTES` are the two values the new seam owns; `CONNECT_TIMEOUT`
    // and `TIMEOUT` are names `CloudinaryApi` already holds for the same two
    // facts, and each of the four new module tests carries the `MODULE` guard
    // every module test in the tree declares. Eight declarations, two names.
    //
    // 306 with the RestApi spec layer (F2): `SpecStore::VERSION` is the one
    // new name, and the three new module tests carry the `MODULE` guard every
    // module test in the tree declares. Four declarations, one name.
    //
    // 310 with the RestApi mapping tests (F3): each of the four new module
    // tests carries that same `MODULE` guard and no new name. The token env
    // name a reader test sets is spelled where it is used, not claimed as a
    // constant: the spec tests already spelled it, and a constant would have
    // made four existing fixtures count as re-spellings of a new owner.
    //
    // 311 with the panel test (F4): one `MODULE` guard, no new name. The
    // panel's actions, helpers and controls declare no constants of their own.
    //
    // 312 with the MCP test (F5): one more `MODULE` guard, no new name. The
    // server, registry, result and fifteen tools declare no constants.
    //
    // 313 with the scenario test (F6): one more `MODULE` guard, no new name. The
    // audit bridge is a class with a method, not a constant, and the path test
    // states its expectations as literals because that is what it asserts.
    // Was 313. 316 with the field context vocabulary (fields, measured
    // 2026-11-15) and the PostgreSQL suite fixtures (schemas and metric
    // windows): the one declaration then was `FieldContextTest::MODULE`, the skip
    // guard every module test file carries — a constant the idiom requires, not
    // a second name for a value that already had one. The eight enum cases
    // (three contexts, and `ResourceAction`'s five tokens moved out of two
    // methods) are not counted here, which is why a new vocabulary of eight
    // tokens moved this number by one and the distinct-name ratchet not at all.
    // 316 with the PostgreSQL suite's fixture constants (the schema map and the
    // metric-window list), which live in tests/ and are counted like every other
    // declaration. The ratchet moves only with the file that needs it.
    //
    // 322 with per-page assets (2026-11-24): `PageSurface` owns the four surface
    // names a page can declare, and `FrontendLayout` owns the two tables that map
    // a surface to the kernel sheets it reads. Six declarations, and each one is
    // a value that was previously spelled at its call sites.
    //
    // 324 with the Ohniva theme (2026-11-27): `OhnivaTheme::NAME` owns the theme
    // name the three registry hooks used to spell, and the module test owns the
    // installed slice's name. The theme's asset paths became literals in the
    // markup they build once, so the two constants they had are gone.
    //
    // 332 with Events (2026-11-27): `EventsBadge::NAV_HREF`, the four
    // `ReservationRefused` reasons, `ReservationSubmitAction`'s rate limit and
    // window, and `ReservationService`'s write-attempt bound. None is a second
    // spelling of an existing value; the six distinct names are new surface.
    //
    // 343 with mail delivery (2026-11-27): `MailConfiguration` owns the five
    // settings keys, the four `MAIL_*` fallbacks, the default sendmail path and
    // the development-environment whitelist as eleven declarations. They are
    // new names for a new surface, and the tests read them instead of spelling
    // the values again.
    //
    // 347 with the ohniva template (2026-11-28): `OhnivaTheme::RAIL`,
    // `BANNERS`, `SLIDES` and `THUMBS` are four new names for four new fixed
    // lists. They were literals in the markup before, and the theme test reads
    // them rather than spelling the nine slugs, four forms and eight file
    // stems a second time in assertions.
    // 364 with the spam guard, derivation and submission mail (2026-11-30):
    // eleven new names,
    // none of them a rename. `FormSubmission` adds the spam status and the four
    // derivation states, `FormSubmitAction` adds the global window, the fill
    // bounds and the duplicate window, and `FormsRetryCommand` adds its default
    // limit. `FormSubmissionMailHandler::TYPE` is the twelfth declaration and
    // the outbox event name; the name `TYPE` already exists elsewhere, so the
    // distinct-name count does not move. No existing constant covers any of
    // those facts.
    // 365 with the empty-value marker (2026-12-01): `CardboardLayout::EMPTY_VALUE`
    // is one new fact, the word a table cell shows when it has nothing to show.
    // The sites that print it span seven modules and one constant replaces them.
    // 367 with the settings content block (2026-12-01): `SettingBlock` adds two
    // private invariants, `ALLOWED` (the allow-list of setting keys the block
    // resolves) and `PATTERN` (the `{{setting:<key>}}` regex). Both are owned
    // by that class alone and neither re-spells an existing value.
    // 383 with agent discovery (2026-12-02): the action owns the two well-known
    // paths (its route attributes and its callers read them, never a literal),
    // the Boson theme owns one tool-metadata map and one parameter description.
    // The spec version is an enum case, which this counter does not read. No
    // existing constant was renamed and no duplicate was moved behind a name.
    //
    // 385 with the WebMCP follow-up (2026-12-02): `AgentSearchTool` owns the
    // tool name, the description and the parameter description in the kernel,
    // and Boson's two local constants went. Five more themes read the kernel's
    // vocabulary instead of spelling the copy again, so the net two
    // declarations buy one owner where six spellings were about to grow.
    //
    // 386 with the panel's deck upload (2026-12-06):
    // `MarkPresentationImportAction::MAX_BYTES` owns the cap on one uploaded
    // file. The refusal prints it, the reader asks for one byte past it and the
    // spec gives the number one owner, so the action is where it lives; the
    // test reads the constant rather than spelling 262 144 again.
    //
    // 387 with the Svelte theme (2026-12-08): `IskraTheme::FAQ` is the three
    // questions the theme renders when the shell resolves no `home.faq*` copy,
    // the same shape `ErikTheme::FEATURES` and `MonoTheme` keep. It is data the
    // theme owns, not a second name for an existing value, and the fixture
    // tables in the theme test stay local variables for that reason.
    // 388 with the discovery fallback (2026-12-09):
    // `DiscoveryManifestAction::FALLBACK_PATH` owns the dot-free name a host
    // refusing a leading-dot segment can still serve. It is a path the action
    // already owned one of, but a new value rather than a rename, and the shell
    // and robots read it from that one owner instead of spelling `/ard.json`
    // twice.
    // 394 with the glossary surface (2026-12-10), the same five names the
    // neighbouring ratchet records plus the moved diacritics table.
    // 396 with the first-run wizard (2026-12-12): `SetupIdentity::KEYS` owns the
    // six-key shape its form and its writer share, and `SetupAction` owns the
    // session key that carries the chosen engine across the redirect. Both are
    // values two files read, which is what a declaration is for.
    // 397 with the Blocks module (2026-12-18): the module's test carries the
    // `MODULE` guard every module test in the tree declares. The name already
    // existed, so only the declaration count moves.
    private const int MAX_DECLARATIONS = 397;
    // 352 with media galleries (2026-11-29): six declarations for the new
    // surface. `MediaGalleryService` owns the title and alt caps, the position
    // step and the slug pattern; `MediaGalleryRepository` owns the gallery
    // select; `GalleryBlock` owns the marker pattern the renderer accepts. The
    // measured count before this change was 346, so the one-place headroom the
    // ledger carried is unchanged.

    /**
     * 203 → 204 with MAX_DECLARATIONS: `ModuleTreeState::IGNORED` is a name as
     * well as a declaration, and both ceilings moved for the same one constant.
     * Then 202: deleting `UNPREFIXED_ALLOWED` took a name with it. It stays 202
     * after task 0.3 — `ADMIN_PATH` left and `DEFAULT_PREFIX` arrived, so the
     * declaration count fell while the distinct-name count did not.
     *
     * 203 with boson: only `WORKS` is a new name — `DEFAULT_COPY` already
     * names Jednotka's table, and `MODULE`/`THEME` are the shared test idiom.
     *
     * 207 with the demo renderer: `LOCALES`, `SURFACES`, `NOT_RENDERED` and
     * `REFUSED` name four things nothing else in the tree names — which locale
     * renders where, which theme method answers a surface, and which themes the
     * generator will not write over. None of them is a second name for a value
     * that already had one.
     *
     * 209 with the operator notification: `EXCERPT_LIMIT` (how much of a
     * reader's text a mail may carry — the payload's own cap is a different
     * number for a different surface, so it is not the same name twice) and
     * `WORK_LIMIT` (how much of the queue one admin click may run inside a
     * request). `HANDLER` was already owned by `Blog\CoverJobs` and is reused by
     * design — one name for "the job this producer pushes" — and
     * `TIMEOUT_SECONDS` moved with the shared HTTP transport rather than
     * arriving new.
     *
     * 210 with the Clickhouse module: `NAME_PATTERN` is the only new name. The
     * seven `MODULE` guards reuse the module-test idiom, and the transport's
     * `MAX_ATTEMPTS`/`BASE_DELAY_MS` are names `CloudinaryApi` already owns.
     *
     * 212 with the docs search: only TWO names are new — `MAX_QUERY_LENGTH`
     * (one field, one budget, and the blog's own cap is a different number) and
     * `MAX_TOKENS` (a six-word search is a sentence, not a query). `SNIPPET_LIMIT`
     * and `TITLE_WEIGHT` reuse names the tree already holds, `THEME` is the
     * theme-test idiom, and neither of the two is a second name for a value that
     * already had one.
     *
     * 214 with the Cloudinary library: three of the four new declarations carry
     * new names (`MAX_IDS`, `THUMB_SIZE`, `TTL`). `FILE` is the name
     * `DiscoveryCache` already owns and is reused by design, because both
     * caches write one JSON file under `storage/cache` and the name says what
     * the constant is, not which cache declares it.
     *
     * 225 with the Forms module: eleven names nothing else in the tree names,
     * each the limit of a different surface (`MAX_FIELDS` is the shape of one
     * definition, `MAX_OPTIONS` one field's list, `MAX_LABEL_LENGTH` one
     * label). The other four declarations reuse names the tree already owns,
     * and the field-type vocabulary arrived as an enum rather than as six
     * constants: `'text'` and `'email'` are ordinary words, and owning them as
     * constants charged 182 unrelated places in the tree (Boot 47).
     */
    // 229 = 225 + the four distinct names the new `src/Seo` and layout files
    // introduce (`DEFAULT_CHANGEFREQ`, `DEFAULT_PRIORITY`, `CHANGEFREQS`,
    // `DEFAULT_DESCRIPTION`); `MODULE` in the registry test reuses a name.
    //
    // 230 with the read/write connection: `READ_KEYWORDS` is a name as well as
    // a declaration, so both ceilings moved for the same one constant.
    //
    // 232 with the RestApi transport: `BLOCKED_RANGES` (the ranges no remote
    // service may live in) and `MAX_BODY_BYTES` (the cap that keeps an endless
    // answer from becoming an OOM) name two facts nothing else names.
    // 234 with the PostgreSQL suite's fixture names, which are new constants
    // rather than a second name for anything that already had one.
    //
    // 239 with per-page assets: the four surface names (`PAGE`, `HOME`,
    // `LISTING`, `ARTICLE`) and the layout's surface table. `SHARED_CRITICAL_CSS`
    // is the fifth new name; nothing else in the tree names a page surface or the
    // kernel sheets one surface adds.
    //
    // 240 with Ohniva: `NAME` is the client theme's name, and the three registry
    // hooks read it instead of spelling the string. The test's `MODULE` reuses a
    // name the file already declared.
    //
    // 245 with Events (2026-11-27): `CAPACITY`, `CLOSED`, `CANCELLED` and
    // `INVALID` name the four refusal reasons, and `WRITE_ATTEMPTS` names the
    // transaction retry bound. `NAV_HREF`, `RATE_LIMIT` and `RATE_WINDOW`
    // already existed for the same kind of fact, so they move declarations but
    // not distinct names.
    //
    // 256 with mail delivery (2026-11-27): the eleven `MailConfiguration`
    // declarations above are eleven new names; no constant of another owner was
    // renamed to carry them.
    //
    // 260 with the ohniva template (2026-11-28): the four new lists are four
    // new names. `RAIL`, `BANNERS`, `SLIDES` and `THUMBS` do not rename any
    // existing constant, and no slug, form or file stem is spelled twice.
    // 275 with the spam guard, derivation and submission mail (2026-11-30):
    // ten distinct new names (`STATUS_SPAM`, the four `DERIVATION_*` states,
    // `GLOBAL_LIMIT`, `GLOBAL_WINDOW`, `MIN_FILL_SECONDS`, `MAX_FORM_AGE`,
    // `DUPLICATE_WINDOW`), plus `FormSubmissionMailHandler::TYPE`. The retry
    // command's `DEFAULT_LIMIT` reuses a name the tree already has.
    // 276 with the empty-value marker (2026-12-01): `EMPTY_VALUE` is a name no
    // other constant in the scope carried.
    // 292 with agent discovery (2026-12-02): four new names, none a rename.
    // `DiscoveryManifestAction` owns the ARD and AI Catalog paths, and
    // `AgentSearchTool` owns the WebMCP tool name, the search description and
    // the parameter description; Boson keeps only its mobile name. One new
    // name for the shared vocabulary: the alternative was a name per theme for
    // the same tool.
    // 294 with the Svelte theme (2026-12-08): `IskraTheme::FAQ` is one new
    // name, and it renames nothing. The theme's name, bundle, entry key and
    // prefix are literals because a theme that borrowed them from another
    // class would make one theme's identity another theme's dependency.
    // 295 with the discovery fallback (2026-12-09): `FALLBACK_PATH` is a name
    // no constant in the scope carried, and it renames nothing. The canonical
    // path keeps its name: the fallback is a second address for the same
    // document, not a second spelling of the canonical name.
    // 300 with the glossary surface (2026-12-10): `SLOVAK_PATH`,
    // `ENGLISH_PATH` and the `PATHS` pair are the two addresses the module
    // answers on, `FAMILY` is the `storage/` directory its terms live in, and
    // `DEFINITION_LIMIT` is the index card's cap. None renames a constant the
    // tree already had. `Slug::DIACRITICS` moved from `MarkdownRenderer` into
    // the kernel instead of being copied: themes and the site homepage build
    // the same tag URL and may not import a module, and two copies of the
    // fold is exactly how the encoding drifted apart.
    // 302 with the first-run wizard (2026-12-12): `SetupIdentity::KEYS` and the
    // `SetupAction` session key, the same two declarations rule 3 records.
    // 303 with the rate-limiter sweep (2026-12-27): `RateLimiter::PRUNE_KEY_MODULUS`
    // owns one in how many keys the expired-row sweep runs inside `isAllowed()`;
    // it is a new fact about the limiter, not a second name for an existing
    // value, and the test reads the owner instead of copying the divisor.
    private const int MAX_NAMES = 303;
    // 264 with media galleries (2026-11-29): five distinct new names for the
    // six declarations above. `MAX_TITLE_LENGTH`, `MAX_ALT_LENGTH`,
    // `POSITION_STEP`, `SLUG_PATTERN` and `SELECT_GALLERY` did not exist
    // anywhere in the scope; `PATTERN` was already owned by another renderer.
    // The measured distinct-name count before this change was 259.

    /**
     * `name => modules/<Name>` or `modules/<Group>/<Name>`, resolved once. A
     * test property, not a constant: it is memoised state, and the declaration
     * ratchet above counts what this file DECLARES.
     *
     * @var array<string, string>
     */
    private array $cataloguePaths = [];

    /**
     * Rule 1. A value is the thing two owners disagree about, so the assertion
     * is about values, not about declaration sites — and it holds only for
     * strings. `60` is claimed by nine names across nine different meanings
     * (a timeout, a page size, a row limit); that is arithmetic coincidence,
     * not a second owner, and a gate reporting it would teach people to ignore
     * the gate.
     */
    #[Test]
    public function aStringValueIsClaimedByAtMostOneName(): void
    {
        /** Claimed string value => constant name => the places that name it. */
        $claims = [];

        foreach ($this->declarations() as $declaration) {
            if (null === $declaration['value'] || !$this->isQuotedString($declaration['value'])) {
                continue;
            }

            $claims[$declaration['value']][$declaration['name']][] = $declaration['file']
                . ':' . $declaration['line'];
        }

        $unreported = [];

        foreach ($claims as $value => $names) {
            if (count($names) < 2) {
                continue;
            }

            if (isset(self::MULTI_NAME_EXEMPTIONS[$value])) {
                continue;
            }

            $sites = [];

            foreach ($names as $name => $where) {
                $sites[] = $name . ' (' . implode(', ', $where) . ')';
            }

            $unreported[$value] = implode(' | ', $sites);
        }

        self::assertSame(
            [],
            $unreported,
            "A value with two names has two owners, and nothing reports the rename:\n"
            . implode("\n", array_map(
                static fn (string $value, string $names): string => sprintf('  %-20s <- %s', $value, $names),
                array_keys($unreported),
                $unreported,
            ))
            . "\nEither delete one name or record the exemption with a reason in"
            . ' self::MULTI_NAME_EXEMPTIONS. A new constant is not a fix: it moves the'
            . ' collision and leaves three declarations where two had one.',
        );

        // An exemption that no longer applies is the other half of the same
        // defect: the list stops describing the tree, so nobody can trust it.
        $stale = array_diff(array_keys(self::MULTI_NAME_EXEMPTIONS), $this->multiNameValues($claims));

        self::assertSame(
            [],
            array_values($stale),
            'self::MULTI_NAME_EXEMPTIONS lists a value that no longer has two names.'
            . ' An exemption that stopped applying is rot in the ledger, not a'
            . ' free pass.',
        );
    }

    /**
     * Rule 2, as a ceiling.
     *
     * @param array<string, array<string, list<string>>> $claims
     *
     * @return list<string>
     */
    private function multiNameValues(array $claims): array
    {
        $found = [];

        foreach ($claims as $value => $names) {
            if (count($names) > 1) {
                $found[] = $value;
            }
        }

        return $found;
    }

    /**
     * Rule 2. Every place an owned string value is spelled out as a literal
     * somewhere it does not own. The ceiling is what makes this a gate rather
     * than a wish: 385 today, and the only legal direction is down.
     */
    #[Test]
    public function ownedValuesAreNotSpelledAsLiteralsMoreOftenThanTheCeiling(): void
    {
        [$places] = $this->literalPlaces();

        self::assertLessThanOrEqual(
            self::MAX_LITERAL_PLACES,
            $places,
            sprintf(
                '%d places spell an owned value as a raw literal; the ceiling is %d.'
                . ' Every consolidation lowers this, so a rise means a new duplicate.'
                . '\nLocale codes are not counted: `xx_YY` is data about a language, not a'
                . ' second name for a constant, and `Locales/…/SeedData.php` spelling one 84'
                . ' times is why (`isLocaleCode()`). A new duplicate in ordinary text still'
                . ' counts.',
                $places,
                self::MAX_LITERAL_PLACES,
            ),
        );
    }

    /**
     * The locale decision, pinned.
     *
     * Without this, the exclusion in `literalPlaces()` is only a comment: a
     * later "tidy-up" of that loop would leave every assertion green (the
     * ceiling is a number, and the tree is under it again once nobody looks)
     * while the counter silently went back to charging seed data. A rule that
     * decides what IS a duplicate deserves an assertion that says so.
     */
    #[Test]
    public function aLocaleCodeIsDataRatherThanARepeatedName(): void
    {
        [, $where] = $this->literalPlaces();

        $offenders = [];

        foreach ($where as $file => $literals) {
            foreach ($literals as $literal) {
                if (self::isLocaleCode($literal)) {
                    $offenders[] = $file . ': ' . $literal;
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            'A locale code is data about a language, not a second name for the constant that'
            . ' happens to hold one — it must not be counted as a re-spelt owned value.',
        );
    }

    /**
     * Rule 3. The ratchet that catches the cheapest wrong fix.
     */
    #[Test]
    public function theDeclarationCountDoesNotRise(): void
    {
        // A ruler does not measure itself. This file holds the ceilings, so
        // counting its own constants would mean the gate's next edit — including
        // its own approval list — moves the number it is meant to hold. Rule 1
        // still reads it, so a duplicated value in a gate is still caught.
        //
        // The same exclusion covers every other file in this directory, and that
        // is a deliberate widening rather than a convenience: a gate that exempts
        // only itself can be outgrown by adding a constant to a sibling test.
        // `MetricRegistryResolutionTest` did exactly that on the day it was
        // written — one `REGISTRY` constant took the count from 241 to 242, and
        // the honest fix was to exempt the gates, not to raise the ceiling.
        $declarations = array_values(array_filter(
            $this->declarations(),
            fn (array $declaration): bool => !in_array($declaration['file'], self::GATE_FILES, true),
        ));

        $count = count($declarations);
        $names = count(array_unique(array_column($declarations, 'name')));

        self::assertLessThanOrEqual(
            self::MAX_DECLARATIONS,
            $count,
            sprintf(
                'const declarations rose above %d (now %d). If a duplicate was fixed by'
                . ' adding a constant, the fix moved the problem and the tree grew.',
                self::MAX_DECLARATIONS,
                $count,
            ),
        );

        self::assertLessThanOrEqual(
            self::MAX_NAMES,
            $names,
            sprintf(
                'distinct const names rose above %d (now %d). A new name for an existing'
                . ' value is the same defect wearing a different hat.',
                self::MAX_NAMES,
                $names,
            ),
        );
    }

    /**
     * Owner-keyed literal count. Kept separate from rule 1 so the failure text
     * can say which number moved.
     *
     * @return array{int, array<string, list<string>>}
     */
    private function literalPlaces(): array
    {
        $owners = [];

        foreach ($this->declarations() as $declaration) {
            // Rule 1 reads the gates; the ceiling does not. A gate constant
            // naming its own subject (`KERNEL_VOCABULARY = 'st'`) would
            // otherwise turn every production default argument into a literal
            // owned by the gate, and raise the ceiling for measuring the tree.
            if (in_array($declaration['file'], self::GATE_FILES, true)) {
                continue;
            }

            if (null === $declaration['value'] || !$this->isQuotedString($declaration['value'])) {
                continue;
            }

            $owners[$declaration['value']][$this->ownerKey($declaration['file'])] = true;
        }

        $places = 0;
        $where = [];

        foreach ($this->files() as $file) {
            $relative = $this->relative($file);

            // The gates are excluded from the CEILING, not from rule 1. The
            // remaining entries in MULTI_NAME_EXEMPTIONS are necessarily
            // string literals spelled in this file, and a ceiling that the
            // ledger's own reasons inflate can never fall again. Recording a
            // reason is what makes a collision tolerated; counting the
            // tolerance as duplication is a ratchet that tightens itself every
            // time someone writes down WHY. Rule 1 still reads these files,
            // so a duplicated value declared by a gate is still caught.
            if (in_array($relative, self::GATE_FILES, true)) {
                continue;
            }

            $owner = $this->ownerKey($relative);

            foreach ($this->stringLiterals($file) as $literal) {
                if (!isset($owners[$literal]) || isset($owners[$literal][$owner])) {
                    continue;
                }

                // A locale code is data about a language, not a name for the
                // constant that happens to hold one — see `isLocaleCode()`.
                if (self::isLocaleCode($literal)) {
                    continue;
                }

                $places++;
                $where[$relative][] = $literal;
            }
        }

        return [$places, $where];
    }

    /**
     * Whether the literal spells a locale code — data, not a second name for a
     * constant.
     *
     * Rule 2 needed a decision here and the measurement supplied it: `'sk_SK'`
     * was 132 of 526 counted places. 84 of those were
     * `Locales/…/SeedData.php`, the file this gate's own failure message calls
     * CORRECT ("seed data is not a constant, and making it one would be
     * worse"); the rest were Locales fixtures, a shell-copy test and the
     * themes' `html lang` assertions. One value, a quarter of the ceiling, and
     * every counted place was right.
     *
     * The reason it is data: a locale code names a LANGUAGE, while the constant
     * that owns it names this tree's DEFAULT language.
     * `ContentLocaleMapper::FALLBACK_DEFAULT` is what makes `'sk_SK'` an owned
     * value at all, but a test saying "resolve this key for `sk_SK`" is not
     * renaming the default — and forcing it to import Core's content mapper
     * would make a locale fixture describe a setting it has no opinion about.
     * So the value leaves rule 2 (how many places re-spell it) and stays in
     * rule 1 (how many NAMES it has): a second constant holding `sk_SK` is
     * still the collision this file exists to report.
     *
     * Matched by shape rather than kept as a list, because a list of locale
     * codes is another vocabulary to maintain and to rot —
     * `MULTI_NAME_EXEMPTIONS` needs a staleness check for exactly that reason —
     * while `xx_YY` is the shape every producer of a locale already uses.
     */
    private static function isLocaleCode(string $literal): bool
    {
        $bare = trim($literal, "\"'");

        return 1 === preg_match('/^[a-z]{2}_[A-Z]{2}$/', $bare) ? true : false;
    }

    /**
     * Catalogue entry and installed slice are the same text twice: without
     * this, every constant in `src/Modules/X` reads as a second site for
     * `modules/X` and the ceiling doubles for no reason.
     *
     * The catalogue has two shapes: `modules/X/` and `modules/Themes/X/`. The
     * grouped path is resolved through `ModuleCatalog`, not guessed here — a
     * theme whose key still read `modules/X/` would look like a THIRD site for
     * every constant it spells, and the ratchet would rise on a move that
     * changed no code.
     */
    private function ownerKey(string $file): string
    {
        if (!str_starts_with($file, 'src/Modules/')) {
            return $file;
        }

        $relative = substr($file, strlen('src/Modules/'));

        // The tree has the catalogue's shape: a grouped module's slice is
        // `src/Modules/<Group>/<Name>/…`, so the group segment is part of the
        // key, not of the module's name.
        $segments = explode('/', $relative, 2);
        $first = $segments[0];
        $rest = isset($segments[1]) ? '/' . $segments[1] : '';

        if (in_array($first, ModuleCatalog::catalogueGroups(), true)) {
            $nested = explode('/', $rest, 3);
            $name = $nested[1] ?? '';
            $rest = isset($nested[2]) ? '/' . $nested[2] : '';

            return 'modules/' . $first . '/' . $name . $rest;
        }

        return $this->catalogueRelative($first) . $rest;
    }

    /**
     * `modules/<Name>` or `modules/<Group>/<Name>`, as the catalogue resolves
     * it. Falls back to the flat path for a slice with no catalogue entry, so
     * an installed-only module keeps its own key instead of colliding with one.
     */
    private function catalogueRelative(string $name): string
    {
        if (isset($this->cataloguePaths[$name])) {
            return $this->cataloguePaths[$name];
        }

        $path = ModuleCatalog::fromAppPaths()->cataloguePath($name);

        return $this->cataloguePaths[$name] = null === $path
            ? 'modules/' . $name
            : substr($path, strlen(APP_BASE_PATH) + 1);
    }

    /** @return list<string> */
    private function files(): array
    {
        $found = [];

        foreach (self::SCOPE as $relative) {
            $base = APP_BASE_PATH . '/' . $relative;

            if (!is_dir($base)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo) {
                    continue;
                }

                if (!$file->isFile() || 'php' !== $file->getExtension()) {
                    continue;
                }

                $path = $file->getPathname();

                // Build output: copied bytes from the frontend, not declarations.
                if (str_starts_with($path, APP_BASE_PATH . '/public/dist/')) {
                    continue;
                }

                $found[] = $path;
            }
        }

        sort($found);

        return $found;
    }

    private function relative(string $file): string
    {
        return substr($file, strlen(APP_BASE_PATH) + 1);
    }

    /**
     * Every string literal in a file, flat.
     *
     * Not keyed by line: `assertSame('x', $row['y'])` puts two literals on one
     * line, and keying by line let the second overwrite the first — dropping
     * precisely the values a test asserts, which are the ones rule 2 is about.
     *
     * @return list<string>
     */
    private function stringLiterals(string $file): array
    {
        $out = [];

        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (is_array($token)
                && T_CONSTANT_ENCAPSED_STRING === $token[0]
                && $this->isQuotedString($token[1])
            ) {
                $out[] = $token[1];
            }
        }

        return $out;
    }

    /**
     * Tokens that can form part of a constant's type. `array` is T_ARRAY and
     * `static` is T_STATIC, so a T_STRING-only list loses every `const array`.
     *
     * @var list<int>
     */
    private const array TYPE_TOKENS = [
        T_STRING,
        T_ARRAY,
        T_CALLABLE,
        T_STATIC,
        T_NS_SEPARATOR,
        T_NAME_QUALIFIED,
        T_NAME_FULLY_QUALIFIED,
        T_NAME_RELATIVE,
    ];

    /**
     * Every `const NAME = …` declaration in the scope, typed ones included.
     *
     * @return list<array{file: string, name: string, value: ?string, line: int}>
     */
    private function declarations(): array
    {
        $found = [];

        foreach ($this->files() as $file) {
            foreach ($this->declarationsIn($file) as $declaration) {
                $declaration['file'] = $this->relative($file);
                $found[] = $declaration;
            }
        }

        return $found;
    }

    /**
     * @return list<array{file: string, name: string, value: ?string, line: int}>
     */
    private function declarationsIn(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $found = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || T_CONST !== $tokens[$i][0]) {
                continue;
            }

            $nameIndex = $this->nameIndexAfterConst($tokens, $count, $i);

            if (null === $nameIndex) {
                continue;
            }

            $assign = $this->skipSpace($tokens, $count, $nameIndex + 1);

            if ('=' !== ($tokens[$assign] ?? null)) {
                continue;
            }

            $value = $this->literalValue($tokens, $count, $assign + 1);

            $found[] = [
                'file' => '',
                'name' => $tokens[$nameIndex][1],
                'value' => $value,
                'line' => $tokens[$i][2],
            ];
        }

        return $found;
    }

    /**
     * The index of the constant's NAME, whether or not a type precedes it.
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return int|null
     */
    private function nameIndexAfterConst(array $tokens, int $count, int $constIndex): ?int
    {
        $cursor = $this->skipSpace($tokens, $count, $constIndex + 1);
        $start = $cursor;

        while ($cursor < $count) {
            // An element is a token ARRAY or a bare character — `?` and `|`
            // arrive as one-character strings, which is why this is not called
            // `$token`: a security linter reads that name as a credential.
            $element = $tokens[$cursor];

            if (!is_array($element)) {
                if ('?' === $element || '|' === $element) {
                    $cursor = $this->skipSpace($tokens, $count, $cursor + 1);

                    continue;
                }

                break;
            }

            if (!in_array($element[0], self::TYPE_TOKENS, true)) {
                break;
            }

            $next = $this->skipSpace($tokens, $count, $cursor + 1);
            $after = $tokens[$next] ?? null;

            if (is_array($after)
                && T_STRING === $after[0]
                && 1 === preg_match('/^[A-Z][A-Z0-9_]*$/', $after[1])
            ) {
                return $next;
            }

            if (is_array($after) && in_array($after[0], self::TYPE_TOKENS, true)) {
                $cursor = $next;

                continue;
            }

            // A type token with nothing type-like or name-like after it was
            // the name all along — this is the untyped `const NAME = …` case.
            return $cursor;
        }

        if ($start === $cursor) {
            $token = $tokens[$cursor] ?? null;

            if (is_array($token)
                && T_STRING === $token[0]
                && 1 === preg_match('/^[A-Z][A-Z0-9_]*$/', $token[1])
            ) {
                return $cursor;
            }
        }

        return null;
    }

    /** @param array<int, array{0: int, 1: string, 2: int}|string> $tokens */
    private function skipSpace(array $tokens, int $count, int $from): int
    {
        while ($from < $count && is_array($tokens[$from]) && T_WHITESPACE === $tokens[$from][0]) {
            $from++;
        }

        return $from;
    }

    /**
     * A single scalar literal, or null for anything computed.
     *
     * @param array<int, array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function literalValue(array $tokens, int $count, int $from): ?string
    {
        $index = $this->skipSpace($tokens, $count, $from);
        $token = $tokens[$index] ?? null;

        if (!is_array($token)) {
            return null;
        }

        $value = match ($token[0]) {
            T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER => $token[1],
            default => null,
        };

        if (null === $value) {
            return null;
        }

        // A following operator means the declaration's value is computed:
        // `'data' . DIRECTORY_SEPARATOR . 'blog-taxonomy.json'` is one path, not
        // a constant holding the string `'data'`. Reading only the first
        // fragment made `TaxonomyService::REGISTRY_FILE` the owner of every
        // `'data'` in the tree, and charged three storage-directory literals
        // against a value it never claimed.
        $after = $this->skipSpace($tokens, $count, $index + 1);

        return in_array($tokens[$after] ?? null, [';', ','], true) ? $value : null;
    }

    /** Not `isString()`: that name is a final method on PHPUnit's Assert. */
    private function isQuotedString(string $raw): bool
    {
        return str_starts_with($raw, "'") || str_starts_with($raw, '"');
    }
}
