# Boot 114: the Lekalo model has a canonical text form and a gate that holds it

The pinned Lekalo CLI v1.3.5 has a formatter, but nothing in this tree ran its
check. Measured on `c634a607`: `lekalo format --check` reported 95 admitted
sources requiring canonical formatting (`LEK-FORM-001`, exit 3). A hand edit
in the old key order would pass `make lekalo-check` and surface later as an
unrelated diff in the next format pass. The 95 sources are now formatted once
and the form is a gate beside validation.

## What changed

- All 95 admitted model sources under `lekalo/` were formatted with the pinned
  CLI: `lekalo format` reported `formatted 95 files: 95 changed, 0 unchanged,
  95 applied`. The canonical form orders object keys and sorts definition
  lists by id (39 of the 95 files reordered definitions; all 95 reordered
  keys). The model validates unchanged at 23 rules, 0 errors, 0 warnings,
  0 info over 46 modules.
  Three YAML files remain outside the admitted set and keep their own order:
  `lekalo/authorization.yaml`, `lekalo/targets/php-nativa.yaml` and
  `lekalo/targets/rust-nativa.yaml`.
- `Makefile`: `lekalo-format` runs `$(LEKALO) format --check` and fails on any
  source that is not canonical.
- `toolchain.json`: a `lekalo-format` gate row (tier `repo`, `can_fail` true,
  attached to the existing `analysis` CI job).
- `.github/workflows/ci.yml`: `Lekalo format gate` runs `make lekalo-format`
  beside `make lekalo-check` in the `analysis` job. No CI job was added.
- `docs/modules.md` records the gate beside `make lekalo-check` and the lock
  digest after the CLI 1.3.5 regeneration; `docs/mago-evaluation.md` adds the
  gate row to the runtime, model and supply chain table.

## Measured shape

- `lekalo format --check` before: 95 files require canonical formatting,
  exit 3. After `lekalo format`: exit 0, 0 changed, 95 unchanged.
- `make lekalo-format`: exit 0.
- `make lekalo-check`: lock checked at
  `sha256:af93af06470e61f708ca01b440405c70b9564dd2ba915076f980f6bf965274aa`
  (`adapters 0`), 23 rules, 0 errors, 0 warnings, 0 info; every module green.
- Reformatting changes order only: after sorting object keys and definition
  lists by id, decoded model content before and after is identical for all 95
  files, so no definition, description or reference value moved.
- `make lekalo-adapter-test`: exit 0.
- Focused contract tests (`ToolchainRegistryContractTest`, `EmDashContractTest`,
  `DocsReferenceContractTest`, `NameOwnershipContractTest`): exit 0.
- `git diff --check`: exit 0.

## What the round did not close

- The format gate checks text form, not the truth of the model; the
  model-to-code gap recorded in `docs/modules.md` remains open with
  `adapters 0`.
- The three YAML files outside `lekalo format`'s admitted set are not held to
  the canonical form by this gate.
- `composer test`, `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
