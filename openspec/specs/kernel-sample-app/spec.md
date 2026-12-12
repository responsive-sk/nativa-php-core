# kernel-sample-app Specification

## Purpose

The kernel sample is a published tree a reader can assemble from a commit and
boot with no module, no `vendor/` and no install step. This capability records
how that tree is produced, what it keeps, and where its measurement is written
down.

## Requirements

### Requirement: The sample app is assembled by the export machinery

The sample app SHALL be produced by `bin/build/export-core.sh` from a profile
at `bin/export/kernel/`. It SHALL NOT be a second tree with its own assembler.
The committed profile SHALL install no module, so an export without an overlay
carries only `Core`, `Database`, `Tooling` and `KernelTheme`. A chosen module
set arrives through the installer's explicit overlay (`kernel-sample-installer`),
never through a second assembler.

#### Scenario: An export installs no feature module

- GIVEN the committed profile at `bin/export/kernel/`
- WHEN the exporter assembles it from a commit
- THEN the profile names no module to install
- AND `src/Modules` holds the four kernel slices and no feature slice

- PINS: tests/Export/KernelProfileContractTest.php::theProfileInstallsNoModule

### Requirement: The profile cannot prune the kernel

A prune line SHALL NOT name `src/Modules/Core`, `src/Modules/Database`,
`src/Modules/Tooling` or `src/Modules/KernelTheme`, or any path inside them.
The kernel travels whole, and an export that could drop part of it would make
every claim in the guide unverifiable.

#### Scenario: A prune line naming the kernel fails the contract

- GIVEN a prune list that keeps the development material out
- WHEN a line names a kernel slice or a path inside one
- THEN the profile contract test fails and names the line
- AND the exporter is not the only guard against it

- PINS: tests/Export/KernelProfileContractTest.php::theProfilePrunesNoKernelSlice

### Requirement: The catalogue stays a catalogue

The exported tree SHALL keep the module catalogue and SHALL install none of
it, so `module:add` and `module:remove` stay real commands in the sample app.
The removal SHALL report the data it keeps rather than delete it.

#### Scenario: The round trip runs in the sample app

- GIVEN the assembled sample app with no feature module installed
- WHEN `module:add Scratch` runs, then `module:remove Scratch --force`
- THEN the tree returns to its pre-add hash with runtime state excluded
- AND the removal output names the data it left behind

- PINS: tests/Modules/ModuleLifecycleTest.php::roundTripLeavesAByteIdenticalTree

### Requirement: The guide is published and owns the measurement

One guide under `docs/` SHALL be keyed in `DocsCatalog`, so the index and the
search reach it. It SHALL state the export command and the status of each
surface it claims, with the date and the commit of the run. It SHALL link the
capability that owns a fact instead of restating that fact's rule.

#### Scenario: The guide answers at its own path

- GIVEN the catalogue key and the guide file
- WHEN `GET /docs/kernel-sample-app` is requested
- THEN the page answers 200 and names the export command

- PINS: modules/Docs/tests/DocsCatalogContractTest.php::theSampleAppGuideIsPublished

#### Scenario: The measurement is recorded, not promised

- GIVEN the assembled sample app on a running server
- WHEN the six surfaces and the module round trip are measured
- THEN the guide carries those outputs with the date and the commit
- AND the guide states that `module:list` counts `KernelTheme` as installed

- PINS: none — the measurement is a dated prose record of one run; the
  behaviour it measures is owned by `KernelOnlyBootTest` and
  `ModuleLifecycleTest`, and a second assertion here would be that copy.
