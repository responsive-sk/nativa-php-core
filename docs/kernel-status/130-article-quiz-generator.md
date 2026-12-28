# Boot 130: article quiz generated from the article text

The Questions module grows a self-check quiz on an article page. The quiz is
built from the article text alone: no AI call, no network, no stored answer
key, no new database table. The generator is a pure function of the body, the
slug and the locale, so the page that renders the form and the POST that scores
the choices compute the same questions.

## What changed

- `modules/Questions/Domain/Entities/QuizQuestion.php`: immutable prompt, four
  options, the correct index and `isCorrect(int)`.
- `modules/Questions/Application/Services/ArticleQuizGenerator.php`: markdown
  normalisation, `##`/`###` section split, sentence split that keeps a
  hard-wrapped paragraph whole, key terms repeated at least twice, one blanked
  term per sentence, three distractors ranked by a stable sha256 order, one
  question per section first, capped at six and requiring at least three to be
  a quiz. The tag gate `appliesTo()` accepts only the `test` tag.
- `modules/Questions/Interfaces/HTTP/QuizBlockRenderer.php`: renders
  `<section id="article-quiz">` with existing `{prefix}-questions__*` classes,
  a CSRF field, one `choice[<ordinal>]` radio group per question and no correct
  marker before submit.
- `modules/Questions/Interfaces/HTTP/Actions/ArticleQuizCheckAction.php`:
  `POST /questions/quiz/{subjectType}/{subjectSlug}`, named `questions.quiz`.
  It refuses a non-article type with 400 and answers 404 for an untagged or
  unpublished article, scores the choices and hands the request to
  `BlogArticleAction` with the `quiz_result` attribute.
- `QuestionBlockRenderer::render()` gains a trailing `array $quizResult = []`
  parameter and prepends the quiz for an article subject;
  `BlogArticleAction::questionBlock()` passes `quiz_result` through the same
  inline `class_exists` guard with no new `use` line.
- `QuestionsServices::quizGenerator()` is a cached factory cleared in
  `reset()`. The Lekalo model gains `questions.endpoint_quiz_check`,
  `questions.check_quiz` and the public policy
  `questions.policy.public_quiz_check`.

## Measured

Run on 2026-12-28 over every Markdown file in `storage/blog/` (298 files),
using the installed generator with the file body, path slug and locale
`sk_SK`.

| set | count | 6 questions | 5 questions | fewer |
|---|---|---|---|---|
| all articles | 298 | 297 | 1 | 0 |
| `php`-tagged | 136 | 135 | 1 | 0 |

- The one 5-question article is
  `ako-sha-hash-algorytm-zrazil-shared-hosting`.
- The tag gate sees 1 article with tag `test`:
  `storage/blog/ci-jobs-pre-deti.md` (draft, 6 questions), and 0 of the 136
  `php`-tagged articles at that measurement.
- Published `php`-tagged articles then numbered 5 and all yielded 6 questions:
  `flow-a-adr-starter-kitu`, `mago-nad-modulovym-katalogom`,
  `nativa-php-core`, `nativa-php-kernel-do-jednej-vety` and
  `en/flow-and-adr-mindset`.

## PHP series published and tagged `test`

On 2026-12-28 the owner asked to publish the PHP articles and prepare test
questions for them. All 136 `php`-tagged articles (76 Slovak, 60 English)
were updated in front matter only: `test` was added to `tags` and
`published: true` was set (131 were drafts, 5 were already published). No
body, title, date or other tag changed.

Measured after the change through `BlogServices::crud()->list()` and
`ArticleQuizGenerator::forArticle()`:
`php=136 published=136 quizOk=136`, so every PHP article is public and
yields 5 or 6 questions. The tag `test` now sits on 137 files: the 136
`php` articles plus `storage/blog/ci-jobs-pre-deti.md`. The page cache and
discovery cache were cleared after the front matter edit. The two
`csp-onclick` files carry empty `tags: ""` and were left unchanged.
- The first-pass simulation written in the change plan (137 `php` articles,
  118 at 6, 13 at 5, 2 at 4, 2 at 3, one at 2, one at 1) came from an earlier
  generator draft; the shipped rules fix the `preg_match_all` count check,
  keep the blank underscores through prompt cleanup and cast numeric tokens in
  `keyTerms()`, which moved every sampled file to 5 or 6. The task note is
  updated to these numbers.

## Follow-up: cleaner questions and varied options

After the owner opened a PHP article, the first rules showed problems: the
quiz blanked words in headings, blockquotes, tables, code and link lists, and
every question drew the same three distractors. The generator now keeps only
prose sentences: headings, quotes, tables, fenced code, sentences with inline
code and link-only lines are dropped. A sentence needs at least 5 words and
25 to 220 chars, cannot end with a colon and cannot blank a proper noun or a
word that opens it. A key word is plain letters of 4 to 24 chars, repeated at
least twice, never a stopword. Distractors exclude the prompt words and the
same-stem forms, and each question takes its own hashed order, preferring
terms earlier questions did not use.

Measured after the fix over the 136 `php` articles: 125 yield 6 questions,
2 yield 5, 3 yield 4, 3 yield 3, 1 yields 2, 1 yields 1 and 1 yields 0, so
127 of 136 give 5 or 6. The low ones are short or code-heavy:
`ako-sha-hash-algorytm-zrazil-shared-hosting` (0), `typuj-pred-iteraciou`
(1), `uow-testing` (2 and 3), `uow-implementation` (4), `uow-outbox` (4),
`scalar-casty-pre-deti` (4), `di-implementation` (3) and
`ako-sme-spravili-sitemap` (3). At that measurement an article with fewer
than 3 questions rendered no quiz, because `isQuiz()` needed three; the
follow-up below lowers the minimum to one.

Checks after the fix: `vendor/bin/phpunit modules/Questions/tests` 26 tests,
117 assertions, exit 0; `composer test` 2701 tests, 19866 assertions,
19 skipped, exit 0; `composer phpstan`, `composer cs-fix-dry`,
`composer rector-dry`, `make mago-guard`, `make mago-lint` and
`make lekalo-check` exit 0.

## Follow-up: fewer questions, no padding

The owner found some questions were there only to reach the count and were
too simple, and asked that an article with nothing important to say carry one
or two questions instead. The generator now caps an article at 4 questions
and accepts a quiz from 1 question up (`maximumQuestions()` 4,
`minimumQuestions()` 1). The selection still takes one candidate per section
first, so the questions stay spread across the article.

Measured after the change over the 136 `php` articles: 130 yield 4 questions,
3 yield 3, 1 yields 2, 1 yields 1 and 1 yields 0, so 135 of 136 articles show
a quiz. The three low ones are `typuj-pred-iteraciou` (1), `uow-testing`
(2) and `ako-sha-hash-algorytm-zrazil-shared-hosting` (0).

Checks after this change: `vendor/bin/phpunit modules/Questions/tests` 28 tests,
102 assertions, exit 0; `composer test` 2703 tests, 19851 assertions,
19 skipped, exit 0; `make lint`, `composer phpstan`, `composer cs-fix-dry`,
`composer rector-dry`, `make mago-guard`, `make mago-lint`,
`make lekalo-check` and
`openspec validate article-quiz --type change --strict --no-interactive`:
all exit 0.

## Follow-up: no cap, central terms only

The owner rejected the fixed cap: a cap does not have to exist, and a text
that is not important for the topic should not become a question at all.
The generator now has no `maximumQuestions()` and asks one question for every
central term the text supplies. A term is central when a section heading
names its stem, the first four lowercased letters, or the stem occurs at
least five times across the prose. The key term of a sentence is its bold
span when that span is a repeated key word, else the sentence's most central
repeated word. A sentence that opens with a pronoun, a demonstrative or a
conjunction is dropped because it points back at an earlier sentence; the
opener list follows the locale. The stopword table gained inflected pronouns,
numerals and generic adjectives, adverbs and nouns.

Measured after the change over the 136 `php` articles: 4 yield no question
and render no quiz, 8 yield 1 question, 14 yield 2, 13 yield 3, 20 yield 4,
19 yield 5, 15 yield 6, 10 yield 7, 10 yield 8, 6 yield 9, 3 yield 10, 5
yield 11, 3 yield 12, 4 yield 13 and one each yields 14 and 15, 746
questions in all. The four articles with no quiz are
`storage/blog/en/uow-testing.md`, `storage/blog/uow-testing.md`,
`storage/blog/scalar-casty-pre-deti.md` and
`storage/blog/ako-sha-hash-algorytm-zrazil-shared-hosting.md`: their prose
holds no word that names a heading or recurs five times.

The name-ownership ledger moved 729 to 731: the new opener list spells `je`
and the locale check spells `en`, each a coincidence with an unrelated
constant (`JednotkaThemeTest::PREFIX` and `DocsCatalog::LANGUAGE`).

Checks after this change: `vendor/bin/phpunit modules/Questions/tests` 29
tests, 113 assertions, exit 0; `composer test` 2704 tests, 19862 assertions,
19 skipped, exit 0; `make lint`, `composer phpstan`, `composer cs-fix-dry`
(0 of 311 files), `composer rector-dry`, `make mago-guard`, `make mago-lint`,
`make lekalo-check`, `openspec validate article-quiz --type change --strict
--no-interactive` and the three contract tests
(`NameOwnershipContractTest`, `ScenarioTestBindingContractTest`,
`DocsReferenceContractTest`, 11 tests, 30 assertions) all exit 0. The quiz
block was not opened in a browser in this round; the markup is asserted by
`ArticleQuizBlockTest`.

## Verification

- `composer test` after the commit: 2701 tests, 19470 assertions, 19 skipped,
  exit 0.
- `vendor/bin/phpunit modules/Questions/tests`: 26 tests, 119 assertions,
  exit 0 (generator, block and evaluation suites; fixtures save and delete
  their own `test`-tagged article).
- `vendor/bin/phpunit tests/Architecture/NameOwnershipContractTest.php`:
  4 tests, 9 assertions, exit 0 (the new tests use `Question::SUBJECT_*`
  instead of raw literals).
- `make lint`, `composer phpstan`, `composer cs-fix-dry` (0 of 311 files),
  `composer rector-dry`, `make mago-guard`, `make mago-lint` (0 issues),
  `make lekalo-check` (46 modules, whole project valid) and
  `openspec validate article-quiz --type change --strict --no-interactive`:
  all exit 0.
- `php bin/build/module-catalogue.php --write` refreshed
  `modules/catalogue.json` for the changed Questions slice.
- The quiz block was not opened in a browser in this round; the markup is
  asserted by `ArticleQuizBlockTest` and the POST path by
  `ArticleQuizEvaluationTest`.
