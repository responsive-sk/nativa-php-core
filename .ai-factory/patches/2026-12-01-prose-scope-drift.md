# A findings list is not the file state: closing prose drift

**Date:** 2026-12-01
**Files:** README.md, docs/intro.md, docs/runtime.md,
.ai-factory/rules/generated/openspec-{merged,change}-runtime-story.md
**Severity:** low

## Problem

`/aif-verify runtime-story` returned three WARN notes. Two were prose drift:
the guide carried a fourth `##` heading the design rules out, and two prose
files still held em dash separators on lines the change did not add. The third
was missing generated rules, which `/aif-done` requires.

The second note named nine line numbers in two files. `grep` found 22 in
`README.md` and 5 in `docs/intro.md`, so the finding recorded a sample and not
the state. Fixing exactly the nine named lines would have left the same file
violating the same rule, and the next verify would have raised it again.

## Root Cause

The verify note was written from the lines it happened to look at, not from a
command whose output is the whole file. A findings list is a summary of what
the reviewer saw; the file is the owner of what it contains. Any fix scoped to
the list inherits the sampling gap.

The heading drift has a different cause: the guide grew a navigation section
while the design fixed the page at three sections, and neither side was checked
against the other after the artifact was written.

## Solution

- Deleted the fourth heading and folded its three links into the closing
  paragraph of "Where the speed comes from", so the page keeps one entry per
  contract it names and the design's three-section shape.
- Replaced every U+2014 in the three files with a colon, a comma or a sentence
  break, chosen per sentence. A table cell that meant "none" took a colon, and
  the shell comment took a colon as well.
- Regenerated the rules with their owner,
  `ai-factory aifhub-mode sync --change runtime-story`, instead of writing
  evidence by hand. `/aif-fix` may not author rules evidence; the compiler may.

The regression check is the command whose output is the whole file:
`grep -n '—' README.md docs/intro.md docs/runtime.md` plus
`grep -c '^## ' docs/runtime.md`. Pre-fix 22 + 5 matches and 4 headings;
post-fix no match and 3 headings, with `DocsCatalogContractTest` still green
(51 tests, 367 assertions).

## Prevention

- When a finding names lines, run the whole-file command before editing and
  record its count. A finding is a pointer; the command is the scope.
- A prose surface touched by a change is cleaned in full, because half a
  measured violation is a violation that returns.
- Generated rules come from `aifhub-mode sync`, never from an agent's pen, so
  the trace stays inside the fix ownership boundary.

## Tags

`docs` `prose` `verify-notes` `em-dash` `generated-rules` `scope-discipline`
