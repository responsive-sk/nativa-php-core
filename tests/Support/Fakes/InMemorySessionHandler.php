<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

/**
 * InMemorySessionHandler — a SessionHandlerInterface over an array.
 *
 * It records every read, write and destroy, and takes an injectable clock so
 * garbage collection is asserted instead of waited for. Nothing touches a
 * session file.
 */
final class InMemorySessionHandler implements \SessionHandlerInterface
{
    /** @var array<string, array{data: string, touched: int}> */
    private array $sessions = [];

    /** @var list<string> */
    private array $reads = [];

    /** @var list<string> */
    private array $writes = [];

    /** @var list<string> */
    private array $destroys = [];

    /** @var \Closure(): int */
    private readonly \Closure $now;

    public function __construct(?callable $now = null)
    {
        $this->now = null === $now ? time(...) : \Closure::fromCallable($now);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function read(string $id): string
    {
        $this->reads[] = $id;

        return $this->sessions[$id]['data'] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->writes[] = $id;
        $this->sessions[$id] = ['data' => $data, 'touched' => ($this->now)()];

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->destroys[] = $id;
        unset($this->sessions[$id]);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        $threshold = ($this->now)() - $max_lifetime;
        $removed = 0;

        foreach ($this->sessions as $id => $session) {
            if ($session['touched'] < $threshold) {
                unset($this->sessions[$id]);
                $removed++;
            }
        }

        return $removed;
    }

    public function has(string $id): bool
    {
        return isset($this->sessions[$id]);
    }

    public function data(string $id): ?string
    {
        return $this->sessions[$id]['data'] ?? null;
    }

    /**
     * @return list<string>
     */
    public function reads(): array
    {
        return $this->reads;
    }

    /**
     * @return list<string>
     */
    public function writes(): array
    {
        return $this->writes;
    }

    /**
     * @return list<string>
     */
    public function destroys(): array
    {
        return $this->destroys;
    }
}
