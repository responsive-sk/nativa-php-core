<?php

declare(strict_types = 1);

namespace Modules\Setup\Tests;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\HTTP\Middleware\CsrfMiddleware;
use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\PdoConnection;
use Modules\Security\Domain\PasswordPolicy;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Setup\Application\Services\SetupEngine;
use Modules\Setup\Application\Services\SetupIdentity;
use Modules\Setup\Application\Services\SetupState;
use Modules\Setup\Interfaces\HTTP\Actions\SetupAction;
use Modules\Users\Application\Services\OperatorAccountProvisioner;
use Modules\Users\Infrastructure\Persistence\Migrations\UsersDatabaseMigrator;
use PDO;

/**
 * SetupTestTree — a temp tree with the two schemas the wizard writes into.
 *
 * Every case needs the same thing: a base path that is not the repository
 * (`storage/config/database.json` and `storage/data/setup.lock` are written
 * relative to it), a migrated `users` database, a migrated `config` database,
 * and a session token. Building that once here keeps each test about the
 * behaviour it names.
 *
 * `Modules\Setup` autoloads from `src/Modules/` only, so the module guard is
 * the module contract: a checkout with the catalogue and nothing installed
 * skips rather than fails.
 */
trait SetupTestTree
{
    private string $tmpDir = '';

    private PDO $users;

    private PDO $config;

    private string $token = '';

    protected function setUpTree(): void
    {
        foreach (['Setup', 'Users', 'Settings', 'Database'] as $module) {
            if (!is_dir(APP_BASE_PATH . '/src/Modules/' . $module)) {
                $this->markTestSkipped($module . ' is not installed — its classes autoload from src/Modules/ only.');
            }
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-setup-tree-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir . '/storage/data', 0o775, true);
        mkdir($this->tmpDir . '/storage/config', 0o775, true);

        $this->users = new PDO('sqlite:' . $this->tmpDir . '/storage/data/users.db');
        $this->users->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        (new UsersDatabaseMigrator($this->users))->run($this->quiet());

        $this->config = new PDO('sqlite:' . $this->tmpDir . '/storage/data/config.db');
        $this->config->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        (new SettingsDatabaseMigrator($this->config))->run($this->quiet());

        $_SESSION = [];
        $this->token = CsrfMiddleware::token();
    }

    protected function tearDownTree(): void
    {
        if ('' === $this->tmpDir || !is_dir($this->tmpDir)) {
            return;
        }

        foreach (['/storage/data', '/storage/config', '/storage'] as $dir) {
            foreach (glob($this->tmpDir . $dir . '/*') ?: [] as $file) {
                is_dir($file) ? @rmdir($file) : @unlink($file);
            }

            @rmdir($this->tmpDir . $dir);
        }

        @rmdir($this->tmpDir);
    }

    protected function action(): SetupAction
    {
        return new SetupAction(
            state: new SetupState(new PdoConnection($this->users, 'users'), $this->tmpDir),
            engine: new SetupEngine($this->tmpDir, static fn (): int => 0),
            identity: new SetupIdentity(new PdoConnection($this->config, 'config')),
            provisioner: new OperatorAccountProvisioner(new PdoConnection($this->users, 'users')),
            // The schemas are migrated in setUpTree, and the real migrator
            // would open the repository's databases instead of these.
            migrate: static function (): void {},
            basePath: $this->tmpDir,
        );
    }

    /**
     * A valid account submission, with the password kept at the policy's floor.
     *
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    protected function accountBody(array $overrides = []): array
    {
        return array_replace([
            '_token'           => $this->token,
            'site_name'        => 'Example site',
            'site_description' => 'A site built by the wizard.',
            'timezone'         => 'Europe/Bratislava',
            'locale'           => 'sk_SK',
            'admin_email'      => 'admin@example.test',
            'mail_from'        => 'no-reply@example.test',
            'name'             => 'Admin',
            'email'            => 'admin@example.test',
            'password'         => str_repeat('a', PasswordPolicy::MIN_LENGTH),
        ], $overrides);
    }

    protected function engineBody(array $overrides = []): array
    {
        return array_replace([
            '_token' => $this->token,
            'engine' => Driver::Sqlite->value,
            'dsn'    => '',
            'prefix' => 'wizard',
        ], $overrides);
    }

    protected function chooseSqlite(): void
    {
        $_SESSION['setup_engine'] = Driver::Sqlite->value;
    }

    protected function request(string $method, string $path, array $body = []): Request
    {
        return Request::create($method, $path, body: $body);
    }

    protected function lockPath(): string
    {
        return $this->tmpDir . '/storage/data/setup.lock';
    }

    protected function configPath(): string
    {
        return $this->tmpDir . '/storage/config/database.json';
    }

    protected function userCount(): int
    {
        return (int) $this->users->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    private function quiet(): CliOutput
    {
        return new class () implements CliOutput {
            public function writeln(string $message): void
            {
            }
        };
    }
}
