---
term: "Dialect"
aliases: ["sql dialect"]
translation: "dialekt"
---

A dialect is the layer that translates one piece of SQL into a particular
engine's spelling.
It decides booleans, timestamps, conflict clauses, the column probe and the
error codes.
A module writes one statement and the dialect says how it is spoken in
SQLite, PostgreSQL or MariaDB.

The owner is `SqlDialect` in the Database module, the only place an engine is
named.
A fourth engine is therefore a [new ADR](/docs/adr/0002-database-engines), not
a new branch in every query.

## Example

`SqlDialect::insertOrIgnore()` in
`src/Modules/Database/Infrastructure/Persistence/SqlDialect.php` returns a
different clause for each engine:

```php
    public function insertOrIgnore(string $insert): string
    {
        if ($this->isSqlite()) {
            return (string) preg_replace('/^(\s*)INSERT\s+/i', '$1INSERT OR IGNORE ', $insert, 1);
        }

        if ($this->isMariaDb()) {
            return (string) preg_replace('/^(\s*)INSERT\s+/i', '$1INSERT IGNORE ', $insert, 1);
        }

        return $insert . ' ON CONFLICT DO NOTHING';
    }
```
