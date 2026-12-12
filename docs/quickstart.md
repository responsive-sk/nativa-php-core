# Quickstart: boot the kernel in sixty seconds

Nativa PHP is a kernel-only tree that copies a module in and provably deletes
it again.
This page is the whole install path.
It is the only place the commands are written down.
You need PHP at the floor `composer.json` sets, and nothing else.

## 1. Boot it

Run this in the checkout root.

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

Open `http://127.0.0.1:8000/` and the kernel answers.
`/robots.txt` and `/sitemap.xml` answer too, because the kernel owns them.
`/docs` and `/mark` answer 404, because both are modules.
That 404 is the property this tree exists to show, not a defect.

`composer install` is development tooling and never a prerequisite.
`src/init.php` installs a PSR-4 fallback loader for a tree with no `vendor/`.

## 2. The first operator

The first request builds every database and module schema empty.
`/mark` therefore answers 403 until an account exists.
Create the first administrator, with the admin role and its five permissions,
in one command.

```sh
php bin/nativa user:operator
```

It writes `admin@example.test` with the password `admin123`.
Pass your own address and password instead when you want your own.

```sh
php bin/nativa user:operator you@example.com 'your-password'
```

## 3. One module in, and out again

`modules/<Name>/` is the catalogue, and `src/Modules/<Name>/` is the installed
copy, which is gitignored operator state.
Install one slice, request what it serves, and remove it again.

```sh
php bin/nativa module:add Blog
php bin/nativa module:remove Blog --force
```

`module:add` refuses a missing dependency in the module's closure and names it.
`module:remove` refuses while any installed slice still imports the module.
It names the importing file.
A removal reports the data it leaves behind, and it never deletes it.
The round trip is the proof.
The tree hashes identically before and after.

## 4. Choose what an export installs

The module round trip installs into the running tree.
An exported sample can instead start with a chosen set.
`bin/build/install-sample.sh` asks for modules, a theme and an identity.
The exporter receives the choice as one explicit overlay and still reads its
base profile from the commit.
A pipe must name its choice.

```sh
bin/build/install-sample.sh --modules=Health --theme=kernel \
  --to=../kernel-health
```

`Health` is a leaf with no dependency, so the export carries one catalogue
entry and two installed slices.
The kernel slice `KernelTheme` is the second.
`--check` exports into a temporary tree and runs its suite.

```sh
cd ../kernel-health
php -S 127.0.0.1:8001 -t public bin/dev/dev-server-router.php
```

`/health` answers 200.
`/mark` and `/docs` answer 404, because the admin and Docs are not in this set.

With `Cardboard` and `Users` in the set, `/setup` serves the first-run wizard
instead of a 404, and `Setup` is the slice that carries it.
It is the path a shared host uses.
The installer is pruned from the export, and such a host has no shell
for `php bin/nativa user:operator`.
The wizard writes the engine file, the identity and the first account.
Then it closes itself with `storage/data/setup.lock`, and every `/setup` path
answers 404 afterwards.

```sh
bin/build/install-sample.sh --modules=Cardboard,Users,Setup --theme=kernel \
  --to=../kernel-panel --no-operator
```

The installer is pruned from the export, so the choice cannot be repeated
there.
[the sample guide](kernel-sample-app.md) records the measured counts.

## 5. Choose a profile

Development is a clone with `composer install`, the whole test suite, PHPStan,
Rector, php-cs-fixer and the theme build.
Production is the artifact `bin/build/build-dist.sh` writes, with no `vendor/`,
no catalogue and no tests.
The server follows the current PHP release, and the browser keeps ADR 0001.

## Where next

- [the deep dive](kernel-edges.md) states the edge state, the ports and what
  absence answers.
- [the model](core-philosophy.md) states the rule the module system obeys.
- [the runtime](runtime.md) states the two profiles and the two clocks.
- [the measured log](kernel-status.md) holds the boot, read back off a server.
