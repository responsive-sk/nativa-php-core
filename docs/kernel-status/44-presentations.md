# Boot 79: a deck opens the landing, and the landing keeps its answer

The front door could describe the work but could not show it. A deck is the
thing a studio sends when a page is not enough, and the tree had no place to
keep one, no way to serve it, and no way to make it the first thing a visitor
sees. The round built the module, the kernel port that lets a module own the
landing's hero, and the panel that authors both.

## The port: one name, one answer

`HomepageSection` is the contract, `#[AsHomepageSection(name, priority)]` is
how a module claims a band, and `HomepageSectionRegistry` is the single reader.
It mirrors `HomepageSurfaceRegistry`: a text-first glob for `*Section.php`,
the attribute read before reflection, a no-argument constructor required, and
one answer per name, ordered by priority and then by class name.
`hero()` is the only place the landing's name is spelled, so the landing can
ask for a band without knowing which module, if any, answers.

`SiteHomepageSurface::hero()` asks the registry first. A non-null, non-empty
answer replaces the site's own hero; anything else, including a section that
throws, falls back to it. The throw is logged as
`[site] homepage section skipped` and the page still renders. A module that
breaks its own band cannot take the front door down, which is the one
behaviour the fallback exists for.

## The deck is a document, not a layout

`/prezentacie` lists the published decks of the active language and
`/prezentacie/{slug}` serves one. The deck page is its own document: no
theme chrome, `noindex, nofollow`, its own `<style>` and `<script>` with the
CSP nonce placeholder, and one slide per screen.

Without JavaScript every slide is still in the HTML and the controls are
`hidden`, so a crawler and a no-JS reader get the whole deck. Printing puts
one slide on each page. The copy, the slide count and the controls live in
`PresentationsCopy`, keyed by canonical code, and the public paths are cached
through `PresentationPageCache`, which invalidates `/` as well as
`/prezentacie` because the landing may carry the hero.

## The panel authors both

Ten routes live under `/mark/presentations`, mapped to `Permissions::CONTENT`
in `MarkRoutePolicy`, with the nav item at order 74: the deck list, create,
edit, delete, the hero flag, the slide list, and slide create, edit, move and
delete. A slide move renumbers the list from 1 inside one transaction, so the
deck can never render a hole, and a deck delete takes its slides with it.

The media field is a text input with the `/storage/uploads/...` hint rather
than a picker. That is a deliberate difference from the plan: the panel has no
picker component to reuse, and a text field that says where files live is
smaller than a picker nobody else uses. `PresentationHeroSection` then accepts
only paths inside the uploads directory, so a path typed into the field cannot
read the rest of the disk.

## The hero found its own locale bug

The first hero render came back empty with no log line. The section was
discovered, the deck was flagged, and the band still fell back. The homepage
context carries the language (`sk`), while a deck row stores the canonical
code (`sk_SK`), and the hero asked for the deck with the wrong one.
`ContentLocaleMapper::code()` now normalises at that seam, which is the only
place the mismatch could exist: the public deck route already received the
canonical locale from the request.

The hero band is the deck's first slide over `hero_media`, or the slide's own
media when the deck has none; the CTA opens the deck, and the metadata names
the slide count. A draft deck, a deck without slides, or no flag at all leaves
the site's own hero in place.

The panel's hero cell is a switch, not a one-way action: the flagged row trades
its badge for `Turn off hero` and posts `hero=0`, so clearing the band is the
same click in the same place, and the locale is left with no hero rather than
handed to the next deck.

When the deck has more than one slide the band rotates: the media, the eyebrow
and the title are swapped in place every seven seconds, and the transition is
one opacity change rather than a slider. The pause button is the mechanism
WCAG 2.2.2 asks for, pointing at the band or focusing inside it pauses until
the pointer leaves, and leaving the tab stops the timer. A one-slide deck
ships no script and no button, and a visitor who asked for reduced motion gets
the first slide with no timer at all. A bar per slide, the mono idiom, says
where the band is and fills over the time that slide stays: the fill is the
timer, so pausing freezes it and a jump restarts it at zero. The bars are
hidden in the server markup and revealed by the script, so a reader without
JavaScript never sees a control that would change nothing. The script is
inlined with the CSP nonce beside the sheet, so the band stays one request.

That bar is the quiet motion. The mono idiom (a 0.6s cross-fade with a 4%
shift and the text entering in three steps) is a checkbox on the deck form,
because it is slower and a deck should ask for it: the option is stored as
`presentations.mono_motion`, off by default, and it adds
`pr-hero--mono-motion` to the band. Without the option the band keeps the
0.18s fade, so the measured landing below is unchanged.

## Measured on 2026-12-03

`PresentationDeckTest` is 8 tests and 45 assertions, `PresentationMarkTest`
is 9 tests and 58 assertions, and `PresentationHeroTest` is 8 tests and 47
assertions. Together they are 25 tests and 150 assertions, all green against
the installed slice.

The public read path answered `/prezentacie/demo` with 200 and 19 735 B,
`/prezentacie` with 200 and 43 332 B, unknown slugs and drafts with 404, and
the English prefix with 404 for a Slovak deck. The admin routes answered 302
to `/login`, so the policy row covers them, and the admin screens render in
the test harness with their CSRF field and escaped titles.

`modules/catalogue.json` lists 41 modules, `make catalogue-check` is green,
and `make lekalo-check` validates 43 model slices. The full suite is 1 981
tests and 13 752 assertions, with the 19 skips a fresh checkout carries.

The landing with the demo deck flagged measured 200 and 86 746 B, against
77 077 B with the site's own hero: the difference is the band's sheet, its
first slide, the rotation script, three bars and the opt-in motion rules the
stylesheet carries whether or not a deck asks for them. With the checkbox on,
the same landing measured 86 767 B, the class alone.

One column joined the boolean ledger: `presentations.is_hero`, with its
reason, because the flag asks one question and a partial unique index makes
the answer one deck per locale. The ownership ceiling did not move: the
module spells no new owned literal, and the copy is selected by canonical
code rather than by a prefix test.

## What was not checked

The 390 px and 1280 px layouts were not inspected in a browser in this round;
the HTTP renders and the markup assertions are what was measured. The panel
was exercised through its screens and the store, not through an authenticated
walk over HTTP, because this tree has no `mark-smoke` run against a live
session here. A browser pass over a deck, printing and the hero band is the
next thing a human should look at.
