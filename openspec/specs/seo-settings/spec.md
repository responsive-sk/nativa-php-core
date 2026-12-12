# seo-settings Specification

## Purpose

The operator-facing SEO tab in Mark Settings: the persisted keys that drive
the site's search-result title, description, Open Graph and Twitter cards,
canonical base, robots default, sitemap contribution, and JSON-LD
organization, plus the resolver that turns those rows into the values the
shell and pages consume, and the cache-flush contract on save.

## Requirements

### Requirement: An SEO tab persists site-wide SEO settings

The Mark Settings screen SHALL provide an SEO tab (`/mark/settings?tab=seo`)
and a `POST /mark/settings/seo` save path. The tab SHALL persist the
extended SEO keys in the existing `settings` table under a `seo` group.
Empty values SHALL abstain rather than render an empty meta tag or field.

#### Scenario: The tab renders the persisted values

- GIVEN stored `seo_title_default`, `seo_description`, `seo_og_image`,
  `seo_twitter_handle`, `seo_canonical_base`, `seo_robots_default`,
  `seo_sitemap_enabled`, `seo_org_name`, `seo_org_logo` and `seo_org_url`
- WHEN `GET /mark/settings?tab=seo` runs
- THEN every stored value is present in the form
- AND a blank stored value leaves its input empty
- PINS: modules/Cardboard/tests/SeoSettingsCardTest.php::theSeoTabRendersThePersistedValues

#### Scenario: A blank value abstains

- GIVEN `seo_og_image` is blank
- WHEN a page renders
- THEN no `og:image` tag is emitted
- AND the response is still valid
- PINS: modules/Settings/tests/SeoSettingsTest.php::aBlankRowAbstains

#### Scenario: An invalid URL is refused at save time

- GIVEN the operator submits `seo_og_image` as `not-a-url`
- WHEN the form is submitted
- THEN the save is refused
- AND the SEO tab reopens
- AND the error names the field
- AND the stored value is unchanged
- PINS: modules/Cardboard/tests/SeoSettingsSaveTest.php::invalidUrlIsRefused

### Requirement: A resolver turns stored rows into SEO values

A `SeoSettings` resolver in `modules/Settings/Application/Seo/` SHALL read
the stored rows through `SettingsServices` and return them with environment
fallbacks and kernel defaults, so `PageViewAction` and `FrontendLayout`
never read settings rows directly. The resolver SHALL be pure: it receives
stored values and reads environment values, and it never opens a database.

#### Scenario: Stored values win over defaults

- GIVEN `seo_org_name` is stored as `responsive.sk`
- WHEN the resolver runs
- THEN it returns `responsive.sk` as the organization name
- AND the kernel default is not used
- PINS: modules/Settings/tests/SeoSettingsTest.php::storedValuesWinOverDefaults

#### Scenario: A blank row abstains

- GIVEN `seo_og_image` is blank
- WHEN the resolver runs
- THEN it returns null for the OG image
- AND no empty string reaches the shell
- PINS: modules/Settings/tests/SeoSettingsTest.php::aBlankRowAbstains

### Requirement: A SEO setting change flushes cached pages

When any key in the `seo` group changes through the settings save path, the
page cache SHALL be flushed in the same request, so a cached page never
serves a stale title, description, OG image, robots directive or
organization data.

#### Scenario: A description change flushes the cache

- GIVEN a published page in the page cache
- WHEN `seo_description` changes through the settings save path
- THEN the cache entry is gone in the same request
- PINS: none — the flush runs in the panel's save action after the repository write; no test posts that form, and the cache owner's tests cover `CacheInvalidator::flush()` on its own.

### Requirement: The default robots directive applies to pages

When a page has no explicit `noindex` decision, the SEO tab's
`seo_robots_default` SHALL drive the `<meta name="robots">` tag. An
explicit per-page decision SHALL still win.

#### Scenario: The default applies

- GIVEN `seo_robots_default` is `noindex, nofollow`
- AND a page has no explicit robots decision
- WHEN the page renders
- THEN `<meta name="robots" content="noindex, nofollow">` is emitted
- PINS: none — the tag is decided inside `PageViewAction` from the resolved default; no test renders a page with that stored row, and `SeoSettingsTest::robotsDefaultsToIndexFollow` owns the resolver half.

#### Scenario: An explicit decision wins

- GIVEN `seo_robots_default` is `noindex, nofollow`
- AND a page is explicitly marked indexable
- WHEN the page renders
- THEN no `noindex` robots tag is emitted
- PINS: none — the explicit per-page decision is applied in `PageViewAction`; no render test drives both the stored default and an explicit decision, and splitting the branch into its own test would need the whole page path.
