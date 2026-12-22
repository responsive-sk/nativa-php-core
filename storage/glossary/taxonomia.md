---
term: "Taxonómia"
aliases: ["triedenie", "taxonomy"]
translation: "taxonomy"
---

Taxonómia je súbor tagov a kategórií, ktoré článok nesie v hlavičke súboru.
Tag je voľná facetová hodnota, kategória je jedna a povinná.

Adresa tagu sa skladá cez `Slug::segment()`, takže `architektúra` má link
`/blog/tags/architektura`.
Diakritika sa skladá do ASCII a bodka sa mení na pomlčku.

## Príklad

`TaxonomyUrl::tag()` a `TaxonomyUrl::category()` v
`modules/Blog/Application/Services/TaxonomyUrl.php` skladajú adresy cez
`Slug::segment()`:

```php
    public static function tag(string $term): string
    {
        return '/blog/tags/' . Slug::segment($term);
    }

    public static function category(string $term): string
    {
        return '/blog/categories/' . Slug::segment($term);
    }
```
