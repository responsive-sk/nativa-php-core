# nativa-rust-kernel Specification

## Purpose

A second implementation of this kernel, written in Rust, measured against the
same specs. The tree that boots it is `responsive-sk/nativa-rust`, its own
repository, checked out beside this one and ignored here as `/nativa-rust/`.
The PHP kernel stays the source of truth: a Rust change that diverges from a
spec updates the spec here first.

The tests that hold these scenarios live in that repository, so this tree
cannot pin them. A pin it cannot read in CI would be a claim nobody checks,
and a pin that skips when the working copy is absent would pass by reading
nothing. Each scenario names its test and the repository instead, and that
repository's CI runs it.

## Requirements

### Requirement: Rust kernel provides HTTP surface

The Rust kernel SHALL expose the same HTTP surfaces as the PHP kernel for the
routes listed in openspec/specs.

#### Scenario: homepage renders

- GIVEN a fresh Rust kernel build
- WHEN GET / is requested
- THEN the response is 200
- PINS: none — `homepage_renders_with_security_headers` lives in
  `responsive-sk/nativa-rust`

#### Scenario: a literal route wins over a parameter

- GIVEN routes `/blog/feed.atom` and `/blog/{slug}`
- WHEN `GET /blog/feed.atom` is requested
- THEN the literal route matches
- PINS: none — `a_literal_path_wins_over_a_pattern` lives in
  `responsive-sk/nativa-rust`

#### Scenario: a trailing slash redirects

- GIVEN a route `/robots.txt`
- WHEN `GET /robots.txt/` is requested
- THEN the response is 301 with `Location: /robots.txt`
- PINS: none — `a_trailing_slash_redirects_permanently` lives in
  `responsive-sk/nativa-rust`

#### Scenario: a wrong method answers 405

- GIVEN a route `/` declared `GET`
- WHEN `POST /` is requested
- THEN the response is 405 with `Allow: GET`
- PINS: none — `a_wrong_method_answers_405_with_allow` lives in
  `responsive-sk/nativa-rust`

### Requirement: Crawl surfaces answer without a module

The kernel SHALL answer `/robots.txt` with the public whitelist and a one-hour
cache header, and `/sitemap.xml` with the home row when no module contributes.

#### Scenario: robots allows public assets only

- GIVEN a kernel-only tree
- WHEN `GET /robots.txt` is requested
- THEN `/dist/`, `/fonts/` and the favicons are allowed
- AND `/mark`, `/debug` and `/storage/uploads` have no allow rule
- AND `Cache-Control` is `public, max-age=3600`
- PINS: none — `robots_is_a_cacheable_whitelist` lives in
  `responsive-sk/nativa-rust`

#### Scenario: the sitemap lists the home

- GIVEN a kernel-only tree
- WHEN `GET /sitemap.xml` is requested
- THEN the body carries the home `loc` and no module path
- PINS: none — `a_kernel_only_sitemap_lists_the_home` lives in
  `responsive-sk/nativa-rust`

### Requirement: Health follows the shared contract

The kernel SHALL answer `GET|HEAD /health` with `Cache-Control: no-store`, the
ordered checks `database`, `filesystem`, `dist`, and `degraded` when no theme
bundle exists.

#### Scenario: no bundle is degraded

- GIVEN no `public/dist/*/assets` directory
- WHEN `GET /health` is requested
- THEN the response is 200 with status `degraded`
- AND the checks keep registration order
- PINS: none — `health_without_a_bundle_is_degraded_and_uncacheable` lives in
  `responsive-sk/nativa-rust`

#### Scenario: HEAD is routed

- GIVEN the health route
- WHEN `HEAD /health` is requested
- THEN the response status is 200
- PINS: none — `head_health_is_routed_as_well_as_get` lives in
  `responsive-sk/nativa-rust`

### Requirement: Security headers are first in the pipeline

Every response SHALL carry the kernel's security headers, and an HTML body
SHALL have its nonce placeholder replaced with a fresh per-request nonce.

#### Scenario: the homepage carries its CSP nonce

- GIVEN `GET /`
- WHEN the response is rendered
- THEN the body carries no placeholder
- AND the CSP header carries the matching `nonce-`
- PINS: none — `homepage_renders_with_security_headers` lives in
  `responsive-sk/nativa-rust`
