---
term: "Kernel"
aliases: ["core", "jadro"]
translation: "jadro"
---

The kernel is the slice that ships with every installation and carries
routing, the HTTP layer, the layout and the contracts modules are built on.
Its files are `src/Modules/Core` and `src/Modules/Database`.

The kernel has no Composer dependency and may not name a module.
When it needs something a module owns, it asks through a port.

## Example

`Kernel::handle()` in `src/Modules/Core/Interfaces/HTTP/Kernel.php` builds the
middleware pipeline and sends the request through it:

```php
    public function handle(Request $request): Response
    {
        $pipeline = $this->buildPipeline();
        $response = $pipeline($request);

        return $this->attachSessionCookie($response);
    }
```
