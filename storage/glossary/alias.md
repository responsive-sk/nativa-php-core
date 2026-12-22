---
term: "Alias"
aliases: ["prezývka", "synonymum"]
translation: "alias"
---

Alias je iné pomenovanie toho istého pojmu: `modul` a `module` sú dva
aliasy jedného slovníkového hesla.
Čitateľ, ktorý napíše ktorýkoľvek z nich, musí dostať rovnakú definíciu.

V slovníku sa aliasy píšu do front matteru pod kľúčom `aliases`.
Adresa s aliasom neodpovedá vlastnou stránkou, ale presmeruje na kanonický
slug hesla, takže vyhľadávač vidí jednu definíciu na jednej adrese.

## Príklad

Metóda `Term::answersTo()` v `modules/Glossary/Domain/Term.php` porovnáva
slug aj každý alias cez `Slug::of()`:

```php
    public function answersTo(string $segment): bool
    {
        if (Slug::of($segment) === Slug::of($this->slug)) {
            return true;
        }

        foreach ($this->aliases as $alias) {
            if (Slug::of($segment) === Slug::of($alias)) {
                return true;
            }
        }

        return false;
    }
```
