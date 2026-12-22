---
term: "Middleware"
aliases: ["middleware vrstva", "pipeline"]
translation: "middleware"
---

Middleware je krok pipeline, cez ktorý prejde každá požiadavka pred routrom
alebo po ňom.
V tomto strome je to napríklad locale, CSRF, rate limit a bezpečnostné
hlavičky.

Krok sa registruje cez `#[AsMiddleware]` a musí mať konštruktor bez
povinných argumentov, aby ho discovery vedel postaviť.

## Príklad

`LocaleMiddleware` v
`modules/Locales/Interfaces/HTTP/Middleware/LocaleMiddleware.php` sa registruje
atribútom a jeho konštruktor nemá povinný argument:

```php
#[AsMiddleware(priority: 10)]
final readonly class LocaleMiddleware implements MiddlewareInterface
{
    public function __construct(private ?LocaleService $localeService = null)
    {
    }
```
