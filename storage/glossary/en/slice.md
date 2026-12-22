---
term: "Slice"
aliases: ["platok", "kernel slice"]
translation: "platok"
---

A slice is a part of the tree that travels whole: `Modules\Core`,
`Modules\Database`, the tooling and the default presentation.
An installable module is something else, added to the tree and removed from it.

A kernel-only tree has exactly four slices,
and `KernelOnlyBootTest` proves it boots with them and no `vendor/`.

## Example

The `KERNEL_MODULES` constant in `tests/Support/KernelCoupling.php` names the
four slices:

```php
    public const array KERNEL_MODULES = ['Core', 'Database', 'Tooling', 'KernelTheme'];
```
