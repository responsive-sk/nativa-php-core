---
term: "Profile"
aliases: ["export profile"]
translation: "profil"
---

A profile is a directory, `bin/export/<slug>/`, that says what an export
carries and what stays behind.
`profile.json` names the modules, the target and the deployment,
and `prune.txt` lists the paths that are left out, each with its reason.

The profile is why two exports from one commit look different
and still withhold nothing a reader should get.

## Example

The keys from `bin/export/core/profile.json` name the target, the modules and
the deployment:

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
