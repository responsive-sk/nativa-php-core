---
term: "Profil"
aliases: ["exportný profil", "export profile"]
translation: "profile"
---

Profil je priečinok `bin/export/<slug>/`, ktorý hovorí, čo export ponesie
a čo zostane doma.
`profile.json` menuje moduly, cieľ a nasadenie
a `prune.txt` vypisuje cesty, ktoré sa vynechajú, každú s dôvodom.

Profil je dôvod, prečo dva exporty z jedného commitu vyzerajú rôzne
a predsa nezamlčia nič, čo by mal čitateľ dostať.

## Príklad

Kľúče z `bin/export/core/profile.json` menujú cieľ, moduly a nasadenie:

```json
    "default_target": "../nativa-core",
    "install_modules": false,
    "themes": [
        "iskra",
        "nativa",
        "ohniva"
    ],
    "migrate_before_tests": false,
    "minimum_tests": 150,
    "content_seed": "bin/export/core/content-seed",
    "deploy": {
        "theme": "nativa"
    },
```
