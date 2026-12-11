# module-lifecycle Specification

## Purpose

The module lifecycle owns the visible state of an installed slice. A module
either exists as a complete copy of its catalogue entry or it does not exist,
and every operation that changes that state is serialised with the others and
has a defined failure outcome.

## Requirements

### Requirement: A slice appears complete or not at all

The installer SHALL copy a catalogue slice into a staging directory beside the
installed path, then move it into place with one rename. A failed copy SHALL
leave no installed slice and no staging directory. The catalogue SHALL ignore
any directory whose name is not a valid module name.

#### Scenario: A failed copy leaves no installed slice

- GIVEN a catalogue slice whose tree cannot be copied completely
- WHEN `module:add` runs for that module
- THEN the command exits non-zero and names the copy failure
- AND `src/Modules` holds no directory for that module
- AND no `.install-` staging directory remains

- PINS: tests/Modules/ModuleAtomicInstallTest.php::aFailedCopyLeavesNoInstalledSlice

#### Scenario: Staging and trash are not modules

- GIVEN a staging or trash directory under `src/Modules`
- WHEN the installed or catalogued module list is read
- THEN the directory is absent from both lists

- PINS: tests/Modules/ModuleAtomicInstallTest.php::stagingAndTrashAreNotModules

### Requirement: Removal is one visible step

The installer SHALL rename an installed slice out of `src/Modules` before
deleting it. A failed delete SHALL leave the module removed, SHALL name the
trash path as a leftover and SHALL NOT fail the removal for a state that is
already gone.

#### Scenario: A failed delete leaves the module removed

- GIVEN an installed module whose renamed tree cannot be deleted
- WHEN `module:remove` runs
- THEN the command exits zero and reports the module as removed
- AND the leftover list names the trash path
- AND the module is absent from `src/Modules`

- PINS: tests/Modules/ModuleLifecycleTest.php::removalRenamesBeforeDeleting

### Requirement: A dependency plan rolls back

`addWithDependencies()` SHALL record the modules installed by the current call
and SHALL remove them in reverse order when a later copy fails, then rethrow
the original error. The discovery cache and the migration marker SHALL be
invalidated once per plan, not once per module.

#### Scenario: A late failure removes the earlier modules

- GIVEN a plan of two modules where the second copy fails
- WHEN `addWithDependencies()` runs
- THEN the first module's slice is removed
- AND no staging or trash directory remains
- AND the original copy error is the one thrown

- PINS: tests/Modules/ModuleDependencyInstallTest.php::rollsBackInstalledDependenciesWhenALaterCopyFails

### Requirement: Lifecycle writes are serialised

Install, remove, reinstall and every registry operation that changes the tree
SHALL hold a non-blocking exclusive lock on
`storage/cache/module-lifecycle.lock`. A second writer SHALL be refused before
it copies anything. The lock SHALL be re-entrant inside one process.

#### Scenario: A second writer is refused

- GIVEN a held lifecycle lock
- WHEN `module:add` runs in another process
- THEN it exits non-zero with the lock message
- AND no slice or staging directory is created

- PINS: tests/Modules/ModuleLifecycleLockTest.php::aSecondLifecycleOperationIsRefused

#### Scenario: A registry operation runs inside one lock

- GIVEN a registry install that holds the lifecycle lock
- WHEN it calls the installer
- THEN the nested call proceeds instead of deadlocking

- PINS: tests/Modules/ModuleLifecycleLockTest.php::aNestedOperationRunsInsideTheHeldLock

### Requirement: Reinstall is one operation

`ModuleInstaller::reinstall()` SHALL replace the installed slice with the
catalogue copy in one step, SHALL restore the previous slice when the swap
fails, SHALL refuse a module that is not installed, and SHALL NOT refuse
because another installed module imports it. The panel reinstall route and the
`module:reinstall` command SHALL both call it.

#### Scenario: Reinstall closes drift

- GIVEN an installed slice that differs from its catalogue entry
- WHEN `module:reinstall` runs
- THEN the slice matches the catalogue entry again
- AND the command reports the copied file count

- PINS: tests/Modules/ModuleReinstallTest.php::reinstallRestoresADriftedSlice

#### Scenario: A failed swap restores the previous slice

- GIVEN an installed module and a catalogue copy that cannot be staged
- WHEN reinstall runs
- THEN the previous slice is still installed unchanged
- AND the error names the restore

- PINS: tests/Modules/ModuleReinstallTest.php::reinstallRestoresThePreviousSlice

#### Scenario: An imported module can be reinstalled

- GIVEN a module imported by another installed module
- WHEN reinstall runs
- THEN the operation completes
- AND the importer's slice is untouched

- PINS: tests/Modules/ModuleReinstallTest.php::reinstallIgnoresImporters

### Requirement: Add can install its closure

`module:add <Name> --with-dependencies` SHALL install every missing catalogued
dependency in plan order and SHALL print the installed names. Without the flag,
the command SHALL keep refusing a module whose dependency is missing.

#### Scenario: The flag installs the closure

- GIVEN a catalogued module with one missing catalogued dependency
- WHEN `module:add <Name> --with-dependencies` runs
- THEN both slices are installed
- AND the output names both modules

- PINS: tests/Modules/ModuleCliLifecycleTest.php::addWithDependenciesInstallsTheClosure

### Requirement: A registry update keeps the slice present

`ModuleRegistry::update()` and `rollback()` SHALL replace the catalogue before
replacing the slice and SHALL reinstall the slice in one step. A failure
SHALL restore the catalogue and the previous slice. Registry operations SHALL
hold the lifecycle lock.

#### Scenario: A failed update leaves the installed slice present

- GIVEN an installed registry module and a staged update
- WHEN the reinstall step fails
- THEN the previous catalogue is restored
- AND the previously installed slice is still present

- PINS: tests/Modules/ModuleRegistryTest.php::anUpdateFailureLeavesTheInstalledSlicePresent
