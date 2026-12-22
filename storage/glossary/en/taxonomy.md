---
term: "Taxonomy"
aliases: ["taxonomia", "classification"]
translation: "taxonomia"
---

Taxonomy is the set of tags and categories an article carries in its front
matter.
A tag is a free facet, a category is one and required.

A tag's address is built by `Slug::segment()`, so `architektúra` links at
`/blog/tags/architektura`.
Diacritics fold to ASCII and a full stop becomes a dash.

## Example

`TaxonomyUrl::tag()` and `TaxonomyUrl::category()` in
`modules/Blog/Application/Services/TaxonomyUrl.php` build their addresses
through `Slug::segment()`:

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
