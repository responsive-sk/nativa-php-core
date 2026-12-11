# AGENTS.md — the kernel sample

This tree is the kernel with no module installed, exported from
`responsive-sk/nativa-php-core`. It is generated: a change belongs in the source
repository, not here.

## What is here

- `src/Modules/Core`, `src/Modules/Database`, `src/Modules/Tooling` and
  `src/Modules/KernelTheme` are the four slices the kernel travels with.
- `modules/` is the catalogue. Nothing from it is installed in this tree.
- `tests/` holds the suite. A test whose subject is a module skips here.

## Rules you will break by reflex

1. A kernel file may not import a module. `make mago-guard` fails on that edge.
2. No new runtime dependency: `composer.json` requires PHP and its extensions,
   and `composer install` is development tooling only.
3. `src/Modules/<Name>` is operator state. Install with
   `php bin/nativa module:add <Name>` and remove with
   `php bin/nativa module:remove <Name> --force`; never edit an installed slice.
4. Gates and pins live in `toolchain.json`. `make gates` prints them, and a new
   target means editing the registry in the same change.
5. Prose carries no em dash. Use a comma or a line break.
