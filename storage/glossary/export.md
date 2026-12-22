---
term: "Export"
aliases: ["exportovaný strom", "generovaný strom"]
translation: "export"
---

Export je strom vygenerovaný z jedného commitu tohto repozitára.
Robí ho `bin/build/export-core.sh` podľa profilu,
takže verejný `nativa-core` aj klientský `nativa-resp` vzniknú z toho istého
zdroja.

Export sa needituje.
Zmena sa spraví tu a export sa vygeneruje znova,
inak sa dva stromy rozídu a oprava v jednom z druhého zmizne.

## Príklad

`bin/build/export-core.sh` číta profil z archívu commitu, nie z pracovného
stromu:

```bash
PROFILE_JSON="$(git -C "$ROOT" show "$COMMIT:$PROFILE/profile.json" 2>/dev/null)" \
    || fail "the commit does not carry $PROFILE/profile.json" 1
```
