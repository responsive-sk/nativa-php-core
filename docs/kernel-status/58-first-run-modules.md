# Boot 93: the wizard chooses modules

Boot 92 gave a shared host a wizard that creates the account.
It did not give that host a way to change what the site runs: the panel can
install modules, and the panel needs the account, so the set an artifact ships
was whatever the build copied.
This round adds one step between the engine and the account, and it reuses the
installer instead of growing a second lifecycle.

## The catalogue is the list, and the artifact may not have one

The step renders `ModuleCatalog::catalogued()`, the same catalogue the panel and
`module:add` read.
A `build-dist.sh` artifact is an allow-list, and `modules/` arrives only with
`--with-catalogue`, so the deployment this step was written for carries no
catalogue at all.

Measured on a default build (`bash bin/build/build-dist.sh --skip-assets
--skip-smoke --to /tmp/dist-plain`):

| question | answer |
|---|---|
| the script's own step line | `Catalogue left out (the default): the artifact carries Modules once` |
| `ls /tmp/dist-plain/modules` | absent |
| `src/Modules/Setup`, `src/Modules/Users` | present |
| `GET /setup/modules` | 200, `0` checkboxes, `0` rows, the sentence naming `--with-catalogue` |

The page therefore has two states, and the empty one is content rather than a
failure: the operator reads why there is nothing to tick, and the build that
would change that is named.
Shipping the catalogue by default is a build decision with the duplication the
script already reports, so it stays out of this round.

## A batch is one plan

`ModuleInstaller::installAll()` resolves the union of the selected roots into one
plan with the walk `addWithDependencies()` already owns, so the cycle check, the
uncatalogued-dependency refusal and the dependency order are the same code.
An installed tick is skipped before the walk: `installPlan()` refuses an
installed root on purpose, and a page that lists every entry may post one.

One `applyPlan()` now serves both entry points. The rollback rule is the same
fact for one root and for a batch (remove in reverse order, invalidate the
caches once, rethrow the original error), and a second copy of it would be the
kind of duplicate this tree counts as a defect.
An empty list returns before the lock.

Measured: `ModuleInstallAllTest` runs 7 tests and 23 assertions against a
throwaway catalogue, including a shared dependency planned once, an installed
tick that copies nothing, a cycle, and a failed copy that rolls back a slice
another root owned.

## The routes and the step

`SetupAction` carries five class attributes, all on the class, with `modules`
for the GET and `modulesInstall` for the POST.
`handle()` is unchanged: `/setup` still answers the engine step or the account
step, and there is no `?step=modules` branch, because one page with two
addresses is the second front end this round exists to avoid.

The guard is the wizard's `available()` answer, unchanged, so the step answers
404 on a claimed tree and on a tree whose `Users` slice is absent.

Measured on the `--with-catalogue` artifact, after removing `Questions` from
`src/Modules` and its database, so one row was genuinely absent:

| step | answer |
|---|---|
| `GET /setup` | 200 |
| `POST /setup/engine` (`sqlite`, empty DSN and prefix) | 303 to `/setup?step=account` |
| `GET /setup/modules` | 200, `44` checkboxes, `43` of them installed, the absent row naming 11 dependencies |
| `POST /setup/modules` (`Questions`) | 303 to `/setup?step=account` |
| `src/Modules/Questions` | present before the account exists |
| `storage/data/questions.db` | absent before the account step |
| `POST /setup/account` | 303 to `/login`, `storage/data/setup.lock` written |
| `storage/data/questions.db` tables | `questions`, written by the account step's migrator |
| `GET /login` | 200 |
| `GET /setup/modules`, `GET /setup` | 404, 404 |

The `Setup` suite went from 35 tests and 116 assertions to 51 and 172.
`module:show Setup` reports `identical` at 20 files, and the module's closure is
still `Security, Settings, Users`: `SetupModules` imports `Modules\Tooling`,
which is kernel code, so the wizard's closure did not grow.

`config/setup.php` proposes `['Cardboard', 'Users']`. `Cardboard` does not
require `Users`, and `LoginAction` lives in `Users`, so a set of `['Cardboard']`
would close the wizard onto a 404.

## What the round did not close

- **A default artifact still ships no catalogue.** The step says so, and the
  docs name `--with-catalogue`; making it default is a build change with a
  duplication cost the build already measures.
- **A tree without `Users` answers 404 on the module step.** The guard is one
  rule, and a module list the wizard could not close would be a dead end.
- **The closure union was not exercised end to end on this tree.** Every
  database module is installed here and only `Scratch` was absent, so the walk
  installed one leaf. The union is covered by the fixture catalogue in
  `ModuleInstallAllTest` and `SetupModulesActionTest`, not by the artifact walk.
- **PHPStan does not read `modules/`.** `composer phpstan` covers the
  `ModuleInstaller` edit; `make lint` and `make mago-lint` are what read
  `SetupModules`.
- **No browser was opened.** The step was read over HTTP only.

## Gates

Measured on 2026-12-13, each with the exit status read from the command itself:

| gate | answer |
|---|---|
| `make lint` | exit 0 |
| `composer phpstan` | exit 0, 249 files, no errors |
| `composer cs-fix-dry` | 0 of 257 files fixable |
| `composer rector-dry` | exit 0 |
| `vendor/bin/phpunit modules/Setup/tests tests/Modules` | 133 tests, 552 assertions |
| `vendor/bin/phpunit tests/Architecture/ScenarioTestBindingContractTest.php` | 4 tests, 15 assertions |
| `make mago-lint` | 0 issues |
| `make mago-guard` | 0 issues |
| `make core-export-check` | green, 1 656 tests, 1 220 files |
| `php bin/nativa module:show Setup` | `identical`, 20 files |
| `openspec validate setup-module-selection --type change --strict` | valid |

`Setup` alone is 51 tests and 172 assertions, `tests/Modules` alone is 82 and
380.
The delta's scenarios carry 0 `PINS: none`: each names a method in those two
suites, so the archive moves no exemption allowance.
