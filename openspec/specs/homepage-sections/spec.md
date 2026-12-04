# homepage-sections Specification

## Purpose

A module can own one named band of the site's landing, so content that
belongs to a feature (a deck, a showcase, a live figure) can open the page
without taking the page over. The landing keeps its own hero as the floor:
absent, empty or broken, the section changes nothing.

## Requirements

### Requirement: A module may claim one named section of the landing

A class marked `#[AsHomepageSection(name: '...')]` and implementing
`HomepageSection` SHALL be discovered from an installed module's
`Interfaces/HTTP/` directory. The registry SHALL return one section per
name, lowest priority first and ties by class name. A file that does not
implement the port, carries no attribute, or needs constructor arguments
SHALL be skipped, not fatal. The kernel SHALL NOT import a module to find
one.

#### Scenario: A discovered section answers its name

- GIVEN a fixture section installed with name `hero` and priority `-20`
- WHEN the registry is asked for `hero`
- THEN that section is the answer
- AND a section claiming another name is not
- PINS: tests/Discovery/HomepageSectionRegistryTest.php::aSectionAnswersOnlyItsOwnName

#### Scenario: The lowest priority wins and a tie is by class name

- GIVEN two sections with the same name at priorities `5` and `5`
- WHEN the registry is asked for that name
- THEN the class name that sorts first answers
- AND two scans of the same tree answer the same
- PINS: tests/Discovery/HomepageSectionRegistryTest.php::aTieIsBrokenByClassName

#### Scenario: A file the tree cannot use is skipped

- GIVEN a class named like a section with no attribute, one that needs a
  constructor argument and one that implements nothing
- WHEN the registry scans
- THEN none of the three is returned
- AND a usable section in the same tree still is
- PINS: tests/Discovery/HomepageSectionRegistryTest.php::aClassTheTreeCannotUseIsSkipped

### Requirement: The landing falls back to its own hero

`SiteHomepageSurface` SHALL ask the registry for the `hero` section and use
its non-empty answer in place of the site's own hero. A null answer, no
installed section, or a section that throws SHALL leave the site's hero in
place; a throw SHALL be logged and SHALL NOT turn the landing into an error.

#### Scenario: No section means the site hero

- GIVEN no section answering `hero`
- WHEN `/` is rendered
- THEN the site's own hero copy is on the page
- AND the page is a 200
- PINS: modules/Site/tests/SiteHomepageTest.php::theLandingHeroFallsBackToItsOwn

#### Scenario: An empty answer is no answer

- GIVEN a section that returns `null` or an empty string
- WHEN `/` is rendered
- THEN the site's own hero copy is on the page
- PINS: modules/Site/tests/SiteHomepageTest.php::theLandingHeroFallsBackToItsOwn

#### Scenario: A broken section does not take the landing down

- GIVEN a section whose `render()` throws
- WHEN `/` is rendered
- THEN the response is a 200 with the site's own hero
- AND the failure is logged as `[site] homepage section skipped`
- PINS: modules/Site/tests/SiteHomepageTest.php::aThrowingSectionDoesNotTakeTheLandingDown

### Requirement: The hero name has one owner

The landing's section name SHALL be owned by the kernel registry as
`HomepageSectionRegistry::hero()`. A module SHALL claim the name in its
attribute and SHALL NOT define a second constant, setting or route that
decides which band owns the landing. The Site module SHALL NOT spell the
name.

#### Scenario: The registry names the hero section

- GIVEN the installed tree
- WHEN `HomepageSectionRegistry::hero()` is called
- THEN it returns the section whose attribute names `hero`
- AND it returns null when no section claims it
- PINS: tests/Discovery/HomepageSectionRegistryTest.php::heroIsTheOneNameTheLandingAsksFor

### Requirement: The boundary rule holds for the port

A kernel file SHALL NOT import a module to discover or render a section.
The discovery SHALL read installed files by name, namespace and attribute,
and the render SHALL travel through the contract.

#### Scenario: No kernel file names a module

- GIVEN the kernel tree with the new contract, attribute and registry
- WHEN `make mago-guard` runs
- THEN no kernel file imports or names a module
- PINS: tests/Architecture/KernelCouplingTest.php::testEveryEdgeIsClassifiedAndEveryRowNamesARealEdge
