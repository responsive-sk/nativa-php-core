# Boot 94: the module step offers what it can install

Boot 93 gave the wizard a module step.
It was measured on an artifact close to complete: 44 checkboxes, 43 of them
installed, and one row removed by hand to give the step something to offer.
A catalogue that is its own closure, which is what an installed export has,
drew 43 boxes whose every tick the installer skipped.

This round draws a box only where an install can happen, and lets the step say
when there is nothing to tick.

## The state that made the form meaningless

Measured at `c362f4a7` on an export built with `--all` and no operator, at
`/tmp/nativa-all`: 43 catalogued and 44 installed, because `KernelTheme`
travels outside the catalogue.

| question | answer |
|---|---|
| `GET /setup` | 200 |
| `GET /setup/modules` | 200 |
| rows | `43`, every one reading `installed` |
| rows reading `not installed` | `0` |
| rows reading `would install` | `0` |
| checkboxes | `43` |
| lead | `Tick what this site should run` |
| `POST /setup/modules` with installed names | 303 to the account step, nothing copied |

The step was honest about what it would do, because the installer skips an
installed root, and dishonest about what it could do: no tick on that page
could install anything.
The same page also drew a box for an installed entry in a mixed catalogue,
which is a click that does nothing.

## One answer to what can be ticked

`SetupModules::installable()` takes the rows the page already has and says
whether any of them is absent.

The rule lives there and not in the template, because it is the same fact the
installer acts on: a slice this tree runs is not an install.
`SetupTemplate::moduleStep()` gained a fourth parameter and does three things
with it:

- an installed row is printed as `<li>` with its notes and no input;
- an absent row keeps its checkbox even when its closure is incomplete, so a
  refusal still names the missing dependency and returns the ticks that were
  sent;
- when nothing is installable the page draws no form at all and says
  `Every module this catalogue carries is already installed (N of N),`
  keeping the link to the account step.

`SetupAction` passes the answer at all four places it draws the step, so a
refused POST cannot fall back to the old shape.

## Measured after the change

A fresh `--all` export at `f28b5a0d`, no operator, read over HTTP on 8127:

| question | answer |
|---|---|
| `GET /setup` | 200 |
| `GET /setup/modules` | 200 |
| checkboxes | `0` |
| form actions | `0` |
| rows | `0`, the page carries the sentence instead |
| lead | `Every module this catalogue carries is already installed (43 of 43). There is nothing to tick...` |
| link onward | `href="/setup?step=account"` present |

The mixed state needs a catalogue that carries an entry the tree lacks.
An export cannot have one: its `modules/catalogue.json` is generated from the
slices it ships.
So `/tmp/nativa-partial` was built from the same commit with
`--modules=Cardboard,Users --no-operator --no-assets`, 16 installed.
One entry was added to that tree by hand: `modules/Health` copied in and
`Health` written into the catalogue with `requires: []`.

| question | answer |
|---|---|
| catalogue entries | `17` |
| rows | `17` |
| checkboxes | `1`, on `Health` |
| rows without a box | `16`, every installed entry |
| `POST /setup/modules` with `Health` | 303, `Location: /setup?step=account` |
| `src/Modules/Health` | present after the POST |
| `GET /setup/modules` again | 200, `0` checkboxes, `0` forms, `17 of 17` |

The rendered rows, from `/tmp/nativa-partial`:

```html
<li class="setup-module"><strong>Auth</strong> <span class="setup-module__note">installed</span></li>
<li class="setup-module"><strong>Cardboard</strong> <span class="setup-module__note">installed / needs Navigation, Notifications, PageCache, Pagination, Security, Settings, Uploads, Validation</span></li>
<li class="setup-module"><label><input type="checkbox" name="modules[]" value="Health"> <strong>Health</strong> <span class="setup-module__note">not installed</span></label></li>
<li class="setup-module"><strong>Users</strong> <span class="setup-module__note">installed / needs Auth, Cardboard, Locales, Notifications, Outbox, Security, Settings, Validation</span></li>
```

## The 404 on this checkout is the guard

`http://localhost:8000/setup` answers 404 on this checkout, and that is the
wizard working:

| path | answer |
|---|---|
| `GET /setup` | 404 |
| `GET /setup/modules` | 404 |
| `GET /setup/account` | 405, so the POST route is registered |
| `GET /login` | 200 |

`SetupState::isOpen()` closes on a `users` row or on the setup lock, and
`storage/data/users.db` here holds four accounts, the oldest from 2026-08-30.
The same rule is what `aClaimedTreeRefusesBothModuleRoutes` pins.
Reading the new step therefore needs a tree without accounts, so every number
above comes from an export in `/tmp`.

## Tests and gates

| gate | answer |
|---|---|
| `vendor/bin/phpunit modules/Setup/tests` | 53 tests, 193 assertions |
| `vendor/bin/phpunit tests/Architecture/ScenarioTestBindingContractTest.php` | 4 tests, 15 assertions |
| `composer test` | 2 394 tests, 16 154 assertions, 19 skipped |
| `make lint` | exit 0 |
| `composer phpstan` | exit 0 |
| `composer cs-fix-dry` | exit 0 |
| `composer rector-dry` | exit 0 |
| `make mago-lint` | 0 issues |
| `make mago-guard` | 0 issues |
| `php bin/nativa module:show Setup` | `identical`, 20 files, closure `Security, Settings, Users` |
| `openspec validate module-step-offers-what-it-can-install --type change --strict` | valid |

The Setup suite was 51 tests and 172 assertions at Boot 93 and is 53 and 193
here: the case about the rendered catalogue now counts two boxes of three
entries, and one new case reads a tree that runs its whole catalogue.

Each delta scenario carries a pin, so archiving moved no exemption allowance.

## What the round did not close

- **No browser was opened.** Both pages were read as HTML over HTTP.
- **The mixed catalogue exists only in `/tmp`.** An export generates its
  catalogue from the slices it ships, so a hole is a state a developer tree
  has and an artifact does not.
  The hand-written entry is stated above rather than implied.
- **The empty-catalogue state is unchanged.** A tree with no `modules/` still
  names `--with-catalogue`, and the empty page answers first.
- **PHPStan still does not read `modules/`.** `composer phpstan` covers the
  kernel, while `make mago-lint` and `make lint` read `SetupTemplate` and
  `SetupModules`.
