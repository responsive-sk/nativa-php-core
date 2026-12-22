---
term: "Module"
aliases: ["modules", "modul"]
translation: "modul"
---

A module is one self-contained slice of the tree under `modules/<Name>/`,
installed into a running application with `php bin/nativa module:add <Name>`.
The installed copy lives in `src/Modules/<Name>` and is removed with
`module:remove`.

A module may import the kernel, the kernel may not import a module.
That rule is what keeps the shipped core separable from what an operator
switches on.

## Example

`BlogDatabaseMigrator` in
`modules/Blog/Infrastructure/Persistence/Migrations/BlogDatabaseMigrator.php`
is a module migrator with an attribute:

```php
#[AsMigrator(module: 'blog', table: 'article_views')]
final readonly class BlogDatabaseMigrator implements MigratorInterface
{
    private SqlDialect $dialect;

    private string $autoIncrement;

    private string $timestamp;

    public function __construct(private \PDO $pdo)
    {
        $this->dialect = SqlDialect::forPdo($pdo);
        $this->autoIncrement = $this->dialect->autoIncrementColumn();
        $this->timestamp = $this->dialect->timestampType();
    }
```
