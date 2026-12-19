# ADR 0003 > Module lifecycle reactions are kernel-owned attributes, not plugins

- Status: accepted, 2026-12-19
- Supersedes: none (DI3 in `docs/marko-vs-nativa.md` was open until this record)
- Gate: none yet; the mechanism is decided but no code exists. When the first
  listener lands, `KernelCouplingTest` and `make mago-guard` are the boundary
  gates, and its behaviour tests hold the rules below.

## Context

`ModuleInstaller` owns the visible state of an installed slice: a staged copy
and one rename, a non-blocking lock, a dependency plan with reverse-order
rollback, and a reinstall swap. `bin/nativa`, the panel module page, the setup
wizard and the registry all call it. It already performs the reactions every
module needs today: it invalidates the migration marker and discovery cache,
flushes the page cache, and reports data left on removal. Migrators are
idempotent and run on boot; cross-module reactions travel through the outbox
and queue or an explicit pairing in `src/composition.php`.

Marko has a different model: `#[Plugin]` before and after interceptors on
public methods, and boot and shutdown hooks from `module.php`. Porting that
shape would hide call order in a plugin registry, let module code observe or
wrap the installer's transaction, and give kernel tooling a list of module
plugin classes to load while a slice is being added or removed. The boundary
rule in `AGENTS.md` and `make mago-guard` forbids a kernel file from naming a
module. `src/Modules/Tooling` is kernel code, so it cannot import a module's
hook class or write it in a type position.

No installed module calls a lifecycle hook today. The decision is therefore
recorded without code, and the first real caller earns the implementation.

## Decision

**No method interception and no boot or shutdown hook. A module that must
react to its own install or removal implements a kernel-owned listener
contract and marks the class with a kernel-owned attribute, discovered from
its own installed slice; failures are logged and never undo or block the
slice transaction.**

- The kernel owns the contract `ModuleLifecycleListener`, the immutable event
  `ModuleLifecycleEvent` and the attribute `AsModuleLifecycleListener` in
  `Modules\Core`, next to `AsMigrator`, `AsMiddleware`,
  `AsShellContextProvider` and `AsLayoutSlot`. A module imports the contract
  and attribute; the kernel never imports the module. `ModuleInstaller` finds
  the listener by scanning the slice's PHP files as text for the attribute
  name, loads the class through the autoloader, and checks the contract before
  use. No `use Modules\<Name>` line or inline module class is written in
  kernel tooling, so `make mago-guard` stays green by construction.
- One module declares at most one listener. A second listener in the same
  slice is refused the way a second `#[AsMigrator]` for one module is refused.
  A listener reacts only to its own module; it cannot subscribe to another
  module's install or remove. Cross-module pairing stays in
  `src/composition.php`, the outbox or the queue, so there is no ordering
  between modules to write down.
- Two events exist: `installed`, delivered after the slice is in place and the
  cache invalidation has run, and `removing`, delivered while the slice is
  still loadable and before its rename out of the tree. `reinstall` fires
  neither event because the module state never left; a rollback removal fires
  none because it is an undo, not an operator removal. In a dependency or
  batch plan, every `installed` event runs after the whole plan succeeds,
  dependencies first.
- The event carries the operation, the module name and the installed directory
  path, and nothing else: no installer instance, lock handle, source path or
  mutable catalogue. A listener may write its own module data, clear derived
  state it owns and emit a log entry. It must be idempotent and short because
  it runs inside the lifecycle lock. It may not call `ModuleInstaller`, copy
  or delete slices, edit the catalogue or another module's data, or change the
  leftover policy. Module data still stays on removal.
- A throwing or unloadable listener is caught and logged. Remaining work
  continues and the install or removal still succeeds with the slice state the
  transaction reached. `DisposalRegistry::disposeAll()` already keeps this
  best-effort rule for request cleanup. The slice is the installer's fact: a
  listener failure must not leave an installed module reported as failed,
  block removal of a broken slice, or ask the lock owner to undo side effects
  it cannot see.
- The first implementation adds the contract, the event, the attribute, the
  scanner and tests together, updates `docs/modules.md` and the model, and
  earns a measured boot record only once it exists.

## Rejected alternatives

| Alternative | Why not |
|---|---|
| `#[Plugin]` before and after interception on `ModuleInstaller` | Marko hides call order in a plugin registry, and wrapping the lock, staging rename or rollback makes the transaction observable and interceptable. A kernel-owned interface on one explicit event gives the reaction without method interception |
| Boot and shutdown hooks from `module.php` | This tree has no long-lived module boot; request cleanup belongs to `DisposalRegistry`, and a slice changes in a CLI or panel process, not in the request that boots a module |
| Callback class named in `module.json` | `module.json` exists only for facts a scan cannot see, and a class declaration is visible to the scan. A JSON name is a second declaration that can drift from the class and skip the attribute and contract check |
| Attribute scanned across every installed module | A listener for another module's lifecycle is a cross-module pairing; scanning all modules adds ordering and couples their failures. `src/composition.php`, the outbox and the queue already own that wiring |
| A firing listener that can veto install or removal | Letting module code abort removal makes a broken slice impossible to remove and gives a side effect control over the transaction. The lifecycle spec keeps the slice as the fact |
| Explicit pairing in `src/composition.php` for a module's own hook | A pairing needs two sides; a module's own reaction has one. Putting every module's own hook in the composition file edits the kernel for each listener and ties it to the entry points that include that file |

## Consequences

- `ModuleInstaller`, `src/composition.php` and the catalogue stay unchanged
  now. There is no hook, no new class and no runtime cost.
- When the first caller lands, the boundary is already proven: the module
  imports the kernel, and kernel tooling names only its own contract and
  attribute. `make mago-guard` and `KernelCouplingTest` remain the gates.
- Lifecycle reactions are notification, not a transaction participant. Data
  cleanup on removal stays explicit leftover reporting, and a broken listener
  never blocks an operator.
- Cardboard CRUD hooks from the same archived phase are a separate module
  surface and are not decided here; they need their own record if a caller
  appears.
