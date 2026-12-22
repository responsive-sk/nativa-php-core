---
term: "Contract"
aliases: ["interface", "kontrakt", "rozhranie"]
translation: "kontrakt"
---

A contract is the interface or type the kernel publishes and modules program
against.
In this tree that is `SitemapContributor` or `HomepageSurface`.

A contract carries a rule, not an implementation.
When it changes, everyone who satisfies it changes too, and that is both its
price and its point.

## Example

The kernel publishes the `SitemapContributor` interface:

```php
namespace Modules\Core\Domain\Contracts;

interface SitemapContributor
{
    /** @return list<SitemapEntry> */
    public function entries(): array;
}
```

A module fills it with its own paths, and the kernel does not change:

```php
namespace Modules\Blog\Application\Services;

use Modules\Core\Domain\Contracts\SitemapContributor;
use Modules\Core\Domain\SitemapEntry;

final readonly class BlogSitemapContributor implements SitemapContributor
{
    /** @return list<SitemapEntry> */
    public function entries(): array
    {
        return [new SitemapEntry('/blog', 'weekly', '0.8')];
    }
}
```
