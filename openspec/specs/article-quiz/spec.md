# article-quiz Specification

## Purpose

An article turns its own text into a short self-check: one question for every
central term of the text, with no fixed ceiling, each with four options and one
correct answer, evaluated when the reader submits.

## Requirements

### Requirement: An article renders a quiz built from its own text

An article page SHALL render a quiz generated only from that article's body,
with one question for every central term and no count ceiling. The quiz SHALL
render only when the article's tags include `test`. Each question SHALL carry
four distinct options with one correct, and no option SHALL be marked correct
before the submit. An article yielding no question SHALL render no quiz, and
a page subject SHALL render no quiz.

#### Scenario: An article with enough text shows its quiz

- GIVEN a fixture article tagged `test` with six sections, each naming a central term
- WHEN its page renders
- THEN one quiz section lists 6 questions
- AND every question carries four options
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::anArticleWithEnoughSectionsShowsItsQuiz

#### Scenario: An article with one question shows its quiz

- GIVEN a fixture article tagged `test` whose text yields one question
- WHEN its page renders
- THEN one quiz section lists that question with four options
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::anArticleWithOneQuestionShowsItsQuiz

#### Scenario: An article with nothing central yields no question

- GIVEN a fixture article tagged `test` whose repeated words are passing
  mentions: no heading names them and no stem recurs five times
- WHEN the generator runs on its body
- THEN it returns no question and the list is not a quiz
- PINS: modules/Questions/tests/ArticleQuizGeneratorTest.php::anArticleWithNothingCentralYieldsNoQuiz

#### Scenario: An article without the tag renders no quiz

- GIVEN an article whose tags do not include `test`
- WHEN its page renders
- THEN no quiz section appears
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::anUntaggedArticleRendersNoQuiz

#### Scenario: A short article renders no quiz

- GIVEN a fixture article tagged `test` whose text yields no question
- WHEN its page renders
- THEN no quiz section appears
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::aShortArticleRendersNoQuiz

#### Scenario: The same article always yields the same quiz

- GIVEN one article body, slug and locale
- WHEN the generator runs twice
- THEN both lists hold the same prompts, option order and correct positions
- PINS: modules/Questions/tests/ArticleQuizGeneratorTest.php::theSameArticleAlwaysYieldsTheSameQuiz

#### Scenario: No correct option is marked before submit

- GIVEN a rendered unanswered quiz
- WHEN its form HTML is read
- THEN no option carries a correct marker and no correct index is present
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::noCorrectOptionIsMarkedBeforeSubmit

#### Scenario: A page renders no quiz

- GIVEN a page subject
- WHEN its page renders
- THEN no quiz section appears
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::aPageRendersNoQuiz

### Requirement: A submitted quiz is evaluated against the article text

A check POST SHALL regenerate the quiz from the article text and score each
submitted choice. The score SHALL equal the count of correct choices, a
missing, non-numeric or out-of-range choice SHALL count as wrong, and the
result SHALL name the correct option per question.

#### Scenario: Every correct choice scores the full count

- GIVEN a quiz of six questions and the correct option for each
- WHEN the check route receives those choices
- THEN the score equals the number of questions
- AND every question is marked correct
- PINS: modules/Questions/tests/ArticleQuizEvaluationTest.php::everyCorrectChoiceScoresTheFullCount

#### Scenario: A missing choice counts as wrong

- GIVEN a quiz and a submission that leaves one question blank
- WHEN the check route receives it
- THEN that question is marked wrong
- AND its correct option is shown
- PINS: modules/Questions/tests/ArticleQuizEvaluationTest.php::aMissingChoiceCountsAsWrong

### Requirement: The check resolves the locale and refuses what has no quiz

The check SHALL resolve the locale the way the article page does, falling back
to the default locale. A draft or unknown article, and an article without the
`test` tag, SHALL answer 404 with no `Location` header. A non-article subject
type SHALL answer 400.

#### Scenario: An article resolved from the default locale is checkable

- GIVEN an article that renders through the default-locale fallback
- WHEN its quiz form posts to the resolved locale
- THEN the check scores the answers instead of answering 404
- PINS: modules/Questions/tests/ArticleQuizEvaluationTest.php::anArticleResolvedFromTheDefaultLocaleIsCheckable

#### Scenario: An article without the tag is refused

- GIVEN an article whose tags do not include `test`
- WHEN the check route receives its slug
- THEN the response is 404
- AND no article text renders
- PINS: modules/Questions/tests/ArticleQuizEvaluationTest.php::anUntaggedArticleIsRefused

#### Scenario: A draft article is refused

- GIVEN an unpublished article slug
- WHEN the check route receives it
- THEN the response is 404
- AND no article text renders
- PINS: modules/Questions/tests/ArticleQuizEvaluationTest.php::aDraftArticleIsRefused

### Requirement: The quiz adds no storage and no new styles

The quiz SHALL be computed from the article text with no table, no stored
generation and no network call, and its markup SHALL emit only the existing
questions block class names.

#### Scenario: The generator needs only the body

- GIVEN an article body string with no database row and no service
- WHEN the generator runs
- THEN it returns the questions without any connection
- PINS: modules/Questions/tests/ArticleQuizGeneratorTest.php::theGeneratorNeedsOnlyTheBody

#### Scenario: The quiz emits only existing questions classes

- GIVEN a rendered quiz
- WHEN every class in its markup is collected
- THEN each class begins with the active prefix and belongs to the questions
  block set
- PINS: modules/Questions/tests/ArticleQuizBlockTest.php::theQuizEmitsOnlyExistingQuestionsClasses
