# settings Specification

## Purpose

An operator can write a stored setting into page copy through the markdown block
registry, and a change to the site's identity flushes the pages that cached it.

## Requirements

### Requirement: A page resolves a setting through a markdown block

`{{setting:<key>}}` SHALL expand, through the Markdown block registry, to the
stored value of the named setting for a fixed allow-list of keys (`site_name`,
`admin_email`). The value SHALL be HTML-escaped before insertion. A key
outside the allow-list, a missing row, an empty stored value or a database
error SHALL render an empty string and log one line, and SHALL NOT take the
page down. A token for another block, such as `{{form:contact}}`, SHALL be
left byte-identical.

#### Scenario: A stored value renders

- GIVEN `site_name` is stored as `Nativa PHP Core`
- WHEN a page body carries `{{setting:site_name}}`
- THEN the rendered body contains `Nativa PHP Core`
- AND no `{{setting:` remains for that token
- PINS: modules/Settings/tests/SettingBlockTest.php::aStoredValueRenders

#### Scenario: An empty or missing value renders nothing

- GIVEN `admin_email` is missing or stored as an empty string
- WHEN a page body carries `{{setting:admin_email}}`
- THEN the token is replaced by an empty string
- AND one line is logged
- PINS: modules/Settings/tests/SettingBlockTest.php::anEmptyOrMissingValueRendersNothing

#### Scenario: An unknown key is not expanded

- GIVEN a page body carries `{{setting:mail_password}}`
- WHEN the body is rendered
- THEN `{{setting:mail_password}}` is byte-identical in the output
- AND no setting value is inserted
- PINS: modules/Settings/tests/SettingBlockTest.php::anUnknownKeyIsLeftUntouched

#### Scenario: Another block's placeholder is untouched

- GIVEN the body carries `{{form:contact}}` beside `{{setting:site_name}}`
- WHEN the body is rendered
- THEN `{{form:contact}}` is byte-identical in the output
- PINS: modules/Settings/tests/SettingBlockTest.php::anotherPlaceholderIsLeftAlone

#### Scenario: A database error does not take the page down

- GIVEN the settings table is unavailable
- WHEN a page body carries `{{setting:site_name}}`
- THEN the token is replaced by an empty string
- AND one line is logged
- PINS: none — the block catches the failure inside its own expand call; no test drives a failing connection through the markdown registry, and the catch is the whole behaviour.

### Requirement: A setting change flushes cached pages

When `site_name` or `admin_email` changes through the settings save path, the
page cache SHALL be flushed in the same request, so a cached page never serves
a stale operator identity.

#### Scenario: A site name change flushes the cache

- GIVEN a published page whose body carries `{{setting:site_name}}` and is in
  the page cache
- WHEN `site_name` changes through the settings save path
- THEN the cache entry is gone in the same request
- PINS: none — the flush is a side effect of the panel's save action after the repository write; no test posts that form, and the cache owner's tests cover `CacheInvalidator::flush()` on its own.
