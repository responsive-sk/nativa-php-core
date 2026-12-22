---
term: "Port"
aliases: ["ports", "rozhranie jadra"]
translation: "port"
---

Port je kontrakt, ktorým jadro žiada niečo, čo vlastní modul.
Jadro nesmie importovať modul, takže volá port a odpoveď dodá modul cez
registry alebo providera.

Príkladom je `ShellContextProvider`: jadro sa pýta na názov stránky
a nemusí vedieť, že ho drží Settings.

## Príklad

`SettingsShellContextProvider` v
`modules/Settings/Interfaces/HTTP/SettingsShellContextProvider.php` odpovedá
názvom stránky na port `ShellContextProvider`:

```php
#[AsShellContextProvider(priority: -100)]
final class SettingsShellContextProvider implements ShellContextProvider
{
    public function siteName(): ?string
    {
        $stored = SettingsServices::settings()->get('site_name');

        if (!is_string($stored) || '' === trim($stored)) {
            return null;
        }

        return trim($stored);
    }
```
