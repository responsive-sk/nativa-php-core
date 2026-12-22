---
term: "Slug"
aliases: ["url segment"]
translation: "slug"
---

A slug is the part of an address that names a page in readable words
instead of a number.
It is made from a heading or a name by folding the diacritics and turning
everything an address cannot carry into a dash: `Taxonomy` → `taxonomy`.

Two pages with the same content should not have two slugs.
When a heading changes the slug stays, because the address is a promise
that the link still works a year later.

## Example

`Slug::of()` and `Slug::segment()` in `src/Modules/Core/Domain/Slug.php` fold
the diacritics and make the URL segment safe:

```php
    public static function of(string $text): string
    {
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', self::fold($text));

        return trim($slug, '-');
    }

    public static function segment(string $text): string
    {
        return rawurlencode(self::of($text));
    }
```
