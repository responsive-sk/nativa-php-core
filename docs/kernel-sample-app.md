# The kernel-only sample app

The articles make claims a reader cannot check by running anything.
The tree boots empty.
It answers `/`, `/robots.txt` and `/sitemap.xml`,
and `/docs` and `/mark` are 404.
A module goes in and out with one command each.
Every claim in that list already has a test.
What was missing is an application.

That is what this page adds.
It is the run that turns those claims into a tree a reader can
assemble from a commit, without a module and without `vendor/`.

## What the sample app is

The sample app is an export profile, not a second tree.
`bin/build/export-core.sh` turns a commit into a published tree from a profile
directory.
`bin/export/kernel/profile.json` is the profile for this app.
It installs nothing.
The exported `src/Modules` carries only the four kernel slices.
They are `Core`, `Database`, `Tooling` and `KernelTheme`.
The catalogue under `modules/` ships whole.
A catalogue is not an installation.
`module:add` is one of the claims, and a catalogue is what makes it runnable.

```sh
bin/build/export-core.sh --profile bin/export/kernel --to ../kernel-sample
```

Measured on 2026-12-11 at commit 4a8c4d5f, the tree carries 1 338 files.
It installs no feature module.
It carries no `vendor/`.

## What it answers

```sh
cd ../kernel-sample
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

| Request | Status | Why |
|---|---|---|
| `/` | 200 | the kernel theme renders its welcome page |
| `/robots.txt` | 200 | the kernel owns the crawl surface |
| `/sitemap.xml` | 200 | the kernel sitemap carries its own entries |
| `/ard.json` | 200 | the agent manifest answers with no contributors |
| `/docs` | 404 | Docs is a module |
| `/mark` | 404 | the admin is a module |
| `/nope` | 404 | the tree has no such path |

These are the statuses `KernelOnlyBootTest` asserts through the kernel.
They are read back over HTTP here, on the exported tree.
Absence is an answer.
No provider, no route and no gate each produce a kernel default or a 404.
None of them produces a 500.

## The module round trip

The catalogue is real, so the round trip is real.
`Scratch` is a leaf with one route and no dependency.

```sh
php bin/nativa module:add Scratch
php bin/nativa module:remove Scratch --force
```

Measured on the same tree, with the server answering `/scratch` between the two
commands:

```text
Installed 'Scratch': 1 file(s) copied to src/Modules/Scratch/.
GET /scratch -> 200
Removed 'Scratch': the slice is gone.
No leftover data: no module database, no tracked uploads,
no frontend package entry in this tree.
```

The tree hash, with `storage/{data,logs,cache,sessions,uploads}` excluded,
is `03d5123d9bbc4e1da1a5de579bf42a9424096158c0a959a35b0ae8f5009329c4`
before and after the round trip.
`ModuleLifecycleTest` owns that rule.
This run is the same measurement on the exported app.

## One correction, measured

`php bin/nativa module:list` reports `Installed (1): KernelTheme`.
The list is not empty, because `KernelTheme` is one of the four kernel slices.
A kernel-only tree prints no feature module.
The count of one is the slice the kernel keeps to render `/` with no theme
installed.
The prose that says "no installed module" means no feature module.
This page states the difference rather than rounding it away.

## Choose a set at export time

The kernel-only profile is the default, not the only answer.
`bin/build/install-sample.sh` asks for a module set, a theme and a deploy
identity.
It expands the closure from `modules/catalogue.json` and hands the exporter
one explicit overlay.
The profile in the commit stays the base, and the overlay may change
only `install_modules`, `modules`, `themes`, `deploy`
and `migrate_before_tests`.
The installer itself is pruned from every export.

On a terminal it prompts; a pipe must name its choice:

```sh
bin/build/install-sample.sh --modules=Blog --theme=boson \
  --site-name="Kernel Sample" --locale=sk_SK --to=../sample-blog
```

`--modules` takes comma-separated names, `--all` selects every catalogue entry
except `Scratch`, and `--none` keeps the kernel only.
`--check` exports into a temporary tree and runs its suite.
A target that already holds a tree is refused until the run adds `--force`.
The exporter owns that replacement.
It keeps the checkout's `.git` and the runtime state beside it
(`storage/data`, `public/dist` and the rest), and replaces only the files
the export owns.
A run against `dist/resp` therefore keeps that tree's accounts and bundles.
`--print-profile` prints the resolved overlay and exports nothing.

On a terminal with `dialog` or `whiptail`, the choice is a set of forms.
They arrive in one order:
the target directory, the modules, the themes and the active one,
the settings, then the engine.
The target box opens on `--to` when the flag was given,
and on `dist/<profile slug>` otherwise,
which is the tree the deployment artifact is built from.
A run without `--to` therefore lands at `dist/kernel` here,
and its summary prints `target: <path>` before it asks for confirmation.
The plain prompt path asks the same questions in the same order.
`--no-form` keeps those prompts.
A pipe must still name its choice.

`--print-profile` and `--print-command` draw no form at all.
They export nothing, and their flags already carry every value they print.

The settings screen holds the six values the export writes.
They land in `config/deploy.php`:
the site name, the description, the timezone, the locale,
the admin address and the mail sender.
It asks the operator address too when the run creates that account.
A `--no-operator` run leaves the box out.
The password never goes into a box, because a box echoes what it holds.
It stays the hidden prompt under the form, and an empty answer generates one.
The summary prints the settings it will write, and only the ones that were
set.
An empty box keeps the seed, so no line claims a value nobody chose.

`--db` names the engine the new tree boots with.
It takes `sqlite`, `pgsql` or `mariadb`.
`mysql`, the spelling PDO reports for MariaDB, is accepted too,
and it is stored as `mariadb`.
A server engine needs `--db-dsn`.
MariaDB also reads `--db-prefix`, which defaults to `nativa`.
The installer writes `storage/config/database.json` into the new tree
and never into this checkout.
`sqlite` is the kernel default, and naming it writes the same file explicitly,
while a run without `--db` writes no file and keeps SQLite.
The engine menu asks the same questions.
Its DSN box opens on a full DSN,
and an emptied box is refused before the export.

The export then builds its bundles.
`bin/build/build-assets.sh` reads the themes and modules the new tree carries,
builds only their packages, and then checks every theme's manifest.
The check also confirms that each file the manifest names exists.
A tree with two themes therefore builds two packages,
not every package the source workspace holds.
`--no-assets` skips the build, and `--check` never runs it,
because the suite does not read the bundles.

A non-kernel theme adds its own module, and its closure, because a theme
is a module.
`--themes=boson,griffe` ships a selection instead of one.
Each named theme installs like any module, and the overlay names the shipped
list in `themes`, so the export prunes every theme slice, bundle and Frontend
package the set does not name.
`--theme` picks the one the site boots with.
Without `--theme` the first of the list is active.
The form asks the same two questions.
It shows a checklist of themes to ship, and then the active one,
and it skips the second question when only one theme was checked.
Any identity key, or a non-kernel theme, adds `Settings` and its closure,
because that is where the values are stored.
When `Settings` is in the set, the exporter migrates before the suite runs.
`Scratch` is never offered.
The lifecycle fixture exists only in the kernel-only catalogue.

## Three measured samples

The first two runs used commit `cf25a90f` and ran `--check` first.
The counts below are the written trees.
The third was measured on 2026-12-13
from a working tree on top of `23016054`,
before the form's order and settings screen were committed.

### One leaf, no admin

```sh
bin/build/install-sample.sh --modules=Health --theme=kernel \
  --to=/tmp/nativa-sample-health
```

The closure is `Health` alone.
It has no dependency, and no identity was set.
The tree carries 1 730 files, a catalogue of 1 entry and 2 installed slices,
`Health` and `KernelTheme`.
Its suite discovers 453 tests and skips 63 whose subject the tree does not
carry.
The panel check prints `ok  Cardboard is not installed; no panel to check`.

| Request | Status |
|---|---|
| `/` | 200 |
| `/health` | 200 |
| `/blog` | 404 |
| `/mark` | 404 |
| `/docs` | 404 |
| `/nope` | 404 |

`module:list` reports `Installed (2): Health, KernelTheme`.
It reports `Catalogued (1): Health`.

### The content set

```sh
bin/build/install-sample.sh --modules=Blog --theme=boson \
  --site-name="Kernel Sample" --locale=sk_SK --to=/tmp/nativa-sample-blog
```

The installer added `Boson` for the theme and `Settings` for the identity.
The closure added `Audit`, `Auth`, `Cardboard`, `ContentLocale`, `Locales`,
`Markdown`, `Media`, `Navigation`, `Notifications`, `Outbox`, `PageCache`,
`Pagination`, `Queue`, `Security`, `Uploads`, `Users`, `Validation`.
That is 20 catalogue entries and 21 installed slices with `KernelTheme`.
The tree carries 2 642 files, and its suite discovers 1 093 tests
and skips 54.
`config/deploy.php` carries three keys.
They are `theme => boson`, `site_name => Kernel Sample` and `locale => sk_SK`.
`php bin/nativa migrate` creates the module databases first.
`php bin/nativa settings:profile` then applies `config/deploy.php`.
That is where the theme and the identity land, and where the site gets both.
Until it runs, the tree serves the kernel theme under the default name,
however many themes it carries.

| Request | Status |
|---|---|
| `/` | 200 |
| `/blog` | 200 |
| `/mark` | 200, with the account the installer created |
| `/health` | 404 |
| `/docs` | 404 |
| `/nope` | 404 |

`module:list` reports `Installed (21)`, `Catalogued (20)` and one theme,
`Boson`.

### A client tree with a theme and settings

```sh
bin/build/install-sample.sh --modules=Blog --theme=boson \
  --site-name="Klient" --locale=sk_SK --timezone=Europe/Bratislava \
  --admin-email=admin@klient.test --mail-from=no-reply@klient.test \
  --operator-email=admin@klient.test --no-assets \
  --to=/tmp/nativa-client-2026-12-13
```

The installer added `Boson` for the theme, `Settings` for the identity
and `Setup` for the account owner.
The tree carries 2 712 files.
`config/deploy.php` carries six keys.
A re-run of `settings:profile` in the new tree prints them back:

```text
settings:profile: 6 key(s) applied from /tmp/nativa-client-2026-12-13/config/deploy.php
  theme=boson
  site_name=Klient
  timezone=Europe/Bratislava
  admin_email=admin@klient.test
  mail_from=no-reply@klient.test
  locale=sk_SK
```

`--no-assets` skipped the bundle build, so this tree's theme was not rendered
in a browser.
The export's own messages and the settings read-back are what this run
measured.

## Where the module shows up

An installed module answers on its own route first.
`Health` is `/health` and `Blog` is `/blog`.
The panel is the second surface, and it is the one that surprises.

The export seeds no operator account.
Every `/mark` path answers 302 until one exists.
Measured on the 21-slice sample above, `users` held no row and `/mark`,
`/mark/articles` and `/mark/settings/modules` all redirected to `/login`.
The panel looked like a tree of no modules, and it carried twenty-one.

The installer closes that gap at the end of the export.
It runs `php bin/nativa migrate` in the new tree.
Then it runs `user:operator` with a password from `--operator-password`
or from its prompt.
A run without a password generates one and prints it once.
The step reads the resolved target, not the flag,
so a run that took the profile's default still creates its account.
It prints what the command answered (`created`, `updated` or `unchanged`)
with the path of that tree's `storage/data/users.db`.
A re-run against the same tree therefore says `unchanged`
instead of claiming a second account.
A tree missing `Cardboard` or `Users` prints which slice it lacks.
That is the whole step.
`--no-operator` leaves the tree without an account, and no development
default is ever written into it.

A set that carries `Users` also carries `Setup`.
The wizard is the only way into a panel on a host with no shell,
so a tree built with `--no-operator` still answers `/setup`
while `users` holds no row.
A set without `Users` does not gain the wizard,
because the account owner is what the wizard provisions.

A tree exported that way has a second path to its first account:
the `Setup` module's first-run wizard.
`GET /setup` answers while `users` holds no row and `storage/data/setup.lock`
does not exist.
Either fact closes it.

The engine step writes `storage/config/database.json` for a server engine
and nothing for SQLite, which keeps the kernel default.
It carries the choice in the session, because the SQLite branch writes
no file to read it back from.
The account step migrates, writes the six identity keys through the settings
owner, and hands the account to `OperatorAccountProvisioner`.
That is the same service `user:operator` calls.

A successful run writes `storage/data/setup.lock`.
The file holds `created_at` and the engine name, and nothing else.
The answer is 303 to `/login`, and every `/setup` path answers 404 after that.

This is the path a shared host uses.
Such a host has no shell for `php bin/nativa user:operator`.
Measured on an exported sample with `--no-operator` on 2026-12-12:
`GET /setup` 200, `POST /setup/engine` 303 to `/setup?step=account`,
`POST /setup/account` 303 to `/login`, `/mark` 200 after signing in, and `GET
/setup` 404 afterwards.

The account works the same either way.
After it exists, `/mark` answers 200, and its sidebar carries Blog,
Media, Users, Settings, Audit, Queue, Outbox, Notifications and Locales.

`/mark/settings/modules` answers the request's question directly.
It lists every catalogued module beside its installed slice and carries
install, uninstall and reinstall, and it needs `Cardboard` and `Settings`.
The sidebar is selective.
A module appears there only when it declares `#[AsCardboardNavItem]`, and only
for an account holding the named permission.
`Health`, `Auth` and `Pagination` declare none, so each is a route and one row
on that list, never a sidebar entry.

## What an installed export keeps

The kernel-only prune list drops `docs`, `Frontend`, `themes`, the article
corpus and `public/demo`.
An installed export keeps them.
A module test opens those paths by name, and the exclusion list
cannot be chosen per module.
`bin/export/kernel/prune.installed.txt` is the shorter list; `prune.txt` stays
the kernel-only default.
The installed `.gitignore` also tracks `src/Modules`.
A clone boots the chosen set without an install step.
The marker carries `"overlay": true`, which is how a tree says which state it
is in.

A profile authored for an installed tree needs neither file.
The client profile is one.
Its `prune.txt` and `.gitignore` already describe
client sites with their modules installed, and the exporter reads them
when the named variants are absent.
The installer therefore asks for the pair only from a kernel-only profile,
and `--profile=bin/export/resp` resolves a request without them.

## What the check runs

```sh
bin/build/export-core.sh --profile bin/export/kernel --check
```

Measured on 2026-12-11 at commit 4a8c4d5f, the kernel-only run lints every
exported PHP file and validates the composer manifest.
It discovers 2 073 tests.
Of those, 1 698 skip because their subject is a module this app does not
install.
The exclusions live in `bin/export/kernel/phpunit.exclude`, one path and one
reason per line.
The two installed runs above ran the same checks and are green.

## Where each claim is owned

| Claim | Owner |
|---|---|
| a kernel file may not import a module | `KernelCouplingTest` and `make mago-guard`, with the one recorded exception in [kernel edges](kernel-edges.md) |
| the six surfaces | `KernelOnlyBootTest` |
| the removal round trip | `ModuleLifecycleTest` |
| the four slices and the ports | [kernel edges](kernel-edges.md) |
| the catalogue and the installed slice | [modules](modules.md) |
| the install path | [quickstart](quickstart.md) |
| the export-time choice | `SampleProfileContractTest` and `SampleInstallerTest` |
| the overlay's five keys | `ExportOverlayContractTest` |
| the installed state's prune and ignore lists | `prune.installed.txt` and `.gitignore.installed` |

This page adds the app and the measured run.
It does not restate a contract another document owns.
This guide and its contract test landed one commit later.
An export of a later commit carries more files and tests than that run.
