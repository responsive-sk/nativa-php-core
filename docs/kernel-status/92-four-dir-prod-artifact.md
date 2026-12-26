# Boot 127: four-directory production artifact

The production artifact now carries exactly `config`, `public`, `src` and
`storage`. Metadata moved under `config/`, the two flags that could add a
top-level path were removed, and the responsive.sk export carries the glossary
corpus. No runtime PHP behavior changed outside the Setup copy and its test.

## What changed

- `bin/build/build-dist.sh`: copies only `public`, `src` and `config`, writes
  `config/.env.example`, `config/LICENSE` and `config/.build-info`, adds
  `glossary` to `CONTENT_DIRS`, and no longer offers `--with-env` or
  `--with-catalogue`.
- `bin/build/dist-check.sh`: asserts the top level is exactly
  `config public src storage` and requires the three metadata files under
  `config/` with `VENDOR=absent`.
- `modules/Setup` template, service docblock and test: the missing-catalogue
  state names only installed slices and no removed flag.
- Live docs and profile READMEs describe the four directories, the metadata
  under `config/`, the glossary content family and the update procedure that
  keeps the target's root `.env`.
- `bin/export/resp/profile.json`: adds `storage/glossary` to `required_paths`.

## Measured artifact

Built from commit `360db0ff` by assembling the `resp` export in a temporary
directory and running `bin/build/build-dist.sh --skip-assets` in that export:

- Top level of `dist/resp`: `config public src storage`.
- `config/.build-info` carries `COMMIT=360db0f` and `VENDOR=absent`.
- `config/seed` is present.
- `storage/glossary` holds 50 files in 26 top-level entries, the same file
  count as the source tree.
- The artifact holds 1433 files and 12M after the smoke check wrote runtime
  state.
- Smoke on `GET /` answers 200 with the responsive.sk title.
- No root `.build-info`, `.env.example`, `LICENSE`, `.env`, `bin`, `modules`,
  `tests`, `Frontend` or `vendor` exists.

## Verification

- `make dist-check`, `make dist-modules-check` and `make dist-profile-test`:
  each exit 0; the clean clone artifact top level is
  `config public src storage`.
- `make lint`, `composer phpstan`, `composer test` (2681 tests, 19 skipped),
  `composer cs-fix-dry`, `composer rector-dry` and `make mago-lint`: each
  exit 0.
- `make resp-export-check`: exit 0 against commit `360db0ff`.
- `openspec validate prod-artifact-four-dirs --type change --strict --json
  --no-interactive --no-color`: valid with zero issues.
