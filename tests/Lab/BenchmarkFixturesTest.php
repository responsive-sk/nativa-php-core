<?php

declare(strict_types = 1);

namespace Tests\Lab;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The lab preflight expects one SQLite row and one shared HTML page. These
 * tests pin the fixture values independently of the shell script.
 *
 * @internal
 *
 * @coversNothing
 */
final class BenchmarkFixturesTest extends TestCase
{
    #[Test]
    public function seed_creates_one_row_with_the_expected_value(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $seed = file_get_contents(dirname(__DIR__, 2) . '/bin/lab/bench/seed.sql');
        self::assertIsString($seed);
        $pdo->exec($seed);

        $statement = $pdo->query('SELECT id, value FROM bench_item ORDER BY id');
        self::assertInstanceOf(PDOStatement::class, $statement);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        self::assertSame([['id' => 1, 'value' => 'one row']], $rows);
    }

    #[Test]
    public function shared_page_has_the_heading_and_body_the_preflight_hashes(): void
    {
        $page = file_get_contents(dirname(__DIR__, 2) . '/bin/lab/bench/page.html');
        self::assertIsString($page);

        self::assertStringContainsString('<h1>bench</h1>', $page);
        self::assertStringContainsString('<p>one page, three frameworks.</p>', $page);
    }

    #[Test]
    public function cache_fixtures_answer_the_bench_route_with_a_hit_header(): void
    {
        foreach ([
            dirname(__DIR__, 2) . '/bin/lab/bench/laravel/routes.php',
            dirname(__DIR__, 2) . '/bin/lab/bench/symfony/BenchController.php',
        ] as $path) {
            $source = file_get_contents($path);
            self::assertIsString($source);

            self::assertStringContainsString('BENCH_PAGE_CACHE', $source);
            self::assertStringContainsString("'X-Cache' => 'HIT'", $source);
        }
    }
}
