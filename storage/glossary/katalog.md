---
term: "Katalóg"
aliases: ["catalogue", "module catalogue", "katalóg modulov"]
translation: "catalogue"
---

Katalóg je `modules/catalogue.json`, zoznam modulov, ktoré tento strom pozná.
Každý záznam menuje modul, jeho závislosti a to, či je modul téma.

Katalóg nie je inštalácia.
`src/Modules/<Name>` je operátorský stav, ktorý zapíše `module:add`,
a katalóg je zdroj, z ktorého sa inštaluje a proti ktorému sa meria.

## Príklad

Záznam témy `Erik` v `modules/catalogue.json` nesie zdroj a zoznam závislostí:

```json
        "Erik": {
            "source": "modules/Themes/Erik",
            "requires": [
                "ContentLocale"
            ]
        }
```
