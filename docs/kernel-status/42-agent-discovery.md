# Boot 77: the origin an agent can read

`llms.txt` and `robots.txt` describe a site to a reader that fetches
pages.
Neither says what the origin offers a program,
and neither names a surface an autonomous agent can call.
A tree that answers nothing under `/.well-known/` is not hostile,
it is silent, and silence reads the same as an empty offer.

## One document, two well-known paths

`DiscoveryManifestAction` answers `/.well-known/ard.json`
and its predecessor `/.well-known/ai-catalog.json` with the same
bytes: 74 of them on this checkout.

```json
{"specVersion":"1.0","host":{"displayName":"responsive.sk"},"entries":[]}
```

The display name is the shell port's site name;
`FrontendLayout::DEFAULT_SITE_NAME` answers when no module supplies
one.
`entries` is an empty array on purpose: the tree ships no MCP server,
no A2A agent and no agent skill, and an invented entry would advertise
a resource that does not exist.

Both responses are cacheable for one hour, and only the media type
differs.
The canonical path answers `application/json; charset=utf-8`;
the predecessor answers `application/ai-catalog+json; charset=utf-8`
because the name it keeps has a specification of its own.
`DiscoverySpec` holds the `1.0` the document declares, as an enum case
rather than a constant the tree spells.

## One owner for each pointer

The two paths are public constants on the action that serves them,
and nothing else spells them.
The class-level route attributes publish both under the names
`ard-manifest` and `ai-catalog`,
`robots.txt` reads `ARD_PATH` for its `Agentmap:` line, and the public
shell reads it for `rel="ard"`.
Measured on this checkout:

```text
Agentmap: http://localhost/.well-known/ard.json
<link rel="ard" href="/.well-known/ard.json">
```

The robots line is absolute and built from the request's origin,
so a deployment does not carry a host literal in the policy.

Boot 81 moved that line into a comment and dropped the directive it had been.
`Agentmap:` is not part of the crawl grammar, so a checker reported the whole
file as invalid while no crawler read the pointer.
The comment says the same thing and every parser skips it.

## The search form as a callable tool

WebMCP reads three declarative attributes off markup: `toolname`
and `tooldescription` on the form, `toolparamdescription` on the query
field.
A tool name is unique within a document, so a theme with two search
forms needs two names; a second registration under the first
would replace it instead of adding a tool.

Boson renders a header form and a phone menu, so it carries
`searchArticles` and `searchArticlesMobile`.
`AgentSearchTool`, which lives in the kernel domain, owns the shared
name, the description and the parameter description; the six catalogue
themes that ship a public search form read it rather than spelling
the copy again.
The count is seven annotated forms: Boson's two, and one each in Erik,
Griffe, Jednotka, Mono and Nativa.
Ohniva's only form posts a submission and takes no query, so it stays
unannotated rather than advertising a tool it does not have.

## Measured

| check | result |
| --- | --- |
| `make lint` | 0 |
| `composer phpstan` | 0, no errors over 204 files |
| `composer test` | 1 911 tests, 13 196 assertions, 19 skipped |
| `composer cs-fix-dry` | 0 of 207 files fixable |
| `composer rector-dry` | 0 rewrites |
| `make mago-guard` | 0 issues |
| `make mago-lint` | 0 issues |
| discovery tests | 19 tests, 69 assertions |
| theme tests | 164 tests, 924 assertions |
| `make kernel-size` | 503 922 B / 103 files, `MAX_APPROVED` 58 |
| name ledger | 385 declarations, 293 distinct names |

The two commits are 13 files with 327 insertions and 8 deletions, then
17 files with 223 insertions and 47 deletions.
`DiscoveryManifestAction.php` is 2 241 B with two kernel importers,
`AgentSearchTool.php` is 772 B with none, and `DiscoverySpec.php`
is an enum the shape test does not count.
The spec carries five scenarios bound to ten tests across seven test
methods.

## What the round corrected in itself

The first pass left the tool vocabulary in Boson: one tool-metadata map
and one parameter description, read by that theme's two forms.
The second pass moved all three facts into `AgentSearchTool`
and deleted Boson's two local constants, because five more themes
were about to spell the same copy.
The name ledger records the net two declarations and one name,
and the shape test's `MAX_APPROVED` rose 57 to 58 for the one new
kernel file.

## What is not in this round

`entries` stays empty until the tree actually runs an MCP server,
an A2A agent or an agent skill; a WebMCP tool is a browser capability
declared on a page, not a server the manifest can point at.
There is no runtime script either: the attributes are declarative,
and what registers them is the browser, whose support varies.
The manifest is not localised, because it carries no prose beyond
the host name and one description.
The installed theme slices were re-installed for the tests,
not exported; a deployment reaches the annotations through its own
export.
