# Boot 135: an unchanged sync keeps an edited quiz question

The review of Boot 134 found a regression: a non-forced sync of an unchanged
article merged edited rows instead of keeping them. Editing a prompt added the
original generated question beside the edit, and editing only options dropped
generated siblings that shared the prompt. This round makes the unchanged path
return before a merge and replaces prompt-only deduplication with the
fingerprint of the replaced generated question.

## What changed

- `ArticleQuizStorage::sync()` keeps every stored row when the body hash is
  unchanged and the subject has rows. It no longer computes an expected merged
  count, so manual edits and remembered deletions stay untouched with their
  row ids. `mergedCount()` is removed.
- `QuestionsDatabaseMigrator` creates and adds the nullable
  `origin_fingerprint` column to `quiz_questions` once, through
  `SqlDialect::columnNames()`.
- `QuizQuestionRepository::updateQuestionForSubject()` stores the fingerprint
  of the row before its first edit in `origin_fingerprint` and keeps it across
  later edits. `mergeForSubject()` skips a generated question whose fingerprint
  matches a kept row's origin or current fingerprint or a remembered deletion,
  so generated siblings with the same prompt and other correct options stay.
- `ArticleQuizStorageTest` adds `anUnchangedSyncKeepsAnEditedQuestion`.
  `QuizQuestionRepositoryTest` adds
  `mergeForSubjectKeepsSharedPromptSiblingsAndSkipsTheOriginOnly` and checks
  the new column in `theMigratorAddsTheEditedAtColumnToAnOldQuizTable`. The
  canonical `article-quiz-storage` spec gains both scenarios and now names the
  fingerprints instead of the casefolded prompt.

## Measured

- `vendor/bin/phpunit modules/Questions/tests` after
  `php bin/nativa module:reinstall Questions`: 78 tests, 533 assertions, exit
  0.
- `php bin/nativa migrate` added `origin_fingerprint` to
  `storage/data/questions.db`; the database still held 126 subjects, 580
  questions, 0 edited rows and 0 remembered deletions.
- `composer test`: 2753 tests, 20354 assertions, 19 skipped, exit 0.
  `tests/Architecture/NameOwnershipContractTest.php`: 4 tests, 9 assertions,
  exit 0.

## Verification

- `make lint`, `composer phpstan`, `composer cs-fix-dry` (0 of 311 files),
  `composer rector-dry`, `make mago-guard` (0 issues), `make mago-lint` (0
  issues) and `make lekalo-check` (46 modules) all exit 0.
- `openspec validate --specs --strict` reports the same two older warnings in
  `blog` and `sample-installer`.

## Not closed

- A row edited before `origin_fingerprint` existed falls back to its current
  fingerprint, so a changed correct option can let its original generated
  question return once on a merge.
- The Mark page was checked through rendered HTTP tests, not opened in a
  browser in this round.
