<?php

declare(strict_types = 1);

namespace Modules\Forms\Tests;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Forms\Application\FormsServices;
use Modules\Forms\Application\Services\FormSubmissionMailHandler;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Domain\Model\FormSchema;
use Modules\Forms\Infrastructure\Persistence\Migrations\FormsDatabaseMigrator;
use Modules\Forms\Interfaces\HTTP\Actions\FormSubmitAction;
use Modules\Outbox\Domain\Model\OutboxMessage;
use Modules\Outbox\Infrastructure\Persistence\Migrations\OutboxDatabaseMigrator;
use Modules\Outbox\Interfaces\HTTP\OutboxServices;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Users\Domain\Contracts\Mailer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\SqliteDatabase;

/**
 * FormSubmissionMailTest - the mail rides the outbox, after the row exists.
 *
 * The producer is asserted through the outbox database itself: one message for
 * a derived submission, none for a spam row. The handler is driven directly
 * with a recording mailer, so the two recipients and their language are checked
 * without a transport.
 */
final class FormSubmissionMailTest extends TestCase
{
    use SqliteDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Forms')) {
            $this->markTestSkipped('Forms is not installed.');
        }

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Outbox')) {
            $this->markTestSkipped('Outbox is not installed.');
        }

        $this->dir = sys_get_temp_dir() . '/forms-mail-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0o777, true);

        putenv('DB_FORMS=' . $this->dir . '/forms.db');
        putenv('DB_USERS=' . $this->dir . '/users.db');
        putenv('DB_CONFIG=' . $this->dir . '/config.db');
        putenv('DB_OUTBOX=' . $this->dir . '/outbox.db');
        DatabaseConnectionManager::resetInstance();
        FormsServices::reset();
        OutboxServices::reset();

        $output = new class implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };

        (new FormsDatabaseMigrator(DatabaseConnectionManager::instance()->connection('forms')))->run($output);
        DatabaseConnectionManager::instance()->connection('forms')->exec('DELETE FROM forms');
        (new SettingsDatabaseMigrator(new \PDO('sqlite:' . $this->dir . '/config.db')))->run($output);
        (new OutboxDatabaseMigrator(new \PDO('sqlite:' . $this->dir . '/outbox.db')))->run($output);
    }

    protected function tearDown(): void
    {
        $this->restoreDatabaseEnvironment();

        if (!isset($this->dir)) {
            return;
        }

        FormsServices::reset();
        OutboxServices::reset();
        DatabaseConnectionManager::resetInstance();
        putenv('DB_FORMS');
        putenv('DB_USERS');
        putenv('DB_CONFIG');
        putenv('DB_OUTBOX');

        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_file($file) && unlink($file);
        }

        is_dir($this->dir) && rmdir($this->dir);

        $this->restoreDatabaseEnvironment();
    }

    private static function form(): Form
    {
        $form = Form::create(
            'contact',
            'sk_SK',
            'Kontakt',
            '',
            'Ďakujeme',
            FormSchema::fromRows([
                ['key' => 'name', 'label' => 'Meno', 'type' => 'text', 'required' => '', 'max' => '120'],
                ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => '', 'max' => '200'],
                ['key' => 'message', 'label' => 'Správa', 'type' => 'textarea', 'required' => '', 'max' => '1000'],
                ['key' => 'event_date', 'label' => 'Dátum akcie', 'type' => 'text', 'required' => '', 'max' => '40'],
            ]),
            true,
        );

        FormsServices::forms()->insert($form);

        return $form;
    }

    /**
     * @param array<string, string> $body
     */
    private static function submit(array $body, ?int $issued = null): Request
    {
        $issued ??= time() - 5;
        $_SESSION['form_issued']['contact'] = $issued;
        $body['form_issued'] = (string) $issued;

        $request = Request::create('POST', '/forms/contact', [], $body);
        $request->setAttribute('locale', 'sk_SK');
        $request->setRouteParams(['slug' => 'contact']);

        return $request;
    }

    #[Test]
    public function aDerivedSubmissionQueuesOneMessageWithBothRecipients(): void
    {
        self::form();

        (new FormSubmitAction())->handle(self::submit([
            'name'    => 'Eva',
            'email'   => 'eva@example.test',
            'message' => 'Chcem termín v júli.',
        ]));

        $pending = OutboxServices::repository()->findPending(10);

        self::assertCount(1, $pending);
        self::assertSame(FormSubmissionMailHandler::TYPE, $pending[0]->eventType());

        $payload = $pending[0]->payload();

        self::assertSame('eva@example.test', $payload['customer']);
        self::assertSame('Kontakt', $payload['title']);
        self::assertSame(['Meno' => 'Eva', 'E-mail' => 'eva@example.test', 'Správa' => 'Chcem termín v júli.'], $payload['answers']);
    }

    #[Test]
    public function anEmptyAnswerIsNotMailed(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'email' => 'eva@example.test', 'message' => '', 'event_date' => ''],
            '127.0.0.1',
        );

        $payload = FormSubmissionMailHandler::payload($form, $submission);

        self::assertSame(['Meno' => 'Eva', 'E-mail' => 'eva@example.test'], $payload['answers']);

        $mailer = new class implements Mailer {
            /** @var list<string> */
            public array $bodies = [];

            public function send(string $to, string $subject, string $text): bool
            {
                $this->bodies[] = $text;

                return true;
            }
        };

        (new FormSubmissionMailHandler($mailer, 'organizer@example.test'))->handle(OutboxMessage::create(
            FormSubmissionMailHandler::TYPE,
            $payload,
        ));

        self::assertNotSame([], $mailer->bodies);

        foreach ($mailer->bodies as $body) {
            self::assertStringNotContainsString('Správa', $body);
            self::assertStringNotContainsString('Dátum akcie', $body);
        }
    }

    #[Test]
    public function aMissingTransportIsNamedInsteadOfTheTransport(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'email' => 'eva@example.test'],
            '127.0.0.1',
        );

        $mailer = new class implements Mailer {
            public int $sends = 0;

            public function send(string $to, string $subject, string $text): bool
            {
                ++$this->sends;

                return true;
            }
        };

        $handler = new FormSubmissionMailHandler($mailer, 'organizer@example.test', '', false);

        try {
            $handler->handle(OutboxMessage::create(
                FormSubmissionMailHandler::TYPE,
                FormSubmissionMailHandler::payload($form, $submission),
            ));
            self::fail('A missing transport must throw.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('/mark/settings?tab=mail', $exception->getMessage());
        }

        self::assertSame(0, $mailer->sends);
    }

    #[Test]
    public function aRefusedTransportStillFails(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva'],
            '127.0.0.1',
        );

        $mailer = new class implements Mailer {
            public function send(string $to, string $subject, string $text): bool
            {
                return false;
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the organizer mail was not accepted by the transport');

        (new FormSubmissionMailHandler($mailer, 'organizer@example.test'))->handle(OutboxMessage::create(
            FormSubmissionMailHandler::TYPE,
            FormSubmissionMailHandler::payload($form, $submission),
        ));
    }

    #[Test]
    public function nothingToSendIsNotAFailure(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva'],
            '127.0.0.1',
        );

        $mailer = new class implements Mailer {
            public int $sends = 0;

            public function send(string $to, string $subject, string $text): bool
            {
                ++$this->sends;

                return true;
            }
        };

        (new FormSubmissionMailHandler($mailer, '', '', false))->handle(OutboxMessage::create(
            FormSubmissionMailHandler::TYPE,
            FormSubmissionMailHandler::payload($form, $submission),
        ));

        self::assertSame(0, $mailer->sends);
    }

    #[Test]
    public function aSpamSubmissionQueuesNothing(): void
    {
        self::form();

        (new FormSubmitAction())->handle(self::submit([
            'name'  => 'Eva',
            'email' => 'eva@example.test',
        ], time()));

        self::assertSame([], OutboxServices::repository()->findPending(10));
    }

    #[Test]
    public function theHandlerMailsTheOrganizerAndTheCustomer(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'email' => 'eva@example.test'],
            '127.0.0.1',
        );

        $mailer = new class implements Mailer {
            /** @var list<array{string, string, string}> */
            public array $sent = [];

            public function send(string $to, string $subject, string $text): bool
            {
                $this->sent[] = [$to, $subject, $text];

                return true;
            }
        };

        $handler = new FormSubmissionMailHandler($mailer, 'organizer@example.test', 'https://ohniva.test');
        $handler->handle(OutboxMessage::create(
            FormSubmissionMailHandler::TYPE,
            FormSubmissionMailHandler::payload($form, $submission, 'https://ohniva.test'),
        ));

        self::assertCount(2, $mailer->sent);
        self::assertSame('organizer@example.test', $mailer->sent[0][0]);
        self::assertStringContainsString('Nová odpoveď: Kontakt', $mailer->sent[0][1]);
        self::assertStringContainsString('https://ohniva.test/mark/forms/contact/submissions', $mailer->sent[0][2]);
        self::assertSame('eva@example.test', $mailer->sent[1][0]);
        self::assertStringContainsString('Potvrdenie: Kontakt', $mailer->sent[1][1]);
        self::assertStringContainsString('Meno: Eva', $mailer->sent[1][2]);
    }

    #[Test]
    public function aMissingOrganizerDoesNotStopTheCustomerMail(): void
    {
        $form = self::form();
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'email' => 'eva@example.test'],
            '127.0.0.1',
        );

        $mailer = new class implements Mailer {
            /** @var list<string> */
            public array $to = [];

            public function send(string $to, string $subject, string $text): bool
            {
                $this->to[] = $to;

                return true;
            }
        };

        (new FormSubmissionMailHandler($mailer, ''))->handle(OutboxMessage::create(
            FormSubmissionMailHandler::TYPE,
            FormSubmissionMailHandler::payload($form, $submission),
        ));

        self::assertSame(['eva@example.test'], $mailer->to);
    }
}
