# Press kit: Nativa PHP in one sentence

Nativa PHP is a PHP kernel that proves a module is removable, because it
copies a module in and deletes it again with the data reported.
This page is the text for an editor, and publishing stays a human decision.
The site copy in Slovak lives in `docs/press/our-site.sk.md`,
and `tests/Content/SiteCopyFactsTest` holds its numbers to the tree.

## The pitch, in three lengths

**One sentence.**

A kernel-only PHP tree that boots with no `vendor/`.
It proves a module is removable, not merely optional.

**One paragraph.**

Most PHP frameworks are a kernel plus a thousand packages.
The kernel needs the packages to boot.
Nativa PHP takes the other route, so the kernel answers HTTP on its own.
Every other surface is a module copied in from `modules/` by one command.
Another command deletes it again.
A removal reports the data it leaves behind instead of deleting it.
It also refuses while anything still imports the slice.
The claim is measured rather than asserted.
That is why the tree ships the gates that check it.

**One hundred words.**

Nativa PHP is a modular monolith with one rule that holds it together.
A kernel file may not import a module.
A module may import the kernel.
That rule makes an optional module a property a checkout can prove.
The kernel ships four slices that travel whole.
It answers `/`, `/robots.txt` and `/sitemap.xml` with 200.
It answers `/docs` and `/mark` with 404, as long as no module is installed.
Everything else is a catalogue slice under `modules/`.
One command copies a slice in, and another deletes it.
`bin/nativa module:add` installs it, and `module:remove` deletes it.
No Composer package at boot.
The theme is a module, and its assets are built once.

## Five posts

Each post below is plain text with no account, handle or short link attached.

1. A PHP tree that boots with no `vendor/` is a strange thing in 2026. This one
   does, and it answers HTTP while it does. The claim is a gate in CI, not a
   sentence in a README.
2. Optional is usually a wish. Here it is a command. Copy the module in, request
   the surface, delete the module, and the tree hashes identically.
3. One rule holds the tree together. A kernel file may not import a module. A
   module may import the kernel. Every other rule in the tree follows from it.
4. A removal is not a deletion. Take a module out and its database stays, with
   the row count printed to the terminal. The operator decides what happens to
   the data.
5. Themes are modules too. The gallery shows six of them on one contract, and
   removing one removes an option instead of breaking a page.

## The figures, with the command that measured them

| figure | command | read on |
|---|---|---|
| 503 943 B across 103 files | `make kernel-size` | 2026-12-03 |
| zero feature-module edges in three slices | `make mago-guard` | 2026-12-03 |
| one edge in the fourth slice | `KernelCouplingTest` | 2026-12-03 |
| 34 edges to 0 across 14 files | `docs/kernel-status/01-import-and-edge-cuts.md` | 2026-10-11 |
| `/`, `/robots.txt`, `/sitemap.xml` answer 200 | `php -S 127.0.0.1:8000 -t public` | 2026-12-03 |
| `/docs` and `/mark` answer 404 | the same server, with no module | 2026-12-03 |

Every figure carries its command and the date it was read.
A number that loses its date is a number a reader cannot check.

## Links

- the repository, and the quickstart for the install path
- the deep dive for the edges, the ports and what absence answers
- the model for the rule behind the module system
- the measured log for the boot, read back off a server

## The shape, in one line

Everything outside the kernel is a plugin.
Cordis and DeepSeek Harness stand on that same shape.

`/blog/cordis-hlboky-ponor` is the lifecycle.
`/blog/deepseek-harness-a-cordis` is the shared shape.
`/blog/capability-seams` owns the three roles behind every port.
This kit links them instead of restating them.

## What this project does not claim

- No hot-swap. A module is installed and removed, and the proof is a checkout
  hash rather than a live swap inside a running process.
- No Cordis dependency and no vendored DeepSeek Harness code.
- No compatibility with a Cordis plugin, and no TypeScript package in the tree.
- No performance number without the script that measured it.
- No reader who can install a module without the catalogue it came from.
