# Mail delivery > one configuration

Every message this tree sends asks the same question first: how does a message
leave here? The answer is stored in Mark Settings > Mail and resolved by
`Modules\Settings\Application\Mail\MailConfiguration`. Events, Mark
notifications and password reset all read that one answer through
`Modules\Users\Infrastructure\Mail\MailerFactory`.

The panel offers four transports:

| stored value | what happens |
|---|---|
| `auto` | the tree's default: the dev log in development, then HTTP, then sendmail |
| `sendmail` | a local MTA receives the message through its binary |
| `http` | the message is POSTed as JSON to an endpoint |
| `disabled` | nothing is delivered |

`auto` uses the development log in a development-named environment. Outside
those, it resolves in the order a deployment can satisfy: HTTP when
`MAIL_API_URL` and `MAIL_FROM` are both set, sendmail when only `MAIL_FROM` is,
and no transport when the sender is empty. Sendmail is the fallback on purpose:
a server with a local MTA is the ordinary shape and needs no relay endpoint, so
mail works on a fresh deployment without a transport being chosen anywhere. An
explicit stored choice wins over `auto`.

## Precedence, and why it is one class

For every value the order is:

1. a non-empty stored setting;
2. its `MAIL_*` environment fallback;
3. the built-in default.

`MailConfiguration::fromStored()` takes the stored array and never opens a
database connection. `MailerFactory::configuration()` reads the settings once,
catches a settings outage and falls back to the environment, so a missing table
cannot turn a mail send into a 500. The class owns the five settings keys, the
four environment names, the default sendmail path and the development
whitelist; callers import them instead of spelling them again.

## Build profiles and the seeded keys

`php bin/nativa migrate` seeds the five settings keys before an operator opens the
Mail tab: `mail_transport` (`auto`), `mail_from`, `mail_sendmail_path`,
`mail_api_url` and `mail_api_key` (empty). `settings:profile` accepts a key only
when the seed already has it, so those five rows are what lets a build profile
name a transport.

An export profile may set `admin_email`, `mail_transport`, `mail_from`,
`mail_sendmail_path` and `mail_api_url` in its `deploy` object. `mail_api_key`
is refused: a profile is committed to the exported repository, and a credential
belongs in Mark Settings after the build. The ohniva-show profile
(`bin/export/ohniva-show/profile.json`) starts a fresh site with sendmail,
`no-reply@ohniva-show.sk` as the sender and `kaukliar@kaukliar.sk` as the
organizer. It leaves `mail_sendmail_path` out on purpose, so the built-in
default keeps its only owner.

The `MAIL_*` variables in `.env.example` remain a fallback only: a stored value
wins, and the panel is the operator's screen.

## A submission with no transport

`FormSubmissionMailHandler` throws before sending when a submission has a
recipient but the resolved transport is `disabled`:
`no mail transport is configured; set one at /mark/settings?tab=mail`. The
outbox row stays `failed`, because the message really was not delivered, and
`php bin/nativa outbox:process` (or `php bin/nativa forms:retry`) retries it after the
operator saves a transport. A configured transport that refuses a message keeps
its own text, and a submission with no organizer and no customer address
completes without an error.

## Sendmail

`SendmailMailer` starts the configured binary with `proc_open` and an argument
array: the binary, `-t`, `-i`, `-f` and the sender. The message body goes to
standard input. There is no shell string, so a sender or subject cannot become
a command. A missing sender, a relative path, a non-executable path or a body
that contains a bare carriage return is refused before the process starts.

The default path is `/usr/sbin/sendmail`. The panel validates the value as an
absolute path to an executable file before it is stored.

### What the server has to provide

The binary is the door; the MTA behind it does the delivery. A host that
delivers through sendmail needs:

- an MTA installed and running, with a queue of its own. `postfix` in
  local-only mode is the common shape, and its package installs the binary the
  default path already names, so that row can stay unset;
- the PHP user allowed to execute that binary. The panel checks the path, not
  the policy around it: a container without `sendmail`, or an AppArmor rule
  that refuses the fork, shows up as this transport failing, not as a bad
  setting;
- a sender domain the MTA is allowed to send for. `SendmailMailer` passes the
  sender as the envelope (`-f`), so the receiving side judges that address and
  not only the `From:` header, and a domain the server does not own is bounced
  or refused.

Exit zero is the local MTA accepting the message, not a human inbox receiving
it. A later bounce goes to the envelope sender, so the sender mailbox should
exist for a domain that expects bounces; a `noreply@` address with no mailbox
collects them nowhere this application can read.

Whether a delivered message is read as bulk mail is decided in DNS, not here:
publish SPF for the sending host and sign with DKIM at the MTA, with a DMARC
policy over both. The application logs only its own hand-off, so the MTA's log
(`/var/log/mail.log` on a Debian host) is where a refusal after acceptance is
diagnosed. The Mail tab's test form is the first check, because it sends
through the stored transport and names it.

## HTTP

`HttpMailer` POSTs a JSON body with `from`, `to`, `subject` and `text` to the
configured endpoint. The API key is optional for a same-host relay and travels
as `Authorization: Bearer <key>`. A half configured HTTP transport is reported
by name in the server error log; it is not guessed at.

The stored API key is write-only in the panel: the field renders empty, a blank
field keeps the current key, and the separate checkbox removes it.

## Test mail

The Mail tab carries a test form with a recipient field, defaulting to the
operator email. It sends one message through the saved transport, not through
the unsaved values above it. A disabled, unconfigured or misconfigured
transport answers with the reason, and the page names the active transport on
success. The test is audited as `settings.mail.test`, so a delivery check
leaves a record. An unconfigured transport is also named above the form, before
the test is pressed.

The sendmail process is stopped after 10 seconds. A local MTA that hangs on
DNS or on an unreachable relay must not hang the panel request, and the test
then reports a failure instead of waiting without an answer.

## Password reset

Reset links need `APP_URL`, because the link must not be built from a Host
header a caller can forge. Without it the reset mailer is the null
implementation and the reason is logged. With it, the link and subject come
from `PasswordResetMessage`, so the action and the mail agree on the path.

## Tests

| behaviour | test |
|---|---|
| precedence, auto and the development whitelist | `modules/Users/tests/MailConfigurationTest.php` |
| sendmail arguments and refusals | `modules/Users/tests/SendmailMailerTest.php` |
| the factory chooses from the stored transport | `modules/Users/tests/MailerTest.php` |
| reset mail through the shared configuration | `modules/Users/tests/PasswordResetMailerTest.php` |
| the Mail tab renders and saves | `modules/Cardboard/tests/MailSettingsCardTest.php` and `MailSettingsSaveTest.php` |
| the test message uses the saved transport | `modules/Cardboard/tests/MailSettingsSaveTest.php` |
