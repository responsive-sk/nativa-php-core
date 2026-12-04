<?php

declare(strict_types = 1);

namespace Modules\Docs\Tests;

use Modules\Core\Application\Services\ShellContextProviderRegistry;
use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\CLI\CliOutput;
use Modules\Core\Interfaces\HTTP\Actions\RobotsAction;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\FrontendLayout;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Database\Infrastructure\Persistence\DatabaseConnectionManager;
use Modules\Docs\Interfaces\HTTP\Actions\LlmsTxtAction;
use Modules\Settings\Infrastructure\Persistence\Migrations\SettingsDatabaseMigrator;
use Modules\Settings\Infrastructure\Persistence\Repositories\SettingsRepository;
use Modules\Settings\Interfaces\HTTP\SettingsServices;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\SqliteDatabase;

/**
 * LlmsTxtActionTest — llms.txt must not advertise a route the tree does not have,
 * and must name the deployment rather than the kernel.
 *
 * Docs is a module. A kernel-only export carries no Docs slice, so `/docs` is a
 * 404 there; a link in llms.txt would teach a language model to fetch it. The
 * action asks the router instead of assuming the module is present.
 *
 * The identity half is the other lesson: the H1 used to be the literal
 * `Nativa PHP Core`, which on the responsive.sk artifact told a model that the
 * site WAS the framework. The file opens with the stored site name and its
 * description now, with the kernel's label as the floor when nothing is stored.
 *
 * @internal
 *
 * @coversNothing
 */
final class LlmsTxtActionTest extends TestCase
{
    use SqliteDatabase;

    private string $tmpDir = '';

    private SettingsRepository $settings;

    protected function setUp(): void
    {
        $this->pinSqliteDatabase();

        if (!class_exists(LlmsTxtAction::class)) {
            $this->markTestSkipped('Docs is not installed — llms.txt is a Docs surface.');
        }

        if (!class_exists(SettingsServices::class)) {
            $this->markTestSkipped('Settings is not installed — no row names the site.');
        }

        $this->tmpDir = sys_get_temp_dir() . '/nativa-llms-txt-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0o775, true);

        putenv('DB_CONFIG=' . $this->tmpDir . '/config.db');
        DatabaseConnectionManager::resetInstance();
        ShellContextProviderRegistry::reset();
        SettingsServices::reset();

        $migrator = new SettingsDatabaseMigrator(new \PDO('sqlite:' . $this->tmpDir . '/config.db'));
        $migrator->run($this->quietOutput());

        $this->settings = new SettingsRepository(DatabaseConnectionManager::instance()->connect('config'));
    }

    protected function tearDown(): void
    {
        if (is_dir(APP_BASE_PATH . '/src/Modules/Docs')) {
            ShellContextProviderRegistry::reset();

            putenv('DB_CONFIG');
            DatabaseConnectionManager::resetInstance();
            SettingsServices::reset();

            foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->tmpDir);
        }

        $this->restoreDatabaseEnvironment();

        parent::tearDown();
    }

    #[Test]
    public function aTreeWithoutTheDocsRouteDoesNotAdvertiseIt(): void
    {
        $body = self::render(new Router([], false));

        self::assertStringNotContainsString(
            '/docs',
            $body,
            'llms.txt advertised /docs in a tree with no Docs module — the link is a 404.',
        );
        self::assertStringContainsString('/sitemap.xml', $body, 'The fixed surfaces left the document.');
    }

    #[Test]
    public function aTreeWithTheDocsRouteAdvertisesIt(): void
    {
        $router = new Router([], false);
        $router->register(new Route(path: '/docs', method: 'GET', name: 'docs-index'), \stdClass::class);

        $body = self::render($router);

        self::assertStringContainsString(
            '/docs',
            $body,
            'The Docs route is installed, so llms.txt must point a model at it.',
        );
    }

    #[Test]
    public function robotsOmitsLlmsWhenTheDocsModuleIsNotInstalled(): void
    {
        $body = (new RobotsAction(new Router([], false)))
            ->handle(Request::create('GET', '/robots.txt'))
            ->getContent();

        self::assertStringNotContainsString(
            'Allow: /llms.txt',
            $body,
            'robots.txt advertised /llms.txt while the route was absent.',
        );
        self::assertStringContainsString('Allow: /sitemap.xml', $body, 'The fixed surfaces left robots.txt.');
    }

    #[Test]
    public function robotsAdvertisesLlmsWhenTheDocsModuleIsInstalled(): void
    {
        $router = new Router([], false);
        $router->register(new Route(path: '/llms.txt', method: 'GET', name: 'llms-txt'), \stdClass::class);

        $body = (new RobotsAction($router))
            ->handle(Request::create('GET', '/robots.txt'))
            ->getContent();

        self::assertStringContainsString('Allow: /llms.txt', $body);
    }

    /**
     * The document opens with the site the reader is on, not with the
     * framework that serves it: measured on the responsive.sk artifact, both
     * lines named the kernel while every page beside it named the studio.
     */
    #[Test]
    public function theDocumentNamesTheConfiguredSite(): void
    {
        $this->storeIdentity('responsive.sk', 'Weby a webové aplikácie na mieru.');

        $lines = explode("\n", self::render(new Router([], false)));

        self::assertSame('# responsive.sk', $lines[0], 'The H1 is not the stored site name.');
        self::assertSame(
            'Weby a webové aplikácie na mieru.',
            $lines[2] ?? '',
            'The stored site description did not follow the title.',
        );
        self::assertStringNotContainsString(
            '# ' . FrontendLayout::DEFAULT_SITE_NAME,
            implode("\n", $lines),
            'The kernel label is still the document header on a named deployment.',
        );
    }

    /**
     * Nativa PHP is the platform, so it is named once and the deployment is
     * not asked to be it. The line matters to a model deciding what the
     * origin sells: the framework is not the business.
     */
    #[Test]
    public function thePlatformIsNamedAsTheFrameworkTheSiteRunsOn(): void
    {
        $this->storeIdentity('responsive.sk', 'Weby a webové aplikácie na mieru.');

        self::assertStringContainsString(
            'The site runs on Nativa PHP',
            self::render(new Router([], false)),
            'llms.txt no longer says what the site runs on, so a model reads a name with no engine.',
        );
    }

    /**
     * A tree whose Settings module answered nothing still serves a document:
     * the kernel's label is the floor, and the description paragraph is
     * dropped rather than filled with the kernel's architecture prose.
     */
    #[Test]
    public function aTreeWithoutAStoredNameFallsBackToTheKernelLabel(): void
    {
        $this->settings->delete('site_name');
        $this->settings->delete('site_description');
        ShellContextProviderRegistry::reset();
        SettingsServices::reset();

        $body = self::render(new Router([], false));

        self::assertStringStartsWith(
            '# ' . FrontendLayout::DEFAULT_SITE_NAME . "\n",
            $body,
            'The fallback header is not the kernel label, so a nameless tree serves a blank H1.',
        );
        self::assertStringContainsString('## Sections', $body, 'The body lost its sections.');
    }

    /**
     * The identity rows are free text, and a newline in one would open a
     * section of its own inside a file a model parses by line.
     */
    #[Test]
    public function aStoredValueCannotOpenASection(): void
    {
        $this->storeIdentity("responsive.sk\n\n## Sponsored", "Weby na mieru\n## Links");

        $body = self::render(new Router([], false));

        self::assertSame(
            '# responsive.sk ## Sponsored',
            explode("\n", $body)[0],
            'A stored newline in the site name started a new block.',
        );
        self::assertSame(
            'Weby na mieru ## Links',
            explode("\n", $body)[2] ?? '',
            'A stored newline in the description started a new block.',
        );
    }

    private function storeIdentity(string $name, string $description): void
    {
        $this->settings->set('site_name', $name, 'general', false);
        $this->settings->set('site_description', $description, 'general', false);
        ShellContextProviderRegistry::reset();
        SettingsServices::reset();
    }

    private static function render(Router $router): string
    {
        $response = (new LlmsTxtAction($router))->handle(Request::create('GET', '/llms.txt'));

        return $response->getContent();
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
