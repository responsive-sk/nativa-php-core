---
term: "Termín"
aliases: ["pojem", "heslo"]
translation: "term"
---

Termín je jedno slovo alebo slovné spojenie so svojou definíciou.
V slovníku má každý termín vlastný súbor pod `storage/glossary/` a vlastnú
adresu `/slovnik/<slug>`.

Termín nie je tag.
Tag triedi články, termín vysvetľuje pojem a dá sa naň odkázať z textu.

## Príklad

Typ `Term` v `modules/Glossary/Domain/Term.php` nesie slug, text a aliasy:

```php
final readonly class Term
{
    public function __construct(
        public string $slug,
        public string $term,
        public string $body,
        public string $definition,
        public array $aliases = [],
        public ?string $translation = null,
    ) {
    }
```
