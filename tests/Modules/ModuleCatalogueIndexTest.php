<?php

declare(strict_types = 1);

namespace Tests\Modules;

use Modules\Tooling\ModuleCatalog;
use Modules\Tooling\ModuleCatalogueIndex;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Fakes\ToolingFs;

/**
 * ModuleCatalogueIndexTest — `modules/catalogue.json` is generated from the
 * catalogue, so the gate must catch a missing or stale file, and the generator
 * must refuse an entry whose dependency nobody can install.
 */
final class ModuleCatalogueIndexTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nativa-catalogue-' . bin2hex(random_bytes(6));

        mkdir($this->root . '/modules', 0o775, true);
        mkdir($this->root . '/src/Modules', 0o775, true);
    }

    protected function tearDown(): void
    {
        self::removeTree($this->root);
    }

    #[Test]
    public function writesADeterministicIndexWithDependencies(): void
    {
        $this->writeModule('Alpha', 'final class Alpha {}');
        $this->writeModule(
            'Beta',
            "use Modules\\Alpha\\Alpha;\n\nfinal class Beta\n{\n    public function dependency(): string\n    {\n        return Alpha::class;\n    }\n}",
        );
        $this->writeModule('Nativa', 'final class Nativa {}', 'Themes');

        [$exit, $output] = $this->runGenerator('--write', '--root=' . $this->root);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('Wrote modules/catalogue.json (3 modules)', $output);

        /** @var array{schema_version: int, modules: array<string, array{source: string, requires: list<string>}>} $data */
        $data = json_decode((string) file_get_contents($this->root . '/modules/catalogue.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(1, $data['schema_version']);
        self::assertSame(['Alpha', 'Beta', 'Nativa'], array_keys($data['modules']));
        self::assertSame('modules/Alpha', $data['modules']['Alpha']['source']);
        self::assertSame([], $data['modules']['Alpha']['requires']);
        self::assertSame(['Alpha'], $data['modules']['Beta']['requires']);
        self::assertSame('modules/Themes/Nativa', $data['modules']['Nativa']['source']);

        [$exit, $output] = $this->runGenerator('--check', '--root=' . $this->root);

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('up to date (3 modules)', $output);
    }

    #[Test]
    public function buildAndDriftReportShapeAndNameDifferences(): void
    {
        $this->writeModule('Alpha', 'final class Alpha {}');
        $this->writeModule(
            'Beta',
            "use Modules\\Alpha\\Alpha;\n\nfinal class Beta\n{\n    public function dependency(): string\n    {\n        return Alpha::class;\n    }\n}",
        );

        $index = new ModuleCatalogueIndex(
            new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules'),
        );
        $built = $index->build();

        self::assertSame(['Alpha', 'Beta'], array_keys($built['modules']));
        self::assertSame(['Alpha'], $built['modules']['Beta']['requires']);
        self::assertStringContainsString('"schema_version": 1', $index->encode($built));

        self::assertSame('the file is not a catalogue index', $index->drift($built['modules'], null));
        self::assertStringContainsString('missing: Beta', $index->drift($built['modules'], ['modules' => ['Alpha' => $built['modules']['Alpha']]]));
        self::assertStringContainsString('extra: Gamma', $index->drift($built['modules'], ['modules' => [
            'Alpha'       => $built['modules']['Alpha'],
            'Beta'        => $built['modules']['Beta'],
            'Gamma'       => $built['modules']['Alpha'],
        ]]));
        self::assertStringContainsString('changed: Alpha', $index->drift($built['modules'], ['modules' => [
            'Alpha' => ['source' => 'modules/Other', 'requires' => []],
            'Beta'  => $built['modules']['Beta'],
        ]]));
        self::assertSame(
            'the file differs from the generated index',
            $index->drift(['Alpha' => ['source' => 'modules/Alpha', 'requires' => []]], ['modules' => ['Alpha' => ['source' => 'modules/Alpha', 'requires' => []]]]),
        );
    }

    #[Test]
    public function buildSkipsKernelDependenciesAndRefusesUncataloguedOnes(): void
    {
        $this->writeModule('Alpha', 'final class Alpha {}');
        $this->writeModule('Beta', 'final class Beta {}');
        file_put_contents(
            $this->root . '/modules/Alpha/module.json',
            json_encode(['depends' => ['Core']], JSON_THROW_ON_ERROR),
        );
        file_put_contents(
            $this->root . '/modules/Beta/module.json',
            json_encode(['depends' => ['Ghost']], JSON_THROW_ON_ERROR),
        );

        $index = new ModuleCatalogueIndex(
            new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules'),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Module 'Beta' requires 'Ghost', which is not catalogued");
        $index->build();
    }

    #[Test]
    public function encodeRefusesInvalidUtf8AndWriteNamesThePath(): void
    {
        $index = new ModuleCatalogueIndex(
            new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules'),
        );

        try {
            $index->encode([
                'schema_version' => 1,
                'modules'        => ['Bad' => ['source' => "\xB1", 'requires' => []]],
            ]);
            self::fail('Invalid UTF-8 must not encode.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('could not be encoded as JSON', $e->getMessage());
        }

        $this->writeModule('Alpha', 'final class Alpha {}');
        mkdir($this->root . '/modules/catalogue.json');

        try {
            $index->write();
            self::fail('Writing over a directory must fail.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Cannot write', $e->getMessage());
        }
    }

    #[Test]
    public function theRepositoryIndexIsCurrent(): void
    {
        [$exit, $output] = $this->runGenerator('--check', '--root=' . dirname(__DIR__, 2));

        self::assertSame(0, $exit, $output);
    }

    #[Test]
    public function checkFailsWhenTheIndexIsStale(): void
    {
        $this->writeModule('Alpha', 'final class Alpha {}');
        [$exit, $output] = $this->runGenerator('--write', '--root=' . $this->root);
        self::assertSame(0, $exit, $output);

        $this->writeModule('Beta', 'final class Beta {}');

        [$exit, $output] = $this->runGenerator('--check', '--root=' . $this->root);

        self::assertNotSame(0, $exit);
        self::assertStringContainsString('stale', $output);
        self::assertStringContainsString('missing: Beta', $output);
        self::assertStringContainsString('--write', $output);
    }

    #[Test]
    public function refusesADependencyThatIsNotCatalogued(): void
    {
        $this->writeModule(
            'Alpha',
            "use Modules\\Nope\\Nope;\n\nfinal class Alpha\n{\n    public function dependency(): string\n    {\n        return Nope::class;\n    }\n}",
        );

        [$exit, $output] = $this->runGenerator('--write', '--root=' . $this->root);

        self::assertNotSame(0, $exit);
        self::assertStringContainsString("Module 'Alpha' requires 'Nope', which is not catalogued", $output);
        self::assertFileDoesNotExist($this->root . '/modules/catalogue.json');
    }

    #[Test]
    public function buildRefusesAModuleWhoseDirectoryVanishesAfterItsManifest(): void
    {
        $this->writeModule('Alpha', 'final class Alpha {}');
        $this->writeModule('Beta', 'final class Beta {}');

        $index = new ModuleCatalogueIndex(
            new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules'),
        );
        $beta = $this->root . '/modules/Beta';

        try {
            ToolingFs::with(
                'is_dir',
                static function (string $path) use ($beta): bool {
                    if ($path !== $beta) {
                        return \is_dir($path);
                    }

                    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                        if (in_array($frame['function'], ['manifest', 'scan', 'phpFiles', 'catalogued', 'childDirs'], true)) {
                            return true;
                        }
                    }

                    return false;
                },
                fn () => $index->build(),
            );
            self::fail('A module that vanishes before its source is resolved must be refused.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString("Module 'Beta' has no catalogue path.", $e->getMessage());
        }
    }

    #[Test]
    public function relativePathRefusesAPathOutsideTheCatalogueRoot(): void
    {
        $index = new ModuleCatalogueIndex(
            new ModuleCatalog($this->root . '/modules', $this->root . '/src/Modules'),
        );
        $relativePath = new \ReflectionMethod($index, 'relativePath');

        try {
            $relativePath->invoke($index, $this->root . '/modules', '/outside/Alpha');
            self::fail('A path outside the catalogue root must be refused.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('outside the catalogue root', $e->getMessage());
        }
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runGenerator(string ...$arguments): array
    {
        $command = escapeshellarg(PHP_BINARY)
            . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/build/module-catalogue.php');

        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg($argument);
        }

        $lines = [];
        exec($command . ' 2>&1', $lines, $exit);

        return [$exit, implode("\n", $lines)];
    }

    private function writeModule(string $name, string $body, ?string $group = null): void
    {
        $relative = 'modules/' . (null === $group ? '' : $group . '/') . $name . '/src/' . $name . '.php';
        $path = $this->root . '/' . $relative;
        $namespace = 'Modules\\' . (null === $group ? '' : $group . '\\') . $name;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o775, true);
        }

        file_put_contents($path, "<?php\n\ndeclare(strict_types = 1);\n\nnamespace " . $namespace . ";\n\n" . $body . "\n");
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isDir() && !$entry->isLink()
                ? @rmdir($entry->getPathname())
                : @unlink($entry->getPathname());
        }

        @rmdir($path);
    }
}
