# Boot 107: Lekalo CLI v1.3.5

The Lekalo toolchain moved from v1.2.0 to v1.3.5. The CLI release is still
published by `ichinya/lekalo`; the split repositories own language adapters,
framework rules and the adapter SDK, not the CLI install path. The lock was
regenerated and the workspace gate was adapted to the new CLI.

## What changed

- `toolchain.json`: `lekalo` version `v1.2.0` -> `v1.3.5`, sha256
  `142dc3...` -> `d5a3441287d2bb180bcc0f5d03ec1ba6eadc1aeef2d5bdc8549941726c41fdc3`.
- `.github/workflows/ci.yml`: install step name, `version` and checksum moved
  to `v1.3.5`. The asset name pattern
  `lekalo-${version}-${target}.tar.gz` did not change.
- `lekalo.lock`: regenerated with `lekalo 1.3.5`. `core.version` moved from
  `1.2.0` to `1.3.5`, the registry contract moved from `1.1.0` to `1.3.1`
  with a new digest, and `resolver.request_digest` changed. Model, IR
  (`0.2.16`), target protocol (`0.3.2`), schema version (`lekalo/lock/v0.3.2`)
  and the empty adapter list stayed the same. The old lock is preserved only
  outside git as a rollback copy.
- `Makefile`: `workspace-audit` no longer calls
  `lekalo init --adopt --dry-run --json`. v1.3.x moved language and manifest
  discovery out of core, so that command now reports empty `workspaceRoots`,
  `packageManagers` and `monorepoTools` for this tree. The gate now checks the
  workspace shape directly: `Frontend/packages/pnpm-workspace.yaml`,
  `Frontend/packages/pnpm-lock.yaml` and `Frontend/packages/package.json`
  exist, the workspace lists `*`, there is no root workspace file or
  `package.json` workspaces field, `ignoreWorkspace: true` is absent, and no
  turbo, nx, lerna or rush config sits at the root or under
  `Frontend/packages`. The target and its question in `toolchain.json` are
  unchanged.
- `docs/press/our-site.sk.md` and
  `storage/blog/sest-nastrojov-a-jedna-otazka.md` name the pinned version;
  both now say `v1.3.5`.
- `toolchain.json`, `.github/workflows/ci.yml`, `docs/modules.md` and
  `docs/mago-evaluation.md` no longer claim that `nativa-minimal` carries the
  same pin. That repository was retired on 2026-11-25; the pin is owned by
  `toolchain.json` and asserted against the CI install step.
- The local `~/.local/bin/lekalo` binary was updated to the verified v1.3.5
  archive so the default `make` targets use the new pin.

## Measured shape

- Release archive `lekalo-v1.3.5-x86_64-unknown-linux-gnu.tar.gz` matched
  sha256 `d5a3441287d2bb180bcc0f5d03ec1ba6eadc1aeef2d5bdc8549941726c41fdc3`,
  and `lekalo --version` printed `lekalo 1.3.5`.
- `make lekalo-check` with v1.3.5: lock checked at
  `sha256:af93af06470e61f708ca01b440405c70b9564dd2ba915076f980f6bf965274aa`,
  whole project valid with 23 rules and 0 errors, 46 modules validated on
  their own, exit 0.
- `make lekalo-adapter-test` with v1.3.5: adapter manifest current, conformance
  15 pass, 14 skipped, 0 fail, scan 5 rows pass, exit 0.
- `make workspace-audit` with the direct checks: exit 0, workspace root at
  `Frontend/packages`, no monorepo tools.
- `composer test`: 2448 tests, 16460 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint`,
  `make security-audit` and `git diff --check`: each exit 0.
- The remaining gates were run on `fcac0670`: `make modules-install`
  installed 44 modules (catalogue 43 + KernelTheme) and found 23 top-level
  `/mark` pages with 27 nav declarations, exit 0; `make mark-smoke` passed
  every check with no fatal or kernel error in the server log, exit 0;
  `make assets` built all 8 themes with 0 missing assets, exit 0;
  `make dependency-audit` found no Composer or pnpm advisories, exit 0;
  `make core-export-check` was green at 1 269 files and 1 749 tests
  (1 835 assertions, 1 313 skipped), exit 0; and `make resp-export-check`
  was green at 2 654 files and 1 805 tests (7 141 assertions, 110 skipped),
  exit 0.

## What the round did not close

- The tracked AI Factory extension keeps its own exact CLI `1.2.0` pin for its
  workflow provider; this round changes the tree's toolchain pin only.
- `tests/upstream/issue-installed-adapter-lock-pin.md` and its repro script
  remain the historical 1.2.0 issue report and were not rewritten.
