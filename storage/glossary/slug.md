---
term: "Slug"
aliases: ["url segment", "segment adresy"]
translation: "slug"
---

Slug je časť adresy, ktorá pomenúva stránku čitateľným textom namiesto
čísla.
Vznikne z nadpisu alebo názvu tak, že sa odstráni diakritika a všetko,
čo sa v adrese nedá preniesť, sa zmení na pomlčku: `Taxonómia` → `taxonomia`.

Dve stránky s rovnakým obsahom nemajú mať dva slugy.
Keď sa zmení nadpis, slug zostáva, pretože adresa je sľub, že odkaz bude
fungovať aj o rok.

## Príklad

`Slug::of()` a `Slug::segment()` v `src/Modules/Core/Domain/Slug.php` zložia
diakritiku a vyladia adresový segment:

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
