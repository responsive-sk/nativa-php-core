# navigation Specification

## Purpose
One nav tree owned by the `Navigation` module, with submenus
in the admin panel and on the public site built from it.

## Requirements

### Requirement: One builder owns the nav tree

The system MUST build every navigation tree through the
`Navigation` module's tree builder. The admin panel and the
public site MUST NOT each carry their own flat-to-tree walk.

#### Scenario: A child attaches to its parent

- GIVEN flat items where one names a parent id
- WHEN the tree is built
- THEN the child appears under `children` of the parent and
  not at the top level

- PINS: modules/Navigation/tests/NavTreeBuilderTest.php::aChildAttachesToItsParent

#### Scenario: A cycle ends the walk and stays out

- GIVEN items whose parent chain loops
- WHEN the tree is built
- THEN the build terminates and the cycle members are absent
  from the tree

- PINS: modules/Navigation/tests/NavTreeBuilderTest.php::aCycleMembersStayOutOfTheTree

#### Scenario: An orphan renders at the top level

- GIVEN an item whose parent id is absent from the set
- WHEN the tree is built
- THEN the item renders at the top level

- PINS: modules/Navigation/tests/NavTreeBuilderTest.php::anOrphanRendersAtTheTopLevel

### Requirement: Active and expanded state travel with the tree

The tree MUST mark the current item and every ancestor of the
current item as expanded, at any depth.

#### Scenario: A deep active item opens its ancestors

- GIVEN an active item three levels deep
- WHEN the tree is built
- THEN the item is current and both ancestors are expanded

- PINS: modules/Navigation/tests/NavTreeBuilderTest.php::aDeepActiveItemOpensItsAncestors

### Requirement: Depth stays a caller argument

The builder MUST accept a depth cap. The public menu caps at
three levels; the admin panel does not cap.

#### Scenario: The public cap trims the fourth level

- GIVEN four levels of public menu rows
- WHEN the public menu is built with the cap
- THEN the fourth level is absent and no error is raised

- PINS: modules/Settings/tests/SettingsShellContextProviderTest.php::aFourLevelMenuIsTrimmedToThreeLevels

### Requirement: Badges stay keyed by href

A badge MUST be looked up by the item href, never by its id.
A group item MUST show the sum of the badges of its visible
children, and a count of zero or less MUST render nothing.

#### Scenario: A group sums its children

- GIVEN the badge counts of a group's visible children
- WHEN the group badge is asked through the shared helper
- THEN it returns the sum of the child counts, or nothing
  when the sum is zero or less

- PINS: modules/Navigation/tests/NavBadgeRegistryTest.php::aGroupSumsItsVisibleChildren

### Requirement: Submenus render at every depth

The panel layout and every theme header MUST render the
children the tree carries, recursively, not only the first
level.

#### Scenario: A two level public submenu renders in a theme header

- GIVEN a public menu with a parent and a child
- WHEN a theme header renders the navigation
- THEN the child link appears inside the parent item

- PINS: modules/Themes/Ohniva/tests/OhnivaThemeTest.php::aTwoLevelPublicSubmenuRendersInTheHeader
