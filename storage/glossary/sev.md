---
term: "Šev"
aliases: ["seam"]
translation: "seam"
---

Šev je jedno miesto, kde sa strom dotýka okolia
a kde sa dá vymeniť implementácia bez zásahu do zvyšku.
Databázový šev je `Driver` v module Database: SQLite, PostgreSQL a MariaDB
sa líšia za ním, nie v každom dotaze.

Šev nie je vrstva.
Je to jeden súbor s jedným rozhodnutím, a preto sa dá prečítať celý.

## Príklad

Enum `Driver` v `src/Modules/Database/Infrastructure/Persistence/Driver.php`
menuje tri engine a `mysql` berie ako alias pre MariaDB:

```php
enum Driver: string
{
    case Sqlite = 'sqlite';

    case Pgsql = 'pgsql';

    case MariaDb = 'mariadb';

    public static function fromName(string $name): self
    {
        $normalised = strtolower($name);

        if ('mysql' === $normalised) {
            return self::MariaDb;
        }

        return self::tryFrom($normalised) ?? throw new \InvalidArgumentException(sprintf(
            'Unsupported DB_DRIVER "%s"; supported: %s',
            $name,
            implode(', ', array_map(static fn (self $case): string => $case->value, self::cases())),
        ));
    }
}
```
