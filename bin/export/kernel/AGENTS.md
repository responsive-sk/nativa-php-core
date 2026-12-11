# AGENTS.md — the kernel sample

This tree is the kernel, exported from `responsive-sk/nativa-php-core`. It is
generated: a change belongs in the source repository, not here. The marker
`.nativa-kernel-export.json` records the commit and whether the installer chose
a module set (`overlay: true`).

## What is here

- `src/Modules/Core`, `src/Modules/Database`, `src/Modules/Tooling` and
  `src/Modules/KernelTheme` are the four slices the kernel travels with.
- `modules/` is the catalogue. A kernel-only export installs none of it; an
  installed export carries the chosen closure and no other entry.
- `tests/` holds the suite. A test whose subject is a module the export does
  not carry skips here.

## Rules you will break by reflex

1. A kernel file may not import a module. `make mago-guard` fails on that edge.
2. No new runtime dependency: `composer.json` requires PHP and its extensions,
   and `composer install` is development tooling only.
3. `src/Modules/<Name>` is operator state in a kernel-only export. Install with
   `php bin/nativa module:add <Name>` and remove with
   `php bin/nativa module:remove <Name> --force`; never edit an installed slice.
   An installed export tracks its slices, so a change there still belongs in the
   source repository.
4. Gates and pins live in `toolchain.json`. `make gates` prints them, and a new
   target means editing the registry in the same change.
5. Prose carries no em dash. Use a comma or a line break.
