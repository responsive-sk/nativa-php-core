---
term: "Preklad"
aliases: ["párovanie", "pairing"]
translation: "translation"
---

Preklad je pole vo front matteri, ktoré hovorí, ktorý termín v druhom
jazyku je ten istý pojem.
Zapisuje sa ako slug, nie ako adresa: `translation: "module"`.

Dvojica sa deklaruje v obsahu, nie v tabuľke.
Slovník tak nemá druhý zoznam, ktorý by sa s prvým mohol rozísť.

## Príklad

`GlossaryCatalog::translation()` v
`modules/Glossary/Application/Services/GlossaryCatalog.php` načíta slug
z hlavičky a nájde párový termín cez `find()`:

```php
    public function translation(Term $term, string $otherLanguage): ?Term
    {
        if (null === $term->translation || '' === $term->translation) {
            return null;
        }

        return $this->find(GlossaryUrl::localeCode($otherLanguage), $term->translation);
    }
```
