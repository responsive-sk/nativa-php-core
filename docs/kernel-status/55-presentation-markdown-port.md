# Boot 90: a deck as one Markdown file, both ways

A deck lived in three tables and could only move as a whole-database NDJSON
snapshot keyed by row ids. This round gave it a second form: one Markdown file
per deck, written and read by two commands, so a deck can be reviewed in a diff
and seed a client tree without copying rows.

## The file

`<dir>/<locale>/<slug>.md`, front matter only, body empty.
Every fact is in the front matter, because a split between front matter and body
would give a slide's text two owners.

The document is not YAML. It is a bounded subset with one reader:
one document, mappings of scalars, `slides` and `sections` as block sequences,
strings as double-quoted JSON strings, integers, `true` / `false`, and `|` or
`|-` block scalars for `body` and `notes`.

The reader refuses, with the file and the line, an unknown key, a wrong scalar
type, a flow collection, an anchor, an alias, a tag, a second document, a non
empty body, a tab indent and a bare value.
It also refuses a value outside its set, a position that is not 1 to n in file
order, a section that leaves its layout, two sections over one cell, a locale
the site does not speak and a path that disagrees with its front matter.

`|-` is written when a body has no final newline and `|` when it has one, so the
break survives the trip.
Two or more trailing breaks normalise to one.
A posted CRLF becomes LF: measured on the first real export, `patterny.md`
carried a carriage return inside a line because the store held what a browser
posted, and the writer now normalises line endings before it indents the block.

## The writes

`PresentationService::writeDeck()` is one transaction: create or update the row,
delete the deck's slides and their cells, insert the slides in the given order
and their cells.
Its four statements are the deck INSERT, the deck UPDATE, the slide INSERT and
the cell INSERT, now private and also called by `create()`, `update()`,
`addSlide()` and `replaceSections()`, so no rule has a second spelling.

`is_hero` is not part of that write. `setHero()` owns the locale's one hero and
its own transaction, and the import calls it after the deck lands.

## The two commands

`presentations:export <dir> [--locale=CODE] [--slug=SLUG]` reads decks through
`all()`, slides through `slides()` and every cell through `sectionsOf()`, so a
deck costs three queries rather than one per slide.
It overwrites a file it wrote before, because an export is a snapshot.

`presentations:import <dir> [--force] [--dry-run]` parses and validates every
`*.md` below the directory before the first write.
An existing deck is replaced only with `--force`; a collision without it is
reported and exits 1 while the other decks still land.
`--dry-run` runs the first pass and the collision report and writes nothing.
After a run that wrote, `/` and `/prezentacie` are invalidated once through
`PresentationPageCache`.

Both are delegated commands in `bin/nativa`: a `null` entry in
`commandOptions()`, a line in `usageLines()`, a `case` in the switch, and a
`class_exists()` guard naming the module.
`tests/Architecture/CliCommandOptionsTest` reads the `case` lines back, so a
case without a table entry fails and a table entry without a case fails.

## Ownership

The three closed sets the panel already judged became enums: `DeckStatus`,
`DeckTransition` and `SlideTone`.
The first attempt used four constant lists in a `DeckSettings` class and
`NameOwnershipContractTest` refused it at 395 declarations against a ceiling of
385; a constant list moves the duplicate into a declaration the ratchet charges
for, and an enum's cases own the tokens without adding one.
`Domain/DeckSettings` keeps only the autoplay rule, `isAutoplay()` and the
sentence both refusals print.

The literal ceiling caught the import command too: its dry run said
`Would create ...`, and `create` is an owned literal. The wording is
`Would write ...` and the count returned to 681 from 682, where the ceiling has
no room to rise.

## Measured

- Port suite: 27 tests and 166 assertions, 20 for the codec and 7 for the two
  commands.
- Module suite: 124 tests and 877 assertions, from 97 and 711 before the round
  (measured by running the suite with the port test moved aside).
- This tree exported: 6 decks, 38 424 B. Per file:
  `sk_SK/patterny.md` 10 403, `en_US/patterns.md` 9 899,
  `sk_SK/nativa-php-core.md` 5 881, `en_US/nativa-php-core.md` 5 558,
  `sk_SK/layout-demo.md` 5 603, `sk_SK/demo.md` 1 080.
- Re-exporting `patterny.md` after the CRLF fix: 0 carriage returns.
- `presentations:import --dry-run` over that directory parsed all six files and
  reported `would create 0 deck(s), replace 0, skip 6`, exit 1, no row written.
- `php bin/nativa presentations:import /tmp/does-not-exist` answers
  `not a directory` and exits 1.
- The port suite pins `DB_PRESENTATIONS` at a temporary file:
  `storage/data/presentations.db` kept its modification time across a run.
- `make lint` and `composer phpstan` exit 0, `php-cs-fixer` reports the new
  files clean, and `NameOwnershipContractTest` holds at 681 literal places and
  385 declarations.
- The delta merged into the canonical `presentation-decks` spec as `+ 4, ~ 0,
  - 0` and `openspec validate --all --strict` reported 44 passed, 0 failed.
  The spec keeps its authored purpose and grows from 636 to 745 lines.

## What it did not close

- No panel upload or download. The operator runs the command; a browser surface
  would need a size limit, a permission and a second way to lose a file.
- No media copying. `DeckRenderer::mediaPath()` is still the one judge of what
  can be drawn, and the import reports a path it would drop and keeps the value.
- No lock between two imports. A deck and its slides are one transaction and the
  last write wins, the same outcome the panel's form has.
- Measured on SQLite only. The `IN (SELECT ...)` delete and the unique key are
  portable by inspection, not by a run on PostgreSQL or MariaDB.
- A body's trailing blank lines normalise to one newline. The panel never stores
  a counted tail, and a marker for it would be a second grammar.
