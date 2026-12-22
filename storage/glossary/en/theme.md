---
term: "Theme"
aliases: ["themes", "tema"]
translation: "tema"
---

A theme is a module that draws how a page looks: the header, the footer and
the composition of the content the kernel hands it.
It is authored in `modules/Themes/<Name>/` and installed under
`src/Modules/Themes/<Name>`.

A theme may not import a content module such as Blog.
Otherwise Blog could only be removed after the theme that still needs it.

## Example

`ErikTheme` in `modules/Themes/Erik/Theme/ErikTheme.php` implements
`ThemeModule` and names its slug:

```php
final class ErikTheme implements ThemeModule
{
    public function name(): string
    {
        return 'erik';
    }

    public function bundle(): string
    {
        return 'erik';
    }

    public function jsKey(): string
    {
        return 'erik';
    }
```
