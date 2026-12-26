<?php

declare(strict_types = 1);

namespace Tests\Export;

use Modules\Core\Infrastructure\Http\Request;
use Modules\Core\Interfaces\HTTP\Attributes\Route;
use Modules\Core\Interfaces\HTTP\Router;
use Modules\Tooling\ModuleCatalog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ExportProfileContractTest — every export profile is one complete answer.
 *
 * The exporter reads a profile from a commit, not from the working tree. That
 * makes a malformed profile a failure late in a publish, after the temporary
 * tree has been assembled. This test reads the same files as data and answers
 * the questions before the exporter runs: does each profile have the keys the
 * exporter reads, does every named module exist with a closed dependency set,
 * does every prune entry still name a path in HEAD, and do two profiles claim
 * the same marker or repository.
 *
 * The test reads `HEAD` for the prune entries, so it is a source-tree test.
 * The exported trees prune `bin/export` and carry no `.git`; there it skips
 * instead of failing on a subject the export deliberately does not ship.
 *
 * @internal
 *
 * @coversNothing
 */
final class ExportProfileContractTest extends TestCase
{
    /** @var list<string> */
    private const array REQUIRED_KEYS = [
        'schema_version',
        'slug',
        'name',
        'repository',
        'source',
        'visibility',
        'marker',
        'default_target',
        'install_modules',
        'migrate_before_tests',
        'minimum_tests',
        'deploy',
        'required_paths',
        'pruned_paths',
    ];

    /** @var list<string> */
    private const array CONTENT_PATHS = [
        'storage/pages',
        'storage/blog',
        'storage/blog-images',
    ];

    /** @var list<string> */
    private const array RUNTIME_STORAGE_DIRS = [
        'data',
        'logs',
        'cache',
        'sessions',
        'uploads',
    ];

    /** @var array<string, string> */
    private const array CONTENT_FAMILY_MODULES = [
        'pages' => 'Pages',
        'blog' => 'Blog',
        'blog-images' => 'Blog',
        'glossary' => 'Glossary',
    ];

    /** @var array<string, string> */
    private const array SEED_DATABASE_MODULES = [
        'config' => 'Settings',
        'forms' => 'Forms',
        'presentations' => 'Presentations',
        'media' => 'Media',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(self::root() . '/bin/export') || !is_dir(self::root() . '/.git')) {
            self::markTestSkipped(
                'The export profiles are source-only: this tree prunes bin/export and has no HEAD to check.',
            );
        }
    }

    #[Test]
    public function everyProfileHasTheShapeTheExporterReads(): void
    {
        $profiles = self::profiles();

        self::assertNotEmpty($profiles, 'bin/export carries no profile.json.');

        foreach ($profiles as $slug => $profile) {
            $data = $profile['data'];
            $where = $profile['path'];

            foreach (self::REQUIRED_KEYS as $key) {
                self::assertArrayHasKey($key, $data, sprintf('%s is missing "%s".', $where, $key));
            }

            self::assertSame(1, $data['schema_version'], sprintf('%s has an unknown schema_version.', $where));
            self::assertSame($slug, $data['slug'], sprintf('%s names a different slug.', $where));
            self::assertNonEmptyString($data, 'name', $where);
            self::assertNonEmptyString($data, 'repository', $where);
            self::assertNonEmptyString($data, 'source', $where);
            self::assertNonEmptyString($data, 'default_target', $where);
            self::assertContains(
                $data['visibility'],
                ['public', 'private'],
                sprintf('%s must be public or private.', $where),
            );
            self::assertIsString($data['marker'], sprintf('%s marker must be a string.', $where));
            self::assertMatchesRegularExpression(
                '/^\.[a-z0-9-]+\.json$/',
                $data['marker'],
                sprintf('%s marker must be a dotfile ending in .json.', $where),
            );
            self::assertIsBool($data['install_modules'], sprintf('%s install_modules must be a boolean.', $where));
            self::assertIsBool(
                $data['migrate_before_tests'],
                sprintf('%s migrate_before_tests must be a boolean.', $where),
            );
            self::assertIsInt($data['minimum_tests'], sprintf('%s minimum_tests must be an integer.', $where));
            self::assertGreaterThan(0, $data['minimum_tests'], sprintf('%s minimum_tests must be positive.', $where));

            self::assertIsArray($data['deploy'], sprintf('%s deploy must be an object.', $where));
            self::assertNonEmptyString($data['deploy'], 'theme', $where . ' deploy');

            if (array_key_exists('themes', $data)) {
                $themes = self::listOfStrings($data['themes'], $where . ' themes');

                foreach ($themes as $theme) {
                    self::assertMatchesRegularExpression(
                        '/^[a-z][a-z0-9]*$/',
                        $theme,
                        sprintf('%s themes must hold lowercase theme names.', $where),
                    );
                }

                self::assertSame(
                    array_values(array_unique($themes)),
                    $themes,
                    sprintf('%s names a theme twice.', $where),
                );
                self::assertContains(
                    $data['deploy']['theme'],
                    $themes,
                    sprintf('%s deploys a theme it does not ship.', $where),
                );
            }

            $requiredPaths = self::listOfStrings($data['required_paths'], $where . ' required_paths');
            self::listOfStrings($data['pruned_paths'], $where . ' pruned_paths');

            if (true === $data['install_modules']) {
                self::assertArrayHasKey('modules', $data, sprintf('%s installs modules but names none.', $where));
                $modules = self::moduleSet($data, $where);
                self::assertNotEmpty($modules, sprintf('%s installs modules but its modules list is empty.', $where));

                foreach (self::CONTENT_PATHS as $contentPath) {
                    self::assertContains(
                        $contentPath,
                        $requiredPaths,
                        sprintf('%s carries a site but does not require %s.', $where, $contentPath),
                    );
                }
            }
        }
    }

    #[Test]
    public function everyListedModuleAndItsClosureAreInTheCatalogue(): void
    {
        $catalogue = self::catalogue();

        foreach (self::profiles() as $slug => $profile) {
            $modules = self::moduleSet($profile['data'], $profile['path']);

            foreach ($modules as $module) {
                self::assertArrayHasKey(
                    $module,
                    $catalogue,
                    sprintf('%s names %s, which is not in modules/catalogue.json.', $slug, $module),
                );
            }

            $allowed = array_fill_keys($modules, true);

            foreach ($modules as $module) {
                $requires = $catalogue[$module]['requires'] ?? null;

                self::assertIsArray($requires, sprintf('Catalogue entry %s has no requires list.', $module));

                foreach ($requires as $dependency) {
                    self::assertArrayHasKey(
                        $dependency,
                        $catalogue,
                        sprintf('%s requires %s, which is not in modules/catalogue.json.', $module, $dependency),
                    );
                    self::assertArrayHasKey(
                        $dependency,
                        $allowed,
                        sprintf('%s requires %s, which %s does not carry.', $module, $dependency, $slug),
                    );
                }
            }
        }
    }

    #[Test]
    public function everyCarriedContentFamilyHasItsModule(): void
    {
        foreach (self::profiles() as $slug => $profile) {
            $data = $profile['data'];

            if (true !== ($data['install_modules'] ?? false)) {
                continue;
            }

            $modules = array_fill_keys(self::moduleSet($data, $profile['path']), true);

            foreach (self::carriedContentFamilies($data, dirname($profile['path']), $slug) as $family) {
                self::assertArrayHasKey(
                    $family,
                    self::CONTENT_FAMILY_MODULES,
                    sprintf(
                        '%s carries storage/%s, which has no module owner in the export contract.',
                        $slug,
                        $family,
                    ),
                );

                $module = self::CONTENT_FAMILY_MODULES[$family];

                self::assertArrayHasKey(
                    $module,
                    $modules,
                    sprintf('%s carries storage/%s, which needs %s in its modules list.', $slug, $family, $module),
                );
            }
        }
    }

    #[Test]
    public function everySeedDatabaseHasItsModule(): void
    {
        foreach (self::profiles() as $slug => $profile) {
            $data = $profile['data'];

            if (true !== ($data['install_modules'] ?? false)) {
                continue;
            }

            $seed = $data['database_seed'] ?? null;

            if (null === $seed) {
                continue;
            }

            self::assertIsString($seed, sprintf('%s database_seed must be a string.', $slug));
            self::assertNotSame('', $seed, sprintf('%s database_seed must not be empty.', $slug));

            $manifestPath = $seed . '/manifest.json';
            self::assertSame(
                0,
                self::headStatus($manifestPath),
                sprintf('%s database_seed names %s, but HEAD has no such path.', $slug, $manifestPath),
            );

            $manifest = json_decode(self::headFile($manifestPath), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($manifest, sprintf('%s database seed manifest is not an object.', $slug));

            $databases = $manifest['databases'] ?? null;
            self::assertIsArray($databases, sprintf('%s database seed names no databases.', $slug));

            $modules = array_fill_keys(self::moduleSet($data, $profile['path']), true);

            foreach ($databases as $database) {
                self::assertIsArray($database, sprintf('%s database seed has an invalid entry.', $slug));

                $name = $database['name'] ?? null;
                self::assertIsString($name, sprintf('%s database seed has an entry without a name.', $slug));
                self::assertNotSame('', $name, sprintf('%s database seed has an entry without a name.', $slug));
                self::assertArrayHasKey(
                    $name,
                    self::SEED_DATABASE_MODULES,
                    sprintf(
                        '%s seeds the %s database, which has no module owner in the export contract.',
                        $slug,
                        $name,
                    ),
                );

                $module = self::SEED_DATABASE_MODULES[$name];

                self::assertArrayHasKey(
                    $module,
                    $modules,
                    sprintf('%s seeds the %s database, which needs %s in its modules list.', $slug, $name, $module),
                );
            }
        }
    }

    #[Test]
    public function everyInternalContentLinkHasItsModule(): void
    {
        $routes = self::catalogueRoutes();

        foreach (self::profiles() as $slug => $profile) {
            $data = $profile['data'];

            if (true !== ($data['install_modules'] ?? false)) {
                continue;
            }

            $modules = array_fill_keys(self::moduleSet($data, $profile['path']), true);
            $seed = $data['content_seed'] ?? null;

            if (null !== $seed) {
                self::assertIsString($seed, sprintf('%s content_seed must be a string.', $slug));
            }

            foreach (self::carriedContentFamilies($data, dirname($profile['path']), $slug) as $family) {
                $directory = 'storage/' . $family;

                if (is_string($seed) && '' !== $seed && 0 === self::headStatus($seed . '/' . $family)) {
                    $directory = $seed . '/' . $family;
                }

                foreach (self::headPaths($directory, false) as $path) {
                    if (!str_ends_with($path, '.md')) {
                        continue;
                    }

                    $content = self::withoutFencedCodeBlocks(self::headFile($path));

                    foreach (self::internalLinks($content) as $link) {
                        $owner = self::routeOwner($routes['router'], $routes['owners'], $link);

                        if (null === $owner) {
                            continue;
                        }

                        self::assertArrayHasKey(
                            $owner,
                            $modules,
                            sprintf(
                                '%s carries %s with link %s, which is a route of %s; %s must be in modules.',
                                $slug,
                                $path,
                                $link,
                                $owner,
                                $owner,
                            ),
                        );
                    }
                }
            }
        }
    }

    #[Test]
    public function aThemeSelectionNamesCatalogueThemes(): void
    {
        $catalogue = self::catalogue();

        foreach (self::profiles() as $slug => $profile) {
            $themes = $profile['data']['themes'] ?? null;

            if (!is_array($themes)) {
                continue;
            }

            foreach ($themes as $theme) {
                if (!is_string($theme)) {
                    continue;
                }

                $module = ucfirst($theme);

                self::assertArrayHasKey(
                    $module,
                    $catalogue,
                    sprintf('%s ships %s, which the catalogue does not carry.', $slug, $theme),
                );
                self::assertStringStartsWith(
                    'modules/Themes/',
                    $catalogue[$module]['source'] ?? '',
                    sprintf('%s ships %s, which is a module and not a theme.', $slug, $module),
                );
            }
        }
    }

    #[Test]
    public function aThemeSelectionAndAPruneListAgree(): void
    {
        // The two used to contradict each other: a profile pruned the package
        // of a theme it kept, and pruned slices the catalogue prune had already
        // removed. A profile names its themes once, and a prune line that
        // removes one of them is the drift this test exists to catch.
        foreach (self::profiles() as $slug => $profile) {
            $themes = $profile['data']['themes'] ?? null;

            if (!is_array($themes) || [] === $themes) {
                continue;
            }

            $entries = self::pruneEntries(dirname($profile['path']));
            $entries = [...$entries, ...(array) ($profile['data']['pruned_paths'] ?? [])];

            foreach ($themes as $theme) {
                if (!is_string($theme)) {
                    continue;
                }

                $module = ucfirst($theme);

                foreach (['modules/Themes/' . $module, 'public/dist/' . $theme, 'public/themes/' . $theme, 'Frontend/packages/' . $theme] as $shipped) {
                    self::assertNotContains(
                        $shipped,
                        $entries,
                        sprintf('%s ships %s and prunes %s; one of the two is wrong.', $slug, $theme, $shipped),
                    );
                }
            }
        }
    }

    #[Test]
    public function everyPruneEntryStillExistsInHead(): void
    {
        foreach (self::profiles() as $slug => $profile) {
            $prune = dirname($profile['path']) . '/prune.txt';

            self::assertFileExists($prune, sprintf('%s has no prune.txt.', $slug));

            foreach (file($prune, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $entry = trim(explode('#', $line, 2)[0]);

                if ('' === $entry) {
                    continue;
                }

                $output = [];
                $status = 0;
                exec(
                    sprintf(
                        'git -C %s cat-file -e %s 2>/dev/null',
                        escapeshellarg(self::root()),
                        escapeshellarg('HEAD:' . $entry),
                    ),
                    $output,
                    $status,
                );

                self::assertSame(
                    0,
                    $status,
                    sprintf('%s prunes %s, but HEAD has no such path.', $slug, $entry),
                );
            }
        }
    }

    #[Test]
    public function aContentSeedCarriesTheThreeContentTrees(): void
    {
        foreach (self::profiles() as $slug => $profile) {
            $seed = $profile['data']['content_seed'] ?? null;

            if (null === $seed) {
                continue;
            }

            self::assertIsString($seed, sprintf('%s content_seed must be a string.', $slug));
            self::assertNotSame('', $seed, sprintf('%s content_seed must not be empty.', $slug));

            foreach (self::CONTENT_PATHS as $contentPath) {
                $path = $seed . '/' . basename($contentPath);

                self::assertSame(
                    0,
                    self::headStatus($path),
                    sprintf('%s content_seed names %s, but HEAD has no such path.', $slug, $path),
                );
            }
        }
    }

    #[Test]
    public function aDatabaseSeedIsAPortableSnapshot(): void
    {
        foreach (self::profiles() as $slug => $profile) {
            $seed = $profile['data']['database_seed'] ?? null;

            if (null === $seed) {
                continue;
            }

            self::assertIsString($seed, sprintf('%s database_seed must be a string.', $slug));
            self::assertNotSame('', $seed, sprintf('%s database_seed must not be empty.', $slug));

            $requiredPaths = $profile['data']['required_paths'] ?? null;
            self::assertIsArray($requiredPaths, sprintf('%s required_paths must be a list.', $slug));
            self::assertContains(
                'config/seed',
                $requiredPaths,
                sprintf('%s carries a database seed but does not require config/seed.', $slug),
            );

            $manifestPath = $seed . '/manifest.json';
            self::assertSame(
                0,
                self::headStatus($manifestPath),
                sprintf('%s database_seed names %s, but HEAD has no such path.', $slug, $manifestPath),
            );

            $manifest = json_decode(
                (string) file_get_contents(self::root() . '/' . $manifestPath),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            self::assertIsArray($manifest, sprintf('%s database seed manifest is not an object.', $slug));
            self::assertSame(1, $manifest['format'] ?? null, sprintf('%s database seed has an unknown format.', $slug));

            $databases = $manifest['databases'] ?? null;
            self::assertIsArray($databases, sprintf('%s database seed names no databases.', $slug));
            self::assertNotEmpty($databases, sprintf('%s database seed names no databases.', $slug));

            foreach ($databases as $database) {
                self::assertIsArray($database, sprintf('%s database seed has an invalid entry.', $slug));

                $file = $database['file'] ?? null;
                $hash = $database['sha256'] ?? null;

                self::assertIsString($file, sprintf('%s database seed has an entry without a file.', $slug));
                self::assertIsString($hash, sprintf('%s database seed has an entry without a hash.', $slug));
                self::assertSame(
                    0,
                    self::headStatus($seed . '/' . $file),
                    sprintf('%s database seed names %s/%s, but HEAD has no such file.', $slug, $seed, $file),
                );
                self::assertSame(
                    $hash,
                    hash_file('sha256', self::root() . '/' . $seed . '/' . $file),
                    sprintf('%s database seed file %s does not match its hash.', $slug, $file),
                );
            }
        }
    }

    #[Test]
    public function noTwoProfilesShareAMarkerOrRepository(): void
    {
        $markers = [];
        $repositories = [];

        foreach (self::profiles() as $slug => $profile) {
            $marker = $profile['data']['marker'];
            $repository = $profile['data']['repository'];

            self::assertIsString($marker);
            self::assertIsString($repository);

            self::assertArrayNotHasKey(
                $marker,
                $markers,
                sprintf('%s and %s share the marker %s.', $slug, $markers[$marker] ?? 'another profile', $marker),
            );
            self::assertArrayNotHasKey(
                $repository,
                $repositories,
                sprintf('%s and %s share the repository %s.', $slug, $repositories[$repository] ?? 'another profile', $repository),
            );

            $markers[$marker] = $slug;
            $repositories[$repository] = $slug;
        }
    }

    /**
     * A profile's prune list, without comments and blank lines.
     *
     * @return list<string>
     */
    private static function pruneEntries(string $directory): array
    {
        $path = $directory . '/prune.txt';

        self::assertFileExists($path, sprintf('%s carries no prune.txt.', $directory));

        $entries = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $entry = trim(explode('#', $line, 2)[0]);

            if ('' !== $entry) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Carried content families the way export-core.sh computes them, from HEAD.
     *
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private static function carriedContentFamilies(array $data, string $directory, string $slug): array
    {
        $families = [];

        foreach (self::headPaths('storage', true) as $path) {
            $family = basename($path);

            if (!in_array($family, self::RUNTIME_STORAGE_DIRS, true)) {
                $families[$family] = true;
            }
        }

        foreach (self::effectivePruneEntries($directory, $data, $slug) as $entry) {
            foreach (array_keys($families) as $family) {
                if ('storage' === $entry || 'storage/' . $family === $entry) {
                    unset($families[$family]);
                }
            }
        }

        $seed = $data['content_seed'] ?? null;

        if (is_string($seed) && '' !== $seed) {
            foreach (self::CONTENT_PATHS as $contentPath) {
                unset($families[basename($contentPath)]);
            }

            foreach (self::headPaths($seed, true) as $path) {
                $families[basename($path)] = true;
            }
        }

        ksort($families);

        return array_keys($families);
    }

    /**
     * The prune file the exporter uses for a profile, with trailing slashes
     * normalized.
     *
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private static function effectivePruneEntries(string $directory, array $data, string $slug): array
    {
        $path = $directory . '/prune.installed.txt';

        if (true !== ($data['install_modules'] ?? false) || !is_file($path)) {
            $path = $directory . '/prune.txt';
        }

        self::assertFileExists($path, sprintf('%s carries no prune list.', $slug));

        $entries = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $entry = trim(explode('#', $line, 2)[0]);

            if ('' !== $entry) {
                $entries[] = rtrim($entry, '/');
            }
        }

        return $entries;
    }

    /**
     * Entries under one directory path in HEAD.
     *
     * @return list<string>
     */
    private static function headPaths(string $path, bool $directoriesOnly): array
    {
        $output = [];
        $status = 0;
        $tree = rtrim($path, '/') . '/';

        exec(
            sprintf(
                'git -C %s ls-tree %s--name-only HEAD -- %s 2>/dev/null',
                escapeshellarg(self::root()),
                $directoriesOnly ? '-d ' : '-r ',
                escapeshellarg($tree),
            ),
            $output,
            $status,
        );

        self::assertSame(0, $status, sprintf('HEAD has no path %s.', $path));

        return array_values(array_filter(array_map('trim', $output), static fn (string $line): bool => '' !== $line));
    }

    /**
     * @return array<string, array{path: string, data: array<string, mixed>}>
     */
    private static function profiles(): array
    {
        $profiles = [];

        foreach (glob(self::root() . '/bin/export/*/profile.json') ?: [] as $path) {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $slug = basename(dirname($path));

            self::assertIsArray($decoded, sprintf('%s is not a JSON object.', $path));

            $profiles[$slug] = ['path' => $path, 'data' => $decoded];
        }

        return $profiles;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private static function moduleSet(array $data, string $where): array
    {
        $modules = $data['modules'] ?? [];

        self::assertIsArray($modules, sprintf('%s modules must be a list.', $where));

        $names = [];

        foreach ($modules as $module) {
            self::assertIsString($module, sprintf('%s modules must hold strings.', $where));
            self::assertNotSame('', $module, sprintf('%s modules must hold non-empty strings.', $where));

            $names[] = $module;
        }

        return $names;
    }

    /**
     * @return array<string, array{source?: string, requires: list<string>}>
     */
    private static function catalogue(): array
    {
        $path = self::root() . '/modules/catalogue.json';
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded, 'modules/catalogue.json is not a JSON object.');
        self::assertArrayHasKey('modules', $decoded, 'modules/catalogue.json has no modules map.');
        self::assertIsArray($decoded['modules'], 'modules/catalogue.json modules must be a map.');

        /** @var array<string, array{source?: string, requires: list<string>}> $modules */
        $modules = $decoded['modules'];

        return $modules;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function assertNonEmptyString(array $data, string $key, string $where): void
    {
        self::assertArrayHasKey($key, $data, sprintf('%s is missing "%s".', $where, $key));
        self::assertIsString($data[$key], sprintf('%s "%s" must be a string.', $where, $key));
        self::assertNotSame('', $data[$key], sprintf('%s "%s" must not be empty.', $where, $key));
    }

    /**
     * @param mixed $list
     *
     * @return list<string>
     */
    private static function listOfStrings(mixed $list, string $where): array
    {
        self::assertIsArray($list, sprintf('%s must be a list.', $where));
        self::assertNotEmpty($list, sprintf('%s must not be empty.', $where));

        $strings = [];

        foreach ($list as $entry) {
            self::assertIsString($entry, sprintf('%s must hold strings.', $where));
            self::assertNotSame('', $entry, sprintf('%s must hold non-empty strings.', $where));

            $strings[] = $entry;
        }

        return $strings;
    }

    /**
     * @return array{router: Router, owners: array<string, string>}
     */
    private static function catalogueRoutes(): array
    {
        $router = new Router([], false, '', false);
        $owners = [];
        $catalog = new ModuleCatalog(self::root() . '/modules', self::root() . '/src/Modules');

        foreach ($catalog->catalogued() as $module) {
            foreach ($catalog->manifest($module)->routes as $route) {
                /** @var class-string $action */
                $action = 'Modules\\' . $module . '\\Action';
                $owners[$action] = $module;
                $router->register(new Route($route['path'], $route['method'], $route['name']), $action);
            }
        }

        return ['router' => $router, 'owners' => $owners];
    }

    /**
     * @param array<string, string> $owners
     */
    private static function routeOwner(Router $router, array $owners, string $path): ?string
    {
        $candidates = [$path];

        if (str_ends_with($path, '.md')) {
            $candidates[] = substr($path, 0, -3);
        }

        if (1 === preg_match('#^/[a-z]{2}(/.*)$#', $path, $match)) {
            $candidates[] = $match[1];
        }

        foreach ($candidates as $candidate) {
            $matched = $router->match(Request::create('GET', $candidate));

            if (null === $matched || ($matched['methodNotAllowed'] ?? false)) {
                continue;
            }

            $action = $matched['action'];

            if (isset($owners[$action])) {
                return $owners[$action];
            }
        }

        return null;
    }

    private static function withoutFencedCodeBlocks(string $content): string
    {
        $lines = preg_split('/\R/', $content);

        if (false === $lines) {
            return $content;
        }

        $kept = [];
        $fence = null;

        foreach ($lines as $line) {
            if (1 === preg_match('/^\s*(`{3,}|~{3,})/', $line, $match)) {
                $mark = $match[1][0];

                if (null === $fence) {
                    $fence = $mark;
                } elseif ($fence === $mark) {
                    $fence = null;
                }

                continue;
            }

            if (null === $fence) {
                $kept[] = $line;
            }
        }

        return implode("\n", $kept);
    }

    /**
     * @return list<string>
     */
    private static function internalLinks(string $content): array
    {
        $destinations = [];

        if (false !== preg_match_all('/\]\(\s*(<[^>]+>|[^\s)]+)/', $content, $matches)) {
            foreach ($matches[1] as $destination) {
                $destinations[] = $destination;
            }
        }

        if (false !== preg_match_all('/href\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $content, $matches)) {
            foreach ($matches[1] as $index => $destination) {
                if ('' === $destination) {
                    $destination = $matches[2][$index] ?? '';
                }

                if ('' !== $destination) {
                    $destinations[] = $destination;
                }
            }
        }

        $paths = [];

        foreach ($destinations as $destination) {
            $destination = trim($destination, '<>');

            if (!str_starts_with($destination, '/') || str_starts_with($destination, '//')) {
                continue;
            }

            $path = parse_url($destination, PHP_URL_PATH);

            if (is_string($path) && '' !== $path) {
                $paths[$path] = true;
            }
        }

        return array_keys($paths);
    }

    private static function headFile(string $path): string
    {
        $output = [];
        $status = 0;

        exec(
            sprintf(
                'git -C %s show %s 2>/dev/null',
                escapeshellarg(self::root()),
                escapeshellarg('HEAD:' . $path),
            ),
            $output,
            $status,
        );

        self::assertSame(0, $status, sprintf('HEAD has no file %s.', $path));

        return implode("\n", $output);
    }

    private static function headStatus(string $path): int
    {
        $output = [];
        $status = 0;

        exec(
            sprintf(
                'git -C %s cat-file -e %s 2>/dev/null',
                escapeshellarg(self::root()),
                escapeshellarg('HEAD:' . $path),
            ),
            $output,
            $status,
        );

        return $status;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
