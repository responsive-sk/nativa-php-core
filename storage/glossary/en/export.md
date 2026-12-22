---
term: "Export"
aliases: ["exported tree", "generated tree"]
translation: "export"
---

An export is a tree generated from one commit of this repository.
`bin/build/export-core.sh` builds it from a profile,
so the public `nativa-core` and the client `nativa-resp` come from the same
source.

An export is never edited.
The change is made here and the export is regenerated,
otherwise the two trees drift and a fix in one of them disappears.

## Example

`bin/build/export-core.sh` reads the profile from the commit archive, not from
the working tree:

```bash
PROFILE_JSON="$(git -C "$ROOT" show "$COMMIT:$PROFILE/profile.json" 2>/dev/null)" \
    || fail "the commit does not carry $PROFILE/profile.json" 1
```
