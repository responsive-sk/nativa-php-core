<?php

declare(strict_types = 1);

namespace Modules\Forms\Tests;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Forms\Application\FormsServices;
use Modules\Outbox\Infrastructure\Persistence\Migrations\OutboxDatabaseMigrator;
use Modules\Forms\Application\Services\FormSubmissionHandlerRegistry;
use Modules\Forms\Domain\Contracts\FormSubmissionHandler;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Domain\Model\FormSchema;
use Modules\Forms\Infrastructure\Persistence\Migrations\FormsDatabaseMigrator;
use Modules\Forms\Interfaces\HTTP\Actions\FormSubmitAction;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * FormSpamGuardTest - what the guard stores, and what it refuses to store.
 *
 * The timing verdict is deliberately softer than a drop: a spam row is kept so
 * an organizer can restore it, and no handler runs for it, so no reservation is
 * created. The duplicate rule then has to skip those rows, or a reader whose
 * first attempt was flagged could never send the same words again.
 */
final class FormSpamGuardTest extends TestCase
{
    use SqliteDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Forms')) {
            $this->markTestSkipped('Forms is not installed.');
        }

        $this->dir = sys_get_temp_dir() . '/forms-spam-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0o777, true);

        putenv('DB_FORMS=' . $this->dir . '/forms.db');
        putenv('DB_USERS=' . $this->dir . '/users.db');
        putenv('DB_CONFIG=' . $this->dir . '/config.db');
        putenv('DB_OUTBOX=' . $this->dir . '/outbox.db');
        DatabaseConnectionManager::resetInstance();
        FormsServices::reset();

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

    private static function form(string $slug = 'contact'): Form
    {
        $form = Form::create(
            $slug,
            'sk_SK',
            'Contact',
            '',
            'Thank you',
            FormSchema::fromRows([
                ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => '', 'max' => '120'],
                ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => '', 'max' => '200'],
                ['key' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => '', 'max' => '1000'],
            ]),
            true,
        );

        FormsServices::forms()->insert($form);

        return $form;
    }

    /**
     * @param array<string, string> $body
     */
    private static function submit(array $body, string $slug = 'contact'): Request
    {
        $request = Request::create('POST', '/forms/' . $slug, [], $body);
        $request->setAttribute('locale', 'sk_SK');
        $request->setRouteParams(['slug' => $slug]);

        return $request;
    }

    /**
     * A submission whose issue time the session cannot vouch for.
     *
     * @param array<string, string> $body
     */
    private static function submitWithoutIssue(array $body): Request
    {
        unset($_SESSION['form_issued']);

        return self::submit($body);
    }

    #[Test]
    public function aSubmissionWithoutAnIssueTimeIsStoredAsSpam(): void
    {
        $seen = new class implements FormSubmissionHandler {
            public int $calls = 0;

            public function handle(Form $form, FormSubmission $submission): void
            {
                ++$this->calls;
            }
        };

        FormsServices::setSubmissionHandlers(FormSubmissionHandlerRegistry::fromHandlers([$seen]));

        $form = self::form();
        $response = (new FormSubmitAction())->handle(self::submitWithoutIssue(['name' => 'Eva']));

        self::assertSame(302, $response->getStatusCode());

        $submissions = FormsServices::submissions()->listForForm($form->id);
        self::assertCount(1, $submissions);
        self::assertSame(FormSubmission::STATUS_SPAM, $submissions[0]->status);
        self::assertSame(FormSubmission::DERIVATION_SKIPPED, $submissions[0]->derivation);
        self::assertSame(0, $seen->calls, 'A spam row must not reach a handler.');
    }

    #[Test]
    public function aSubmissionFasterThanTwoSecondsIsStoredAsSpam(): void
    {
        $form = self::form();
        $issued = time();
        $_SESSION['form_issued']['contact'] = $issued;

        (new FormSubmitAction())->handle(self::submit(['name' => 'Eva', 'form_issued' => (string) $issued]));

        $submissions = FormsServices::submissions()->listForForm($form->id);

        self::assertCount(1, $submissions);
        self::assertSame(FormSubmission::STATUS_SPAM, $submissions[0]->status);
    }

    #[Test]
    public function aFormOlderThanTwoHoursIsStoredAsSpam(): void
    {
        $form = self::form();
        $issued = time() - 7300;
        $_SESSION['form_issued']['contact'] = $issued;

        (new FormSubmitAction())->handle(self::submit(['name' => 'Eva', 'form_issued' => (string) $issued]));

        $submissions = FormsServices::submissions()->listForForm($form->id);

        self::assertCount(1, $submissions);
        self::assertSame(FormSubmission::STATUS_SPAM, $submissions[0]->status);
    }

    #[Test]
    public function aSpamRowDoesNotBlockTheSamePayloadOnTheRealRetry(): void
    {
        $form = self::form();

        (new FormSubmitAction())->handle(self::submitWithoutIssue(['name' => 'Eva', 'email' => 'eva@example.test']));

        $issued = time() - 5;
        $_SESSION['form_issued']['contact'] = $issued;

        (new FormSubmitAction())->handle(self::submit([
            'name'  => 'Eva',
            'email' => 'eva@example.test',
            'form_issued' => (string) $issued,
        ]));

        $submissions = FormsServices::submissions()->listForForm($form->id);

        self::assertCount(2, $submissions);
        self::assertSame(FormSubmission::STATUS_SPAM, $submissions[1]->status);
        self::assertSame(FormSubmission::STATUS_NEW, $submissions[0]->status);
        self::assertSame(FormSubmission::DERIVATION_DONE, $submissions[0]->derivation);
    }

    #[Test]
    public function randomTokenAnswersAreStoredAsSpam(): void
    {
        $seen = new class implements FormSubmissionHandler {
            public int $calls = 0;

            public function handle(Form $form, FormSubmission $submission): void
            {
                ++$this->calls;
            }
        };

        FormsServices::setSubmissionHandlers(FormSubmissionHandlerRegistry::fromHandlers([$seen]));

        $form = self::form();
        $issued = time() - 5;
        $_SESSION['form_issued']['contact'] = $issued;

        $response = (new FormSubmitAction())->handle(self::submit([
            'name' => 'fYwsWsQqhjnXmnhcRcvDTR',
            'email' => 'patrickdreier@yahoo.com',
            'message' => 'tgsTJEPHQEDAmAcoG',
            'form_issued' => (string) $issued,
        ]));

        self::assertSame(302, $response->getStatusCode());

        $submissions = FormsServices::submissions()->listForForm($form->id);

        self::assertCount(1, $submissions);
        self::assertSame(FormSubmission::STATUS_SPAM, $submissions[0]->status);
        self::assertSame(FormSubmission::DERIVATION_SKIPPED, $submissions[0]->derivation);
        self::assertSame(0, $seen->calls, 'A random-token row must not reach a handler.');
    }

    #[Test]
    public function aSentenceBesideARandomLookingNameIsAccepted(): void
    {
        $form = self::form();
        $issued = time() - 5;
        $_SESSION['form_issued']['contact'] = $issued;

        (new FormSubmitAction())->handle(self::submit([
            'name' => 'fYwsWsQqhjnXmnhcRcvDTR',
            'email' => 'eva@example.test',
            'message' => 'Dobrý deň, prosím o cenovú ponuku.',
            'form_issued' => (string) $issued,
        ]));

        $submissions = FormsServices::submissions()->listForForm($form->id);

        self::assertCount(1, $submissions);
        self::assertSame(FormSubmission::STATUS_NEW, $submissions[0]->status);
        self::assertSame(FormSubmission::DERIVATION_DONE, $submissions[0]->derivation);
    }

    #[Test]
    public function anIdenticalPayloadInsideTenMinutesWritesNoSecondRow(): void
    {
        $form = self::form();
        $issued = time() - 5;
        $_SESSION['form_issued']['contact'] = $issued;

        $body = ['name' => 'Eva', 'email' => 'eva@example.test', 'form_issued' => (string) $issued];

        (new FormSubmitAction())->handle(self::submit($body));
        $response = (new FormSubmitAction())->handle(self::submit($body));

        self::assertSame(302, $response->getStatusCode());
        self::assertCount(1, FormsServices::submissions()->listForForm($form->id));
    }

    #[Test]
    public function theThirteenthSubmissionFromOneAddressIsRefused(): void
    {
        $slug = 'contact';

        // Three separate definitions, four attempts each: the per-form window
        // (5 per 300 s) stays clear, so the refusal can only be the global one.
        foreach (['contact', 'order', 'quote'] as $slug) {
            self::form($slug);

            for ($i = 0; $i < 4; ++$i) {
                $issued = time() - 5;
                $_SESSION['form_issued'][$slug] = $issued;

                $response = (new FormSubmitAction())->handle(self::submit([
                    'name' => $slug . '-' . $i,
                    'form_issued' => (string) $issued,
                ], $slug));

                self::assertSame(302, $response->getStatusCode());
            }
        }

        $issued = time() - 5;
        $_SESSION['form_issued'][$slug] = $issued;
        $response = (new FormSubmitAction())->handle(self::submit([
            'name' => 'thirteenth',
            'form_issued' => (string) $issued,
        ], $slug));

        self::assertSame(429, $response->getStatusCode());
        self::assertNull($response->getHeader('Location'));

        $form = FormsServices::forms()->findBySlug($slug, 'sk_SK');
        self::assertNotNull($form);
        self::assertCount(4, FormsServices::submissions()->listForForm($form->id));
    }
}
