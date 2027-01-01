<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use PDO;
use PDOException;
use PDOStatement;

/**
 * FakePdo — a PDO handle that records what a session or dialect asked for.
 *
 * It covers the configuration seam without a server: `exec()` records session
 * statements, `prepare()` and `query()` return canned rows or false, and the
 * attributes can be set so a branch that reads the driver or server version
 * behaves like the engine the test names.
 */
final class FakePdo extends PDO
{
    /** @var list<string> */
    public array $executed = [];

    /** @var list<string> */
    public array $prepared = [];

    private bool $inTransaction = false;

    /**
     * @param list<mixed>  $rows
     * @param list<string> $failingQueries
     */
    public function __construct(
        private readonly array $rows = [],
        private readonly array $failingQueries = [],
        private readonly bool $prepareFails = false,
        private readonly mixed $driverName = 'sqlite',
        private readonly mixed $serverVersion = null,
        private readonly bool $quoteFails = false,
        private readonly ?string $execThrowNeedle = null,
    ) {
    }

    public function exec(string $statement): int
    {
        $this->executed[] = $statement;

        if (null !== $this->execThrowNeedle && str_contains($statement, $this->execThrowNeedle)) {
            throw new PDOException('simulated driver refusal');
        }

        return 0;
    }

    /**
     * @param array<int, mixed> $options
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared[] = $query;

        if ($this->prepareFails || $this->fails($query)) {
            return false;
        }

        return FakePdoStatement::withRows($this->rows);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($this->fails($query)) {
            return false;
        }

        return FakePdoStatement::withRows($this->rows);
    }

    public function quote(string $string, int $type = PDO::PARAM_STR): string|false
    {
        return $this->quoteFails ? false : "'" . str_replace("'", "''", $string) . "'";
    }

    public function getAttribute(int $attribute): mixed
    {
        return match ($attribute) {
            PDO::ATTR_DRIVER_NAME    => $this->driverName,
            PDO::ATTR_SERVER_VERSION => $this->serverVersion,
            default                  => null,
        };
    }

    public function beginTransaction(): bool
    {
        if ($this->inTransaction) {
            return false;
        }

        $this->inTransaction = true;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function commit(): bool
    {
        if (!$this->inTransaction) {
            return false;
        }

        $this->inTransaction = false;

        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->inTransaction) {
            return false;
        }

        $this->inTransaction = false;

        return true;
    }

    private function fails(string $query): bool
    {
        foreach ($this->failingQueries as $needle) {
            if (str_contains($query, $needle)) {
                return true;
            }
        }

        return false;
    }
}
