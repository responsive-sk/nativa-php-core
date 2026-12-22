---
term: "Translation"
aliases: ["pair", "pairing"]
translation: "translation"
---

A translation is the front matter field that names the term in the other
language which means the same thing.
It holds a slug rather than an address: `translation: "module"`.

The pair is declared in the content, not in a table.
That way the glossary keeps no second list that could drift from the first.

## Example

`GlossaryCatalog::translation()` in
`modules/Glossary/Application/Services/GlossaryCatalog.php` reads the slug
from the header and finds the paired term through `find()`:

```php
    public function translation(Term $term, string $otherLanguage): ?Term
    {
        if (null === $term->translation || '' === $term->translation) {
            return null;
        }

        return $this->find(GlossaryUrl::localeCode($otherLanguage), $term->translation);
    }
```
