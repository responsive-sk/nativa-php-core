# article-quiz-storage Specification

## Purpose

The article self-check quiz is stored in the Questions module's own
`questions.db` per article and locale, synced on operator request, and
listed in the Mark inbox with its questions, correct answers, regenerate and
delete actions.

## Requirements

### Requirement: Generated quiz questions are stored per article and locale

The system SHALL store every generated article quiz question in a
`quiz_questions` table in `questions.db`, one row per question and locale,
with position, prompt, four options, correct index, source hash and
generation time. Sync SHALL store nothing for an untagged or questionless
article. Rendering and scoring SHALL read the stored rows.

#### Scenario: A tagged article stores its quiz

- GIVEN a fixture article tagged `test` saved through the Blog writer
- WHEN `ArticleQuizStorage::sync()` runs for its slug and locale
- THEN the `quiz_questions` table holds one row per generated question
- AND each row carries four options and a correct index from 0 to 3
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::savingATaggedArticleStoresItsQuiz

#### Scenario: Replacing a quiz keeps one row per position

- GIVEN a stored quiz of at least two questions
- WHEN `replaceForSubject()` runs twice for the same subject
- THEN the subject holds the second set only
- AND no position appears twice
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::replacingAQuizDoesNotDuplicateRows

#### Scenario: An untagged article stores no quiz

- GIVEN a fixture article whose tags do not include `test`
- WHEN the storage sync runs for its slug and locale
- THEN the `quiz_questions` table holds no row for that subject
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::anUntaggedArticleStoresNoQuiz

#### Scenario: The migrator creates the quiz table once

- GIVEN a temporary `questions.db`
- WHEN `QuestionsDatabaseMigrator::run()` runs twice
- THEN the `quiz_questions` table and its unique index exist once
- AND both runs succeed
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::theMigratorIsIdempotentWithTheQuizTable

### Requirement: Stored rows follow article edits and pruning

Sync SHALL replace the generated rows of an edited article, keep manually
edited rows, prune the rows of an untagged, questionless or deleted article,
and Sync all SHALL prune stored subjects whose article no longer supplies a
quiz. Delete SHALL remove only the named subject's rows.

#### Scenario: Syncing an unchanged article keeps its rows

- GIVEN a stored quiz and an unchanged article body
- WHEN the storage sync runs again without force
- THEN the stored rows keep their ids and count
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::syncingAnUnchangedArticleKeepsItsRows

#### Scenario: Editing the body replaces the stored questions

- GIVEN a stored quiz for a fixture article
- WHEN the article body is saved with different central terms and sync runs
- THEN the stored prompts match the new body
- AND the old prompts are gone
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::editingTheBodyReplacesStoredQuestions

#### Scenario: Removing the tag or the article removes the stored questions

- GIVEN a fixture article tagged `test` with a stored quiz
- WHEN its `test` tag is removed or the article file is deleted and sync runs
- THEN the subject holds no stored quiz question
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::deletingTheTagOrArticleRemovesStoredQuestions

#### Scenario: Sync all stores every tagged article and prunes stale subjects

- GIVEN two fixture articles, one tagged `test` and one untagged, and a
  stored subject whose article no longer exists
- WHEN `syncAll()` runs
- THEN only the tagged article's rows are stored
- AND the stale subject's rows are removed
- AND the returned counts match the stored rows
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::syncAllStoresEveryTaggedArticleAndPrunesStaleSubjects

#### Scenario: Deleting one quiz removes only that subject

- GIVEN stored quizzes for two different subjects
- WHEN `deleteForSubject()` runs for one of them
- THEN only that subject's rows are removed
- AND the other subject's rows remain
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::deletingAQuizRemovesItsRowsOnly

### Requirement: The Mark inbox lists stored quizzes and their answers

`GET /mark/questions` SHALL list the stored article quizzes grouped by
article and locale, with the question count, a Needs sync marker when the
stored source hash differs from the current article body or the tag is gone,
and each question's prompt, four options and marked correct answer. An empty
store SHALL show an empty state and the Sync all form.

#### Scenario: The inbox lists stored quiz questions with the correct answer

- GIVEN a stored quiz for a fixture article
- WHEN `/mark/questions` renders
- THEN the page carries the article slug, its locale and every prompt
- AND each question shows four options with the correct one marked
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::theInboxListsStoredQuizQuestionsWithCorrectAnswer

#### Scenario: An empty store shows the empty state and sync button

- GIVEN a `questions.db` with no stored quiz question
- WHEN `/mark/questions` renders
- THEN the Article quizzes section carries the empty state
- AND the Sync all form posts to `mark.questions.quizzes.sync`
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anEmptyStoreShowsTheEmptyStateAndSyncButton

#### Scenario: A stale stored quiz is marked for sync

- GIVEN a stored quiz whose article body changed after the sync
- WHEN `/mark/questions` renders
- THEN the card for that subject shows the Needs sync badge
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::staleStoredQuizIsMarkedForSync

#### Scenario: Groups list stored quizzes with counts

- GIVEN stored quizzes for two subjects with different question counts
- WHEN `groups()` runs
- THEN each group carries its slug, locale, question count and source hash
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::groupsListStoredQuizzesWithCounts

### Requirement: Sync, regenerate and delete are audited admin actions

The three POST routes under `/mark/questions/quizzes` SHALL require the
existing `content.manage` permission and the CSRF token, SHALL flush the
page cache and log an audit entry on success, and SHALL change nothing for
an invalid slug or locale.

#### Scenario: Sync all stores tagged articles and audits

- GIVEN a fixture article tagged `test`
- WHEN `POST /mark/questions/quizzes/sync` arrives
- THEN the tagged article's rows are stored
- AND an audit entry `questions.quiz_sync` is written
- AND the response redirects to `mark.questions`
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::syncAllStoresTaggedArticlesAndAudits

#### Scenario: Regenerate rebuilds the stored quiz and flushes the page

- GIVEN a stored quiz whose article body changed
- WHEN `POST /mark/questions/quizzes/{slug}/{locale}/regenerate` arrives
- THEN the stored rows match the new body
- AND the page cache is flushed
- AND an audit entry `questions.quiz_regenerate` is written
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::regenerateRebuildsTheStoredQuizAndFlushesThePage

#### Scenario: Delete removes the stored quiz and hides it from the article

- GIVEN a stored quiz for a `test`-tagged article
- WHEN `POST /mark/questions/quizzes/{slug}/{locale}/delete` arrives
- THEN the subject's rows are removed
- AND an audit entry `questions.quiz_delete` is written
- AND the article renders no quiz
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::deleteRemovesTheStoredQuizAndHidesItFromTheArticle

#### Scenario: An invalid slug or locale changes nothing

- GIVEN a stored quiz for a fixture article
- WHEN the regenerate or delete route receives an unknown locale or bad slug
- THEN the stored rows are unchanged
- AND no audit entry is written
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anInvalidSlugOrLocaleChangesNothing

### Requirement: Stored quizzes refresh when generator rules change

The stored source hash SHALL cover both the article body and the generator
rules version, so rows generated by older rules are stale and replaceable
by Sync all or Regenerate without a schema change.

#### Scenario: A rules version change marks stored rows stale

- GIVEN stored quiz rows written with the pre-quality body-only hash
- WHEN `ArticleQuizStorage::isStale()` and `sync()` run for that subject
- THEN `isStale()` reports true
- AND sync replaces the rows and stores the current fingerprint
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::aRulesVersionChangeMarksStoredRowsStale

#### Scenario: Sync stores the generator source hash

- GIVEN a fixture article tagged `test`
- WHEN the storage sync runs for its slug and locale
- THEN the stored source hash equals the generator source hash for its body
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::syncStoresTheGeneratorSourceHash

### Requirement: The inbox edits and marks one stored quiz question

`GET /mark/questions` SHALL give each stored question an Edit link, a Delete
form and an Edited badge when `edited_at` is set, and SHALL show the card's
edited count. The Edit route SHALL prefill the prompt, four options and
correct answer. A valid POST SHALL update the row in place, keep its position
and source hash, set `edited_at`, flush the page cache and write
`questions.quiz_update`.

#### Scenario: The inbox offers edit and delete for every stored question

- GIVEN a stored quiz with three questions
- WHEN `/mark/questions` renders
- THEN every question row carries an Edit link and a Delete form
- AND the Delete form targets the single-question delete route
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::theInboxShowsEditAndDeleteActionsForEveryQuestion

#### Scenario: The edit form prefills prompt options and correct answer

- GIVEN a stored question for a fixture article
- WHEN `GET /mark/questions/quizzes/{slug}/{locale}/questions/{id}/edit` renders
- THEN the form carries the stored prompt, its four options and the marked
  correct answer
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::theEditFormPrefillsPromptOptionsAndCorrectAnswer

#### Scenario: A valid edit updates the row in place and audits

- GIVEN a stored quiz question
- WHEN `POST /mark/questions/quizzes/{slug}/{locale}/questions/{id}/edit` sends a valid prompt, four options and correct index
- THEN the same row id and position hold the new values
- AND `edited_at` is set and the source hash stays the same
- AND the page cache is flushed and `questions.quiz_update` is audited
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anEditedQuestionIsSavedInPlaceAndAudited

#### Scenario: The inbox marks a manually edited question

- GIVEN a stored quiz with one manually edited question
- WHEN `/mark/questions` renders
- THEN that row shows the Edited badge
- AND the card shows the edited count
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::theInboxMarksManuallyEditedQuestions

### Requirement: Invalid edits and unknown rows change nothing

The save handler SHALL require a trimmed prompt of 10 to 300 characters with
one `____`, four trimmed non-empty options of 1 to 80 characters with
distinct casefolded values, and a correct index from 0 to 3. Invalid input
SHALL show errors and change nothing. An unknown slug, locale or id, or an id
outside the named subject, SHALL redirect and change nothing.

#### Scenario: An invalid edit shows errors and changes nothing

- GIVEN a stored quiz question
- WHEN the edit POST sends a prompt without `____`, duplicate options or an
  out-of-range correct index
- THEN the edit form shows errors
- AND the stored row is unchanged and no audit row is written
- AND the page cache is not flushed
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anInvalidEditShowsErrorsAndChangesNothing

#### Scenario: An unknown id or wrong subject changes nothing

- GIVEN stored quizzes for two articles
- WHEN the update or delete route names a question id from the other article
  or an unknown id
- THEN the stored rows are unchanged and no audit row is written
- AND the response redirects to the inbox
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anUnknownQuestionIdOrWrongSubjectChangesNothing

### Requirement: A stored quiz question can be deleted on its own

`POST /mark/questions/quizzes/{slug}/{locale}/questions/{id}/delete` SHALL
remove only that row, renumber the remaining positions without a gap, flush
the page cache and write `questions.quiz_question_delete`. It SHALL use the
existing `content.manage` permission and the CSRF token.

#### Scenario: Deleting one question renumbers the rest

- GIVEN a stored quiz with three questions
- WHEN the middle question's delete route receives a POST
- THEN two rows remain in their original order at positions 0 and 1
- AND the page cache is flushed and `questions.quiz_question_delete` is
  audited
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::deletingOneQuestionRenumbersTheRest

### Requirement: Manual edits survive an automatic sync and reset on regenerate

An automatic sync SHALL keep a manually edited row ahead of the regenerated
rows, skip a generated question whose fingerprint matches a kept row's origin
or current fingerprint and rewrite the source hash. A generated question
whose prompt changed with the body SHALL be stored beside the kept edited
row. A non-forced sync of an unchanged body SHALL keep every stored row,
including manual edits, and its ids. A forced Regenerate SHALL replace every
row, including manual edits, and clear `edited_at`. The migrator SHALL add
the nullable `edited_at` and `origin_fingerprint` columns once.

#### Scenario: An automatic sync keeps a manually edited question

- GIVEN a stored quiz with a manually edited row
- WHEN the article body changes and sync runs without force
- THEN the edited row stays with its `edited_at` value
- AND the new generated rows are stored with the new source hash
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::anAutomaticSyncKeepsAManuallyEditedQuestion

#### Scenario: An unchanged sync keeps a manually edited question

- GIVEN a stored quiz with a manually edited row
- WHEN the storage sync runs again without force on the unchanged body
- THEN every stored row keeps its id and count
- AND the edited row keeps its edited prompt and `edited_at`
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::anUnchangedSyncKeepsAnEditedQuestion

#### Scenario: A changed body keeps an edited question beside new rows

- GIVEN a stored quiz with a manually edited row
- WHEN the article body changes so its generated prompts change and sync runs
  without force
- THEN the edited row keeps its id and `edited_at`
- AND its old generated origin stays gone
- AND the new generated questions are stored beside it
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::anEditedQuestionStaysWhenTheBodyChanges

#### Scenario: Merge skips only the edited origin question

- GIVEN a stored quiz whose questions share one prompt and differ in correct option
- WHEN one row is edited and `mergeForSubject()` runs with the generated set
- THEN the edited row stays with its id
- AND the generated question it replaced is skipped
- AND its siblings with other correct options are stored
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::mergeForSubjectKeepsSharedPromptSiblingsAndSkipsTheOriginOnly

#### Scenario: Edited origins stay scoped to their subject and locale

- GIVEN stored quizzes with the same questions for two subjects and locales
- WHEN one row is edited and `mergeForSubject()` runs for every subject
- THEN only the edited subject skips the generated origin question
- AND a wrong subject or locale update returns false and changes nothing
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::editedOriginFingerprintStaysScopedToItsSubjectAndLocale

#### Scenario: Regenerate replaces a manually edited question

- GIVEN a stored quiz with a manually edited row
- WHEN Regenerate runs for that subject
- THEN only regenerated rows remain
- AND every row carries `edited_at` NULL
- PINS: modules/Questions/tests/QuizStorageInboxTest.php::regenerateReplacesAManuallyEditedQuestion

#### Scenario: The migrator adds the edited marker column once

- GIVEN a `quiz_questions` table created without `edited_at`
- WHEN the migrator runs twice
- THEN the `edited_at` column exists once
- AND old rows carry NULL
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::theMigratorAddsTheEditedAtColumnToAnOldQuizTable

### Requirement: Deleted quiz questions survive an automatic sync

A manually deleted stored quiz question SHALL be remembered per subject by
its casefolded trimmed prompt and correct option fingerprint so an automatic
sync skips that generated question. Deleting the last remaining question or
a forced Regenerate SHALL clear the remembered questions. The migrator SHALL
create the `quiz_deleted_questions` table once.

#### Scenario: A deleted question stays hidden across an automatic sync

- GIVEN a stored quiz with a deleted generated question
- WHEN the article body changes and sync runs without force
- THEN the stored rows omit the deleted prompt
- AND the other generated prompts are stored with the new source hash
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::aDeletedQuestionStaysHiddenAcrossAnAutomaticSync

#### Scenario: Deletion memory stays scoped to its subject and locale

- GIVEN stored quizzes with the same questions for two subjects and locales
- WHEN a question is deleted in two subjects and the last one in one of them
- THEN each deleted subject remembers only its own fingerprint
- AND clearing one subject leaves another subject's memory intact
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::deletionMemoryStaysScopedToItsSubjectAndLocale

#### Scenario: Regenerate restores a deleted question

- GIVEN a stored quiz with a deleted generated question
- WHEN sync runs with force
- THEN every generated prompt is stored again
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::regenerateRestoresADeletedQuestion

#### Scenario: Deleting the last question lets a later sync rebuild the quiz

- GIVEN a stored quiz whose questions are deleted one by one
- WHEN the last question is deleted and sync runs without force
- THEN every generated prompt is stored again
- PINS: modules/Questions/tests/ArticleQuizStorageTest.php::deletingTheLastQuestionLetsALaterSyncRebuildTheQuiz

#### Scenario: The migrator creates the deletion memory table once

- GIVEN a temporary `questions.db`
- WHEN `QuestionsDatabaseMigrator::run()` runs twice
- THEN the `quiz_deleted_questions` table exists once
- AND both runs succeed
- PINS: modules/Questions/tests/QuizQuestionRepositoryTest.php::theMigratorCreatesTheDeletionMemoryTableOnce
