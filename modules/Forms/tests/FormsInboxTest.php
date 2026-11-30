<?php

declare(strict_types = 1);

namespace Modules\Forms\Tests;

use Modules\Audit\Infrastructure\Persistence\Migrations\AuditDatabaseMigrator;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Kernel\Contracts\RouterInterface;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Forms\Application\FormsServices;
use Modules\Outbox\Infrastructure\Persistence\Migrations\OutboxDatabaseMigrator;
use Modules\Forms\Application\Services\FormSubmissionHandlerRegistry;
use Modules\Forms\Domain\Contracts\FormSubmissionHandler;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Domain\Model\FormSchema;
use Modules\Forms\Infrastructure\Persistence\Migrations\FormsDatabaseMigrator;
use Modules\Forms\Interfaces\HTTP\Actions\SubmissionRestoreAction;
use Modules\Forms\Interfaces\HTTP\Actions\SubmissionsIndexAction;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * FormsInboxTest - the spam row and the one action that brings it back.
 *
 * Restoring is an organizer's correction of the timing verdict, so it has to
 * do what a first submission does: flip the row to `new`, run the handlers,
 * and record what they did. A second POST must not run them again.
 */
final class FormsInboxTest extends TestCase
{
    use SqliteDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Forms')) {
            $this->markTestSkipped('Forms is not installed.');
        }

        $this->dir = sys_get_temp_dir() . '/forms-inbox-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0o777, true);

        putenv('DB_FORMS=' . $this->dir . '/forms.db');
        putenv('DB_USERS=' . $this->dir . '/users.db');
        putenv('DB_CONFIG=' . $this->dir . '/config.db');
        putenv('DB_OUTBOX=' . $this->dir . '/outbox.db');
        putenv('DB_AUDIT=' . $this->dir . '/audit.db');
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
        (new AuditDatabaseMigrator(new \PDO('sqlite:' . $this->dir . '/audit.db')))->run($output);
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
        putenv('DB_AUDIT');

        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_file($file) && unlink($file);
        }

        is_dir($this->dir) && rmdir($this->dir);

        $this->restoreDatabaseEnvironment();
    }

    private static function router(): RouterInterface
    {
        return new class implements RouterInterface {
            public function match(Request $request): ?array
            {
                return null;
            }

            public function url(string $name, array $params = []): string
            {
                return match ($name) {
                    'mark.forms' => '/mark/forms',
                    'mark.forms.edit' => '/mark/forms/' . ($params['slug'] ?? '') . '/edit',
                    'mark.forms.submissions' => '/mark/forms/' . ($params['slug'] ?? '') . '/submissions',
                    'mark.forms.submissions.handled' => '/mark/forms/' . ($params['slug'] ?? '') . '/submissions/' . ($params['id'] ?? '') . '/handled',
                    'mark.forms.submissions.restore' => '/mark/forms/' . ($params['slug'] ?? '') . '/submissions/' . ($params['id'] ?? '') . '/restore',
                    'mark.forms.submissions.delete' => '/mark/forms/' . ($params['slug'] ?? '') . '/submissions/' . ($params['id'] ?? '') . '/delete',
                    // The layout asks for names this test does not model; a
                    // placeholder is enough, and throwing would make the
                    // layout the subject of the test.
                    default => '/mark',
                };
            }
        };
    }

    private static function form(): Form
    {
        $form = Form::create(
            'contact',
            'sk_SK',
            'Contact',
            '',
            'Thank you',
            FormSchema::fromRows([
                ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => '', 'max' => '120'],
            ]),
            true,
        );

        FormsServices::forms()->insert($form);

        return $form;
    }

    private static function optionalForm(): Form
    {
        $form = Form::create(
            'booking',
            'sk_SK',
            'Booking',
            '',
            'Thank you',
            FormSchema::fromRows([
                ['key' => 'name', 'label' => 'Meno', 'type' => 'text', 'required' => '', 'max' => '120'],
                ['key' => 'event_date', 'label' => 'Dátum akcie', 'type' => 'text', 'required' => '', 'max' => '40'],
                ['key' => 'consent', 'label' => 'Súhlas', 'type' => 'checkbox', 'required' => '', 'max' => ''],
            ]),
            true,
        );

        FormsServices::forms()->insert($form);

        return $form;
    }

    private function spamRow(Form $form): FormSubmission
    {
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva'],
            '127.0.0.1',
            'hash-eva',
            FormSubmission::DERIVATION_SKIPPED,
            FormSubmission::STATUS_SPAM,
        );

        FormsServices::submissions()->insert($submission);

        return $submission;
    }

    /**
     * @return array{0: SubmissionRestoreAction, 1: object}
     */
    private static function handlers(): array
    {
        $seen = new class implements FormSubmissionHandler {
            public int $calls = 0;

            public function handle(Form $form, FormSubmission $submission): void
            {
                ++$this->calls;
            }
        };

        FormsServices::setSubmissionHandlers(FormSubmissionHandlerRegistry::fromHandlers([$seen]));

        return [new SubmissionRestoreAction(self::router()), $seen];
    }

    #[Test]
    public function theInboxRendersOnlyAnsweredFields(): void
    {
        $form = self::optionalForm();
        FormsServices::submissions()->insert(FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'event_date' => '', 'consent' => ''],
            '127.0.0.1',
        ));

        $request = Request::create('GET', '/mark/forms/booking/submissions', ['locale' => 'sk']);
        $request->setRouteParams(['slug' => 'booking']);

        $content = (new SubmissionsIndexAction(self::router()))->handle($request)->getContent();

        self::assertStringContainsString('Meno', $content);
        self::assertStringContainsString('Eva', $content);
        self::assertStringNotContainsString('Dátum akcie', $content);
        self::assertStringNotContainsString('Súhlas', $content);
    }

    #[Test]
    public function aCheckedAnswerIsStillRendered(): void
    {
        $form = self::optionalForm();
        FormsServices::submissions()->insert(FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva', 'event_date' => '2027-01-15', 'consent' => '1'],
            '127.0.0.1',
        ));

        $request = Request::create('GET', '/mark/forms/booking/submissions', ['locale' => 'sk']);
        $request->setRouteParams(['slug' => 'booking']);

        $content = (new SubmissionsIndexAction(self::router()))->handle($request)->getContent();

        self::assertStringContainsString('Súhlas', $content);
        self::assertStringContainsString(': 1</div>', $content);
        self::assertStringContainsString('Dátum akcie', $content);
        self::assertStringContainsString('2027-01-15', $content);
    }

    #[Test]
    public function theInboxShowsTheSpamBadgeAndARestoreAction(): void
    {
        $form = self::form();
        $submission = $this->spamRow($form);

        $request = Request::create('GET', '/mark/forms/contact/submissions', ['locale' => 'sk']);
        $request->setRouteParams(['slug' => 'contact']);

        $content = (new SubmissionsIndexAction(self::router()))->handle($request)->getContent();

        self::assertStringContainsString('m-badge-error', $content);
        self::assertStringContainsString('Restore', $content);
        self::assertStringContainsString('/submissions/' . $submission->id . '/restore', $content);
    }

    #[Test]
    public function restoreRunsTheHandlersAndASecondPostDoesNothing(): void
    {
        $form = self::form();
        $submission = $this->spamRow($form);
        [$action, $seen] = self::handlers();

        $request = Request::create('POST', '/mark/forms/contact/submissions/' . $submission->id . '/restore');
        $request->setRouteParams(['slug' => 'contact', 'id' => $submission->id]);

        $response = $action->handle($request);

        self::assertSame(302, $response->getStatusCode());

        $restored = FormsServices::submissions()->findById($submission->id);

        self::assertSame(FormSubmission::STATUS_NEW, $restored?->status);
        self::assertSame(FormSubmission::DERIVATION_DONE, $restored?->derivation);
        self::assertSame(1, $seen->calls);

        $action->handle($request);

        self::assertSame(1, $seen->calls, 'A second restore must not run the handlers again.');
    }
}
