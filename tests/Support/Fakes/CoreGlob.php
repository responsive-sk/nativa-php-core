<?php

declare(strict_types = 1);

namespace Modules\Core\Application\Services {
    /**
     * Test seam for AttributeContributorScan's glob() call. A failed directory
     * scan cannot be produced by the real filesystem, so the false branch is
     * reached through this proxy instead.
     *
     * @return list<string>|false
     */
    function glob(string $pattern, int $flags = 0): array|false
    {
        return \Tests\Support\Fakes\CoreGlob::read($pattern, $flags);
    }
}

namespace Modules\Core\Interfaces\HTTP\Middleware {
    /**
     * Test seam for MiddlewareRegistry's glob() calls. The two false branches
     * need a failed pattern that a normal filesystem does not return.
     *
     * @return list<string>|false
     */
    function glob(string $pattern, int $flags = 0): array|false
    {
        return \Tests\Support\Fakes\CoreGlob::read($pattern, $flags);
    }
}

namespace Tests\Support\Fakes {
    final class CoreGlob
    {
        /** @var (\Closure(string, int): (list<string>|false))|null */
        private static ?\Closure $override = null;

        /**
         * @template T
         *
         * @param callable(string, int): (list<string>|false) $override
         * @param callable(): T                               $call
         *
         * @return T
         */
        public static function with(callable $override, callable $call): mixed
        {
            self::$override = \Closure::fromCallable($override);

            try {
                /** @var T $result */
                $result = $call();

                return $result;
            } finally {
                self::$override = null;
            }
        }

        /**
         * @return list<string>|false
         */
        public static function read(string $pattern, int $flags = 0): array|false
        {
            if (null !== self::$override) {
                return (self::$override)($pattern, $flags);
            }

            $result = \glob($pattern, $flags);

            return false === $result ? false : $result;
        }
    }
}
