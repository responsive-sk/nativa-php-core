# ADR 0002 > The boundary is per module, the engine is a deployment choice

- Status: accepted, 2026-12-10
- Supersedes: none (the SQLite-only framing lived in the blog article, not in
  an ADR)
- Gate: none; the engines are held by `tests/Postgres`, `tests/MariaDb` and the
  two dedicated CI jobs, not by a rule this file could state

## Context

The first database decision in this tree said "per-module SQLite": every module
owns a `.db` file, no cross-database joins, no shared tables. The reason was
isolation, and the file was the mechanism that made it visible.

Operators do not all deploy SQLite. A managed PostgreSQL instance is what one
hosting panel offers, and MariaDB is what a shared host already runs. The
measured work of boots 63 to 70 moved the connection behind
`ConnectionInterface` and the `Driver` enum, gave the SQL a dialect and ran the
runtime against a real PostgreSQL 18.7. The full suite runs on SQLite and
PostgreSQL because every SQLite-seeding test pins `DB_DRIVER`, and the MariaDB
suite owns its own driver.

`README.md` owns how to configure each engine. The parts under
`docs/kernel-status/` own what was measured. This record owns the decision the
two of them implement, which was never written down as one.

## Decision

**The isolation boundary is one database per module. The engine is a
deployment choice.**

- SQLite keeps one file per module under `storage/data/`. PostgreSQL keeps one
  database and gives each module a schema named after it. MariaDB has no schema
  layer, so each module gets its own database named
  `<DB_DATABASE_PREFIX><module>`. All three preserve the same boundary.
- `DB_DRIVER` is the only switch: `sqlite` (the default), `pgsql`, `mariadb`.
  `mysql` is accepted as an alias because PDO reports MariaDB that way.
- A module writes SQL that the dialect resolves. It may not open a second
  connection, ask the engine for a value the seam does not offer, or keep a
  per-engine branch in its own code.
- `db:export` and `db:import` stay one module at a time, whatever the engine,
  because every connection sees only its own database or schema.
- A fourth engine is a new ADR that supersedes this one, with the measured SQL
  surface it has to replace, the way part 27 listed the SQLite surface for the
  PostgreSQL driver.

## Rejected alternatives

| Alternative | Why not |
|---|---|
| One shared database across modules | the boundary disappears: a schema change in one module reaches every table, and a migration has no module to belong to |
| SQLite only | it decides where the application can run, so an operator with a managed database cannot deploy without moving the data first |
| MariaDB with schemas | MariaDB has no schema layer inside a database; treating a database as one would be a name for a thing it does not have |
| A repository per engine | every query becomes two, and the third engine multiplies the pair instead of extending one seam |

## Consequences

- The connection seam, the dialect and the DSN builder are the only files that
  know an engine by name. A module that imports `Driver` to branch on it has
  moved a deployment choice into application code.
- The two dedicated CI jobs are the proof: they run their suites with
  `--fail-on-skipped` against a real server, so an engine that stops working is
  a red job rather than a paragraph.
- A new module ships one migration set. The dialect adapts the DDL, and the
  module carries no engine-specific copy.
