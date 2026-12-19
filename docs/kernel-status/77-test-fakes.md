# Boot 112: shared test fakes for the optional seams

The Marko comparison named a test-double set as a gap (`docs/marko-vs-nativa.md`,
ER3). Marko ships fakes; this tree shipped inline anonymous classes and a
repeated `ini_set('error_log', ...)` snippet in each test. The fakes now live
under `tests/Support/Fakes` and the Queue module gains the small contract that
makes an in-memory queue swappable.

## What changed

- `modules/Queue/Application/Contracts/JobQueue.php`: the queue surface
  `QueueServices` and its callers use, with the 14 public methods `DatabaseQueue`
  already had. `DatabaseQueue` implements it.
- `modules/Queue/Interfaces/HTTP/QueueServices.php`: `queue()` returns `JobQueue`,
  and `swap(JobQueue $queue)` replaces the cached instance until `reset()`.
- `tests/Support/Fakes/InMemoryQueue.php`: a `JobQueue` over arrays. It mirrors
  `DatabaseQueue`: attempts increment on reserve, a failing handler waits the
  same doubling backoff, parks in failed jobs at `max_attempts`, and failed jobs
  can be listed, retried and pruned.
- `tests/Support/Fakes/RecordingMailer.php` and
  `tests/Support/Fakes/RecordingPasswordResetMailer.php`: the two Users mail
  ports.
- `tests/Support/Fakes/InMemorySessionHandler.php`: `SessionHandlerInterface`
  over an array with an injectable clock and read, write and destroy records.
- `tests/Support/Fakes/CapturedErrorLog.php`: points `error_log()` at a temp
  file, reads the lines back and restores the previous target.
- `tests/Support/Fakes/RecordingSecurityEventSink.php`: the kernel's
  `SecurityEventSink` port.
- `tests/Support/Fakes/FakeAuthProvider.php`: an `AuthProvider` configured with
  an identity, protected paths, permissions and guest-only paths; records
  `noteEvent()` calls.
- `tests/Support/Fakes/FakesTest.php`: 7 tests, one per fake, each skipped when
  the owning optional module is not installed.
- `modules/Queue/tests/QueueFakeSwapTest.php`: 2 tests proving
  `QueueServices::swap()` routes pushes and `work()` through the fake.
- `phpstan.neon`: `scanFiles` names the six tracked module contracts the shared
  fakes implement, so a kernel-only checkout resolves them without installing
  the modules.
- `tests/Architecture/NameOwnershipContractTest.php` and
  `docs/name-ownership.md`: literal ceiling 720 to 728 for the queue status
  words `pending` and `failed` the fake and its tests spell.
- `docs/marko-vs-nativa.md`: the ER3 row records the fake set as done here.

## Measured shape

- Kernel shape unchanged: 563 776 B / 120 files, Core 20 interface / 72
  concrete (`make kernel-size`).
- `php bin/nativa module:reinstall Queue` copied 20 files and flushed 0 cache
  entries.
- Focused suite (`FakesTest`, `QueueFakeSwapTest`, `DatabaseQueueTest`,
  `QueueWorkTest`, `NameOwnershipContractTest`): 30 tests, 163 assertions, OK.
- `composer test`: 2481 tests, 16606 assertions, 19 skipped, OK.
- `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`,
  `make mago-lint`, `make lint` and `make security-audit`: each exit 0.

## What the round did not close

- No cookie fake: the session cookie still goes through PHP's native handler,
  so the response cookie seam belongs to SE4 and SE7.
- No config fake: `config/*.php` files are plain arrays and `Env` reads the
  process environment; `AppEnvironment` already pins env values for tests.
- No general event bus fake: the kernel raises only `SecurityEventSink`; the
  Outbox is a table-backed module service.
- Module tests still use their inline doubles; none were migrated to the new
  fakes.
- `make modules-install`, `make mark-smoke`, `make assets`,
  `make core-export-check` and `make resp-export-check` were not run for this
  round.
