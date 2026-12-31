<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use PDO;
use PDOStatement;

/**
 * FakePdoStatement — a PDO statement that returns canned rows.
 *
 * Used where a dialect path builds SQL for an engine the suite has no server
 * for: the branch can still be driven through a handle that returns the rows
 * a live engine would.
 */
final class FakePdoStatement extends PDOStatement
{
    /**
     * @param list<mixed> $rows
     */
    protected function __construct(private readonly array $rows = [])
    {
    }

    /**
     * PDO requires a user statement class to keep its constructor protected.
     *
     * @param list<mixed> $rows
     */
    public static function withRows(array $rows): self
    {
        return new self($rows);
    }

    /**
     * @param array<array-key, mixed>|null $params
     */
    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $first = $this->rows[0] ?? null;

        return is_array($first) ? ($first[$column] ?? false) : false;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0,
    ): mixed {
        return $this->rows[0] ?? false;
    }
}
