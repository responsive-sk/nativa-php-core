# Nativa Kernel Sample

**This tree is generated.** Every file here is exported from
[`responsive-sk/nativa-php-core`](https://github.com/responsive-sk/nativa-php-core)
at a recorded commit; `.nativa-kernel-export.json` names it. A hand edit here
is overwritten by the next export. Change the source repository instead.

## What it is

The kernel with no module installed: `src/Modules/Core` and
`src/Modules/Database` for routing, the request and response pair, the
middleware pipeline and the migrator runner, plus `src/Modules/Tooling` for
`bin/nativa` and `src/Modules/KernelTheme` for the default presentation.

`modules/` is a catalogue, not an installation. Nothing from it is installed
in this tree, so `src/Modules` carries only the four kernel slices, `/` renders
the kernel theme, `/docs` answers 404 and `/mark` answers 404 because the admin
is a module.

The boundary rule is one sentence: a kernel file may not import a module, and a
module may import the kernel. `make mago-guard` fails on the other direction.

## Run it

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
```

`vendor/` is not needed. The runtime has zero Composer packages: `src/init.php`
installs a PSR-4 fallback loader, and `composer install` is development
tooling only.

What the app answers with nothing installed:

| Path | Status |
|---|---|
| `/` | 200 |
| `/robots.txt` | 200 |
| `/sitemap.xml` | 200 |
| `/docs` | 404, Docs is a module |
| `/mark` | 404, the admin is a module |
| `/nope` | 404 |

## Install and remove a module

The catalogue carries the modules; this tree installs none of them.

```sh
php bin/nativa module:list
php bin/nativa module:add Scratch
php bin/nativa module:remove Scratch --force
```

`module:add` copies the closure into `src/Modules/<Name>`, and `module:remove`
deletes the slice while reporting the data it keeps: the module database under
`storage/data/` and the uploads it wrote. The proof of the round trip is the
tree hash before and after, with `storage/{data,logs,cache,sessions,uploads}`
excluded.

## Gates

```sh
make gates            # every pin, gate and CI job, from toolchain.json
make lint             # every PHP file parses
make test             # PHPUnit: tests/ plus modules/*/tests/
make mago-guard       # the kernel-to-module dependency rule
make mago-lint        # curated lint rules, ceiling zero
make security-audit   # no tracked secret-shaped literal
```

`make core-export` and `make lekalo-check` do not exist here. They guard the
export itself and the source repository's architectural model.

## License

MIT. See `LICENSE`.
