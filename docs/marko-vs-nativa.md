# Marko and nativa > a comparison of two PHP trees

## Purpose and scope

This document compares the Marko framework with this tree, nativa-php-core.
It answers one question per row: what would nativa have to decide if it took
the Marko rule?
It does not port code, change configuration or propose a migration order for
the whole framework.
It compares architecture and behaviour, not line counts or speed.
It does not audit security, performance or licence compatibility.
The archived `marko-adoption` change records the ports already done and stays
the owner of that history.

## Sources and method

Marko facts come from the snapshot at commit
`2bd5a775c26746792fcc0a8e97fb0e78bed90f5d`, tag `0.17.0-2-g2bd5a775`, read on
2026-12-15 in `/home/evan/dev/06/marko`.
The snapshot has 107 packages under `packages/` and is MIT licensed.
Nativa facts come from this working tree on `master`, read on 2026-12-15.
Every claim names a file path.
A claim without a path is in `Gaps`, not in a table.
Marko paths are written from the Marko root, for example
`packages/session/config/session.php`.
Nativa paths are written from this project root.
The method is: read both sides, state the rule, state the difference, then
recommend the smallest useful action.
Marko documentation and code are paraphrased, never pasted.

## How to read the tables

Each table has five columns.

| Column | Meaning |
|---|---|
| ID | A stable row id used by the prioritized list |
| Marko rule and source | The Marko behaviour and the package file that owns it |
| nativa rule and source | The nativa behaviour and the file that owns it |
| Difference | The decision the two rules force |
| Recommendation and cost | One of four words, then the cost or risk that decides it |

The four recommendation words are:

| Word | Meaning |
|---|---|
| `port` | Move the behaviour behind nativa's own contracts |
| `adapt` | Keep nativa's conventions and take only the rule |
| `reference` | Keep Marko as a cited design source; no change now |
| `skip` | nativa deliberately differs or does not need it |

Cost or risk decides the word, not package size.
A `port` needs an owner path in nativa and a caller that needs the behaviour.
An `adapt` needs a rule that fits an existing nativa seam.
A `reference` is a fact for a later decision.
A `skip` is a decision to stay different.

## Runtime and dependency model

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| RT1 | The runtime is a Composer package tree. The root `composer.json` requires `marko/*` packages and PHP `^8.6.0`. | `composer.json` requires PHP `^8.5.12` and extensions only. `src/init.php` installs a PSR-4 fallback loader, so the tree boots without `vendor/`. | Marko treats packages as the runtime. nativa treats Composer as development tooling. | `skip`: a Composer runtime would break the kernel-only claim and the dist artifact. |
| RT2 | A deployment installs packages with Composer and warms discovery with `marko discovery:cache`. Source: `packages/cli/src/CliKernel.php`. | `bin/build/build-dist.sh` writes an allow-list artifact with no `vendor/`, no catalogue and no tests. `docs/runtime.md` owns the two profiles. | Marko ships a vendor tree. nativa ships a pruned artifact. | `reference`: the build shape is a nativa decision, not a Marko gap. |
| RT3 | Autoloading is Composer PSR-4 per package. Source: `packages/core/composer.json`. | Composer PSR-4 is used when present; `src/init.php` is the zero-dependency fallback. | Both use PSR-4. Only the fallback differs. | `skip`: the fallback is the point of the tree. |
| RT4 | The framework has a metapackage and a skeleton application. Source: `packages/framework/composer.json`. | The kernel is the application; `bin/build/install-sample.sh` writes a sample export. | Marko separates framework from app. nativa exports a tree. | `reference`: a skeleton would be a second source of the same files. |

## Module model

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| MM1 | A module is a Composer package with `extra.marko.module: true` and an optional `module.php`. Source: `packages/core/src/Module/ModuleManifest.php`. | A module is a directory under `modules/<Name>/`. `ModuleManifest` is derived from the module's own files, and `modules/catalogue.json` is the generated index. | Marko identity is a package name. nativa identity is a directory and a namespace. | `skip`: a package identity would add Composer to the runtime. |
| MM2 | Discovery order is `app/`, then `modules/`, then `vendor/`. `ModulePriority` resolves order, and a same-priority conflict is an error. Source: `packages/core/src/Module/ModuleDiscovery.php`. | Installed slices live under `src/Modules/`. Discovery scans files and attributes. There is no module priority; `PreferenceVote` decides between providers of one port. Source: `src/Modules/Core/Application/Services/PreferenceVote.php`. | Marko orders modules. nativa orders providers. | `reference`: a module priority would be a second ordering beside the dependency closure. |
| MM3 | Install and remove are Composer operations. `module.php` can enable or disable a module and declare boot and shutdown hooks. Source: `packages/core/src/Module/ManifestParser.php`. | `ModuleInstaller` copies a slice, refuses a missing closure, removes a slice only when no installed module imports it, and reports the data it leaves. Source: `src/Modules/Tooling/ModuleInstaller.php`. | Marko has package lifecycle. nativa has a checked slice lifecycle. | `skip`: nativa's removal proof is stronger for this tree. |
| MM4 | Dependencies are Composer `require` entries plus `sequence` in `module.php`. Source: `packages/core/src/Module/DependencyResolver.php`. | Dependencies come from `use Modules\<X>\...` lines, plus an optional `module.json` for what a scan cannot see. Source: `src/Modules/Tooling/ModuleCatalog.php`. | Marko resolves packages. nativa resolves imports. | `reference`: the text scan is deliberate and is tested by the Scratch round trip. |
| MM5 | Module tests live in the package and use Pest. Source: `packages/testing/src/TestCase.php`. | Module tests live under `modules/<Name>/tests/` and use PHPUnit. A test skips when its module is absent. Source: `modules/Blog/tests/TaxonomyRegistryTest.php`. | Both keep tests beside the module. The runners differ. | `skip`: changing the runner would not change a module rule. |

## Dependency injection and extension points

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| DI1 | A container autowires constructors. `module.php` declares bindings, arguments and singletons. Source: `packages/core/src/Container/Container.php`. | There is no general container. `Kernel` constructs an action and supplies only the router by type; other services use constructors or a static instance. Source: `src/Modules/Core/Interfaces/HTTP/Kernel.php`. | Marko resolves a graph. nativa constructs a small set. | `reference`: a container would add a runtime layer and a second wiring path. |
| DI2 | `#[Preference]` replaces a class globally, and the preference registry follows the chain. Source: `packages/core/src/Container/PreferenceRegistry.php`. | There is no class replacement. A port plus a provider registry is the extension seam. `PreferenceVote` only orders providers. Source: `src/Modules/Core/Domain/Contracts/ShellContextProvider.php`. | Marko replaces implementations. nativa selects an implementation. | `reference`: a replacement seam needs a real caller before it earns code. |
| DI3 | Plugins intercept public methods with before and after hooks. Events and observers provide a second extension path. Source: `packages/core/src/Plugin/PluginInterceptor.php`. | There is no method interception. Cross-module pairing is explicit in `src/composition.php`; asynchronous work uses the outbox and queue. Source: `modules/Outbox/Application/Services/OutboxProcessor.php`. | Marko hides call order in hooks. nativa keeps it in one composition file. | `reference`: decided in ADR 0003 (`docs/adr/0003-module-lifecycle-hooks.md`); a module's own install and remove reaction uses a kernel-owned attribute when a caller needs it, with no hook code today. |
| DI4 | Attributes declare controllers, middleware, observers and admin sections. Source: `packages/core/src/Attributes/Plugin.php`. | Attributes declare routes, middleware, migrators, shell providers, sitemap entries, homepage surfaces and nav items. Source: `src/Modules/Core/Infrastructure/Attributes/AsShellContextProvider.php`. | Both use attribute discovery. The attribute sets differ. | `reference`: the pattern is already shared. |

## Configuration and environment

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| CF1 | Configuration is PHP arrays. A package ships defaults in `config/`, and the project root wins. Typed getters throw on a missing or wrong value. Source: `packages/config/src/ConfigRepository.php`. | Configuration is a small set of PHP files: `config/session.php`, `config/deploy.php` and `config/setup.php`. Runtime settings live in the Settings module. Source: `config/session.php`. | Marko has a config repository. nativa has named files and a settings store. | `reference`: a repository would be a new layer over three files. |
| CF2 | `Marko\Config\Env` is used inside config files, parses typed values and fails the boot on invalid input. Source: `packages/config/src/Env.php`. | `Env` is immutable and records the winning source: process, then `.env`, then an applied JSON file. Source: `src/Modules/Core/Infrastructure/Env.php`. | Both make the process environment win. nativa also reports the origin. | `reference`: nativa already has the stronger diagnostic. |
| CF3 | Database settings live in a project PHP config file under the application's base path and in a driver package. Source: `packages/database/src/Config/DatabaseConfig.php`. | The engine lives in an operator-state JSON file that the `DatabaseConfigFile` class locates and reads at boot. The class owns `driver`, `dsn`, `prefix` and `updated_at` and rejects unknown keys. Source: `src/Modules/Database/Infrastructure/Persistence/DatabaseConfigFile.php`. | Marko config is tracked code in the project. nativa engine config is runtime state. | `skip`: sessions and other features must not add keys to this file. |
| CF4 | Mail, cache and queue settings are config files plus environment values. Source: `packages/mail/src/Config/MailConfig.php`. | `MailConfiguration` owns five settings keys, their environment fallbacks and the built-in defaults. Source: `modules/Settings/Application/Mail/MailConfiguration.php`. | Marko spreads settings across packages. nativa gives one class the precedence. | `reference`: the single owner is the nativa rule to keep. |

## Routing and middleware

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| RM1 | Routes are method attributes such as `#[Get]` and `#[Post]` on a controller. Source: `packages/routing/src/Attributes/Delete.php`. | One class-level `#[Route(path, method, name)]` marks an action. Source: `src/Modules/Core/Interfaces/HTTP/Attributes/Route.php`. | Marko puts verbs on methods. nativa puts one route on a class. | `reference`: rewriting every action for method attributes has no behaviour gain. |
| RM2 | Route discovery writes a cache for production. Source: `packages/routing/src/RouteDiscovery.php`. | `Router` scans action directories, and `DiscoveryCache` stores the result. Source: `src/Modules/Core/Application/Services/DiscoveryCache.php`. | Both cache discovery. The cache formats differ. | `reference`: the nativa cache is already a measured boot path. |
| RM3 | A duplicate method and path throws at boot, regardless of module priority. Source: `packages/routing/src/RouteCollection.php`. | `Router` refuses a second route with the same path and a shared method: `register()` throws a `RuntimeException` before the route joins the list, and matching keeps literal-over-pattern and more-specific-over-less-specific precedence for distinct paths. Source: `src/Modules/Core/Interfaces/HTTP/Router.php`. | Both fail the boot on a collision; nativa checks the exact method and path at registration and still resolves a literal path over a pattern. | `adapt`: done in Boot 110 (`docs/kernel-status/75-route-conflict-gate.md`). |
| RM4 | Middleware implements one interface and is declared by `#[Middleware]`. A global pipeline runs it. Source: `packages/routing/src/Middleware/MiddlewarePipeline.php`. | Middleware implements `MiddlewareInterface` and is discovered by `#[AsMiddleware]` with a priority. Source: `src/Modules/Core/Interfaces/HTTP/Middleware/MiddlewareRegistry.php`. | Both use an onion pipeline. Marko declares per route; nativa discovers globally. | `reference`: per-route middleware would be a new attribute and a new resolver. |
| RM5 | Authorization uses `#[Can]` and a gate. Source: `packages/authorization/src/Attributes/Can.php`. | `MarkRoutePolicy` maps the longest `/mark` prefix to a permission, and an unmapped path fails closed. Source: `src/Modules/Core/Domain/MarkRoutePolicy.php`. | Marko attaches a rule to an action. nativa keeps one table. | `reference`: the table is easier to audit than attributes spread across actions. |

## Database and migrations

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| DB1 | A database contract has MySQL, PostgreSQL, SQLite and read/write drivers. Source: `packages/database/src/Connection/ConnectionInterface.php`. | `DatabaseConnectionManager` supports SQLite, MySQL and PostgreSQL. SQLite uses one file per module; PostgreSQL uses one schema per module; MySQL uses one database per module. Source: `src/Modules/Database/Infrastructure/Persistence/DatabaseConnectionManager.php`. | Marko selects a driver package. nativa selects an engine and keeps the module boundary. | `reference`: both already separate connection from module code. |
| DB2 | Entities own schema through `#[Table]` and `#[Column]`; a migration generator diffs the entities. Source: `packages/database/src/Attributes/Table.php`. | A module migrator owns its SQL. `#[AsMigrator]` marks it, and `DatabaseMigrator` runs it. Source: `src/Modules/Core/Interfaces/CLI/Support/DatabaseMigrator.php`. | Marko derives schema from entities. nativa writes SQL per module. | `skip`: an entity layer would rewrite every module's persistence. |
| DB3 | `db:migrate` generates migrations in development, applies committed ones elsewhere and reports drift. Source: `packages/database/src/Migration/MigrationGenerator.php`. | `bin/nativa migrate` runs every module migrator. Migrations are idempotent and there is no generator. Source: `bin/nativa`. | Marko generates. nativa applies. | `reference`: a generator needs a schema diff and a second source of truth. |
| DB4 | PostgreSQL wraps each migration in a transaction unless it is marked `#[WithoutTransaction]`. MySQL and SQLite do not wrap one. Source: `packages/database/src/Migration/MigrationTransaction.php`. | `SqlDialect` owns `beginWrite()` and the dialect differences. A module chooses its transaction boundary. Source: `src/Modules/Database/Infrastructure/Persistence/SqlDialect.php`. | Both are dialect-aware. Marko decides per migration; nativa decides per operation. | `reference`: the current boundary is explicit in each migrator. |
| DB5 | The read/write driver routes reads to replicas and offers `onPrimary()` for unsafe reads. Source: `packages/database-readwrite/src/Connection/ReadWriteConnection.php`. | `DB_<NAME>_READ` enables `ReadWriteConnection`, which offers `onPrimary()`. Source: `src/Modules/Database/Infrastructure/Persistence/ReadWriteConnection.php`. | The feature exists on both sides. | `reference`: nativa already has the Marko rule. |

## Sessions

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| SE1 | `config/session.php` owns `driver`, lifetime, `expire_on_close`, path, cookie and GC settings. Source: `packages/session/config/session.php`. | `config/session.php` sets PHP ini values from `Env`: name, strict mode, cookie flags, lifetime, save path and `auto_start=0`. Source: `config/session.php`. | Marko has a session config object. nativa configures PHP directly. | `adapt`: keep the ini owner and add only keys a handler needs. Cost: a second config surface must not duplicate the ini values. |
| SE2 | A driver package activates sessions and binds the handler. The `driver` value is informational. Source: `packages/session-database/module.php`. | `config/session.php` registers one file handler with `session_set_save_handler()`; there is no package-based driver selection. Source: `config/session.php`, `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`. | Marko selects storage by installed package. nativa uses one registered file handler. | `reference`: port a driver seam only when a second storage is actually needed. |
| SE3 | The session middleware arms a cookieless request and starts the session on first access. Source: `packages/session/src/Middleware/SessionMiddleware.php`. | `session.auto_start=0`; middleware and services call `session_start()` only when they need it. Source: `config/session.php`. | Both are lazy. Marko formalises the armed state. | `reference`: nativa already keeps the rule by convention. |
| SE4 | A session saves only when it was modified or resumed. An unmodified resumed session updates its timestamp only. Source: `packages/session/src/Session.php`. | `FileSessionHandler` implements `SessionUpdateTimestampHandlerInterface`: a new empty session writes no file, an unmodified resumed session only touches the file, and modified data is written. Source: `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`, `config/session.php`. | Both keep the save rule. nativa uses PHP's lazy-write callback and handler shutdown registration. | `adapt`: done in Boot 113 (`docs/kernel-status/78-session-handler.md`). |
| SE5 | Strict IDs are on, and the handler validates an inbound ID against the store and its lifetime. Source: `packages/session-file/src/Handler/FileSessionHandler.php`. | `session.use_strict_mode=1` is set, `config/session.php` clears an unknown or malformed cookie and removes an expired file before PHP opens the session, and `FileSessionHandler::validateId()` checks storage and lifetime again. Source: `config/session.php`, `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`. | Marko validates the store. nativa validates before opening and in the handler. | `adapt`: done in Boot 109 and Boot 113 (`docs/kernel-status/74-session-strict-id.md`, `docs/kernel-status/78-session-handler.md`). |
| SE6 | The serializer is pinned to `php_serialize`, and legacy `php` payloads are migrated by a wrapper. Source: `packages/session/src/Session.php`. | `config/session.php` pins `session.serialize_handler` to `php_serialize` and converts the current request's legacy `php` session file once before the handler switch. | Both pin the encoding in code; nativa performs the legacy read on the first request that carries the session cookie. | `adapt`: done in Boot 108 (`docs/kernel-status/73-session-serializer.md`). |
| SE7 | The cookie is attached to the response, not emitted by PHP, so a cacheable response is not forced uncacheable. Source: `packages/session/src/Middleware/SessionMiddleware.php`. | `session.use_cookies=0` and an empty `session.cache_limiter`; `Kernel::handle()` attaches the session cookie to `Response` and clears it after a destroyed session. Source: `config/session.php`, `src/Modules/Core/Interfaces/HTTP/Kernel.php`, `src/Modules/Core/Infrastructure/Http/Response.php`. | Marko controls the response. nativa now attaches the cookie itself and adds no cache limiter headers. | `adapt`: done in Boot 113 (`docs/kernel-status/78-session-handler.md`). |
| SE8 | Garbage collection runs through `marko session:gc`; the handler deletes rows by `last_activity`. Source: `packages/session/src/Command/GarbageCollectCommand.php`. | PHP's native GC runs by `session.gc_maxlifetime`. There is no session CLI command. Source: `config/session.php`. | Marko owns GC. nativa delegates it to PHP. | `reference`: a CLI command is useful only for database storage. |
| SE9 | The `sessions` table is owned by the `DatabaseSession` entity. The database config never names sessions. Source: `packages/session-database/src/Entity/DatabaseSession.php`. | There is no session table. `DatabaseConfigFile` owns engine keys only and rejects unknown keys. Source: `src/Modules/Database/Infrastructure/Persistence/DatabaseConfigFile.php`. | Marko has a schema owner. nativa has no schema. | `adapt`: if database sessions are added, the session surface owns the table. Cost: a new migrator and a new owner, never the database config. |
| SE10 | `Session` implements `ResettableInterface`; a long-running worker calls `reset()` so state does not leak. Source: `packages/core/src/RequestStateResetter.php`. | `queue:work` runs jobs in one process, but no session is used by a worker. Source: `bin/nativa`. | Marko protects a worker that uses sessions. nativa has no such worker. | `skip`: add reset only when a worker actually holds session state. |

## Cache and page cache

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| CA1 | A cache contract has array, file and Redis drivers. Source: `packages/cache/src/CacheOperations.php`. | There is no general cache module. Page cache, discovery cache and a media preview cache are separate surfaces. Source: `modules/PageCache/Application/Services/PageCacheService.php`. | Marko has one cache abstraction. nativa has purpose-built caches. | `reference`: a general cache earns code only when a second store is needed. |
| CA2 | Page cache is a package with file and entity drivers, a TTL policy and cache tags. Source: `packages/page-cache/src/CachePolicy.php`. | `PageCacheService` stores JSON files under `storage/cache/pages/`, keyed by method, path, query and locale, with a TTL and a size cap. Source: `modules/PageCache/Application/Services/PageCacheService.php`. | Marko uses tags. nativa uses request paths. | `reference`: path invalidation already fits the content modules. |
| CA3 | Purge is a command and a tag bridge. Source: `packages/page-cache/src/Command/PurgeCommand.php`. | `CacheInvalidator` drops entries under a path prefix; a content write names the paths it changed. Source: `modules/PageCache/Application/Services/CacheInvalidator.php`. | Marko purges by tag. nativa purges by path. | `reference`: the path rule is simpler and already measured. |
| CA4 | Cache policy is configuration per route or response. Source: `packages/page-cache/src/Attributes/Cacheable.php`. | The policy is in Core: bypass prefixes, bypass paths and bypass query parameters. Source: `modules/PageCache/Application/Services/PageCacheService.php`. | Marko attaches policy to a route. nativa keeps one policy list. | `reference`: one list is easier to audit for leaks. |

## Queue, scheduler, outbox and worker surfaces

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| QU1 | A queue contract has sync, database, Redis and RabbitMQ drivers. Source: `packages/queue/src/QueueInterface.php`. | `DatabaseQueue` uses `jobs` and `failed_jobs` on SQLite, MySQL or PostgreSQL. Source: `modules/Queue/Application/Services/DatabaseQueue.php`. | Marko selects a backend. nativa uses the module database. | `reference`: a second backend needs a real deployment reason. |
| QU2 | Retry policy is a value object with a decision and a backoff validator. Source: `packages/queue/src/RetryPolicy.php`. | Retries double from 30 seconds and cap at one hour. `attempts` is authoritative, and a poison job is parked. Source: `modules/Queue/Application/Services/DatabaseQueue.php`. | Both bound retries. Marko makes the policy pluggable. | `reference`: the nativa rule is already explicit and tested. |
| QU3 | The scheduler owns cron expressions, a file mutex and `schedule:run` and `schedule:work`. Source: `packages/scheduler/src/CronExpression.php`. | The Scheduler module owns `CronExpression`, a file mutex and `schedule:run`. Source: `modules/Scheduler/Scheduling/CronExpression.php`. | Both have cron and a mutex. Marko adds a long-running worker. | `reference`: a long-running scheduler is a deployment choice, not a missing rule. |
| QU4 | Async observers use the queue and never fall back to inline execution. Source: `packages/queue/src/QueueAsyncObserverDispatcher.php`. | The Outbox records a message before delivery, and `OutboxProcessor` drains it. A security event has one owned type and declared payload keys. Source: `modules/Outbox/Application/Services/OutboxProcessor.php`. | Marko dispatches an observer. nativa records a durable message. | `reference`: the outbox is the stronger failure model. |
| QU5 | A worker has options, stop conditions and restart signals. Source: `packages/queue/src/Worker.php`. | `queue:work` works one batch, `queue:prune` drops old failures, and a parked job makes the command exit 1. Source: `bin/nativa`. | Marko runs a long-lived worker. nativa runs a bounded batch. | `reference`: a long-lived worker needs a process manager this tree does not ship. |

## Auth, authorization and security

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| AU1 | Authentication has guards, user providers, login, reset, verification, tokens, two-factor and passkeys. Source: `packages/authentication/src/AuthManager.php`. | The Auth module owns a provider port and a registry; Users owns accounts and mail. Source: `modules/Auth/Domain/Contracts/AuthProvider.php`. | Marko ships a full auth suite. nativa ships one session-based path. | `reference`: tokens and passkeys are separate features, not a refactor. |
| AU2 | Authorization uses policies, a gate and `#[Can]` on actions. Source: `packages/authorization/src/Gate.php`. | `MarkRoutePolicy` maps a path prefix to one of five permissions, and `Permissions` owns the names. Source: `src/Modules/Core/Domain/Permissions.php`. | Marko attaches policy objects. nativa uses one table. | `reference`: policy objects would be a later port if rules outgrow the table. |
| AU3 | Security provides CSRF tokens and headers; a rate limiter has an attribute and IPv6-safe keys. Source: `packages/security/src/CsrfTokenManager.php`. | `CsrfMiddleware`, `SecurityHeadersMiddleware` and `RateLimitMiddleware` are discovered. `RateLimiter` stores counters in the module database. Source: `modules/Security/Application/Services/RateLimiter.php`. | Both cover the same three defences. Marko's limiter is cache-backed. | `reference`: the database-backed limiter fits a shared host. |
| AU4 | Hashing is a package with a driver. Source: `packages/hashing/src/HashManager.php`. | `PasswordHasher` and `PasswordPolicy` own hashing and the minimum rule. Source: `modules/Security/Domain/PasswordPolicy.php`. | Both keep password rules in one place. | `reference`: no behaviour gap was found. |
| AU5 | Audit is built from events and observers. Source: `packages/core/src/Event/ObserverRegistry.php`. | Audit rows come from outbox security events with owned types and declared payload keys. Source: `modules/Outbox/Domain/SecurityEvents.php`. | Marko observes. nativa records a typed event. | `reference`: the typed event is easier to test. |

## Validation, forms and media

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| VA1 | Validation uses a string DSL, rule objects, wildcards and database lookups for exists and unique. Source: `packages/validation/src/Validation/RuleParser.php`. | The Validation module uses a string DSL, rule objects and wildcards. A failed required rule stops the field's remaining rules. Source: `modules/Validation/Validation/Validator.php`. | Marko runs every rule and can double-report. nativa stops after required. | `reference`: the deviation is deliberate and documented in the class. |
| VA2 | Forms own validation error responses and flashed form state. Source: `packages/forms/src/ValidationErrorResponder.php`. | Forms own a stored schema, a per-field validator, a honeypot, rate limits, a duplicate hash and a derivation state. Source: `modules/Forms/Domain/Validation/FormValidator.php`. | Marko is a form helper. nativa is a form module with an inbox. | `reference`: the module already covers the Marko rule and more. |
| VA3 | Media has entities, repositories and GD or Imagick processors. Source: `packages/media/src/Entity/Media.php`. | Media has repositories, folders, galleries and a Cloudinary preview cache. Source: `modules/Media/Infrastructure/Persistence/MediaRepository.php`. | Both separate storage from processing. | `reference`: image drivers are a deployment choice. |
| VA4 | Filesystem has local and S3 drivers. Source: `packages/filesystem/src/DefaultFilesystem.php`. | Uploads is a module; the local storage path is the shipped default. Source: `modules/Uploads/Infrastructure/Storage/LocalStorageProvider.php`. | Marko abstracts storage. nativa keeps one local path. | `reference`: an S3 driver needs a deployment that asks for it. |

## Localization and translation

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| LO1 | Translation has a translator contract and a file loader with namespaces. Source: `packages/translation/src/Translator.php`. | Locales stores translation rows and reads a JSON file as a fallback. Source: `modules/Locales/Application/Services/TranslationService.php`. | Marko loads files. nativa reads rows, then a file. | `reference`: the database wins where both carry a key. |
| LO2 | Routing does not own a locale prefix; an application adds one. Source: `packages/routing/src/Router.php`. | `ContentLocaleMapper` owns the default locale, the directory and the URL prefix. Source: `modules/ContentLocale/Application/Services/ContentLocaleMapper.php`. | Marko leaves locale routing to the app. nativa owns it in a module. | `reference`: one mapper is the nativa rule to keep. |
| LO3 | A file loader maps a locale and a group to a PHP file. Source: `packages/translation-file/src/Loader/FileTranslationLoader.php`. | The file is an export and a fallback; an editor changes rows in the panel. Source: `modules/Locales/Infrastructure/Persistence/SeedData.php`. | Marko treats files as the source. nativa treats rows as the source. | `skip`: file-first editing would remove the panel workflow. |

## Admin panel, themes, assets and frontend

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| AD1 | Admin sections, menu items and dashboard widgets are contributed by modules and discovered by attributes. Source: `packages/admin/src/AdminSectionRegistry.php`. | Cardboard is the panel shell. Nav items are declared by `#[AsCardboardNavItem]`, and `MarkRoutePolicy` gates every path. Source: `modules/Cardboard/Interfaces/HTTP/CardboardLayout.php`. | Marko has an admin package family. nativa has one panel module. | `reference`: the panel is a module and can leave. |
| AD2 | Views use Latte or Twig through a view contract. Source: `packages/view/src/ModuleTemplateResolver.php`. | Themes implement `ThemeModule`; `ThemeRegistry` discovers them, and `ThemeKernel` falls back to the kernel theme. Source: `src/Modules/Core/Interfaces/HTTP/ThemeRegistry.php`. | Marko separates PHP from templates. nativa renders PHP with a theme contract. | `reference`: a template engine would add a runtime dependency. |
| AD3 | Vite integration reads a manifest and emits asset tags. Source: `packages/vite/src/Vite.php`. | Vite builds theme bundles under `Frontend/packages/`; PHP reads only the manifest. Source: `docs/adr/0001-theme-assets-build-with-vite.md`. | Both use Vite. Marko wraps it in a package. | `reference`: the nativa build is already frozen by tests. |
| AD4 | The browser baseline is the application's choice. Source: `packages/vite/src/Vite.php`. | ADR 0001 fixes one browser baseline and forbids a CSS feature the baseline drops. Source: `docs/adr/0001-theme-assets-build-with-vite.md`. | nativa makes the baseline a decision with a date. | `skip`: this is a deliberate nativa constraint. |

## Error handling, CLI, testing and developer tooling

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| ER1 | `MarkoException` carries a message, context and suggestion; formatters render all three. Source: `packages/errors/src/ErrorReport.php`. | `ContextualError` is the contract; `KernelException` carries context and one suggestion for the kernel's own throws, and `ErrorPageRenderer::diagnostic()` renders the message, context and suggestion for a debug page and the error log. Source: `src/Modules/Core/Kernel/Contracts/KernelException.php`. | Marko makes context and a suggestion part of the error contract; nativa's kernel now does the same while its production page stays generic. | `adapt`: done in Boot 111 (`docs/kernel-status/76-error-context.md`). |
| ER2 | The CLI is a package with a kernel and discovered commands. Source: `packages/cli/src/CliKernel.php`. | `bin/nativa` is plain PHP with zero dependencies and a fixed command table. Source: `bin/nativa`. | Marko discovers commands. nativa dispatches a table. | `reference`: a command framework would be a runtime dependency. |
| ER3 | Testing uses Pest, a base test case and fakes for events, mail, queue, session, cookies, logger, config and auth. Source: `packages/testing/src/TestCase.php`. | Testing uses PHPUnit, module tests and contract tests. A module test skips when its module is absent. Source: `tests/Architecture/KernelCouplingTest.php`. Shared fakes under `tests/Support/Fakes` now cover mail, queue, session, events, logger and auth. | Marko ships fakes. nativa ships contract gates and now shared fakes for the seams that exist. | `adapt`: done in Boot 112 (`docs/kernel-status/77-test-fakes.md`); config still has no seam, and the response cookie seam arrived in Boot 113. |
| ER4 | Quality is enforced by package tests and static analysis. Source: `packages/testing/src/TestCase.php`. | `toolchain.json` owns the gates: lint, PHPStan level 9, cs-fixer, Rector, PHPUnit, mago, Lekalo, workspace, security, dependency, module install, smoke, assets and dist. Source: `toolchain.json`. | nativa has a larger gate registry. | `skip`: the registry is the nativa answer to drift. |
| ER5 | Debugbar is a package for development. Source: `packages/debugbar/src/Debugbar.php`. | The Debug module is optional and never ships in the dist artifact. Source: `docs/runtime.md`. | Both keep debug tooling out of production. | `reference`: no change is needed. |

## AI tooling and documentation surface

| ID | Marko rule and source | nativa rule and source | Difference | Recommendation and cost |
|---|---|---|---|---|
| AI1 | AI tooling is separate packages: a code indexer, an LSP, an MCP server, Claude plugins and a devai installer. Source: `packages/codeindexer/src/Commands/RebuildIndexCommand.php`. | `bin/restapi-mcp` exposes the RestApi module over JSON-RPC. Agent instructions live in `AGENTS.md` and `.agents/skills/`. Source: `bin/restapi-mcp`. | Marko indexes its own code for agents. nativa has no code index or general MCP server. | `reference`: a code index is a separate tool, not a kernel feature. |
| AI2 | Documentation is a package with a markdown repository and an optional full-text search driver. Source: `packages/docs-markdown/src/MarkdownRepository.php`. | Docs is a module that serves `/docs`; `llms.txt` names only routes the tree serves. Source: `modules/Docs/Interfaces/HTTP/Actions/LlmsTxtAction.php`. | Marko ships docs as a package. nativa ships docs as an installable module. | `reference`: the module boundary is the nativa rule. |
| AI3 | `devai` installs agent configuration for a project. Source: `packages/devai/src/Agents/CodexAgent.php`. | `AGENTS.md`, `.codex/` and `.agents/skills/` are the agent surface; the skill directory is gitignored. Source: `AGENTS.md`. | Marko generates agent files. nativa keeps them in the tree. | `skip`: a generator would be a second owner of the same instructions. |

## Prioritized candidate changes

The list is ordered by decision value and risk, not by package size.
Each item links to a row above.
No item is implemented by this change.
The archived `marko-adoption` change already ported validation, scheduler and
queue, health, selective page-cache invalidation, translation files,
notification storage and pagination. Those are context, not new items.

| Rank | Row | Candidate change | Owner paths | Benefit | Cost and risk | Proposed change id |
|---|---|---|---|---|---|---|
| 1 | SE6 | Pin the session serializer to `php_serialize` (done in Boot 108). | `config/session.php` | Stored payloads stop depending on the host's `php.ini`. | Low. An existing payload must be read once before the switch. | `session-serializer` |
| 2 | SE5 | Validate an inbound session ID against the store and its lifetime (done in Boot 109). | `config/session.php`, `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php` | An unknown or expired cookie cannot resume a session. | Medium. A wrong lifetime check logs out active users. | `session-strict-id` |
| 3 | SE4, SE7 | Save only a modified or resumed session and attach the cookie to the response (done in Boot 113). | `src/Modules/Core/Infrastructure/Session/FileSessionHandler.php`, `src/Modules/Core/Infrastructure/Http/Response.php` | No empty session writes and no forced uncacheable response. | Medium. A custom handler must keep PHP's shutdown and GC behaviour. | `session-handler` |
| 4 | SE9 | Add database session storage with the session surface as the table owner. | `modules/`, `src/Modules/Database/Infrastructure/Persistence/DatabaseConfigFile.php` | Sessions survive a host without a writable session directory. | High. A new migrator, a new owner and a GC command. The database config must not gain a key. | `session-database` |
| 5 | RM3 | Fail the boot on a duplicate method and path (done in Boot 110). | `src/Modules/Core/Interfaces/HTTP/Router.php` | A silent route collision becomes a build error. | Low to medium. Existing intentional overrides must be listed and tested. | `route-conflict-gate` |
| 6 | ER1 | Add context and a suggestion to kernel exceptions (done in Boot 111). | `src/Modules/Core/Kernel/Contracts`, `src/Modules/Core/Interfaces/HTTP/ErrorPageRenderer.php` | A production error says what failed and what to try. | Medium. Start with the kernel's own exceptions, not every module. | `error-context` |
| 7 | AU2 | Move route permissions from one table to policy objects. | `src/Modules/Core/Domain/MarkRoutePolicy.php`, `modules/Auth` | A rule can carry its own reason and test. | Medium to high. The table is already fail-closed and easy to audit. | `authorization-policies` |
| 8 | DI3 | Decide the module lifecycle hook (decided in ADR 0003). | `src/Modules/Tooling/ModuleInstaller.php`, `src/composition.php` | A module could react to install and remove without a kernel import. | High. Decided: a kernel-owned attribute and listener contract, with no code until a caller needs it. | `module-lifecycle-hook` |
| 9 | AI1 | Add a code index and an MCP server for this tree. | `bin/`, `modules/RestApi` | An agent can query the tree instead of reading it file by file. | Medium. It is a separate tool and must not become a runtime dependency. | `code-index-mcp` |

The first item is the cheapest security gain: one ini value with one
compatibility read.
The fourth item is the largest: it adds a storage owner and a schema.
The eighth item is a decision, not code, and ADR 0003 now owns it.

## Gaps

These files and packages were not read in full, so no row claims their
behaviour.

- Marko `packages/forms/src/View`: the rendering path for a form was not read.
- Marko `packages/admin-panel/src/Controller`: the panel controllers were not
  read; the admin row compares the registry, not the screens.
- Marko `packages/media/src/Image`: the GD and Imagick processors were not
  read.
- Marko `packages/authentication/src/Contracts`: the full guard and provider
  flow was not read; the auth row compares the package shape.
- Marko `packages/database/src/Migration/MigrationGenerator.php`: the
  generator was not run, so its output shape is not compared.
- Marko `packages/translation/src/Translator.php`: the fallback order was not
  read line by line.
- Marko `packages/queue/src/Worker.php`: the stop conditions were not read in
  full.
- nativa `modules/Media/Interfaces/HTTP`: the upload pipeline was not read in
  full.
- nativa `modules/Cardboard/Interfaces/HTTP/Actions`: the panel actions were
  not read in full.
- nativa `modules/Users/Interfaces/HTTP`: the login and reset flow was not read
  in full.
- nativa `modules/Scheduler/Scheduling/ScheduleRunner.php`: the runner was not
  read in full.
- nativa `Frontend/`: the Vite configuration was not read; the asset row cites
  the ADR and the manifest contract.
- Marko `packages/vite/src/Vite.php`: the manifest error path was not read.
- Marko `packages/docs-markdown/src/MarkdownRepository.php`: the search path
  was not read.

A later comparison can close a gap by reading the named file and adding one
row, not by guessing from a package name.
