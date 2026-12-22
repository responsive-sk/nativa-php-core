---
term: "Pin"
aliases: ["pinned version", "checksum pin"]
translation: "pin"
---

A pin is a tool version together with its target platform and its sha256
checksum.
It is read from `toolchain.json` at run time
and never copied into prose or into a script.

The two files that do spell a pin are held against the registry by a test.
A version bump happens in one place and the rest is computed from it.

## Example

The `mago` entry in `toolchain.json` holds the version, platform and checksum
in one place:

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
