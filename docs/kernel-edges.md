# Kernel edges: what a module may cross

The kernel is four slices that travel whole, and everything else is a module.
This guide owns the inventory of the boundary and of the edges that cross it.
The rule is one line.
It also states what the tree answers when a module is absent.
`docs/core-philosophy.md` owns the reason behind the pattern, and this page
links it rather than restating it.

## 1. What travels whole

Four slices ship in the checkout and in every export.

- `src/Modules/Core` is routing, the request and response pair, the middleware
  pipeline, markdown rendering, error pages and the SEO text surfaces.
- `src/Modules/Database` is the connection manager and the migrator runner.
- the module tooling under `src/Modules/Tooling` is what `bin/nativa` drives.
- `src/Modules/KernelTheme` is the default presentation of the kernel.

Measured with `make kernel-size` on 2026-12-03, the first two come to
503 943 B across 103 files.
The other two slices travel whole by the same rule and are not in that count,
because the target counts the directories it names.

## 2. The boundary and its edges

> A kernel file may not import a module. A module may import the kernel.

`make mago-guard` fails on a kernel file that names a module, inline FQCN
included, and `KernelCouplingTest` classifies the same edges from the source.
An edge that survives has one of three answers.

`M` moves the code to the module that owns the surface.
`C` keeps a kernel contract and lets a module implement it.
`G` keeps the surface and guards the call site, so absence is an answer.

Measured on 2026-12-03, `Core`, `Database` and `Tooling` carry zero
feature-module edges.
One edge remains in the fourth slice.
It sits at `src/Modules/KernelTheme/Theme/KernelTheme.php:8`, and it names
`Modules\ContentLocale`.
`KernelCouplingTest` walks that slice and classifies the edge as `G`.
The call site is guarded, so `class_exists` makes the module's absence
an answer, and the kernel-only sample app renders its homepage
with `ContentLocale` missing.
`make mago-guard` still reads `Core`, `Database` and `Tooling`, because its
perimeter is namespace-level and cannot permit one class of a module without
permitting the module.

The 34 edges across 14 files are history, not the model.
`docs/kernel-status/01-import-and-edge-cuts.md` records 34 to 0 on 2026-10-11,
and that log is the dated record of the cuts.
This page states the state the two gates read today.

## 3. The ports

A port is an interface in a kernel-owned namespace, and a module implements
it.
The third column is the important one, because a missing module is an answer
and never a 500.

| port | the module that answers it today | what absence answers |
|---|---|---|
| shell context | `Settings`, then `Locales` | the kernel's own defaults for site name, theme, locale and nav |
| sitemap | every installed module that contributes | a sitemap with the kernel's own entries only |
| homepage | `Pages` when a page claims the front | the kernel's welcome surface |
| nav badge | `Outbox` and any module with a queue | no badge, and no broken link |
| settings panel | `Settings` | the profile file, or the kernel defaults |
| mail transport | `Outbox`, with the kernel's own sender | a recorded failure, not an exception |

The evidence for each row is in the tree, and one file per row opens it.
`src/Modules/Core/Domain/Contracts/ShellContextProvider.php` is the port.
`src/Modules/Core/Infrastructure/Attributes/AsShellContextProvider.php`
is the discovery attribute.
One registry finds the implementations.
`src/Modules/Core/Application/Services/ShellContextProviderRegistry.php`
is that registry, and the layout reads it for the navigation menu.
`modules/Settings/Interfaces/HTTP/SettingsShellContextProvider.php` is one
provider, and `modules/Locales/Interfaces/HTTP/LocalesShellContextProvider.php`
is the second.
`src/Modules/Core/Interfaces/HTTP/FrontendLayout.php:195` reads the registry.
`src/Modules/Core/Interfaces/HTTP/Actions/SitemapAction.php` is the sitemap
surface, and it reads the contributors of the sitemap itself.

## 4. The removal round trip

The code is not the data, and a removal that deletes the data is loss.
`src/Modules/Tooling/ModuleInstaller.php:208` refuses a slice whose closure
is missing, and `:252` to `:256` report what a removal leaves behind.
The report names the module database under `storage/data/<module>.db`, its
uploaded assets and its frontend package entry.
Run it once and the output is the claim.

`bin/nativa module:add <Name>` copies the catalogue slice in.
`bin/nativa module:remove <Name>` deletes the slice and reports the data.
The third command is the request.
The proof is the tree hash before and after the round trip.

## 5. The shape Cordis and DeepSeek Harness share

Everything outside the kernel is a plugin.
That sentence is true here in the tree's own words.

| Cordis and DeepSeek Harness | This tree | Evidence |
|---|---|---|
| plugin, package | module | `modules/Scratch/Interfaces/HTTP/Actions/ScratchAction.php` is one route, and `bin/nativa` copies it in and out |
| host, context | kernel | `make kernel-size` counts the four slices that ship whole |
| service definition | port | `src/Modules/Core/Domain/Contracts/` holds the interfaces the kernel owns |
| service provider | module implementation | `modules/Settings/Interfaces/HTTP/SettingsShellContextProvider.php` declares `implements ShellContextProvider` |
| consumer | the reader of the port | `FrontendLayout` calls the registry, and `SitemapAction` calls the contributors |
| effects, disposal | removal that reports data | `ModuleInstaller` reports the database it keeps |
| registry, discovery | attribute plus directory scan | `AsShellContextProvider` is the attribute, and the registry is the scan |
| lifecycle state machine | catalogue state | `src/Modules/Tooling/ModuleCatalog.php:281` types the four states `module:show` prints |
| priority arbitration | `PreferenceVote` | `src/Modules/Core/Application/Services/PreferenceVote.php` decides same-priority providers |
| hot-swap | none, and this page says so | `CliCommandSurfaceTest` reads the dispatch table: no reload or restart command exists |

The difference is stated here rather than inferred.
Cordis swaps a plugin inside a running process.
This tree installs and removes a module, then proves it with a checkout hash,
as `add` → request → `remove` → identical tree.
No hot-swap is claimed, because the tree does not implement one.

The facts about Cordis and DeepSeek Harness belong to three articles.
`/blog/cordis-hlboky-ponor` is the lifecycle of the framework.
`/blog/deepseek-harness-a-cordis` is the shared shape of both.
`/blog/capability-seams` is the three roles behind every port.

This page links them and restates none of their numbers.

## Where next

- [the quickstart](quickstart.md) is the install path and the commands.
- [the model](core-philosophy.md) is the reason behind every row above.
- [the module contract](modules.md) is the catalogue and the installed slice.
- [the measured log](kernel-status.md) is the boot, with its status codes.
