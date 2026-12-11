# The kernel-only sample app

The articles make claims a reader cannot check by running anything.
The tree boots empty.
It answers `/`, `/robots.txt` and `/sitemap.xml`,
and `/docs` and `/mark` are 404.
A module goes in and out with one command each.
Every claim in that list already has a test.
What was missing is an application.

That is what this page adds.
It is the run that turns those claims into a tree a reader can
assemble from a commit, without a module and without `vendor/`.

## What the sample app is

The sample app is an export profile, not a second tree.
`bin/build/export-core.sh` turns a commit into a published tree from a profile
directory.
`bin/export/kernel/profile.json` is the profile for this app.
It installs nothing.
The exported `src/Modules` carries only the four kernel slices.
They are `Core`, `Database`, `Tooling` and `KernelTheme`.
The catalogue under `modules/` ships whole.
A catalogue is not an installation.
`module:add` is one of the claims, and a catalogue is what makes it runnable.

```sh
bin/build/export-core.sh --profile bin/export/kernel --to ../kernel-sample
```

Measured on 2026-12-11 at commit 4a8c4d5f, the tree carries 1 338 files.
It installs no feature module.
It carries no `vendor/`.

## What it answers

```sh
cd ../kernel-sample
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

| Request | Status | Why |
|---|---|---|
| `/` | 200 | the kernel theme renders its welcome page |
| `/robots.txt` | 200 | the kernel owns the crawl surface |
| `/sitemap.xml` | 200 | the kernel sitemap carries its own entries |
| `/ard.json` | 200 | the agent manifest answers with no contributors |
| `/docs` | 404 | Docs is a module |
| `/mark` | 404 | the admin is a module |
| `/nope` | 404 | the tree has no such path |

These are the statuses `KernelOnlyBootTest` asserts through the kernel.
They are read back over HTTP here, on the exported tree.
Absence is an answer.
No provider, no route and no gate each produce a kernel default or a 404.
None of them produces a 500.

## The module round trip

The catalogue is real, so the round trip is real.
`Scratch` is a leaf with one route and no dependency.

```sh
php bin/nativa module:add Scratch
php bin/nativa module:remove Scratch --force
```

Measured on the same tree, with the server answering `/scratch` between the two
commands:

```text
Installed 'Scratch': 1 file(s) copied to src/Modules/Scratch/.
GET /scratch -> 200
Removed 'Scratch': the slice is gone.
No leftover data: no module database, no tracked uploads,
no frontend package entry in this tree.
```

The tree hash, with `storage/{data,logs,cache,sessions,uploads}` excluded,
is `03d5123d9bbc4e1da1a5de579bf42a9424096158c0a959a35b0ae8f5009329c4`
before and after the round trip.
`ModuleLifecycleTest` owns that rule.
This run is the same measurement on the exported app.

## One correction, measured

`php bin/nativa module:list` reports `Installed (1): KernelTheme`.
The list is not empty, because `KernelTheme` is one of the four kernel slices.
A kernel-only tree prints no feature module.
The count of one is the slice the kernel keeps to render `/` with no theme
installed.
The prose that says "no installed module" means no feature module.
This page states the difference rather than rounding it away.

## What the check runs

```sh
bin/build/export-core.sh --profile bin/export/kernel --check
```

Measured on 2026-12-11, the run lints every exported PHP file
and validates the composer manifest.
It discovers 2 073 tests.
Of those, 1 698 skip because their subject is a module this app does not
install.
The exclusions live in `bin/export/kernel/phpunit.exclude`, one path and one
reason per line.

## Where each claim is owned

| Claim | Owner |
|---|---|
| a kernel file may not import a module | `KernelCouplingTest` and `make mago-guard`, with the one recorded exception in [kernel edges](kernel-edges.md) |
| the six surfaces | `KernelOnlyBootTest` |
| the removal round trip | `ModuleLifecycleTest` |
| the four slices and the ports | [kernel edges](kernel-edges.md) |
| the catalogue and the installed slice | [modules](modules.md) |
| the install path | [quickstart](quickstart.md) |

This page adds the app and the measured run.
It does not restate a contract another document owns.
This guide and its contract test landed one commit later.
An export of a later commit carries more files and tests than that run.
