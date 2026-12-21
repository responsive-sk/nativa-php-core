<?php

declare(strict_types = 1);

namespace Modules\Users\Tests;

use Modules\Core\Infrastructure\Env;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Users\Application\Services\AuthService;
use Modules\Users\Infrastructure\Persistence\Migrations\UsersDatabaseMigrator;
use Modules\Users\Infrastructure\Persistence\Statement;
use Modules\Users\Interfaces\HTTP\Actions\Auth\LoginAction;
use Modules\Users\Interfaces\HTTP\Actions\Auth\LogoutAction;
use Modules\Users\Interfaces\HTTP\AuthServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * RememberCookieTest — the remember-me cookie rides on the Response.
 *
 * Boot 118 closed the gap Boot 113 left open: the session cookie moved onto
 * the Response, while the remember-me cookie still called `setcookie()` from
 * AuthService. The service now returns a cookie descriptor and the HTTP
 * action attaches it, so the response carries both cookies in one place.
 *
 * Like every module test it drives the INSTALLED slice and skips when the
 * module (or Security) is absent.
 */
final class RememberCookieTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir = '';

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        parent::setUp();

        foreach (['Users', 'Security'] as $module) {
            if (!is_dir(APP_BASE_PATH . '/src/Modules/' . $module)) {
                $this->markTestSkipped($module . ' is not installed.');
            }
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-remember-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_USERS=' . $this->tmpDir . '/users.db');
        // A missing outbox path drops the auth security event without failing
        // the login, the same arrangement UsersAuthProviderTest uses.
        putenv('DB_OUTBOX=' . $this->tmpDir . '/no-such-dir/outbox.db');
        DatabaseConnectionManager::resetInstance();
        AuthServices::reset();

        (new UsersDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/users.db')))->run($this->quietOutput());

        $_SESSION = [];
        unset($_COOKIE[AuthService::REMEMBER_COOKIE]);
    }

    protected function tearDown(): void
    {
        $this->restoreDatabaseEnvironment();

        if ('' === $this->tmpDir) {
            parent::tearDown();

            return;
        }

        if (is_dir($this->tmpDir)) {
            putenv('DB_USERS');
            putenv('DB_OUTBOX');
            DatabaseConnectionManager::resetInstance();
            AuthServices::reset();

            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->tmpDir);
        }

        $_SESSION = [];
        unset($_COOKIE[AuthService::REMEMBER_COOKIE]);

        parent::tearDown();

        $this->restoreDatabaseEnvironment();
    }

    #[Test]
    public function aRememberedLoginAttachesTheCookieToTheResponse(): void
    {
        // A fixture password: the test asserts that this exact value logs in.
        // @mago-expect lint:no-literal-password
        $password = 'correct-horse-battery';
        $userId = $this->insertUser('remember@example.test', $password);

        $response = (new LoginAction())->submit(Request::create('POST', '/login', [], [
            'email'    => 'remember@example.test',
            'password' => $password,
            'remember' => 'on',
        ]));

        self::assertSame(302, $response->getStatusCode());

        $cookie = $response->getCookie(AuthService::REMEMBER_COOKIE);
        self::assertNotNull($cookie, 'the remember-me cookie must ride on the response');
        self::assertSame(AuthService::REMEMBER_COOKIE, $cookie['name']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $cookie['value']);

        $options = $cookie['options'];
        self::assertSame('/', $options['path'] ?? null);
        self::assertTrue($options['httponly'] ?? false);
        self::assertSame(Env::isHttps(), $options['secure'] ?? null);
        self::assertGreaterThan(time() + 2_500_000, $options['expires'] ?? 0, 'the remember cookie lives 30 days');
        self::assertLessThanOrEqual(time() + 2_600_000, $options['expires'] ?? 0);

        $stmt = Statement::prepare(
            DatabaseConnectionManager::instance()->connect('users'),
            'SELECT COUNT(*) FROM remember_tokens WHERE user_id = :uid AND token_hash = :hash',
        );
        $stmt->execute([
            ':uid'  => $userId,
            ':hash' => hash('sha256', $cookie['value']),
        ]);

        self::assertSame(1, (int) $stmt->fetchColumn(), 'the database stores only the hash of the cookie token');
    }

    #[Test]
    public function aLoginWithoutRememberSetsNoRememberCookie(): void
    {
        // A fixture password: the test asserts that this exact value logs in.
        // @mago-expect lint:no-literal-password
        $password = 'correct-horse-battery';
        $this->insertUser('plain@example.test', $password);

        $response = (new LoginAction())->submit(Request::create('POST', '/login', [], [
            'email'    => 'plain@example.test',
            'password' => $password,
        ]));

        self::assertSame(302, $response->getStatusCode());
        self::assertNull($response->getCookie(AuthService::REMEMBER_COOKIE));

        $stmt = Statement::prepare(DatabaseConnectionManager::instance()->connect('users'), 'SELECT COUNT(*) FROM remember_tokens');
        $stmt->execute();

        self::assertSame(0, (int) $stmt->fetchColumn());
    }

    #[Test]
    public function aLogoutClearsTheCookieOnTheResponseAndDeletesItsRow(): void
    {
        $userId = $this->insertUser('leaving@example.test', 'not-checked-in-this-test');
        $token = bin2hex(random_bytes(32));

        $stmt = Statement::prepare(
            DatabaseConnectionManager::instance()->connect('users'),
            'INSERT INTO remember_tokens (id, user_id, token_hash, expires_at, created_at) VALUES (:id, :uid, :hash, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
        );
        $stmt->execute([
            ':id'   => bin2hex(random_bytes(16)),
            ':uid'  => $userId,
            ':hash' => hash('sha256', $token),
        ]);
        $_COOKIE[AuthService::REMEMBER_COOKIE] = $token;

        $response = (new LogoutAction())->handle(Request::create('POST', '/logout'));

        self::assertSame(302, $response->getStatusCode());

        $cookie = $response->getCookie(AuthService::REMEMBER_COOKIE);
        self::assertNotNull($cookie, 'logout must clear the remember-me cookie on the response');
        self::assertSame('', $cookie['value']);
        self::assertLessThan(time(), $cookie['options']['expires'] ?? 0);
        self::assertSame('/', $cookie['options']['path'] ?? null);
        self::assertTrue($cookie['options']['httponly'] ?? false);

        $stmt = Statement::prepare(DatabaseConnectionManager::instance()->connect('users'), 'SELECT COUNT(*) FROM remember_tokens');
        $stmt->execute();

        self::assertSame(0, (int) $stmt->fetchColumn(), 'the stored token is deleted with the cookie');
    }

    private function insertUser(string $email, #[\SensitiveParameter] string $password): string
    {
        $id = bin2hex(random_bytes(16));

        $stmt = Statement::prepare(
            DatabaseConnectionManager::instance()->connect('users'),
            'INSERT INTO users (id, name, email, password, is_active) VALUES (:id, :name, :email, :password, 1)',
        );
        $stmt->execute([
            ':id'       => $id,
            ':name'     => 'Remember Test',
            ':email'    => $email,
            ':password' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        return $id;
    }

    private function quietOutput(): CliOutput
    {
        return new class implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };
    }
}
