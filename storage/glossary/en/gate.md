---
term: "Gate"
aliases: ["CI gate"]
translation: "brana"
---

A gate is a check that answers one question and fails on the wrong answer.
`make gates` prints every gate from `toolchain.json`,
so a list in the docs cannot go stale and nobody keeps a second copy.

Each gate has one owner in the registry
and `ToolchainRegistryContractTest` keeps the make targets and the CI jobs in
step with it.

## Example

The `test` gate in `toolchain.json` names its make target, its question and its
CI job:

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
