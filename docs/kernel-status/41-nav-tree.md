# Boot 76: one nav tree, two surfaces

Navigation had three owners and no shared tree.
`modules/Navigation` held badges only (`NavBadgeRegistry`,
keyed by href).
The panel built its tree inside
`CardboardNavService::hierarchicalItems()`, with
`buildTree()`, `withCurrentItem()`, `withExpandedGroups()`
and `expandedGroups()` as four private methods.
The public menu built its own tree inside
`MenuService::menu()`, as a nested closure capped at three
levels.
Both walked flat rows into a nested list, with different
depth rules and different active rules, so a submenu that
worked in the panel could not be reused on the site.

The round moves the tree, not the discovery.
`#[AsCardboardNavItem]`, `#[AsNavBadge]` and the stored
`menu_items` rows stay where they were.

## What arrived in `modules/Navigation`

Three files, 298 lines together, one of them a test.

| file | lines | role |
| --- | --- | --- |
| `Domain/NavItem.php` | 31 | the shared core: id, label, href, parentId, children, isCurrent, isExpanded |
| `Infrastructure/NavTreeBuilder.php` | 127 | the build: parent linking, cycle guard, depth cap, current and expanded marking |
| `tests/NavTreeBuilderTest.php` | 140 | six cases: attach, cycle, orphan, deep active, depth cap, input order |

The builder takes flat items in the order the source gives
them, an `activeId` the caller resolved, and an optional
depth cap.
Active resolution stays with the consumer: the panel keeps
`indexItems()` (id first, label second), the public menu
keeps its href prefix rule.

## What left the two services

`CardboardNavService` lost 166 lines and gained 55: the four
private builders are gone, `hierarchicalItems()` maps its
flat rows to `NavItem`, builds, and maps the tree back onto
the panel's array shape.
Its merge, hide-with-parent filter, permission filter and
reachability filter are untouched and still run before the
builder, which is what keeps the orphan rule from
resurrecting children of a hidden group.

`MenuService` lost its closure and gained `toDtos()`: the
rows become `NavItem`s, `NavTreeBuilder::build($flat,
maxDepth: 3)` caps the tree, and the DTO carries the href
prefix active rule, `external` and `labelKey` exactly as
before.

`Settings` now requires `Navigation` in
`modules/catalogue.json`; `Cardboard` already did.
`module:show Settings` prints `closure: Navigation`, and
`make modules-install` installs 39 modules in closure order.

## What renders at every depth

Two renders did not recurse and now do:

- `CompactLayout::navHtml()` walked one level of children
  and dropped a nested group's links. It now calls
  `navGroupHtml()` for any child that has children.
- `OhnivaTheme::navItem()` rendered the parent link and
  dropped `$item->children` entirely. It now renders an
  `.oh-nav__sub` list, with `.oh-nav__item--child-current`
  marking the parent of the current page, plus an IE6 block
  that opens the list on the item's hover the way the
  original template's menus did.

`CardboardLayout::navGroupHtml()` and the Boson, Erik,
Griffe, Jednotka, Mono and Nativa headers already recursed
and were verified by their own tests rather than rewritten.

## Badges on a group

`NavBadgeRegistry::sumBadges()` sums the counts of a group's
visible children and answers null for a total of zero or
less, so the panel renders nothing where nothing is
waiting.
`CardboardLayout` asks the registry per descendant href,
after `hierarchicalItems()` has dropped what the session may
not reach, which is the ordering that keeps a badge from
leaking a count the reader cannot open.

## Measured

| check | result |
| --- | --- |
| `make lint` | 0 |
| `composer phpstan` | 0, no errors over 199 files |
| `composer test` | 1776 tests, 12 682 assertions, 19 skipped |
| `composer cs-fix-dry` | 0 of 200 files fixable |
| `composer rector-dry` | 0 rewrites |
| `make mago-guard` | 0 issues |
| `make modules-install` | 39 modules, 21 pages / 23 declarations |
| `make mark-smoke` | all checks passed, no fatal in the log |

The diff is 12 files, 324 insertions and 191 deletions,
plus the three new Navigation files.

## What the round corrected in itself

`NameOwnershipContractTest` rose to 555 places against a
ceiling of 553.
Both places were the literal `page` in the new builder test,
which names `PageSurface::PAGE`; the fixture ids were
renamed to `outer`, `middle` and `leaf`.
The ceiling is what caught it, which is the reason it is a
gate rather than a note.

## What is not in this round

The Ohniva submenu reaches `ohniva-show.sk` only through a
re-export of that profile.
The export is a deployment step and stays out of this change.
Moving nav discovery into `Navigation` is also out: the
registries pair stored rows with declarations by href, and
moving them would change the merge surface in the same
round that changed the tree.
