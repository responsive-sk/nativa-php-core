---
term: "Strop"
aliases: ["ceiling"]
translation: "ceiling"
---

Strop je číslo, proti ktorému sa meria a pri ktorom brána spadne.
`config/page-budget.json` drží strop v bajtoch na tému a povrch
a `make mago-lint` drží strop na počet nálezov, dnes nulu.

Strop sa nedá obísť tým, že sa zvýši.
Zvýšenie je rozhodnutie a patrí do commitu spolu s dôvodom.

## Príklad

Stropy jadra v `config/page-budget.json` sú čísla v bajtoch pre každý povrch:

```json
    "kernel": {
      "page": { "css": 2531, "js": 0, "inlineJs": 1333 },
      "home": { "css": 2531, "js": 0, "inlineJs": 1333 },
      "listing": { "css": 2531, "js": 0, "inlineJs": 1333 },
      "article": { "css": 2531, "js": 0, "inlineJs": 1333 },
      "landing": { "inlineJs": 2490 }
    },
```
