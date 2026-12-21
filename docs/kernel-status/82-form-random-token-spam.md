# Boot 117: random-token form answers are stored as spam

The deployed responsive.sk contact form sent notification mail for a bot
submission whose answers were random single tokens. The existing guard compares
`form_issued` with the session and requires the form to be at least two seconds
old, and the bot supplied a matching token after loading the page, so the
submission passed as a normal reader and the organizer mail was queued.

## What changed

- `modules/Forms/Interfaces/HTTP/Actions/FormSubmitAction.php`: after the
  timing checks, a submission whose filled `text` and `textarea` answers are
  all single words with no whitespace, and at least one is 12 or more ASCII
  letters or digits with three case changes or no vowels, is stored with status
  `spam` and derivation `skipped`. No handler runs and no mail is queued. A
  sentence beside a random-looking name still passes, and a flagged row stays
  in the inbox for Restore.
- `modules/Forms/tests/FormSpamGuardTest.php`: two new tests cover the observed
  random-token answers and the accepted sentence beside a random-looking name.
- `openspec/specs/forms/spec.md` and `docs/forms.md`: the new rule and its two
  pinned scenarios are recorded.

## Measured shape

- Focused `modules/Forms/tests/FormSpamGuardTest.php`: 8 tests, 39 assertions,
  OK.
- Focused Forms, Reservations and contract run: 92 tests, 292 assertions, OK.
- `make lint`, `composer phpstan`, `composer cs-fix-dry`, `composer rector-dry`
  and `make mago-lint`: each exit 0.
- `make kernel-size` was not run: no kernel file changed; Forms is a module and
  the installed copy was reinstalled with `php bin/nativa module:reinstall Forms`.
- Full `composer test`: 2500 tests, 16 710 assertions, 19 skipped, OK.
- `make core-export-check` (1799 tests) and `make resp-export-check`
  (1857 tests): both green at commit `0eee729e`.
