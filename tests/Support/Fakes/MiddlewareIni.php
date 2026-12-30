<?php

declare(strict_types = 1);

namespace Modules\Core\Interfaces\HTTP\Middleware {
    /**
     * Test seam for CsrfMiddleware's ini_get() call. post_max_size is PHP_INI_PERDIR
     * and cannot change at runtime, so the empty-value and G/K unit branches are
     * reached through this proxy instead.
     */
    function ini_get(string $option): string|false
    {
        return \Tests\Support\Fakes\MiddlewareIni::read($option);
    }
}

namespace Tests\Support\Fakes {
    final class MiddlewareIni
    {
        /** @var array<string, string>|null */
        private static ?array $overrides = null;

        /**
         * @template T
         *
         * @param array<string, string> $overrides
         * @param callable(): T         $call
         *
         * @return T
         */
        public static function with(array $overrides, callable $call): mixed
        {
            self::$overrides = $overrides;

            try {
                /** @var T $result */
                $result = $call();

                return $result;
            } finally {
                self::$overrides = null;
            }
        }

        public static function read(string $option): string|false
        {
            if (null !== self::$overrides && array_key_exists($option, self::$overrides)) {
                return self::$overrides[$option];
            }

            return \ini_get($option);
        }
    }
}
