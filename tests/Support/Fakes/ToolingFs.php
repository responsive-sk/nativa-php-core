<?php

declare(strict_types = 1);

namespace Modules\Tooling {
    /**
     * Test seams for the filesystem calls ModuleInstaller and ModuleRegistry
     * make without an error handler. Each one delegates to the real function
     * when no override is active.
     *
     * @return list<string>|false
     *
     * @phpstan-impure
     */
    function glob(string $pattern, int $flags = 0): array|false
    {
        $result = \Tests\Support\Fakes\ToolingFs::call(
            'glob',
            static fn (): array|false => \glob($pattern, $flags),
            $pattern,
            $flags,
        );

        if (!is_array($result)) {
            return false;
        }

        $paths = [];

        foreach ($result as $path) {
            if (is_string($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /** @phpstan-impure */
    function chmod(string $filename, int $permissions): bool
    {
        return true === \Tests\Support\Fakes\ToolingFs::call(
            'chmod',
            static fn (): bool => \chmod($filename, $permissions),
            $filename,
            $permissions,
        );
    }

    /** @phpstan-impure */
    function tempnam(string $directory, string $prefix): string|false
    {
        $result = \Tests\Support\Fakes\ToolingFs::call(
            'tempnam',
            static fn (): string|false => \tempnam($directory, $prefix),
            $directory,
            $prefix,
        );

        return is_string($result) ? $result : false;
    }

    /** @phpstan-impure */
    function rename(string $from, string $to): bool
    {
        return true === \Tests\Support\Fakes\ToolingFs::call(
            'rename',
            static fn (): bool => \rename($from, $to),
            $from,
            $to,
        );
    }

    /** @phpstan-impure */
    function file_put_contents(string $filename, mixed $data, int $flags = 0): int|false
    {
        $fallback = 0 === $flags
            ? static fn (): int|false => \file_put_contents($filename, $data)
            : static fn (): int|false => \file_put_contents($filename, $data, $flags);
        $result = \Tests\Support\Fakes\ToolingFs::call(
            'file_put_contents',
            $fallback,
            $filename,
            $data,
            $flags,
        );

        return is_int($result) ? $result : false;
    }

    /** @phpstan-impure */
    function mkdir(string $directory, int $permissions = 0o777, bool $recursive = false): bool
    {
        $fallback = $recursive
            ? static fn (): bool => \mkdir($directory, $permissions, true)
            : static fn (): bool => \mkdir($directory, $permissions);

        return true === \Tests\Support\Fakes\ToolingFs::call(
            'mkdir',
            $fallback,
            $directory,
            $permissions,
            $recursive,
        );
    }

    /** @phpstan-impure */
    function is_dir(string $filename): bool
    {
        return true === \Tests\Support\Fakes\ToolingFs::call(
            'is_dir',
            static fn (): bool => \is_dir($filename),
            $filename,
        );
    }
}

namespace Tests\Support\Fakes {
    final class ToolingFs
    {
        /** @var array<string, \Closure> */
        private static array $overrides = [];

        /**
         * @template T
         *
         * @param \Closure      $override
         * @param callable(): T $call
         *
         * @return T
         */
        public static function with(string $name, \Closure $override, callable $call): mixed
        {
            $previous = self::$overrides[$name] ?? null;
            self::$overrides[$name] = $override;

            try {
                /** @var T $result */
                $result = $call();

                return $result;
            } finally {
                if (null === $previous) {
                    unset(self::$overrides[$name]);
                } else {
                    self::$overrides[$name] = $previous;
                }
            }
        }

        public static function call(string $name, callable $fallback, mixed ...$arguments): mixed
        {
            $override = self::$overrides[$name] ?? null;

            if (null !== $override) {
                return $override(...$arguments);
            }

            return $fallback();
        }
    }
}
