# Boot 134: deleted quiz questions stay hidden on automatic sync

Deleting one generated question in the Mark inbox removed its row, but the
next automatic sync merged the article's generated questions back in and only
skipped prompts of kept edited rows. The deleted prompt therefore returned.
This round remembers deleted questions per subject so an automatic sync keeps
them out, while a forced Regenerate still restores the full generated set.

## What changed

- `QuizQuestion::fingerprint()` returns a SHA-256 fingerprint of the
  casefolded trimmed prompt and correct option. The prompt alone repeats when
  several bold terms share one sentence, so the correct option belongs to the
  identity.
- `QuestionsDatabaseMigrator` creates the additive
  `quiz_deleted_questions` table with a composite primary key over subject
  type, slug, locale and `question_hash`, plus a `deleted_at` timestamp. It
  runs idempotently on SQLite, MariaDB and PostgreSQL through the dialect
  timestamp type.
- `QuizQuestionRepository` gains `suppressedFingerprints()` and
  `clearSuppressedFingerprints()`. `deleteQuestionForSubject()` reads the row
  first, deletes and renumbers as before, then remembers the deleted question
  fingerprint when rows remain, or clears the subject's memory when the last
  row is deleted. `mergeForSubject()` skips generated questions whose
  fingerprint is remembered and calls a private `deleteRowsForSubject()` so
  the memory stays intact. `replaceForSubject()` and `deleteForSubject()`
  clear the subject's memory inside their transactions.
- `ArticleQuizStorage::sync()` compares the stored row count with the count a
  merge would leave (kept edited rows plus generated questions that are
  neither kept duplicates nor remembered deletions), so an unchanged sync
  after a deletion keeps its row ids. `force` still calls
  `replaceForSubject()`.
- `QuizQuestionRepositoryTest` gains
  `theMigratorCreatesTheDeletionMemoryTableOnce`. `ArticleQuizStorageTest`
  gains `aDeletedQuestionStaysHiddenAcrossAnAutomaticSync`,
  `regenerateRestoresADeletedQuestion` and
  `deletingTheLastQuestionLetsALaterSyncRebuildTheQuiz`, using a fixture body
  with one distinct sentence per bold term so each prompt differs.

## Measured

- Regression before the fix: after reinstalling Questions,
  `aDeletedQuestionStaysHiddenAcrossAnAutomaticSync` failed with
  `Failed asserting that an array does not contain 'The ____ runs before the
  router in this request pipeline.'`, proving the deleted prompt returned.
- After the fix and reinstall: `vendor/bin/phpunit modules/Questions/tests`
  passed 76 tests, 511 assertions, exit 0.
- `php bin/nativa migrate` against `storage/data/questions.db` created
  `quiz_deleted_questions`; the database then held 126 subjects, 580
  questions, 0 edited rows and 0 remembered deletions, the same counts as Boot
  133.
- `vendor/bin/phpunit tests/Architecture/NameOwnershipContractTest.php`: 4
  tests, 9 assertions, exit 0; the literal ceiling stays at 745.

## Verification

- `make lint`, `composer phpstan`, `composer test` (2751 tests, 20332
  assertions, 19 skipped), `composer cs-fix-dry` (0 of 311 files),
  `composer rector-dry`, `make mago-guard` (0 issues), `make mago-lint`
  (0 issues), `make lekalo-format` (95 files, 0 changed), `make lekalo-check`
  (46 modules) and `openspec validate deleted-quiz-questions-survive-sync
  --type change --strict --no-interactive` all exit 0.
- The archive step updates the canonical `article-quiz-storage` spec; the
  scenario binding and file name vocabulary contracts are rerun after it.

## Not closed

- Deleting an edited row remembers the edited prompt and correct option; the
  original generated question of that row is not stored, so it can return on
  a later sync. The reported defect covered generated unedited questions.
- Deleting the last remaining question clears the memory, so the next
  automatic sync rebuilds the whole quiz from the article.
- The Mark page was not opened in a browser in this round; the HTTP tests
  render it and the storage tests exercise the repository and sync paths.
