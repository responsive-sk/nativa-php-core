# forms Specification

## Purpose
A page or an article can name a form in its front matter and have it rendered
at the end of the body. This capability owns that form: its definition per
locale, the admin surface that edits it, the public endpoint that accepts a
submission, and the inbox that reads submissions. It exists so neither `Pages`
nor `Blog` has to learn what a field, a choice or a submission is, and so
`{{form:<slug>}}` is a placeholder with an owner rather than a raw string on a
published page.

## Requirements

### Requirement: A form definition is owned per locale

The system SHALL store each form definition under a unique `(slug, locale)`
pair, with a title, an intro, an optional success message and an ordered field
list. A second definition with the same slug in the same locale SHALL be
refused, and the same slug in another locale SHALL be a separate definition.

#### Scenario: The same slug in two locales

- GIVEN a published form `contact` in `sk_SK`
- WHEN an editor creates `contact` in `en_US`
- THEN both definitions exist and neither overwrites the other
- PINS: modules/Forms/tests/FormsCrudTest.php::theSameSlugExistsOncePerLocale

#### Scenario: A duplicate slug is refused

- GIVEN `contact` already exists in `sk_SK`
- WHEN a create request posts `contact` for `sk_SK`
- THEN the response is 400 with a slug error
- AND no second row is written
- PINS: modules/Forms/tests/FormsCrudTest.php::aDuplicateSlugIsRefused

#### Scenario: A fresh database carries the contact form

- GIVEN the forms database is created
- WHEN the migrator has run
- THEN `contact` exists in `sk_SK` and is published
- AND its field list is a valid schema
- PINS: modules/Forms/tests/FormsSeedTest.php::theDeploymentContactFormIsSeeded

#### Scenario: An edited definition is not overwritten

- GIVEN an editor renamed the seeded `contact` form
- WHEN the migrator runs again
- THEN the edited row is unchanged
- PINS: modules/Forms/tests/FormsSeedTest.php::anEditedDefinitionIsNotOverwritten

### Requirement: The admin surface answers at `/mark/forms`

`GET /mark/forms` SHALL list the definitions for the requested locale, and
`GET|POST /mark/forms/create` and `/mark/forms/{slug}/edit` SHALL round-trip a
definition through the same normalisation used for storage. Every admin
mutation SHALL be audited and SHALL flush the page cache, because the form's
markup is embedded in cached HTML.

#### Scenario: The list is served

- GIVEN the Forms module is installed and the session may manage content
- WHEN `GET /mark/forms` runs
- THEN the response is 200 and names the locale's definitions
- PINS: modules/Forms/tests/FormsCrudTest.php::theIndexIsServed

#### Scenario: Create and edit round-trip

- GIVEN an editor submits a definition with two fields
- WHEN the form is created and then edited to add a third field
- THEN the stored schema carries three fields in the submitted order
- AND the audit log holds one row per mutation
- PINS: modules/Forms/tests/FormsCrudTest.php::aDefinitionRoundTripsThroughCreateAndEdit

#### Scenario: A definition edit flushes cached markup

- GIVEN a published page whose body embeds the form and is in the page cache
- WHEN the definition's title changes
- THEN the cache entry is gone in the same request
- PINS: modules/Forms/tests/FormsCrudTest.php::aDefinitionEditFlushesTheCachedPage

### Requirement: An embedded form renders through the markdown block

`{{form:<slug>}}` SHALL expand to markup whose classes come from the active
theme's prefix, matching the selector set in the theme's `form.css`. A draft,
an unknown slug, a malformed schema or an unsafe placeholder SHALL render
nothing, and no other placeholder syntax SHALL be touched by this block.

#### Scenario: A published form on a page

- GIVEN a published `sk_SK` form `contact` and a published page whose body
  carries `{{form:contact}}`
- WHEN the page renders under the `jednotka` theme
- THEN the body contains `je-form` markup for every field
- AND every emitted class exists in `Frontend/packages/starter/src/form.css`
- PINS: modules/Forms/tests/FormBlockTest.php::aPublishedFormRendersWithTheThemePrefix

#### Scenario: Nothing to render

- GIVEN a draft form, an unknown slug and a schema that cannot be parsed
- WHEN each placeholder is expanded
- THEN every one of them is replaced by an empty string
- AND no `{{form:` remains in the rendered body
- PINS: modules/Forms/tests/FormBlockTest.php::nothingRendersForADraftUnknownOrBrokenForm

#### Scenario: Another block's placeholder is untouched

- GIVEN the body carries `{{page:contact}}` beside `{{form:contact}}`
- WHEN the body is rendered
- THEN `{{page:contact}}` is byte-identical in the output
- PINS: modules/Forms/tests/FormBlockTest.php::anotherPlaceholderIsLeftAlone

#### Scenario: Results are tallied over a bounded window

- GIVEN a choice field with `show_results` and more than 500 submissions
- WHEN the block renders after a success
- THEN each bar is computed from the newest 500 submissions
- AND the total shown is the number that was divided by
- PINS: modules/Forms/tests/FormBlockTest.php::resultBarsCountTheNewestFiveHundredSubmissions

### Requirement: A page names its form in the editor

The page create and edit surface SHALL accept an optional `form` slug, SHALL
store it in front matter only when it matches `^[a-z0-9][a-z0-9_-]{0,79}$`,
SHALL remove the key when the value is empty, and SHALL leave an existing value
untouched when an edit does not submit the field. `Pages` SHALL NOT resolve the
slug against `Forms`: an unknown or unpublished form is the block's decision at
render time, and the field stays a string.

#### Scenario: The slug round-trips through the editor

- GIVEN an editor creates a page and enters `contact` in the form field
- WHEN the page is saved and reopened for editing
- THEN the field holds `contact`
- AND the page's front matter carries `form: contact`
- PINS: modules/Pages/tests/PagesFormFieldTest.php::theSlugRoundTripsThroughTheEditor

#### Scenario: An invalid or empty slug

- GIVEN a page whose front matter carries `form: contact`
- WHEN the edit submits `Contact us!` and then an empty value
- THEN the first save is refused with a field error and keeps `contact`
- AND the second save removes the key from front matter
- PINS: modules/Pages/tests/PagesFormFieldTest.php::anInvalidSlugIsRefusedAndAnEmptyOneRemovesTheKey

#### Scenario: An unrelated edit preserves the field

- GIVEN a page carrying `form: contact`
- WHEN an edit changes only the title and does not submit a form value
- THEN the front matter still carries `form: contact`
- PINS: modules/Pages/tests/PagesFormFieldTest.php::anEditWithoutTheFieldKeepsIt

### Requirement: A submission validates against the stored schema

The public endpoint SHALL accept only the fields the definition declares,
SHALL apply the declared `required`, `email`, `max` and option rules, SHALL
drop keys the schema does not name, and SHALL store the values raw so a second
escape cannot double-encode a reader's text.

#### Scenario: A valid submission is stored

- GIVEN a published form with a required e-mail field
- WHEN the endpoint receives that field with a valid address
- THEN exactly one `new` submission row is written
- AND the payload holds only the declared keys
- PINS: modules/Forms/tests/FormSubmitActionTest.php::aValidSubmissionIsStoredOnce

#### Scenario: Invalid and undeclared values

- GIVEN a published form with a required field and a choice field
- WHEN the request omits the required field, sends an option outside the
  declared list and sends an undeclared key
- THEN the response is a re-render carrying the declared errors
- AND nothing is written
- PINS: modules/Forms/tests/FormSubmitActionTest.php::invalidAndUndeclaredValuesAreRefused

#### Scenario: A required consent box

- GIVEN a published form with a required `checkbox` field
- WHEN the request omits that key
- THEN the field is reported invalid and no row is written
- AND the same request with `1` is accepted
- PINS: modules/Forms/tests/FormSubmitActionTest.php::aRequiredConsentBoxIsEnforced

### Requirement: A submission is throttled and bot-guarded

Every submission SHALL pass the global CSRF stage, SHALL be discarded silently
when the honeypot is filled, and SHALL be denied before any write when the
per-IP per-form window or the per-IP global window is exhausted. A payload
identical to one stored as not spam for the same form and locale within ten
minutes SHALL answer the success redirect and write no row. A refusal SHALL
carry no `Location` header.

#### Scenario: A filled honeypot is discarded

- GIVEN the honeypot field carries a value
- WHEN the endpoint runs
- THEN the response redirects to the return target
- AND no submission row exists
- PINS: modules/Forms/tests/FormSubmitActionTest.php::aFilledHoneypotWritesNothing

#### Scenario: The window is exhausted

- GIVEN five submissions from one address inside the window
- WHEN the sixth arrives
- THEN the response is 429
- AND it carries no `Location` header
- AND no sixth row exists
- PINS: modules/Forms/tests/FormSubmitActionTest.php::theSixthSubmissionIsRefusedWithoutARedirect

#### Scenario: The global window is exhausted across forms

- GIVEN twelve submissions from one address across several forms inside ten minutes
- WHEN the thirteenth arrives on a different form
- THEN the response is 429
- AND no row is written
- PINS: modules/Forms/tests/FormSpamGuardTest.php::theThirteenthSubmissionFromOneAddressIsRefused

#### Scenario: An immediate resubmit writes no second row

- GIVEN a stored, non-spam submission with a complete payload
- WHEN the same payload arrives again within ten minutes
- THEN the response is the success redirect
- AND exactly one row exists for that payload
- PINS: modules/Forms/tests/FormSpamGuardTest.php::anIdenticalPayloadInsideTenMinutesWritesNoSecondRow

#### Scenario: A spam row does not block the real retry

- GIVEN a submission stored as `spam` because it arrived too fast
- WHEN the same reader sends the same payload after the form has been open long enough
- THEN one new row is stored with status `new`
- AND the first row stays `spam`
- PINS: modules/Forms/tests/FormSpamGuardTest.php::aSpamRowDoesNotBlockTheSamePayloadOnTheRealRetry

### Requirement: A submission returns to its embedding subject

On success the endpoint SHALL redirect to the embedding subject with
`form-sent=1` and an anchor for the form. On validation failure it SHALL
re-render that subject with the errors, the invalid field keys and the old
input, provided the return path resolves to published content. A return path
that is not a published page or article under the same site SHALL fall back to
the locale home on success, and SHALL answer 400 with no `Location` header when
there is also nothing to re-render.

#### Scenario: Success lands on the form

- GIVEN a valid submission from a page carrying the form
- WHEN the endpoint finishes
- THEN the redirect carries `form-sent=1#form-<slug>`
- AND the served page paints the confirmation
- PINS: modules/Forms/tests/FormSubmitActionTest.php::successRedirectsToTheEmbeddingForm

#### Scenario: Failure keeps the reader's words

- GIVEN a submission that fails validation
- WHEN the endpoint finishes
- THEN the subject page is re-rendered with the messages
- AND every declared field is marked invalid and carries its old value
- PINS: modules/Forms/tests/FormSubmitActionTest.php::anInvalidSubmissionKeepsTheOldInput

#### Scenario: Failure with nowhere to return

- GIVEN a submission that fails validation and a `form_return` naming a draft
- WHEN the endpoint finishes
- THEN the response is 400
- AND it carries no `Location` header and stores nothing
- PINS: modules/Forms/tests/FormSubmitActionTest.php::anInvalidSubmissionWithoutATargetAnswers400

#### Scenario: A foreign return path

- GIVEN `form_return` names another host, a traversal path or a draft page
- WHEN the endpoint succeeds
- THEN the redirect goes to the locale home
- PINS: modules/Forms/tests/FormSubmitActionTest.php::anUnsafeReturnPathFallsBackToTheLocaleHome

### Requirement: The inbox and the badge track new submissions

`GET /mark/forms/{slug}/submissions` SHALL list a form's submissions newest
first, naming each row's status. Marking one handled SHALL move it out of the
queue, deleting it SHALL remove it, and the nav badge SHALL count `new`
submissions only and SHALL answer 0 when the database is absent.

#### Scenario: Handling clears the queue

- GIVEN two `new` submissions on one form
- WHEN one is marked handled
- THEN the inbox shows one `new` and one `handled`
- AND the badge counts one
- PINS: modules/Forms/tests/FormsBadgeTest.php::handlingOneSubmissionClearsOneFromTheBadge

#### Scenario: Spam stays out of the queue

- GIVEN one `new` and one `spam` submission on one form
- WHEN the badge is asked for a count
- THEN it answers one
- PINS: modules/Forms/tests/FormsBadgeTest.php::spamStaysOutOfTheQueue

#### Scenario: No database yet

- GIVEN the forms database does not exist
- WHEN the badge is asked for a count
- THEN it answers 0 instead of throwing
- PINS: modules/Forms/tests/FormsBadgeTest.php::aMissingDatabaseAnswersZero

### Requirement: A stored submission is offered to installed handlers

After a submission is stored, Forms SHALL offer it to every installed
`FormSubmissionHandler`, in priority order, and SHALL record the outcome on the
row as `pending`, `done`, `failed` or `skipped`. A handler failure SHALL be
logged and SHALL NOT remove the submission or change the success response. A
submission stored before this change keeps no derivation state.

#### Scenario: A handler receives the stored row

- GIVEN a form handler and a valid submission
- WHEN the endpoint stores the submission
- THEN the handler receives the same form and the stored submission
- AND the row's derivation becomes `done`
- PINS: modules/Forms/tests/FormSubmissionHandlerTest.php::aHandlerReceivesTheStoredSubmission

#### Scenario: A throwing handler does not lose the submission

- GIVEN a handler that throws
- WHEN the endpoint finishes
- THEN the response is still the success redirect and the submission is stored
- AND the row's derivation is `failed` with the error recorded
- PINS: modules/Forms/tests/FormSubmissionHandlerTest.php::aThrowingHandlerDoesNotLoseTheSubmission

### Requirement: The submissions inbox renders only answered fields

`GET /mark/forms/{slug}/submissions` SHALL render an answer only when its stored
value is non-empty after trimming. A field the reader skipped SHALL produce no
line, and a label SHALL never be printed without a value.

#### Scenario: A skipped optional field produces no line

- GIVEN a stored submission whose optional field holds an empty string
- WHEN the inbox renders that row
- THEN the answered fields appear with their labels and values
- AND the skipped field's label does not appear
- PINS: modules/Forms/tests/FormsInboxTest.php::theInboxRendersOnlyAnsweredFields

#### Scenario: A checkbox answer is an answer

- GIVEN a stored submission whose checkbox holds `1`
- WHEN the inbox renders that row
- THEN the checkbox label and `1` appear
- PINS: modules/Forms/tests/FormsInboxTest.php::aCheckedAnswerIsStillRendered

### Requirement: The submission mail carries only answered fields

The queued submission mail SHALL carry only answers whose stored value is
non-empty after trimming, and both the organizer and the customer message SHALL
be built from that set.

#### Scenario: An empty answer is absent from the mail

- GIVEN a stored submission with one empty optional answer
- WHEN the submission mail payload is built and the handler runs
- THEN the payload answers hold only the answered fields
- AND neither message body prints the skipped field's label
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::anEmptyAnswerIsNotMailed

#### Scenario: The customer address is still the answer

- GIVEN a submission whose `email` answer is a valid address
- WHEN the mail is delivered
- THEN the customer message goes to that address
- AND it is not dropped by the answer filter
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::theHandlerMailsTheOrganizerAndTheCustomer

### Requirement: A submission without a mail transport names the setting

When a submission has a recipient but the deployment resolves no mail
transport, the handler SHALL fail with a message that names the Mark Settings
mail tab. A configured transport that refuses a message SHALL keep its own
refusal text. A submission with no recipient SHALL not fail.

#### Scenario: A missing transport is named, not blamed on the transport

- GIVEN a deployment whose resolved mail transport is disabled
- WHEN a submission with an organizer address reaches the handler
- THEN the handler throws a message naming `/mark/settings?tab=mail`
- AND no message is handed to a transport
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::aMissingTransportIsNamedInsteadOfTheTransport

#### Scenario: A refused message keeps its refusal text

- GIVEN a configured transport that returns false for one message
- WHEN the handler runs
- THEN the thrown message still says the transport did not accept the message
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::aRefusedTransportStillFails

#### Scenario: Nothing to send is not a failure

- GIVEN a submission with no organizer address and no customer address
- WHEN the handler runs
- THEN it completes without throwing
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::nothingToSendIsNotAFailure

### Requirement: A derived submission queues one mail message

After a submission's handlers succeed, Forms SHALL write one
`form.submission.received` message to the outbox carrying the form title,
locale, answers, a panel link and the reader's address when the form declared a
usable `email` answer. A spam row SHALL queue nothing. Failing to write the
message SHALL be logged and SHALL NOT undo the submission.

#### Scenario: One message per derived submission

- GIVEN a published form and a valid submission whose handlers succeed
- WHEN the endpoint stores the submission
- THEN one outbox message exists with type `form.submission.received`
- AND its payload carries the reader's address and every answer
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::aDerivedSubmissionQueuesOneMessageWithBothRecipients

#### Scenario: Spam queues nothing

- GIVEN a submission that the timing guard stores as spam
- WHEN the endpoint finishes
- THEN the outbox holds no message for it
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::aSpamSubmissionQueuesNothing

### Requirement: The handler mails the organizer and the reader

The handler SHALL send one message to Settings' `admin_email` and one to the
reader's address, in the form's language. An empty organizer address SHALL be
logged and skipped without stopping the reader's mail. A transport refusal SHALL
throw, so the outbox retries the message.

#### Scenario: Both recipients are mailed

- GIVEN a message with a reader address and a configured organizer
- WHEN the handler delivers it
- THEN the organizer receives the answers and the panel link
- AND the reader receives the confirmation with the answers
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::theHandlerMailsTheOrganizerAndTheCustomer

#### Scenario: No organizer address still confirms to the reader

- GIVEN a message with a reader address and an empty organizer address
- WHEN the handler delivers it
- THEN only the reader is mailed
- PINS: modules/Forms/tests/FormSubmissionMailTest.php::aMissingOrganizerDoesNotStopTheCustomerMail

### Requirement: A timing signal stores a suspicious submission as spam

A form SHALL carry a hidden `form_issued` value tied to the reader's session. A
submission with no such value, one that does not match the session, one sent
sooner than two seconds after the form was rendered, or one older than two
hours SHALL be stored with status `spam` and SHALL NOT run any handler.

#### Scenario: A submission that is too fast is kept as spam

- GIVEN a rendered order form whose issue time is one second old
- WHEN a complete submission arrives
- THEN one row is stored with status `spam`
- AND its derivation is `skipped`
- AND no reservation is created
- PINS: modules/Forms/tests/FormSpamGuardTest.php::aSubmissionFasterThanTwoSecondsIsStoredAsSpam

#### Scenario: A missing or tampered issue time is spam

- GIVEN a rendered order form
- WHEN the submission omits `form_issued` or sends a value the session did not hold
- THEN one row is stored with status `spam`
- AND the reader still lands on the success redirect
- PINS: modules/Forms/tests/FormSpamGuardTest.php::aSubmissionWithoutAnIssueTimeIsStoredAsSpam

#### Scenario: A stale tab is spam

- GIVEN a form rendered three hours ago
- WHEN a complete submission arrives
- THEN one row is stored with status `spam`
- AND no handler runs for it
- PINS: modules/Forms/tests/FormSpamGuardTest.php::aFormOlderThanTwoHoursIsStoredAsSpam

### Requirement: Answers that look like random tokens are stored as spam

When every filled `text` and `textarea` answer is one word with no whitespace
and at least one is 12 or more ASCII letters or digits with three case changes
or no vowels, the submission SHALL be stored with status `spam` and derivation
`skipped`, and SHALL NOT run any handler or queue a mail. A sentence beside a
random-looking name SHALL be accepted.

#### Scenario: Random token answers are stored as spam

- GIVEN a rendered contact form
- WHEN the name and message are single mixed-case tokens of 12 or more characters
- THEN one row is stored with status `spam`
- AND no handler runs for it
- PINS: modules/Forms/tests/FormSpamGuardTest.php::randomTokenAnswersAreStoredAsSpam

#### Scenario: A sentence beside a random-looking name is accepted

- GIVEN a rendered contact form
- WHEN the name is a random-looking token and the message is a sentence
- THEN one row is stored with status `new`
- AND its derivation is `done`
- PINS: modules/Forms/tests/FormSpamGuardTest.php::aSentenceBesideARandomLookingNameIsAccepted

### Requirement: An organizer restores a spam submission

The inbox SHALL show a distinct badge for a spam row and SHALL offer restoring
it to `new`. Restoring SHALL run the installed handlers, so a false positive
becomes the order it was.

#### Scenario: Restoring creates the order

- GIVEN a spam submission that carries a date, a place, a name and an e-mail
- WHEN the organizer restores it
- THEN the row is `new`
- AND one reservation exists for it
- PINS: modules/Forms/tests/FormsInboxTest.php::restoreRunsTheHandlersAndASecondPostDoesNothing

### Requirement: A retried derivation does not duplicate an order

`php bin/cms forms:retry` SHALL re-run the installed handlers for rows whose
derivation is `pending` or `failed`, oldest first, bounded by `--limit`. A row
stored before this change SHALL carry no derivation state and SHALL NOT be
retried. Running the command twice SHALL NOT create a second order.

#### Scenario: A failed derivation is completed once

- GIVEN one submission whose derivation is `failed`
- WHEN `forms:retry` runs twice
- THEN exactly one reservation exists for that submission
- AND the row is `done`
- PINS: modules/Forms/tests/FormsRetryCommandTest.php::aFailedRowBecomesDoneAndTheSecondRunTouchesNothing

#### Scenario: An untracked row is left alone

- GIVEN a submission whose derivation is NULL
- WHEN `forms:retry` runs
- THEN no handler receives it
- AND the row is unchanged
- PINS: modules/Forms/tests/FormsRetryCommandTest.php::anUntrackedRowIsNeverSelected
