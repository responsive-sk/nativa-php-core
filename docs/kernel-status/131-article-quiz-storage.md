# Boot 131: stored article quizzes and the Mark quiz inbox

The article quiz was computed on every render and never stored: the database
had no quiz rows and `/mark/questions` listed only reader questions. The quiz
is now stored in `questions.db` per article and locale, synced by the
operator, and shown in the Mark inbox with its questions, correct answers,
regenerate and delete actions.

## What changed

- `modules/Questions/Infrastructure/Persistence/Migrations/QuestionsDatabaseMigrator.php`:
  creates `quiz_questions` and the unique
  `idx_quiz_questions_subject` index on
  `(subject_type, subject_slug, locale, position)` beside `questions`.
- `modules/Questions/Infrastructure/Persistence/Repositories/QuizQuestionRepository.php`:
  reads rows in position order, replaces a subject in one transaction,
  deletes, reads the stored hash, groups stored quizzes and counts all rows.
- `modules/Questions/Application/Services/ArticleQuizStorage.php`:
  `sync()`, `syncAll()`, `delete()`, `questionsForDisplay()` and
  `isStale()`. Sync stores rows for a `test`-tagged article and prunes a
  missing, untagged or questionless one; display and scoring require a
  published article through `BlogServices::crud()->isPublished()`, the tag
  gate through `ArticleQuizGenerator::appliesTo()`, and stored rows.
- `QuizBlockRenderer` and `ArticleQuizCheckAction` read the stored rows from
  `questionsForDisplay()` instead of recomputing the generator; a missing
  table or repository failure yields no quiz and a 404 check.
- `QuestionsAction`: `/mark/questions` gains the Article quizzes section
  with the Sync all form, one card per stored subject and locale, the Needs
  sync badge, Regenerate and Delete POST forms, and a table of prompts, four
  options and the marked correct answer. Three routes were added:
  `mark.questions.quizzes.sync`, `.regenerate` and `.delete`. Each flushes
  the page cache and writes `questions.quiz_sync`, `questions.quiz_regenerate`
  or `questions.quiz_delete`; an invalid slug or locale changes nothing.
- `lekalo/modules/questions` and `lekalo/authorization.yaml`: the new
  endpoints, commands, entity, query and scenario, the admin policy entries
  and the updated check descriptions.
- `docs/name-ownership.md` and `NameOwnershipContractTest`: the literal
  ceiling moved 731 to 739 for the `/mark/questions` literal in the admin
  test and the `delete` action word in the quiz button helper.

## Measured

On 2026-12-28, after reinstalling the module and running
`php bin/nativa migrate`:

- `storage/data/questions.db` carries `questions` and `quiz_questions`, with
  the unique index `idx_quiz_questions_subject`.
- `storage/blog` holds 298 articles: 137 carry `test` (136 published `php`
  articles and the draft `ci-jobs-pre-deti.md`), 161 do not.
- `syncAll()` against `storage/data/questions.db` returned
  `articles=133`, `questions=757`, and the table holds 133 grouped subjects
  and 757 rows. The four tagged `php` articles that yield no question are
  `en/uow-testing`, `uow-testing`, `scalar-casty-pre-deti` and
  `ako-sha-hash-algorytm-zrazil-shared-hosting`; the draft
  `ci-jobs-pre-deti.md` stores 11 questions. The 161 untagged articles store
  nothing.

## Verification

- `vendor/bin/phpunit modules/Questions/tests`: 51 tests, 255 assertions,
  exit 0.
- `composer test`: 2726 tests, 20052 assertions, 19 skipped, exit 0.
- `make lint`, `composer phpstan`, `composer cs-fix-dry` (0 of 311 files),
  `composer rector-dry`, `make mago-guard` (0 issues), `make mago-lint`
  (0 issues), `make lekalo-format`, `make lekalo-check` and
  `openspec validate article-quiz-storage --type change --strict
  --no-interactive` all exit 0.
- The Mark page was rendered in the admin action tests and asserted for the
  stored slug, prompts, options, correct marker and empty state. The page
  was not opened in a browser, so the visual layout is not verified.

## Not closed

- Editing an article leaves its stored quiz stale until Regenerate or Sync
  all runs; the inbox shows the Needs sync badge from the stored source hash.
- The Migrate run created other empty module tables in `storage/data` on
  this checkout; no content row was changed.
