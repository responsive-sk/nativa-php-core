<?php

declare(strict_types = 1);

namespace Modules\Setup\Tests;

// The fixture is a trait beside these cases, and a module's tests are loaded
// file by file rather than through the autoloader, so it is required here.
require_once __DIR__ . '/SetupTestTree.php';

use Modules\Database\Infrastructure\Persistence\Driver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SetupCloseTest — a successful run closes the tree, and the lock says so.
 *
 * The lock is asserted key by key, not by "the file exists": it records when
 * the tree was claimed and which engine answered, and an address, a password
 * or a hash in it would be a credential outliving the form that asked for it.
 */
final class SetupCloseTest extends TestCase
{
    use SetupTestTree;

    protected function setUp(): void
    {
        $this->setUpTree();
    }

    protected function tearDown(): void
    {
        $this->tearDownTree();
    }

    #[Test]
    public function aSuccessfulRunClosesTheWizard(): void
    {
        $this->chooseSqlite();

        $response = $this->action()->account($this->request('POST', '/setup/account', $this->accountBody()));

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/login', $response->getHeader('Location'));
        self::assertSame(1, $this->userCount());

        self::assertFileExists($this->lockPath());
        $lock = json_decode((string) file_get_contents($this->lockPath()), true);

        self::assertIsArray($lock);
        self::assertSame(['created_at', 'engine'], array_keys($lock));
        self::assertSame(Driver::Sqlite->value, $lock['engine']);
        self::assertIsString($lock['created_at']);

        self::assertSame(
            404,
            $this->action()->handle($this->request('GET', '/setup'))->getStatusCode(),
            'a claimed tree never advertises the wizard again.',
        );
    }
}
