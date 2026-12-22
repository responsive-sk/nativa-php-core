---
term: "Middleware"
aliases: ["middleware layer", "pipeline"]
translation: "middleware"
---

Middleware is one step of the pipeline every request walks before or after
the router.
In this tree that is the locale, CSRF, rate limiting and the security headers.

A step registers through `#[AsMiddleware]` and needs a constructor with no
required argument, so discovery can build it.

## Example

`LocaleMiddleware` in
`modules/Locales/Interfaces/HTTP/Middleware/LocaleMiddleware.php` registers
through an attribute and its constructor has no required argument:

```php
#[AsMiddleware(priority: 10)]
final readonly class LocaleMiddleware implements MiddlewareInterface
{
    public function __construct(private ?LocaleService $localeService = null)
    {
    }
```
