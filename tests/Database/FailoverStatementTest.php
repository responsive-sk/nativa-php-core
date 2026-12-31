<?php

declare(strict_types = 1);

namespace Tests\Database;

use Modules\Database\Contracts\ConnectionInterface;
use Modules\Database\Contracts\StatementInterface;
use Modules\Database\Exceptions\ReadException;
use Modules\Database\Infrastructure\Persistence\Driver;
use Modules\Database\Infrastructure\Persistence\FailoverStatement;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * FailoverStatementTest — the deferred prepared read on its own.
 *
 * A prepared read chooses its replica at execute(), replays its bindings on
 * the connection that answers, and keeps the handle for a second run unless
 * that handle fails. Accessors before the first execute raise instead of
 * returning PDO's anonymous failure.
 */
final class FailoverStatementTest extends TestCase
{
    #[Test]
    public function accessorsBeforeExecuteRaiseLogicExceptions(): void
    {
        $statement = $this->statement([$this->connection('r1')]);

        foreach ([
            'fetch'       => static fn () => $statement->fetch(),
            'fetchAll'    => static fn () => $statement->fetchAll(),
            'fetchColumn' => static fn () => $statement->fetchColumn(),
            'rowCount'    => static fn () => $statement->rowCount(),
        ] as $operation => $call) {
            try {
                $call();
                self::fail($operation . ' must raise before execute');
            } catch (\LogicException $failure) {
                self::assertStringContainsString('has not been executed: SELECT 1', $failure->getMessage());
            }
        }
    }

    #[Test]
    public function accessorsAfterExecuteDelegateToThePreparedStatement(): void
    {
        $prepared = $this->prepared(rowCount: 2);
        $connection = $this->connection('r1', static fn (): StatementInterface => $prepared);
        $statement = $this->statement([$connection]);

        self::assertTrue($statement->execute());
        self::assertSame(['id' => 1], $statement->fetch());
        self::assertSame([['id' => 1], ['id' => 2]], $statement->fetchAll());
        self::assertSame(1, $statement->fetchColumn());
        self::assertSame(2, $statement->rowCount());
        self::assertTrue($statement->bindValue(':id', 1));
    }

    #[Test]
    public function whenEveryReplicaFailsTheReadExceptionNamesThem(): void
    {
        $statement = $this->statement([
            $this->connection('dead-1', static fn (): StatementInterface => throw new \PDOException('boom-1')),
            $this->connection('dead-2', static fn (): StatementInterface => throw new \PDOException('boom-2')),
        ]);

        try {
            $statement->execute();
            self::fail('every replica failing must raise');
        } catch (ReadException $failure) {
            self::assertStringContainsString('primary', $failure->getMessage());
            self::assertStringContainsString('dead-1: boom-1', $failure->getMessage());
            self::assertStringContainsString('dead-2: boom-2', $failure->getMessage());
        }
    }

    #[Test]
    public function aSecondExecuteRepreparesAfterItsHandleFails(): void
    {
        $prepares = 0;
        $prepared = new FailingStatement();

        $fresh = $this->prepared();
        $connection = $this->connection('r1', static function () use (&$prepares, $prepared, $fresh): StatementInterface {
            $prepares++;

            return 1 === $prepares ? $prepared : $fresh;
        });
        $statement = $this->statement([$connection]);
        $statement->bindValue(':id', 7);

        self::assertTrue($statement->execute());
        self::assertTrue($statement->execute());
        self::assertSame(2, $prepares, 'the failed handle was replaced by a fresh prepare');
        self::assertContains([':id', 7], $prepared->bound, 'the bound value was replayed on the replacement');
    }

    /**
     * @param list<ConnectionInterface> $connections
     */
    private function statement(array $connections): FailoverStatement
    {
        return new FailoverStatement(static fn (): array => $connections, 'primary', 'SELECT 1');
    }

    private function connection(string $name, ?\Closure $prepare = null): ConnectionInterface
    {
        return new class ($name, $prepare) implements ConnectionInterface {
            public function __construct(
                private readonly string $connectionName,
                private readonly ?\Closure $prepareOperation,
            ) {
            }

            public function name(): string
            {
                return $this->connectionName;
            }

            public function driverName(): string
            {
                return Driver::Sqlite->value;
            }

            public function quoteIdentifier(string $identifier): string
            {
                return '"' . str_replace('"', '""', $identifier) . '"';
            }

            public function supportsReturning(): bool
            {
                return false;
            }

            public function query(string $sql): StatementInterface
            {
                throw new \PDOException('SQLSTATE[HY000]: unavailable');
            }

            public function prepare(string $sql): StatementInterface
            {
                if (null !== $this->prepareOperation) {
                    return ($this->prepareOperation)();
                }

                throw new \PDOException('SQLSTATE[HY000]: unavailable');
            }

            public function execute(string $sql, array $bindings = []): int
            {
                throw new \PDOException('SQLSTATE[HY000]: unavailable');
            }

            public function lastInsertId(): string
            {
                return '0';
            }

            public function inTransaction(): bool
            {
                return false;
            }

            public function transaction(
                callable $callback,
                int $attempts = 1,
                int|\Closure|null $backoff = null,
            ): mixed {
                throw new \PDOException('SQLSTATE[HY000]: unavailable');
            }

            public function beginTransaction(): void
            {
            }

            public function commit(): void
            {
            }

            public function rollBack(): void
            {
            }
        };
    }

    private function prepared(int $rowCount = 1): StatementInterface
    {
        return new class ($rowCount) implements StatementInterface {
            public function __construct(private readonly int $count)
            {
            }

            public function execute(array $bindings = []): bool
            {
                return true;
            }

            public function fetch(int $mode = \PDO::FETCH_ASSOC): array
            {
                return ['id' => 1];
            }

            public function fetchAll(int $mode = \PDO::FETCH_ASSOC, mixed ...$args): array
            {
                return [['id' => 1], ['id' => 2]];
            }

            public function fetchColumn(int $column = 0): mixed
            {
                return 1;
            }

            public function rowCount(): int
            {
                return $this->count;
            }

            public function bindValue(string|int $param, mixed $value, int $type = \PDO::PARAM_STR): bool
            {
                return true;
            }
        };
    }
}

/**
 * A prepared statement whose second execute loses its connection.
 */
final class FailingStatement implements StatementInterface
{
    public int $executes = 0;

    /** @var list<array{int|string, mixed}> */
    public array $bound = [];

    public function execute(array $bindings = []): bool
    {
        $this->executes++;

        if (1 === $this->executes) {
            return true;
        }

        throw new \PDOException('SQLSTATE[HY000]: server has gone away');
    }

    public function fetch(int $mode = \PDO::FETCH_ASSOC): array|false
    {
        return false;
    }

    public function fetchAll(int $mode = \PDO::FETCH_ASSOC, mixed ...$args): array
    {
        return [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return false;
    }

    public function rowCount(): int
    {
        return 0;
    }

    public function bindValue(string|int $param, mixed $value, int $type = \PDO::PARAM_STR): bool
    {
        $this->bound[] = [$param, $value];

        return true;
    }
}
