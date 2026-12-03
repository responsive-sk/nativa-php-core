# Boot 78: the landing says one thing, and draws the boundary

The front door listed what the site does in cards that ran to two clauses,
and it listed the stack twice: once in the text and once in a picture of
the text.
A visitor learned the vocabulary before learning what the site is for,
and the page's own claim about design, that every fact has one owner and
every part has a boundary another part may not cross, was nowhere on it.

## One sentence per card

Every services, process and audience card is now one sentence and at most
110 characters, checked by `everyCardSaysOneSentence`, and both locales
carry the same keys.
The hero names the boundary in each language.
`noCopyCarriesAnEmDash` reads every string in the copy, because the prose
rule bans the glyph and the title was the one place it had survived: the
site name and the work are now separated by a colon instead of an em dash.
The measured sentence keeps its numbers: 6 requests and 1.1 s on Slow 4G,
from the 2026-11-22 run recorded above its array.

## One boundary, in the band and in the figure

`SiteCopy` owns `stack.edges`, and this release names one cut: `Frontend`
to `Rozhrania` (English `Interfaces`) through `kontrakt` (`contract`).
It is one edge, not a call chain: the contract is the boundary, and the
backend stays behind it.

`SiteHomepageSurface::stackEdges()` renders one chip per edge into the band,
and `::diagramSource()` draws the same entry as a dotted arrow between the
group nodes.
Both resolve a pair through `::groupIndex()`, one map from a group title to
its node id, so a chip and an arrow cannot name different parts.
A title the copy does not have is skipped by both, and
`everyEdgeNamesAGroup` fails on it first.

The chips do not wait for the bundle: a tree without
`public/dist/<theme>/` still renders the boundary, and the figure remains
the deferred chunk it was.

## Measured on 2026-12-03

`homepage.css` grew from 12 183 B to 12 938 B (+755) for the chip row.
The landing served by `php -S 127.0.0.1:8123` answered `/` with 77 077 B
and `/en` with 76 936 B, both 200.
The request count did not move: the chips are markup and the figure keeps
its chunk, so the copy's 6 requests and 1.1 s stay true and
`theMeasuredRequestCountInTheCopyMatchesTheLanding` still passes.
`config/page-budget.json` does not move either; `PageAssetBudgetTest`
renders the theme's layout, so it measures the theme's sheet and not this
one.

`SiteHomepageTest` is 22 tests and 229 assertions.
The full suite is 1 949 tests and 13 550 assertions, with the 19 skips a
fresh checkout carries.

## What was not checked

The 390 px and 1280 px layouts were not inspected in a browser in this
round; the HTTP render and the markup assertions are what was measured.
