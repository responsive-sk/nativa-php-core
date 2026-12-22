---
term: "Seam"
aliases: ["sev", "database seam"]
translation: "sev"
---

A seam is the one place where the tree touches its surroundings
and where an implementation can be replaced without touching the rest.
The database seam is `Driver` in the Database module: SQLite, PostgreSQL and
MariaDB differ behind it, not in every query.

A seam is not a layer.
It is one file with one decision, which is why it can be read whole.

## Example

The `Driver` enum in `src/Modules/Database/Infrastructure/Persistence/Driver.php`
names the three engines and takes `mysql` as an alias for MariaDB:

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
