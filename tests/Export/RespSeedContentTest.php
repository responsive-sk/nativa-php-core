<?php

declare(strict_types = 1);

namespace Tests\Export;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RespSeedContentTest: the resp seed carries the responsive.sk site data.
 *
 * `ExportProfileContractTest` checks that every seed file in HEAD matches its
 * manifest hash. This test reads the shipped snapshots themselves, so a
 * regenerated seed that drops the header menu or a contact form fails here
 * before the export ships a site with an empty menu.
 *
 * `bin/export` is pruned from the exported trees, so the test skips there.
 *
 * @internal
 *
 * @coversNothing
 */
final class RespSeedContentTest extends TestCase
{
    /**
     * A method, not a class constant: the tree's declaration count is a
     * ratchet, and a fact only this test reads is not a name anyone else owns.
     */
    private static function seed(): string
    {
        return 'bin/export/resp/database-seed';
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir(self::root() . '/' . self::seed())) {
            self::markTestSkipped('The export profiles are source-only: this tree carries no bin/export.');
        }
    }

    #[Test]
    public function theConfigSeedCarriesTheHeaderMenu(): void
    {
        $rows = self::rows('config.ndjson');

        self::assertCount(4, $rows, 'The responsive.sk header menu has four items.');

        $menu = [];

        foreach ($rows as $row) {
            self::assertSame(
                'header',
                $row['location'] ?? null,
                'The site seed carries the public header menu only.',
            );
            $menu[] = $row['label'] ?? null;
        }

        self::assertSame(['Domov', 'Články', 'Nativa PHP', 'Kontakt'], $menu);
    }

    #[Test]
    public function theFormsSeedCarriesBothContactForms(): void
    {
        $rows = self::rows('forms.ndjson');

        self::assertCount(2, $rows, 'The contact form ships in both site locales.');

        $locales = [];

        foreach ($rows as $row) {
            self::assertSame('contact', $row['slug'] ?? null, 'The only seeded form is the contact form.');
            self::assertSame(1, $row['published'] ?? null, 'A shipped form is published.');
            $locales[] = $row['locale'] ?? null;
        }

        sort($locales);

        self::assertSame(['en_US', 'sk_SK'], $locales);
    }

    #[Test]
    public function theManifestRowCountsMatchTheSnapshots(): void
    {
        self::assertManifestMatches(self::manifest());
    }

    #[Test]
    public function aManifestMissingTheFormsTableFailsTheManifestCheck(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('The forms manifest entry lists no forms table.');

        self::assertManifestMatches([
            'databases' => [
                [
                    'name' => 'config',
                    'tables' => [
                        ['name' => 'menu_items', 'rows' => 4],
                    ],
                ],
                [
                    'name' => 'forms',
                    'tables' => [
                        ['name' => 'other_table', 'rows' => 0],
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private static function assertManifestMatches(array $manifest): void
    {
        $databases = $manifest['databases'] ?? null;

        self::assertIsArray($databases, 'The seed manifest names no databases.');

        $byDatabase = [];

        foreach ($databases as $database) {
            self::assertIsArray($database);
            $databaseName = $database['name'] ?? null;

            if (!is_string($databaseName)) {
                continue;
            }

            $tables = $database['tables'] ?? null;

            self::assertIsArray($tables, sprintf('The %s manifest entry lists no tables.', $databaseName));

            $byTable = [];

            foreach ($tables as $table) {
                self::assertIsArray($table);
                $tableName = $table['name'] ?? null;

                if (is_string($tableName)) {
                    $byTable[$tableName] = $table;
                }
            }

            $byDatabase[$databaseName] = $byTable;
        }

        $expected = [
            'config' => ['menu_items' => 4],
            'forms' => ['forms' => 2],
        ];

        foreach ($expected as $databaseName => $tables) {
            self::assertArrayHasKey(
                $databaseName,
                $byDatabase,
                sprintf('The seed manifest names no %s database.', $databaseName),
            );

            foreach ($tables as $tableName => $rows) {
                self::assertArrayHasKey(
                    $tableName,
                    $byDatabase[$databaseName],
                    sprintf('The %s manifest entry lists no %s table.', $databaseName, $tableName),
                );
                self::assertSame(
                    $rows,
                    $byDatabase[$databaseName][$tableName]['rows'] ?? null,
                    sprintf('The %s manifest row count for %s is stale.', $databaseName, $tableName),
                );
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(string $file): array
    {
        $path = self::root() . '/' . self::seed() . '/' . $file;
        $contents = file_get_contents($path);

        self::assertIsString($contents, sprintf('%s/%s is unreadable.', self::seed(), $file));

        $rows = [];

        foreach (explode("\n", $contents) as $line) {
            if ('' === trim($line)) {
                continue;
            }

            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

            self::assertIsArray($decoded, sprintf('%s/%s must hold one JSON object per line.', self::seed(), $file));

            $rows[] = $decoded;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function manifest(): array
    {
        $path = self::root() . '/' . self::seed() . '/manifest.json';
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded, 'The seed manifest is not a JSON object.');

        return $decoded;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
