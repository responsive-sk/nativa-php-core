---
term: "Alias"
aliases: ["alternate spelling", "synonym"]
translation: "alias"
---

An alias is another name for the same thing: `module` and `modul` are two
aliases of one glossary entry.
A reader who types either of them must get the same definition.

In the glossary the alternate spellings live in the front matter under
`aliases`.
An alias address does not answer with its own page; it redirects to the
canonical slug of the entry, so a search engine sees one definition at one
address.

## Example

`Term::answersTo()` in `modules/Glossary/Domain/Term.php` compares the slug and
every alias through `Slug::of()`:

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
