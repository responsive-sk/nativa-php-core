# agent-discovery Specification

## Purpose

An autonomous agent that lands on a Nativa origin must be able to learn what
the tree offers without guessing URLs. The kernel owns the machine-readable
manifest, the pointers to it, and the form annotations the browser exposes as
tools; content and module capabilities stay with the module that owns them.

## Requirements

### Requirement: The kernel serves one manifest at both well-known paths

`/.well-known/ard.json` SHALL answer 200 with the ARD manifest, and
`/.well-known/ai-catalog.json` SHALL answer with the same bytes for readers
that still use the predecessor name. The document SHALL carry `specVersion`
and an `entries` array holding one entry per artifact the installed modules
advertise. A tree that advertises none SHALL answer with an empty `entries`
array rather than invent one. Every response SHALL be cacheable for one hour.

#### Scenario: A reader fetches the ARD manifest

- GIVEN a tree whose modules contribute no entry
- WHEN `GET /.well-known/ard.json` runs
- THEN the response is 200
- AND `entries` is an empty array
- AND the host carries a non-empty display name

- PINS: tests/Http/DiscoveryManifestTest.php::theArdManifestIsValidJsonWithNoContributors

#### Scenario: The predecessor path stays readable

- GIVEN the same tree
- WHEN `GET /.well-known/ai-catalog.json` runs
- THEN the body is byte-identical to the ARD response
- AND the media type is `application/ai-catalog+json`

- PINS: tests/Http/DiscoveryManifestTest.php::theAiCatalogPredecessorServesTheSameDocument

### Requirement: A host that refuses a leading-dot path still serves the manifest

`/ard.json` SHALL answer the same document, because a hosting that refuses
every path whose first segment begins with a dot answers the canonical names
before PHP runs, and a manifest only a permissive host serves is not a
manifest.

#### Scenario: A host that refuses the canonical name still serves the manifest

- GIVEN the same tree
- WHEN `GET /ard.json` runs
- THEN the response is 200
- AND the body is byte-identical to the ARD response
- AND the media type is `application/json`
- AND the cache header is the canonical one

- PINS: tests/Http/DiscoveryManifestTest.php::theFallbackPathServesTheSameDocument

### Requirement: A contributed artifact becomes an ARD entry

The kernel SHALL build each entry from the terms the contributing module owns
and the three only the request can answer. An entry SHALL carry `identifier`,
`displayName`, `type` and `url`, the identifier's publisher SHALL be the host
that served the document, and `representativeQueries` SHALL be carried when the
contributor answers any. A contributed path SHALL be a route the installed tree
answers. A contributor that throws SHALL cost only its own entries.

#### Scenario: A module's artifact is advertised

- GIVEN a contributor that answers one entry
- WHEN `GET /.well-known/ard.json` runs
- THEN the entry carries the host as its `urn:air:` publisher
- AND its `url` is absolute
- AND its queries are in the document

- PINS: tests/Http/DiscoveryManifestTest.php::aContributorIsServedAsAnArdEntry

#### Scenario: An advertised path is one the tree answers

- GIVEN the manifest the installed modules produce
- WHEN every entry's `url` is read against the router
- THEN each path resolves

- PINS: tests/Http/DiscoveryManifestTest.php::everyContributedEntryResolvesInTheRouter

#### Scenario: One module's failure costs one module's entries

- GIVEN a contributor that throws beside one that answers
- WHEN the manifest is rendered
- THEN the response is 200
- AND only the healthy entry is listed

- PINS: tests/Http/DiscoveryManifestTest.php::aThrowingContributorLeavesTheManifestValid
- PINS: tests/Seo/DiscoveryEntryRegistryTest.php::aThrowingContributorDoesNotHideTheHealthyOne

#### Scenario: An entry that cannot be advertised is refused

- GIVEN an entry with an absolute path, a query, a name that is not a URN
  segment or a type that is not a media type
- WHEN the value object is built
- THEN it is refused rather than served

- PINS: tests/Seo/DiscoveryEntryTest.php::anAbsolutePathIsRefused
- PINS: tests/Seo/DiscoveryEntryTest.php::aQueryStringIsRefused
- PINS: tests/Seo/DiscoveryEntryTest.php::aNameThatIsNotAUrnSegmentIsRefused
- PINS: tests/Seo/DiscoveryEntryTest.php::aTypeThatIsNotAMediaTypeIsRefused

### Requirement: Both crawl and page surfaces point at the manifest

`robots.txt` SHALL name the absolute manifest URL in a comment line and allow
that path. The public shell SHALL carry `<link rel="ard">` with the same path.
Both pointers SHALL name the fallback path: the canonical name is the one a
leading-dot rule refuses, and a pointer the host answers with 403 is a pointer
to nothing. The path SHALL come from the action that owns it, never from a
second literal.

#### Scenario: Both pointers name the served path

- GIVEN a rendered public page and a `robots.txt` response
- WHEN each is read
- THEN the head link and the comment name the same fallback path
- AND the path resolves in the router
- AND `robots.txt` allows it

- PINS: tests/Http/DiscoveryManifestTest.php::thePublicShellPointsAtTheArdManifest
- PINS: tests/Http/RobotsActionTest.php::itCachesTheCrawlPolicyForOneHour

### Requirement: No robots directive leaves the crawl grammar

`robots.txt` SHALL carry no directive outside the crawl grammar. A pointer a
parser rejects is worse than a comment: the grammar has no extension point, so
an unknown directive makes a checker report the whole policy as invalid while
no crawler reads it.

#### Scenario: The crawl policy keeps to what a parser knows

- GIVEN a `robots.txt` response
- WHEN every line that is not a comment or blank is read
- THEN each one is a `User-agent`, `Allow`, `Disallow` or `Sitemap` directive

- PINS: tests/Http/RobotsActionTest.php::itWritesOnlyTheDirectivesTheGrammarDefines

### Requirement: A public search form is exposed as a WebMCP tool

A theme that ships a public search form SHALL put both `toolname` and
`tooldescription` on the form and SHALL describe the query field with
`toolparamdescription`. Two forms for one capability SHALL carry distinct tool
names. A form SHALL NOT be annotated without both attributes. The tool name and
the copy SHALL read `AgentSearchTool`, so the vocabulary has one owner rather
than one spelling per theme.

#### Scenario: The active theme annotates both search forms

- GIVEN the Boson theme renders its header and phone menu
- WHEN the document is parsed for WebMCP annotations
- THEN both search forms carry a tool name and a description
- AND their tool names differ
- AND the search field carries a parameter description

- PINS: modules/Themes/Boson/tests/BosonThemeTest.php::theSearchFormsAreWebMcpToolsWithDistinctNames

#### Scenario: Every shipped theme annotates its blog search form

- GIVEN each catalogue theme renders its blog index
- WHEN the document is parsed for WebMCP annotations
- THEN the form carries a tool name, a description and a parameter description
- AND the name is the one `AgentSearchTool` owns

- PINS: modules/Themes/Erik/tests/ErikThemeTest.php::theBlogSearchIsAWebMcpTool
- PINS: modules/Themes/Griffe/tests/GriffeThemeTest.php::theBlogSearchIsAWebMcpTool
- PINS: modules/Themes/Jednotka/tests/JednotkaThemeTest.php::theBlogSearchIsAWebMcpTool
- PINS: modules/Themes/Mono/tests/MonoThemeTest.php::theBlogSearchIsAWebMcpTool
- PINS: modules/Themes/Nativa/tests/NativaThemeTest.php::theBlogSearchIsAWebMcpTool
