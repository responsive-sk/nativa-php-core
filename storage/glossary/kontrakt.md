---
term: "Kontrakt"
aliases: ["contract", "rozhranie"]
translation: "contract"
---

Kontrakt je rozhranie alebo typ, ktorý jadro zverejní a moduly proti nemu
programujú.
V tomto strome je to napríklad `SitemapContributor` alebo `HomepageSurface`.

Kontrakt nesie pravidlo, nie implementáciu.
Keď sa zmení, zmenia sa všetci, ktorí ho plnia, a to je jeho cena aj jeho
zmysel.

## Príklad

Jadro zverejní rozhranie `SitemapContributor`:

```php
namespace Modules\Core\Domain\Contracts;

interface SitemapContributor
{
    /** @return list<SitemapEntry> */
    public function entries(): array;
}
```

Modul ho vyplní vlastnými cestami a jadro sa nemení:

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
