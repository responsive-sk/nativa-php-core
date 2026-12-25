<?php

declare(strict_types = 1);

namespace Modules\Core\Infrastructure\Session {
    /**
     * Test seam for FileSessionHandler's ini_get() calls. The real INI layer
     * rejects out-of-range session.sid_length values and cannot change session
     * settings after the suite has sent output, so the handler's fallback and
     * alphabet branches are reached through this proxy instead.
     */
    function ini_get(string $option): string|false
    {
        return \Tests\Support\Fakes\SessionIni::read($option);
    }
}

namespace Tests\Support\Fakes {
    final class SessionIni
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
