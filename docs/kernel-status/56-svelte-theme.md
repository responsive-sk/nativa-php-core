# Boot 91: a Svelte theme that keeps the page working without it

The question was whether a Svelte theme is possible in a tree whose kernel
renders HTML in PHP. It is, but only in the shape the tree already preaches:
the server owns the document and the framework owns one behaviour, so the
answer is measured as "what does the page lose when the script does not run"
rather than "how much did we move into the browser".

## What a theme costs, measured

`modules/Themes/Iskra` is three files and 31 KB: the class, one stylesheet,
one test. `Frontend/packages/iskra` is the fourth piece the contract does not
see, because `module:add` copies the module and the build source stays in the
frontend workspace.

The bundle is one self-contained file, 31 768 B, compiled by the same factory
every other theme uses (`target: 'es2015'`, `manifest.json` beside the output,
the `@layer` strip). The factory gained one option, `plugins`, because Svelte
is a plugin rather than a bundler: the target, the manifest, the output
directory and the strip stay the factory's decisions, which is what ADR 0001
asks a new theme to prove.

The page's stylesheet is the module's `assets/critical/iskra.css`, 8 106 B,
inlined on every surface. The package imports no CSS on purpose. A built copy
beside the module sheet would be the same rules twice, and two copies of one
fact is the defect this repository treats as documentation. The manifest
therefore has no `css` key, which `PageAssetBudgetTest` reads correctly: an
entry that ships JavaScript only falls back to the theme's critical list.

## The two controls the first version was missing

The first read of the theme found it without a light/dark switch and with a
language pair that looked like muted text. Both were real: the shared handler
`FrontendLayout` inlines wires every `[data-theme-toggle]`, and the theme had
no such button and no second palette for it to reach.

The toggle is the header's button plus the dark token block, nothing else: the
pre-paint restore that reads the stored choice (or the OS preference) and the
click handler already ship with the layout, so the theme owns the markup and
the palette and no script. Both glyphs live in the DOM and the stylesheet
shows one at a time behind `[data-theme="dark"]`, with the moon as the default
so a reader with scripts disabled sees a control rather than a gap.

The language switch was present and too quiet to read as one. It is a bordered
pill pair now, the active locale filled, and the measurement behind it is the
same `availableLocales` the shell port answers: one locale renders no switcher,
because a switch to nowhere is furniture.

On every surface the page grew from 6 733 to 8 106 bytes of CSS and the JS
ceiling did not move, which is the shape a theme's control budget should have:
the shared behaviour is already paid for by the layout.

## What the reader loses without JavaScript

Nothing structural. The FAQ is three server-rendered `<details>` elements, so
every answer opens on its own with no script and no network. The island adds
the rule HTML cannot express, one answer open at a time, and it reveals its
hint only after it has mounted, so a reader without scripts is never promised
behaviour they will not get. That is the contract
`IskraThemeTest::theFaqOpensWithoutJavaScript` holds, and it is the reason the
component renders nothing at all: a component that rendered its own copy of the
questions would be a second owner of the markup.

## The gates the round had to move

- `config/page-budget.json` gained the theme's first ceiling, one row per
  surface, because a page with no budget is a page nothing notices growing.
- `ThemeAssetCompletenessTest::WITHOUT_HIGHLIGHT` names `iskra` with its reason:
  one behaviour and no highlighter, so code blocks render in one colour.
- `lekalo/modules/iskra/module.yaml` exists, because a catalogued module
  without a model slice is a module nobody wrote down.
- Two ownership ceilings moved by one each, with the reason recorded beside the
  number and in `docs/name-ownership.md`: `MAX_DECLARATIONS` 386 -> 387 and
  `MAX_NAMES` 293 -> 294 for `IskraTheme::FAQ`, `MAX_LITERAL_PLACES` 681 -> 682
  for the `en` the bilingual shell fixture spells.
- `tests/Theme/FrameworkThemeWiringTest` is the gate the framework claim did
  not have. `ThemeModule` says nothing about a compiler, so the claim lives in
  three files at once (the package's two dependencies, the Vite config's
  `plugins` call, and the component plus the runtime the bundle carries) and any
  one of them can rot alone. Two tests, split by what they need: the source half
  runs on any checkout, the artifact half needs `make assets`. Negative control,
  run 2026-12-08: moving `ExclusiveFaq.svelte` away fails the source half in
  one assertion, and moving it back is green.
- `docs/themes.md` now counts eight themes and lists the new file set with the
  date it was read.

## The state this was read in

- `make assets`: eight themes, `check-theme-bundles.sh` reports
  `themes=8 missing=0`.
- `php bin/build/module-catalogue.php --check`: 42 modules, up to date.
- `php bin/nativa module:show Iskra`: three files, closure `ContentLocale`,
  drift identical to the catalogue.
- `vendor/bin/phpunit modules/Themes/Iskra/tests tests/Theme tests/Architecture tests/Content`:
  156 tests, 4 405 assertions, green.
- the whole suite: 2 135 tests, 15 087 assertions, 21 skipped, green.
- PHPStan level 9 over the kernel scope: no errors. `make lint`, cs-fix dry,
  Rector dry and `make mago-guard`: clean. `make mago-lint` is red on one
  finding older than this round, `modules/Presentations/tests/PresentationPortTest.php`
  swallowing a `\PDOException`, and is not caused by the theme.

## The defect the theme exposed in another theme's test

`ErikThemeTest::liveSurfacesInlineTheActiveThemesOwnBuild` reads the live
homepage and asserts the active theme's build reached it. It took
`cssUrls($jsKey())[0]` unconditionally, which is undefined the moment the
active theme is the JavaScript-only one: the first run with `iskra` selected
answered with a PHP error instead of an assertion. The test reads the tagged
script when the build has no stylesheet now, so it asks the same question,
"does the active theme's own build reach the page", of both shapes. Measured
with `theme` set to `iskra`: 21 tests, 150 assertions, green; then the setting
went back to `boson`, the value `config/deploy.php` seeds.

That run also named an operator-state hazard worth writing down: the active
theme is a settings row, so a suite run against a checkout whose theme is
`iskra` measures a different site than one whose theme is `boson`. The row is
operator state, not a fact about the tree, and the suites that read it say so
by resolving the active theme rather than naming one.

Two of them cannot: `SiteHomepageTest` publishes "6 requestov" and the stack
diagram, and both are facts about the landing `config/deploy.php` deploys. With
`iskra` selected the same landing makes four requests and carries no diagram
chunk, which is a different page nobody has published numbers for. Those two
tests now read the profile's theme key through `ThemeResolver::THEME_SETTING`
and skip, naming both themes, when the run renders another one; the number is
still held whenever the deployment theme is the active one, and a deployment
that changes theme re-measures before it changes the sentence.

Measured with `iskra` selected: 24 tests in that file, 220 assertions, 2
skipped, green. The whole suite: 2 138 tests, 15 116 assertions, 21 skipped.

## What a browser showed

Read 2026-12-08 in headless Chromium against
`php -S 127.0.0.1:8099 -t public bin/dev/dev-server-router.php`. The screenshots
were read, not committed: a picture in git is a fact nothing checks.

- The shell holds at 1280 wide and at 390 wide. Below 40rem the nav is a
  menu: PHP renders the burger, the entry script writes
  `data-iskra-menu-ready` and that attribute is the only thing that hides the
  inline nav, so a reader without JavaScript keeps the wrapped row and never
  sees a button that does nothing. Read at 390 px on 2026-12-08: closed shows
  brand, burger, `SK`, `EN`, the mode glyph; a click opens `Domov`, `Články`,
  `Docs` as a full-width column with the border the header already owns, and
  the attribute the script toggles is the same one `aria-expanded` reports.
- The language pills read `SK` and `EN`. The locale codes the shell passes are
  `sk_sk` and `en_us`, a language and a market; the market stays in the href
  and `hreflang`, the label is the language.
- The menu costs 553 bytes of CSS and 620 bytes of JS on every surface
  (8106/31768 -> 8659/32388), recorded in `config/page-budget.json` with the
  reason.
- A blog 404 used to leave the theme. `/blog/<missing>` answered with
  `kernel-shell` and the starter theme's `st-hero` block, because four blog
  actions built their own not-found markup and passed no theme to
  `FrontendLayout::render`. Measured before the fix: 6 357 bytes, zero
  `iskra-shell`, `class="st-` present. After, the same URL is 14 364 bytes,
  `iskra-shell`, no `st-` class, `is-error__title` at the head of the active
  theme's error block. The four actions now call `ErrorPageRenderer::response`,
  the shared entry point `PageViewAction` already used, and
  `modules/Blog/tests/BlogNotFoundThemeTest.php` holds both halves against a
  return of the local markup.
- Dark mode repaints paper and ink and swaps the glyph: the header shows the
  moon in light and the sun in dark, and no token keeps its light value.
- The island, on the theme's own home surface as
  `bin/build/render-theme-pages.php` writes it: `data-iskra-hint` leaves
  `hidden` when the bundle runs, so the Svelte component mounted and found the
  markup PHP wrote. The three `<details>` render with the `+` marker the sheet
  adds.
- The live `/` is the Site module's landing, not the theme's. The served
  document carries no `data-iskra-faq`: the hero, the services and the FAQ are
  the module's own markup, and the Iskra bundle loads and finds nothing to
  mount on. The island is reachable where the theme renders the home surface,
  which is the demo renderer and a landing without the Site module, not
  responsive.sk as it is configured today.
- Not watched: a click on a question. Headless Chromium was driven with
  `--screenshot` only, so the exclusive-accordion rule is still read from the
  component's code rather than observed in a running page.

The gallery carries `iskra` as of 2026-12-08. It was two missing entries, not a
renderer that could not see the theme: `render-theme-pages.php` already wrote
the 14 pages (seven surfaces, two locales) with the bundle inlined, so the
work was `themes/gallery/vite.config.ts`, `scripts/pages.mjs` and a card. The
same pass wired `nativa`, whose pages were tracked but not in the build, and
left `ohniva` out: its pages reference `/themes/ohniva/*` binaries this public
repository does not ship, and rendered without them the fourteen pages carried
522 broken links. `make gallery-build`: 91 pages built and listed, 2 042
internal links, zero broken, fonts 2/2.
