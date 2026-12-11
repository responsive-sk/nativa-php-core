---
title: "Nativa PHP"
published: true
translation: "nativa-php"
questions: false
seo_title: "Nativa PHP: a modular PHP CMS whose core is only the kernel"
seo_description: "A modular PHP CMS whose core is only the kernel: four modules, zero Composer packages at runtime, eight themes and an admin at /mark. Every claim carries a file and a line in the repository."
---

Nativa PHP is a modular PHP CMS.
The core runs with no modules installed,
and everything else, meaning pages, blog, users, settings and the admin,
is added with `bin/nativa module:add` and removed with
`bin/nativa module:remove`.
It is not another framework with layers to work around:
it is a tree you can read whole,
and every claim below carries a file and a line in the repository.

## The kernel is four modules

- **Core**: HTTP kernel, routing, middleware, layout, asset resolver, error pages.
- **Database**: the connection contract, the driver seam, the dialect, the migrator.
- **Tooling**: module management, imported by `bin/nativa` and the tests, never by a request.
- **KernelTheme**: the default presentation, which stays in the tree as a fallback.

From that follows the rule the whole tree stands on:

> A kernel file may not import a module. A module may import the kernel.

Markdown is not part of it: the renderer is a module (`modules/Markdown`),
and there is no `MarkdownRenderer.php` under `src/`.

## What you can check, not just believe

**It boots with no `vendor/`.**
`composer.json:14-22` lists no packages under `require`, only PHP extensions.
`composer install` is a development tool, not a condition of running.

**Removal is a measurement.**
An install cannot be overwritten
(`src/Modules/Tooling/ModuleInstaller.php:55`),
and the copy that runs is measured against the catalogue by a hash per file,
not by impression (`src/Modules/Tooling/ModuleCatalog.php:349-358`).

**Absence is a valid answer.**
A kernel-only tree answers 200 on `/`, `/robots.txt` and `/sitemap.xml`,
and 404 on `/docs`, `/nope` and `/mark`, and `/mark` does so
because the admin is a module, which makes it 404 and not 403 or 500
(`tests/Boot/KernelOnlyBootTest.php:46-64`).

**The boundary is enforced twice.**
`tests/Architecture/KernelCouplingTest.php` reads the kernel's `use` lines,
and `make mago-guard` catches inline FQCNs and `::class` too
(`mago.toml:196-211`).
The composition root names modules on purpose and behind `class_exists()`;
that is the single exception, and it is named.

**One database seam, three engines.**
`src/Modules/Database/Infrastructure/Persistence/Driver.php:22-26`
is a closed enum: SQLite keeps a file per module,
PostgreSQL a schema per module, MariaDB a database per module.

## A module, not a refactor

```sh
php bin/nativa module:add Blog
php bin/nativa module:remove Blog
```

Adding copies the slice into `src/Modules/Blog`, removing deletes it
and leaves the module's data in place, printing where it is.
`module:add` copies nothing when a dependency is missing,
and `module:remove` leaves the slice untouched while another module imports it.

## Eight themes and one admin

Every theme is a complete module: a Theme class, its own CSS and JS, tests.
Boson, Erik, Griffe, Iskra, Jednotka, Mono, Nativa and Ohniva.
The gallery in [nativa-themes](https://evan70.github.io/nativa-themes/)
shows the same page in each of them.
A theme is a setting in `/mark` → Settings, not a code change.

The admin at `/mark` is Moonshine: dashboard, articles, editor and users.

## Running it

```sh
php -S 127.0.0.1:8000 -t public bin/dev/dev-server-router.php
php bin/nativa module:add Pages
php bin/nativa user:operator
```

The first request or `migrate` builds the databases empty,
which is why the first administrator is a separate command.
Nativa requires PHP 8.5.12+ and is tested on 8.5.

## Where to go next

- [Documentation](/docs): the kernel, the modules and the themes.
- [Articles](/en/blog): decisions with a link to the exact file and commit.
- [GitHub](https://github.com/responsive-sk/nativa-php-core): the whole tree is public.
- [Contact](/contact): a question or a project.
