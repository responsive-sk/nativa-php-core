<?php

declare(strict_types = 1);

namespace Modules\Forms\Tests;

use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Forms\Application\FormsServices;
use Modules\Forms\Application\Services\FormSubmissionHandlerRegistry;
use Modules\Forms\Domain\Contracts\FormSubmissionHandler;
use Modules\Forms\Domain\Entities\Form;
use Modules\Forms\Domain\Entities\FormSubmission;
use Modules\Forms\Domain\Model\FormSchema;
use Modules\Forms\Infrastructure\Persistence\Migrations\FormsDatabaseMigrator;
use Modules\Forms\Interfaces\CLI\Command\FormsRetryCommand;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * FormsRetryCommandTest - the operator side of a derivation that did not finish.
 *
 * The queue is what the command drains, so the cases are about membership:
 * `failed` and `pending` are selected, `done` and NULL are not, and a retry
 * that finishes takes the row out of the next pass.
 */
final class FormsRetryCommandTest extends TestCase
{
    use SqliteDatabase;

    private string $dir;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!is_dir(APP_BASE_PATH . '/src/Modules/Forms')) {
            $this->markTestSkipped('Forms is not installed.');
        }

        $this->dir = sys_get_temp_dir() . '/forms-retry-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0o777, true);

        putenv('DB_FORMS=' . $this->dir . '/forms.db');
        putenv('DB_USERS=' . $this->dir . '/users.db');
        DatabaseConnectionManager::resetInstance();
        FormsServices::reset();

        $output = new class implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };

        (new FormsDatabaseMigrator(DatabaseConnectionManager::instance()->connection('forms')))->run($output);
        DatabaseConnectionManager::instance()->connection('forms')->exec('DELETE FROM forms');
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

        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_file($file) && unlink($file);
        }

        is_dir($this->dir) && rmdir($this->dir);

        $this->restoreDatabaseEnvironment();
    }

    private static function collector(): CliOutput
    {
        return new class implements CliOutput {
            /** @var list<string> */
            public array $lines = [];

            public function writeln(string $message): void
            {
                $this->lines[] = $message;
            }
        };
    }

    private function form(): Form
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

    private function row(Form $form, string $derivation, string $id = ''): FormSubmission
    {
        $submission = FormSubmission::create(
            $form->id,
            $form->slug,
            $form->locale,
            ['name' => 'Eva'],
            '127.0.0.1',
            'hash-' . ($id ?: 'eva'),
            $derivation,
        );

        FormsServices::submissions()->insert($submission);

        return $submission;
    }

    private function handlers(): object
    {
        $seen = new class implements FormSubmissionHandler {
            public int $calls = 0;

            public function handle(Form $form, FormSubmission $submission): void
            {
                ++$this->calls;
            }
        };

        FormsServices::setSubmissionHandlers(FormSubmissionHandlerRegistry::fromHandlers([$seen]));

        return $seen;
    }

    #[Test]
    public function aFailedRowBecomesDoneAndTheSecondRunTouchesNothing(): void
    {
        $form = $this->form();
        $submission = $this->row($form, FormSubmission::DERIVATION_FAILED);
        $seen = $this->handlers();

        $exit = FormsRetryCommand::run(['forms:retry'], self::collector());

        self::assertSame(0, $exit);
        self::assertSame(1, $seen->calls);
        self::assertSame(FormSubmission::DERIVATION_DONE, FormsServices::submissions()->findById($submission->id)?->derivation);

        FormsRetryCommand::run(['forms:retry'], self::collector());

        self::assertSame(1, $seen->calls, 'A done row must not be offered again.');
    }

    #[Test]
    public function anUntrackedRowIsNeverSelected(): void
    {
        $form = $this->form();
        $submission = $this->row($form, FormSubmission::DERIVATION_PENDING);
        $statement = DatabaseConnectionManager::instance()->connection('forms')
            ->prepare('UPDATE form_submissions SET derivation = NULL WHERE id = ?');
        $statement->execute([$submission->id]);

        $seen = $this->handlers();

        FormsRetryCommand::run(['forms:retry'], self::collector());

        self::assertSame(0, $seen->calls);
    }

    #[Test]
    public function aThrowingHandlerLeavesTheRowFailedAndExitsNonZero(): void
    {
        $form = $this->form();
        $submission = $this->row($form, FormSubmission::DERIVATION_PENDING);

        FormsServices::setSubmissionHandlers(FormSubmissionHandlerRegistry::fromHandlers([new class implements FormSubmissionHandler {
            public function handle(Form $form, FormSubmission $submission): void
            {
                throw new \RuntimeException('still broken');
            }
        }]));

        $exit = FormsRetryCommand::run(['forms:retry'], self::collector());

        self::assertSame(1, $exit);
        self::assertSame(FormSubmission::DERIVATION_FAILED, FormsServices::submissions()->findById($submission->id)?->derivation);
    }

    #[Test]
    public function anUnknownOptionIsRefused(): void
    {
        self::assertSame(1, FormsRetryCommand::run(['forms:retry', '--nope'], self::collector()));
    }
}
