---
title: "Nativa PHP flow and the ADR mindset"
date: "2026-08-04"
version: "1.0.0"
tags: ["php", "architecture", "openspec", "adr", "workflow", "test"]
excerpt: "OpenSpec-native workflow, zero-dependency runtime and the ADR mindset behind building a minimal PHP 8.5 starter kit from scratch."
author: "evan.mcdan@yandex.com"
author_email: "evan.mcdan@yandex.com"
category: "Architecture"
translation: "flow-a-adr-starter-kitu"
published: true
---

When you build a house from the ground up, you do not ask "what colour should
the wall be?", you ask "where is the load-bearing wall, where is the window
and where is the door?".
Architectural decisions come before colour.

Web applications are the same.
Before the first line of code we made five decisions that defined the whole
project.
Each of them has a record in this article in the shape of an [ADR](/en/glossary/adr): context,
choice and reason.

## Five decisions

| # | Decision | Choice | Why |
|---|----------|--------|-----|
| 1 | From-scratch vs fork | **From scratch** | No legacy baggage, auditable line by line |
| 2 | One DB vs per-module | **Per-module SQLite** | Model isolation, natural module addition |
| 3 | Framework vs zero-dep | **Zero-dependency** | Production without vendor/, full control |
| 4 | Routing | **`#[Route]` attributes** | Action scanning, route-name → URL generation |
| 5 | Frontend baseline | **Chrome 70 + fallbacks** | The same strategy as the cascade theme |

## From scratch: why not a fork

When you fork an existing project you inherit all of its decisions, the good
ones and the bad ones.
You cannot see why they were made.
You cannot see where the compromises are.

When you build from scratch, every line is a deliberate decision.
You audit every line.
Nothing is "that is how it was before".

## Per-module SQLite: isolation as a philosophy

One large database means one large problem.
Change the schema in the users module and you can break the blog module.

Every [module](/en/glossary/module) has its own `.db` file.
No cross-database JOINs.
No shared tables.
Isolation that cannot be broken.

That was the original decision.
Later the boundary turned out to matter more than the file.
The tree now runs on SQLite, PostgreSQL and MariaDB.
The decision was therefore not edited in place.
It gained a successor in [ADR 0002](/docs/adr/0002-database-engines): the boundary
stays one database per module and the engine is chosen at deployment.

## Zero-dependency: production without vendor/

Production carries no Composer.
There is no `vendor/` directory.
Only PHP classes and a hand-written PSR-4 autoloader in `init.php`.

Why? Because every dependency is a contract.
And a contract with somebody you do not know can be dangerous.

## Security by default

Security is not a feature, it is the foundation:

- Strict CSP with a per-request nonce
- DB-backed rate limiting
- CSRF on every state-changing POST
- Admin role gate on `/mark/*`

Building from scratch is not about doing everything yourself.
It is about **every decision being deliberate**.
An ADR is the record of why you decided the way you did.
Half a year later you come back and you know why.

This tree keeps such records in `docs/adr/`.
They are numbered from 0001, a number is never reused, and an accepted
decision is not edited in place: it is replaced by a new ADR that names the
old one.

Next: [modules that can be removed](/docs/modules)
and [the kernel's philosophy](/docs/core-philosophy).

## Sources

- [PHP Manual](https://www.php.net/manual/): official PHP documentation
- [PHP-FIG, PSR Standards](https://www.php-fig.org/): PHP standards
- [OWASP Cheat Sheet Series](https://cheatsheetseries.owasp.org/): security
  best practices
- [Kernel documentation](/docs/intro): an introduction to this tree
- [W3C, Web Standards](https://www.w3.org/standards/): web standards
