---
term: "Brána"
aliases: ["gate"]
translation: "gate"
---

Brána je kontrola, ktorá odpovie na jednu otázku a pri zlej odpovedi spadne.
`make gates` vypíše všetky brány z `toolchain.json`,
takže zoznam v dokumentácii nezostarne a nemusí sa udržiavať druhýkrát.

Každá brána má jedného vlastníka v registri
a `ToolchainRegistryContractTest` stráži,
že make target aj CI job zostanú v zhode s ním.

## Príklad

Brana `test` v `toolchain.json` menuje svoj make target, otázku a CI job:

```json
    {
      "target": "test",
      "tier": "kernel",
      "can_fail": true,
      "answers": "does the tree behave (PHPUnit: tests/ plus modules/*/tests/)",
      "ci": [
        {
          "job": "tests",
          "note": "the same target in the exported ohniva-show tree, after the profile seeded it: the exclusion list and the pruning are part of what ships"
        }
      ]
    }
```
