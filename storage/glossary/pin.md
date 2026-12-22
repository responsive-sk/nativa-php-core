---
term: "Pin"
aliases: ["verzia s odtlačkom", "pinned version"]
translation: "pin"
---

Pin je verzia nástroja spolu s cieľovou platformou a odtlačkom sha256.
Číta sa z `toolchain.json` v čase behu
a nikdy sa neprepisuje do prózy ani do skriptu.

Dva súbory, ktoré pin predsa len vyslovia, stráži test proti registru.
Keď sa verzia zvýši, zvýši sa na jednom mieste a zvyšok sa dopočíta.

## Príklad

Záznam `mago` v `toolchain.json` drží verziu, platformu a odtlačok na jednom
mieste:

```json
    {
      "name": "mago",
      "version": "1.60.2",
      "target": "x86_64-unknown-linux-gnu",
      "sha256": "9e764665f66bf0a190070dd0de3b67a5e989049d63979ef008a15c57723d3acc",
      "why": "lint and guard are gates, analyze is a reading, format is excluded; see docs/mago-evaluation.md",
      "needles": {
        "files": [
          "bin/build/mago-spike.sh"
        ],
        "strings": [
          "MAGO_VERSION=\"{{version}}\"",
          "MAGO_TARGET=\"{{target}}\"",
          "MAGO_ARCHIVE_SHA256=\"{{sha256}}\""
        ]
      },
      "cache": {
        "path": ".github/workflows/ci.yml",
        "key_prefix": "mago"
      }
    }
```
