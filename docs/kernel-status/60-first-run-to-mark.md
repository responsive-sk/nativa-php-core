# Boot 95: the first run that ends at the panel

Boot 94 measured the module step on a catalogue with a hole and stopped at the
rendered page.
This round walks the whole wizard on that same tree and keeps going until the
panel answers, because a step that renders is not the same fact as a site that
can be signed into.

## The tree

`/tmp/nativa-partial`, exported from `f28b5a0d` with
`--modules=Cardboard,Users --no-operator --no-assets`: 16 installed slices and
a catalogue of 17, the extra entry being `Health` written in by hand at
Boot 94.
Before the walk the hole was restored and the tree unclaimed:

| state | value |
|---|---|
| `Health` in `modules/catalogue.json` | present |
| `src/Modules/Health` | absent |
| `storage/data/setup.lock` | absent |
| `storage/data/users.db` | deleted |
| `storage/sessions/` | cleared |

## The walk

Read over HTTP on port 8129 with one cookie jar, so the session carried the
engine choice and the CSRF token from page to page:

| step | answer |
|---|---|
| `GET /setup` | 200, the engine select offering `sqlite`, `pgsql`, `mariadb` |
| `POST /setup/engine` (`sqlite`, empty DSN, prefix `wizard`) | 303 to `/setup?step=account` |
| `GET /setup/modules` | 200, 17 rows, `1` checkbox, `16` rows without one |
| `POST /setup/modules` with `Health` | 303 to `/setup?step=account`, `src/Modules/Health` present |
| `GET /setup?step=account` | 200, with `site_name`, `site_description`, `timezone`, `locale`, `admin_email`, `mail_from`, `name`, `email`, `password` |
| `POST /setup/account` | 303 to `/login`, `storage/data/setup.lock` at 74 B mode 600, `storage/data/users.db` at 159 744 B |
| `GET /login` | 200, with `email` and `password` |
| `POST /login` | 302 to `/mark` |
| `GET /mark` | 200, title carrying the wizard's `Setup Check` |
| `GET /mark/settings/modules` | 200, `Health` named once |
| `GET /setup`, `GET /setup/modules` | 404, 404 |
| `GET /` | 200, the title `Setup Check` |

The module step came before the account, and it wrote the slice while the tree
still had no account.
That is the point of the step, and the order Boot 93 chose.

## Two addresses, one page

The account step renders at `GET /setup?step=account` and its form posts to
`/setup/account`.
A `POST` to the rendering address answers 405, because that route declares GET
only, and the first attempt in this walk did exactly that.

The refusal was clean: the lock stayed absent, `users.db` kept its migrated
size, and `src/Modules/Health` was already in place from the step before.
A wrong address at that point therefore costs one request and no write.
That is the same answer the engine step gives, and the reason the write route
is its own path rather than a branch on `?step=`.

## What the panel shows

`/mark` answers 200 with the site name the wizard wrote, and
`/mark/settings/modules` answers 200 naming `Health` once, so the slice the
wizard ticked is the module the panel lists.
The wizard then closes: both of its routes answer 404 while `/` answers 200.

## What the round did not close

- **No browser was opened.** Every answer above is an HTTP status and an HTML
  body read with curl.
- **The hole in the catalogue is still hand-made.** An export generates its
  catalogue from the slices it ships, so the mixed state stays a `/tmp` tree,
  as Boot 94 records.
- **Only one module was walked.** `Health` brings no database; a slice with a
  schema was walked at Boot 93, not here.
- **The sign-in was exercised once, with the right password.** The wrong
  password, the lockout and the remember-me cookie are covered by the `Users`
  tests, not by this walk.
- **No PHP changed in this round.** The record is a measurement, so its gates
  are the two that read prose.
