# Boot 92: the wizard a shared host can reach

The panel could change everything except the two facts a new deployment does
not have.
A first account was reachable through `php bin/nativa user:operator`, and that
command is the reason the gap survived: every tree this project measured had a
shell.
A shared host has none, so a panel installed there answered 404 on `/mark`
forever and nothing said why.

## The wizard is a module, not a panel card

`Setup` is a catalogue module with three public routes and no `/mark` page.
The routes are class attributes, not method attributes: the router reads the
class, and the first export answered 404 on `/setup` while the methods carried
the attributes.
`GET /setup` renders the engine step, `POST /setup/engine` writes the engine
and answers 303 to the account step, and `POST /setup/account` writes the
identity, the account and the lock before it answers 303 to `/login`.

The guard is two facts and either one closes the wizard: a row in `users`, or
`storage/data/setup.lock`.
The account is the real guard, because the row is what makes a site a site;
the lock is the second lock, so deleting one file cannot reopen a tree
somebody already claimed.
A tree that never answered a request has no `users` table at all, and that
missing table reads as no account rather than as an error, which is the state
the wizard exists for.

A catalogue entry without the installed `Users` slice has no provisioner, so
the guard asks `class_exists()` before it answers anything and a wizard that
cannot create an account answers 404 rather than 500.
No test can unload a slice from its own process, so that branch is proved in a
child process with its own autoloader: the same script and the same empty tree
answer 200 with `Modules\Users` loadable and 404 without it.

## The step the session carries

SQLite writes no `storage/config/database.json`, so a step read from the
file's presence would send an operator who chose SQLite back to the engine
form forever.
`POST /setup/engine` stores the chosen driver in `$_SESSION['setup_engine']`
and `GET /setup` renders the account step from it, with the engine form as the
fallback when the session holds nothing.

The engine rules are the five `bin/build/install-sample.sh` already keeps, and
the PHP copy owns them: `sqlite`, `pgsql`, `mariadb`, the `mysql` alias stored
as `mariadb`, a DSN required for a server engine and refused for SQLite, and a
prefix matching `^[a-z][a-z0-9_]*$`.
A server target is probed through `DatabaseTargetProbe::tables()` before the
file is written, and a target that already holds tables under the prefix is
refused, because the wizard is not a migration.
A parity test runs the bash copy with each refused value, so the two cannot
drift without a red suite.

SQLite is the kernel default, and that default is the file's absence, so the
SQLite answer clears a file an earlier server attempt wrote:
`SetupEngine::apply()` removes it instead of ignoring it.
Ignoring it would leave the next request booting the engine the operator had
just left, while the form said sqlite.


The account step writes six settings keys through `SettingsRepository::set()`
in one transaction, validates `ll_CC`, `DateTimeZone` and
`FILTER_VALIDATE_EMAIL` before that transaction, and delegates the account
itself to `OperatorAccountProvisioner`, which is now the one owner of the
operator rows; `EnsureOperatorCommand` keeps its parsing, messages and exit
codes and calls the same service.

## The measurement that found the export gate

`SetupAbsenceTest` reads `bin/export/kernel/prune.txt` and
`bin/build/build-dist.sh`, which are the two rules that keep the slice out of
the kernel-only tree and inside the artifact.
`bin/export` is pruned from the generated tree, so the exported suite failed on
that missing fixture rather than on a defect, and the exclusion list now names
the test with that reason.
The `resp` profile needed no entry: it never carries the slice, so the file is
already absent and a second exclusion would name nothing.

## Measured

The exported sample was built at `38a431cf` with
`bin/build/install-sample.sh` over `Cardboard,Users,Setup`, the `kernel`
theme and `--no-operator`, so the wizard was open: 2 309 files.

| request | answer |
| --- | --- |
| `GET /setup` | 200, `noindex` on the page |
| `POST /setup/engine` with `engine=sqlite` | 303 to `/setup?step=account` |
| `POST /setup/account` with a valid identity | 303 to `/login` |
| `POST /login` with that account | 302 to `/mark` |
| `GET /mark` with the session cookie | 200 |
| `GET /setup` afterwards | 404 |

`storage/data/setup.lock` held `created_at` and `engine` and nothing else, at
mode 600, and no `storage/config/database.json` existed after a SQLite run.
The first scripted submission posted an empty prefix and was refused with 422.
That refusal was the defect a reader of the form could see: the field is
labelled "server engines only", SQLite writes no file, and the value was
discarded. `SetupEngine::choose()` validates the prefix only for a server
engine now, and `SetupEngineTest::sqliteNeedsNoPrefix` holds it.

The kernel-only export at the same commit is 1 355 files, answers `/` 200 and
`/setup`, `/mark` and `/health` 404, and carries neither `src/Modules/Setup`
nor `modules/Setup`.
The slice itself is 16 files and 72 973 bytes of PHP.

| check | result |
| --- | --- |
| `make lint` | 0 |
| `composer phpstan` | 0 errors |
| `composer test` | 2 362 tests, 16 016 assertions, 19 skipped |
| `make core-export-check` | 1 655 tests, 1 246 skipped, green |
| `make resp-export-check` | 1 749 tests, 105 skipped, green |
| `openspec validate --all --strict` | 47 passed, 0 failed |

## What this round did not close

A server engine was measured only through its refusal paths; the reachable
PostgreSQL DSN that lands `storage/config/database.json` is covered by a test
with the probe injected, not by a server in this round.
The wizard was read through `curl` and never in a browser, so the two forms
are known to answer and not known to look right.
The account step's migrate hook runs `DatabaseMigrator` against the tree's own
configuration, which is why the end-to-end run is the only place that path was
exercised.
