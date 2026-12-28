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

Sync SHALL replace the rows of an edited article, SHALL prune the rows of
an untagged, questionless or deleted article, and Sync all SHALL prune
stored subjects whose article no longer supplies a quiz. Delete SHALL
remove only the named subject's rows.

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
