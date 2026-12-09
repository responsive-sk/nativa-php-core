# Boot 91: the manifest names what the tree serves

Boot 77 answered `/.well-known/ard.json` with an empty `entries` array and
called that honest.
It was honest, and it was useless: a registry that read it learned the
origin's name and nothing it could fetch.
The reason was structural rather than editorial.
A module owns the artifact and the path that serves it,
and the kernel may not name either, so the kernel had no entry it could
legitimately write.

## The rows come from the modules, as they do for the sitemap

`/sitemap.xml` solved the same problem when it stopped enumerating modules
in the action.
This round is that shape on the second surface:
`Domain/Contracts/DiscoveryContributor.php` is the port,
`Infrastructure/Attributes/AsDiscoveryContributor.php` is the marker,
`Domain/DiscoveryEntry.php` is the row, and
`Application/Services/DiscoveryEntryRegistry.php` answers the installed
modules' entries with the same failure rule the sitemap registry keeps,
where one module's throw costs only that module's rows.

The walk itself moved out of the sitemap registry into
`Application/Services/AttributeContributorScan.php`.
Both surfaces ask the same three questions of an installed slice,
and a second copy of the walk would be a second place for the
"a docblock sentence is not a declaration" fix to be forgotten.
The scan takes the port, the marker, the file-name suffix and a log
prefix, so the next surface adds a registry and no scanner.
`SitemapContributorRegistry` fell 6 397 -> 2 709 B and
`AsSitemapContributor` grew 469 -> 557 B for the marker interface it now
implements (`Domain/Contracts/ContributorAttribute.php`), which is how the
scan reads a priority without knowing which markers exist.

## What is advertised, and by whom

Two modules contribute, and both entries name a document that already
answers 200.

| module | entry | type | path |
|---|---|---|---|
| Blog | Article feed (Atom 1.0) | `application/atom+xml` | `/blog/feed.atom` |
| Docs | Site overview for language models | `text/markdown` | `/llms.txt` |

The feed is the blog's machine-readable surface: one request returns every
published article, newest first, under the same publication rule the index
renders.
`/llms.txt` is the one artifact this tree publishes *for* a machine reader.
Neither contributor spells a route constant it does not own; the file is
found by name, and the path in the entry is the path the module already
serves.

The kernel builds the three terms only the request can answer:
`identifier` as `urn:air:<host>:<name>`,
`url` as the absolute form of the contributed path,
and the document shape around them.
The publisher segment is the host without its port, because a URN segment
may not carry one and a registry that verifies the publisher checks it
against the domain that served the document.
`representativeQueries` is carried when a contributor answers any, because
a registry ranks by it and an entry without one is valid and invisible.

## Measured

| check | result |
| --- | --- |
| `make lint` | 0 |
| `composer phpstan` | 0, no errors over 231 files |
| `composer test` | 2 186 tests, 15 550 assertions, 21 skipped |
| `composer cs-fix-dry` | 0 of 235 files fixable |
| `composer rector-dry` | 0 rewrites |
| `make mago-guard` | 0 issues |
| `make mago-lint` | 0 issues |
| kernel size | 537 064 B / 112 files, `MAX_APPROVED` 64 |
| manifest | 757 B, two entries |
| name ledger | `MAX_DECLARATIONS` 387, `MAX_NAMES` 294 |

The served document, with the host a workstation asks from:

```json
{"specVersion":"1.0","host":{"displayName":"responsive.sk"},"entries":[
{"identifier":"urn:air:localhost:blog-feed","displayName":"Article feed (Atom 1.0)","type":"application/atom+xml","url":"http://localhost/blog/feed.atom","description":"The published articles as an Atom feed, newest first.","representativeQueries":["latest articles","recent posts","what has been published recently"]},
{"identifier":"urn:air:localhost:llms-txt","displayName":"Site overview for language models","type":"text/markdown","url":"http://localhost/llms.txt","description":"One Markdown file describing the site, its sections and the platform it runs on.","representativeQueries":["what is this site about","where is the documentation","which pages does this site publish"]}]}
```

The manifest is 683 B larger than the 74 B empty document Boot 77 measured,
and the growth is content: two entries, and not one byte of new envelope.

## What the round corrected in itself

`DiscoveryEntry` refused an empty `description` at first, on the way to
refusing a multi-line one, so every contributor that answered no description
threw and the registry swallowed the entry.
The test for a fixed registry returned an empty list and the test for the
manifest returned `entries: []` while every assertion about the entries was
written for a non-empty list.
The constructor now validates the description only when one is given, and
the fixed-registry test is what caught it.

The fixture module in `DiscoveryEntryRegistryTest` names itself through a
method, not a constant: the declaration ratchet charges every constant in the
tree, and one test's temporary module name is not a name anybody else owns.

## What is not in this round

No MCP server, A2A agent or agent skill exists, so no entry of those types
appears; the open `type` term is what lets a module add one without touching
the kernel.
The manifest stays unlocalised: the display names are copy, and a deployment
that serves two content locales advertises one feed rather than a fan-out
the feed itself does not have.
A WebMCP tool is still not an entry, because it is a browser capability
declared on a page and not a document the URL term can point at.
The installed slices were re-installed for the tests, not exported.
