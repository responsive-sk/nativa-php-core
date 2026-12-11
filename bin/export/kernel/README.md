# Nativa Kernel Sample

**This tree is generated.** Every file here is exported from
[`responsive-sk/nativa-php-core`](https://github.com/responsive-sk/nativa-php-core)
at a recorded commit; `.nativa-kernel-export.json` names it. A hand edit here
is overwritten by the next export. Change the source repository instead.

## What it is

The kernel, exported from one commit. Two states are possible, and the marker
says which one this tree is:

- with no `overlay` key, nothing from the catalogue is installed:
  `src/Modules` carries `Core`, `Database`, `Tooling` and `KernelTheme`, and
  `/docs` and `/mark` answer 404 because both are modules;
- with `"overlay": true`, the installer chose a module set, the catalogue was
  pruned to that closure, and those slices are installed and tracked.

The four kernel slices are the same in both states: `Core` and `Database` for
routing, the request and response pair, the middleware pipeline and the
migrator runner, plus `Tooling` for `bin/nativa` and `KernelTheme` for the
default presentation.

`modules/` is the catalogue. In a kernel-only export it is the whole catalogue
and nothing from it is installed; in an installed export it is the chosen
closure and every entry has a slice. `bin/build/install-sample.sh` in the
source repository is what makes the choice; it does not exist here.

The boundary rule is one sentence: a kernel file may not import a module, and a
module may import the kernel. `make mago-guard` fails on the other direction.

## Run it

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

`vendor/` is not needed. The runtime has zero Composer packages: `src/init.php`
installs a PSR-4 fallback loader, and `composer install` is development
tooling only.

With nothing installed, the app answers:

| Path | Status |
|---|---|
| `/` | 200 |
| `/robots.txt` | 200 |
| `/sitemap.xml` | 200 |
| `/docs` | 404, Docs is a module |
| `/mark` | 404, the admin is a module |
| `/nope` | 404 |

An installed export answers the routes its chosen modules serve. The guide in
the source repository records one measured set.

## Install and remove a module

In a kernel-only export the catalogue carries the modules and nothing is
installed. `Scratch` is the lifecycle fixture:

```sh
php bin/nativa module:list
php bin/nativa module:add Scratch
php bin/nativa module:remove Scratch --force
```

An installed export already carries its closure, so `Scratch` is not shipped
there. `module:remove` still deletes a slice while reporting the data it keeps:
the module database under `storage/data/` and the uploads it wrote. The proof
of the round trip is the tree hash before and after, with
`storage/{data,logs,cache,sessions,uploads}` excluded.

## Gates

```sh
make gates            # every pin, gate and CI job, from toolchain.json
make lint             # every PHP file parses
make test             # migrate, then PHPUnit: tests/ plus modules/*/tests/
make mago-guard       # the kernel-to-module dependency rule
make mago-lint        # curated lint rules, ceiling zero
make security-audit   # no tracked secret-shaped literal
```

`make core-export` and `make lekalo-check` do not exist here. They guard the
export itself and the source repository's architectural model.

## License

MIT. See `LICENSE`.
