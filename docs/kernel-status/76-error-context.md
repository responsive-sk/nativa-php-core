# Boot 111: a kernel error says what failed and what to try

The kernel's own exceptions carried a message only.
`ErrorPageRenderer` rendered a debug or production page and `src/init.php`
logged an uncaught exception, so a reader could see that something failed
but not the facts around it or the next step.

## What changed

- `src/Modules/Core/Kernel/Contracts/ContextualError.php`: the contract,
  an interface extending `Throwable`, with `context()` returning a map of
  facts and `suggestion()` returning one next step or `null`.
- `src/Modules/Core/Kernel/Contracts/KernelException.php`: the concrete
  exception the kernel raises for its own failures. It extends
  `RuntimeException`, so callers that catch the base type keep working,
  and stores the context and the suggestion beside the message.
- `src/Modules/Core/Interfaces/HTTP/ErrorPageRenderer.php`:
  `diagnostic(\Throwable $e, bool $withTrace = false)` renders the message,
  one `key: value` line per context fact, the suggestion and, when asked,
  the stack trace. A plain `Throwable` renders as its message only.
- `src/Modules/Core/Interfaces/HTTP/Kernel.php`: the three dispatch throws
  (missing handler method, dependency the Kernel cannot supply, unsupported
  result type) are `KernelException`s with context and a suggestion. A debug
  500 page shows the diagnostic with the trace. A production 500 page keeps
  the generic detail, and the log line carries the diagnostic.
- `src/Modules/Core/Interfaces/HTTP/Router.php`: a duplicate route and an
  unknown route name carry the method, path, action classes or name, and a
  suggestion.
- `src/Modules/Core/Infrastructure/Bootstrap/Bootstrapper.php`: the
  unwritable storage directory, the migration marker write failure and the
  marker removal failure carry the path and one suggestion. The fix
  command moved from the message to the suggestion.
- `src/Modules/Core/Infrastructure/Paths/AppPaths.php`: an uncreatable
  directory carries its path and a suggestion.
- `src/Modules/Core/Application/Services/View/ViewRenderer.php`: a missing
  template carries the template path and a suggestion.
- `src/Modules/Core/Interfaces/CLI/Support/DatabaseMigrator.php`: the
  autoload, interface and duplicate module failures carry their facts and a
  suggestion.
- `src/init.php`: the uncaught exception handler logs
  `ErrorPageRenderer::diagnostic($e, true)` and a debug page shows the same
  diagnostic. The production page is unchanged.
- `tests/Http/ErrorContextTest.php`: 10 tests. The exception carries its
  context and suggestion; the diagnostic renders the three parts; the trace
  is added only when asked; a plain throwable renders as its message; router
  unknown name and duplicate route carry context; the debug page shows
  context and suggestion; the production page keeps the generic detail; a
  missing template and an uncreatable directory carry context.

## Measured shape

- Kernel shape: 563 776 B / 120 files, Core 20 interface / 72 concrete.
  `MAX_APPROVED` 68 -> 69 with the one new concrete class
  `KernelException`; `ContextualError` is a free interface. The inventory
  rows and the movement row are in `docs/kernel-shape.md`.
- Context values are diagnostics only: route paths, class names, template
  and directory paths, counts and flags. No context carries a credential or
  user data.

## Verification

- `php -l` on every edited PHP file: no syntax errors.
- `vendor/bin/phpunit tests/Http/ErrorContextTest.php
  tests/Http/RouteConflictTest.php`: 15 tests, 48 assertions, OK.
- `composer test`: 2472 tests, 16550 assertions, 19 skipped, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`,
  `composer rector-dry`, `make mago-guard`, `make mago-lint` and
  `make security-audit`: each exit 0.

## What the round did not close

- Module exceptions keep their own classes and messages. `SchedulerException`
  still folds its suggestion into the message because that module has no
  kernel import.
- `CommandOptions` still throws a plain `RuntimeException`, so an operator
  typo in `bin/nativa` shows no suggestion.
- Domain value objects (`DiscoveryEntry`, `SitemapEntry`, `SubmitResult`)
  still throw `InvalidArgumentException` without a context map.
- A production error page stays generic on purpose; context and suggestion
  are visible in a debug page and in the error log only.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
