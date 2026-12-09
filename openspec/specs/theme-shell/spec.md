# theme-shell Specification

Canonical spec for the shell offset a module band cancels: the two custom
properties every selectable theme declares, and the gate that reads them in a
tree with no build.

## Purpose

A band that starts at the top of the window cancels the shell above it.
The theme answers with `--theme-header-height` and `--theme-page-inset`, and a
theme that answers neither leaves the band one header below the fold.
The gate has to read the sheet a checkout serves without a build, because the
committed bundles would otherwise answer for the theme.

## Requirements

### Requirement: Every selectable theme declares the shell offset

Every theme a stored public vote can resolve to SHALL declare
`--theme-header-height` and `--theme-page-inset` in the stylesheet it serves
without a build.
A header that floats SHALL declare its height, and a header that sits in the
flow SHALL declare `0px`, because a band that cancelled it would cover a bar
that never floats.

#### Scenario: A theme without the tokens fails the gate

- GIVEN a selectable theme whose authored sheet declares neither name
- WHEN the theme gates run
- THEN the gate fails and names the theme and the missing name
- PINS: tests/Theme/ThemeShellOffsetTest.php::everySelectableThemeDeclaresBothShellTokens

### Requirement: The theme gates read the no-build sheet

The theme gates SHALL run against a tree with `public/dist` moved aside, and a
test that skips without needing a bundle SHALL fail that run.
The built half SHALL stay covered by the same suite with every bundle built,
and the gate SHALL be registered and wired into CI.

#### Scenario: The no-build gate is registered and runs in CI

- GIVEN the toolchain registry and the workflow
- WHEN the gate is added or moved
- THEN `theme-gates-no-build` is registered as a gate that can fail
- AND the `modules` job runs it
- PINS: tests/Architecture/ToolchainRegistryContractTest.php::theWorkflowRunsTheTargetsTheRegistryRecords
