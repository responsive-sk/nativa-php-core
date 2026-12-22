---
term: "Dialekt"
aliases: ["dialect", "sql dialekt"]
translation: "dialect"
---

Dialekt je vrstva, ktorá prekladá jeden zápis SQL do reči konkrétneho engine.
Rozhoduje o boolean hodnotách, časových razítkach, konfliktových klauzulách,
sonde na stĺpec a o chybových kódoch.
Modul napíše jedno SQL a dialekt určí, ako sa to isté povie v SQLite,
PostgreSQL alebo MariaDB.

Vlastní ho `SqlDialect` v module Database, jediné miesto, kde sa engine
pomenúva.
Štvrtý engine je preto [nové ADR](/docs/adr/0002-database-engines), nie nová
vetva v každom dotaze.

## Príklad

`SqlDialect::insertOrIgnore()` v
`src/Modules/Database/Infrastructure/Persistence/SqlDialect.php` vracia pre
každý engine inú klauzulu:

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
