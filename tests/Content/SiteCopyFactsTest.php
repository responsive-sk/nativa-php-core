<?php

declare(strict_types = 1);

namespace Tests\Content;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SiteCopyFactsTest: the web copy is measured against the tree, not trusted.
 *
 * `docs/press/our-site.sk.md` is marketing prose, and marketing prose rots
 * silently: a theme is added, a pin moves, a line number shifts by one import,
 * and the page keeps saying the old sentence with full confidence. So the copy
 * carries `path:line` citations, and this test does the two things a reader
 * cannot:
 *
 * - every citation resolves, sits inside its file, and the cited lines still
 *   hold the token the sentence is about. A range that drifted away from its
 *   token is red, which is the difference between "measured" and "quoted once".
 * - every number the copy states is read back off its owner here: the theme
 *   list from `modules/Themes/`, the pins from `toolchain.json`, the PHP floor
 *   from `composer.json`, the runtime dependencies from the theme packages.
 *
 * A claim about the future is allowed only where the copy says so, so a plan
 * word (`plán`) must ride on the same line as a framework it has not shipped.
 *
 * @internal
 *
 * @coversNothing
 */
final class SiteCopyFactsTest extends TestCase
{
    /**
     * A file the copy cites, and the tokens its cited lines must still carry.
     *
     * The union of every range cited for a file is searched, so the copy may
     * cite `ci.yml:1079` and `ci.yml:1141-1149` separately and the anchors
     * still resolve. Adding a path here is how the copy is held to measuring
     * it; dropping one means the sentence lost its measurement.
     *
     * A method, not a constant: `NameOwnershipContractTest` counts const
     * declarations, and a fixture table is not a name the tree has to own.
     *
     * @return array<string, list<string>>
     */
    private static function anchors(): array
    {
        return [
            '.github/workflows/ci.yml' => [
                'test ! -d vendor',
                'PHP_VERSION: "8.5"',
                'check /sitemap.xml 200',
                'check /docs        404',
                'check /mark        404',
            ],
            'composer.json' => [
                '"require": {',
                '"php": "^8.5.12"',
                'ext-pdo_sqlite',
            ],
            'src/Modules/Auth/Application/Services/AuthProviderRegistry.php' => [
                'Absence is an answer.',
            ],
            'src/Modules/Database/Infrastructure/Persistence/Driver.php' => [
                'enum Driver: string',
                "case MariaDb = 'mariadb';",
            ],
            'src/http.php' => [
                'class_exists(SecurityRateLimiter::class)',
            ],
            'tests/Architecture/KernelCouplingTest.php' => [
                'COUPLING_LEDGER = []',
                'UNRESOLVED_EDGES_BASELINE = 0',
            ],
            'tests/Modules/ModuleLifecycleTest.php' => [
                'Round trip must leave a byte-identical tree.',
            ],
        ];
    }

    #[Test]
    public function everyCitationPointsAtTheLineItNames(): void
    {
        $citations = self::citations(self::copy());

        self::assertGreaterThanOrEqual(
            8,
            \count($citations),
            'The copy cites almost nothing, so nothing below is measured.',
        );

        $problems = [];
        /** @var array<string, list<string>> $ranges */
        $ranges = [];

        foreach ($citations as [$path, $start, $end]) {
            $absolute = APP_BASE_PATH . '/' . self::citationSource($path);
            $lines = is_file($absolute) ? file($absolute) : false;

            if (false === $lines) {
                $problems[] = $path . ' is cited but does not exist';
                continue;
            }

            $total = \count($lines);

            if ($start < 1 || $end < $start || $end > $total) {
                $problems[] = sprintf('%s:%d-%d is outside a file of %d lines', $path, $start, $end, $total);
                continue;
            }

            $ranges[$path][] = implode('', \array_slice($lines, $start - 1, $end - $start + 1));
        }

        self::assertSame([], $problems, "The copy cites lines that are not there:\n" . implode("\n", $problems));

        foreach (self::anchors() as $path => $tokens) {
            $text = implode("\n", $ranges[$path] ?? []);

            self::assertNotSame(
                '',
                $text,
                $path . ' carries a fact the copy states, and the copy cites no line of it.',
            );

            foreach ($tokens as $token) {
                self::assertStringContainsString(
                    $token,
                    $text,
                    sprintf(
                        '%s is cited but its lines no longer hold "%s" — the sentence drifted off its measurement.',
                        $path,
                        $token,
                    ),
                );
            }
        }
    }

    /**
     * The file a citation measures.
     *
     * A citation of an installed slice is a citation of catalogue text: the
     * installed copy is written by `module:add` and absent on a kernel-only
     * checkout, where the copy press still has to be checkable. The catalogue
     * is the owner, so it answers for a path that is not installed. Kernel
     * slices and every other path resolve as written.
     */
    private static function citationSource(string $path): string
    {
        if (is_file(APP_BASE_PATH . '/' . $path)) {
            return $path;
        }

        if (1 === preg_match('#^src/Modules/([^/]+)/(.+)$#', $path, $match)) {
            $catalogue = 'modules/' . $match[1] . '/' . $match[2];

            if (is_file(APP_BASE_PATH . '/' . $catalogue)) {
                return $catalogue;
            }
        }

        return $path;
    }

    #[Test]
    public function theCopyNamesTheThemesTheTreeCarries(): void
    {
        $copy = self::copy();
        $directories = glob(APP_BASE_PATH . '/modules/Themes/*', GLOB_ONLYDIR);
        $names = [];

        foreach (false === $directories ? [] : $directories as $directory) {
            $names[] = basename($directory);
        }

        sort($names);

        self::assertGreaterThan(5, \count($names), 'The theme catalogue read as empty, so this check asserts nothing.');

        foreach ($names as $name) {
            self::assertStringContainsString(
                $name,
                $copy,
                sprintf('Theme %s is in modules/Themes/ and the copy does not name it.', $name),
            );
        }

        self::assertStringContainsString(
            \count($names) . ' tém',
            $copy,
            sprintf('The copy states a theme count that is not %d, the number modules/Themes/ holds.', \count($names)),
        );
    }

    #[Test]
    public function theCopyStatesThePinsTheRegistryOwns(): void
    {
        $copy = self::copy();
        $pins = self::pins();

        // The copy's tool section names the two quality gates the tree ships,
        // and only those: `clickhouse` is the smoke's optional server, not a
        // gate a reader of that section would install. A third gate tool means
        // a third line in `toolchain.json` and a third assertion here.
        foreach (['mago', 'lekalo'] as $name) {
            self::assertArrayHasKey($name, $pins, 'toolchain.json no longer pins ' . $name . '.');

            self::assertStringContainsString(
                $name . ' ' . $pins[$name],
                $copy,
                sprintf('The copy does not state the pinned %s version (%s) the way toolchain.json spells it.', $name, $pins[$name]),
            );
        }
    }

    #[Test]
    public function theCopyStatesThePhpFloorComposerOwns(): void
    {
        $copy = self::copy();
        $require = self::requireSection();

        $floor = $require['php'] ?? null;

        self::assertIsString($floor, 'composer.json no longer requires php.');

        self::assertStringContainsString(
            'PHP ' . ltrim($floor, '^') . '+',
            $copy,
            'The copy states a PHP floor that is not the one composer.json requires.',
        );

        foreach (array_keys($require) as $package) {
            self::assertMatchesRegularExpression(
                '/^(php|ext-[a-z0-9_]+)$/',
                $package,
                $package . ' is a runtime dependency in composer.json; the kernel-only claim ends where a package begins.',
            );
        }
    }

    #[Test]
    public function theCopyNamesEveryRuntimeDependencyTheThemePackagesDeclare(): void
    {
        $copy = self::copy();

        // `dependencies` only: the copy's claim is about what a reader's
        // browser downloads. Build tooling in `devDependencies` is named where
        // the sentence talks about the build, and listing it exhaustively would
        // make the page a lockfile with prose around it.
        foreach (self::themePackages() as $package => $manifest) {
            $declared = $manifest['dependencies'] ?? [];

            self::assertIsArray($declared, $package . ' carries a dependencies key that is not an object.');

            foreach (array_keys($declared) as $dependency) {
                self::assertStringContainsString(
                    (string) $dependency,
                    $copy,
                    sprintf('%s pulls %s at runtime and the copy does not say so.', $package, (string) $dependency),
                );
            }
        }
    }

    /**
     * A framework in the copy is either shipped by a named theme or marked as a
     * plan, never both. The two directions are one rule because the interesting
     * defect is the same in both: a reader cannot tell which of the two
     * sentences about Svelte is true.
     */
    #[Test]
    public function aFrameworkIsEitherShippedByANamedThemeOrPlanned(): void
    {
        $copy = self::copy();
        $shipped = self::frameworkPackages();

        foreach (['Svelte', 'React', 'Vue'] as $framework) {
            $packages = $shipped[strtolower($framework)] ?? [];

            foreach (explode("\n", $copy) as $number => $line) {
                if (!str_contains($line, $framework)) {
                    continue;
                }

                $planned = str_contains($line, 'plán');

                if ([] === $packages) {
                    self::assertTrue(
                        $planned || str_contains($line, 'nie je') || str_contains($line, 'nepoužívajú'),
                        sprintf(
                            '%s appears on line %d with neither "plán" nor an absence, and no theme package declares it.',
                            $framework,
                            $number + 1,
                        ),
                    );

                    continue;
                }

                self::assertFalse(
                    $planned,
                    sprintf(
                        '%s is called a plan on line %d, and Frontend/packages/%s already declares it: one of the two sentences is false.',
                        $framework,
                        $number + 1,
                        implode(', ', $packages),
                    ),
                );

                $named = array_filter(
                    $packages,
                    static fn (string $package): bool => str_contains(strtolower($copy), $package),
                );

                self::assertSame(
                    [],
                    array_values(array_diff($packages, array_values($named))),
                    sprintf('%s is shipped by a theme the copy does not name.', $framework),
                );
            }
        }
    }

    /**
     * Framework name → the packages that declare it, in either section.
     *
     * `devDependencies` counts: a theme compiled with Svelte is a theme whose
     * reader will find Svelte in the build, and the copy says so about Iskra.
     *
     * @return array<string, list<string>>
     */
    private static function frameworkPackages(): array
    {
        $frameworks = ['svelte', 'react', 'react-dom', 'vue', '@angular/core', 'next', 'nuxt'];
        $found = [];

        foreach (self::themePackages() as $package => $manifest) {
            foreach (['dependencies', 'devDependencies'] as $section) {
                $declared = $manifest[$section] ?? [];

                if (!\is_array($declared)) {
                    continue;
                }

                foreach (array_keys($declared) as $dependency) {
                    if (\in_array($dependency, $frameworks, true)) {
                        $found[(string) $dependency][] = $package;
                    }
                }
            }
        }

        return $found;
    }

    private static function copy(): string
    {
        $path = 'docs/press/our-site.sk.md';
        $absolute = APP_BASE_PATH . '/' . $path;
        $copy = is_file($absolute) ? file_get_contents($absolute) : false;

        self::assertIsString($copy, $path . ' is missing, so the site copy has no owner in this tree.');

        return $copy;
    }

    /**
     * @return list<array{string, int, int}>
     */
    private static function citations(string $copy): array
    {
        $pattern = '~([A-Za-z0-9_./-]+\.(?:json|php|yml|md|ts)):(\d+)(?:-(\d+))?~';

        preg_match_all($pattern, $copy, $matches, PREG_SET_ORDER);

        $citations = [];

        foreach ($matches as $match) {
            $start = (int) $match[2];
            $end = $match[3] ?? '';
            $citations[] = [$match[1], $start, '' === $end ? $start : (int) $end];
        }

        return $citations;
    }

    /**
     * @return array<string, string>
     */
    private static function pins(): array
    {
        $tools = self::json('toolchain.json')['tools'] ?? null;

        self::assertIsArray($tools, 'toolchain.json carries no tools list.');

        $pins = [];

        foreach ($tools as $tool) {
            if (!\is_array($tool)) {
                continue;
            }

            $name = $tool['name'] ?? null;
            $version = $tool['version'] ?? null;

            if (\is_string($name) && \is_string($version)) {
                $pins[$name] = $version;
            }
        }

        return $pins;
    }

    /**
     * @return array<string, string>
     */
    private static function requireSection(): array
    {
        $require = self::json('composer.json')['require'] ?? null;

        self::assertIsArray($require, 'composer.json carries no require section.');

        $pinned = [];

        foreach ($require as $package => $constraint) {
            $pinned[$package] = is_string($constraint) ? $constraint : '';
        }

        return $pinned;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function themePackages(): array
    {
        $manifests = glob(APP_BASE_PATH . '/Frontend/packages/*/package.json');
        $packages = [];

        foreach (false === $manifests ? [] : $manifests as $manifest) {
            $packages[basename(\dirname($manifest))] = self::json('Frontend/packages/' . basename(\dirname($manifest)) . '/package.json');
        }

        self::assertGreaterThan(5, \count($packages), 'The theme package walk found nothing, so the dependency check reads nothing.');

        return $packages;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(string $path): array
    {
        $absolute = APP_BASE_PATH . '/' . $path;
        $raw = is_file($absolute) ? file_get_contents($absolute) : false;

        self::assertIsString($raw, $path . ' is missing.');

        $decoded = json_decode($raw, true);

        self::assertIsArray($decoded, $path . ' is not a JSON object.');

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
