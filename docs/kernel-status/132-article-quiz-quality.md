# Boot 132: article quiz quality rules and stale fingerprint

The generated article quiz had 757 stored questions on 2026-12-28, and many
of them read badly: 141 prompts started in lowercase, 237 started in lowercase
or with a continuation word, 31 asked a question, 10 ended with a stray list
number and 9 still carried an ellipsis marker. The options were weak too,
because distractors came from every repeated word instead of the article's
central terms. This round tightens the deterministic generator and makes the
stored source hash cover the generator rules version.

## What changed

- `modules/Questions/Application/Services/ArticleQuizGenerator.php`:
  `normalise()` turns a run of dots or a Unicode ellipsis into one space
  before sentence splitting, so an ellipsis pause keeps one sentence.
  `sentences()` reads a block line by line: a numbered or bulleted list item
  is its own sentence even when a lead-in paragraph shares its block, and the
  remaining lines collapse into paragraphs split at sentence ends.
- `isSelfContained()` is now the standalone prompt gate: an uppercase Unicode
  start, an expanded Slovak and English `openers()` table, no question mark,
  an ending `.` or `!`, no trailing list number and at least six plain words.
  The existing 25 to 220 character length bound and colon end rejection stay.
- `distractors()` builds the preferred pool from central or bold terms and
  falls back to repeated key terms only when fewer than three preferred
  candidates exist. `compareDistractors()` ranks by last-two-letter suffix,
  last letter, length closeness, stem frequency, heading or bold bonus and
  the existing stable hash. `boldTerms()` collects the single-word bold spans.
- `sourceHash(string $body)` returns
  `hash('sha256', self::rulesVersion() . '|' . $body)`, with the rules
  version owned by one private `rulesVersion()` method. `ArticleQuizStorage`
  uses `sourceHash()` in `sync()` and `isStale()`, so rows stored under the
  old body-only hash report stale and `Sync all` or `Regenerate` replaces
  them without a schema change.
- `ArticleQuizStorageTest` gains `syncStoresTheGeneratorSourceHash` and
  `aRulesVersionChangeMarksStoredRowsStale`. `ArticleQuizGeneratorTest` gains
  `aLowercaseFragmentMakesNoQuestion`, `aContinuationOpenerMakesNoQuestion`,
  `aQuestionSentenceMakesNoQuestion`, `aShortSentenceMakesNoQuestion`,
  `aMixedParagraphAndNumberedListKeepsListItemsWhole`,
  `anEllipsisPauseKeepsOneSentence` and
  `distractorsPreferCentralTermsInTheSameWordForm`.
- `QuizStorageAdminTest` was renamed to `QuizStorageInboxTest` because
  `FileNameVocabularyTest` refuses the word `Admin` in a tracked path. The
  canonical `article-quiz-storage` pins and the name-ownership comments now
  use the new class name.

## Measured

The defect counts below use the same definitions in both states: `lowercase`
is a prompt starting with a lowercase Unicode letter, `badStart` is lowercase
or a first word in the current `openers()` table, `question` contains `?`,
`tailDigit` ends with digits or a list marker, `ellipsis` contains `...` or
`…`, and `short40` is under 40 characters.

Stored rows before the change on 2026-12-28 in `storage/data/questions.db`:

- 133 subjects and 757 questions.
- `lowercase` 141, `badStart` 237, `question` 31, `tailDigit` 10,
  `ellipsis` 9, `short40` 148.

Generation over the 137 `test`-tagged articles in `storage/blog` before Sync
all:

- 580 questions in total; 11 articles yield 0 questions, 13 yield 1, 20 yield
  2, 20 yield 3, 16 yield 4, 19 yield 5, 8 yield 6, 10 yield 7, 7 yield 8,
  5 yield 9, 4 yield 10, 2 yield 11, 1 yields 13 and 1 yields 14.
- `lowercase` 0, `badStart` 0, `question` 0, `tailDigit` 0, `ellipsis` 0,
  `short40` 69.

After reinstalling Questions and running `QuestionsServices::quizStorage()->syncAll()`
against `storage/data/questions.db`:

- Sync all returned `articles=126`, `questions=580`; the table holds 126
  subjects, 580 rows and 126 distinct source hashes.
- `lowercase` 0, `badStart` 0, `question` 0, `tailDigit` 0, `ellipsis` 0,
  `short40` 69.
- 11 of the 137 tagged articles now yield no question because the stricter
  prompt gate removed every candidate; the four tagged `php` articles that
  already yielded no question still yield none.

## Verification

- `vendor/bin/phpunit modules/Questions/tests`: 60 tests, 320 assertions,
  exit 0.
- `vendor/bin/phpunit modules/Questions/tests tests/Architecture/FileNameVocabularyTest.php tests/Architecture/ScenarioTestBindingContractTest.php`:
  66 tests, 338 assertions, exit 0.
- `composer test`: 2735 tests, 20117 assertions, 19 skipped, exit 0.
- `tests/Architecture/NameOwnershipContractTest.php`: 4 tests, 9 assertions,
  exit 0; the literal ceiling stays at 739 and no ledger row moved.
- `make lint`, `composer phpstan`, `composer cs-fix-dry` (0 of 311 files),
  `composer rector-dry`, `make mago-guard` (0 issues), `make mago-lint`
  (0 issues), `make lekalo-format`, `make lekalo-check` and
  `openspec validate article-quiz-quality --type change --strict
  --no-interactive` all exit 0.

## Not closed

- 11 tagged articles yield no quiz after the stricter gate, and 69 prompts
  are shorter than 40 characters. The owner rejected a fixed count and AI, so
  those gaps stay visible as quality rather than being filled by weaker
  questions.
- The 126 stored subjects were refreshed by Sync all in this round; any other
  checkout with stored rows will show `Needs sync` until the operator runs
  Sync all or Regenerate because the source hash now includes the rules
  version.
- Per-question editing and deletion in the Mark inbox are still out of scope
  here and belong to the `question-management` change.
- The Mark page was not opened in a browser in this round; the admin tests
  render it over HTTP and assert the stored prompts and options.
