<?php

declare(strict_types = 1);

namespace Modules\Core\Interfaces\HTTP {
    /**
     * Test seam for Kernel's session_name() guard. The real session_name()
     * returns a string once the session module is loaded, so the false branch
     * is reached through this proxy instead.
     */
    function session_name(?string $name = null): string|false
    {
        return \Tests\Support\Fakes\KernelSessionName::read($name);
    }
}

namespace Tests\Support\Fakes {
    final class KernelSessionName
    {
        /** @var (\Closure(): (string|false))|null */
        private static ?\Closure $override = null;

        /**
         * @template T
         *
         * @param callable(): (string|false) $override
         * @param callable(): T              $call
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

        public static function read(?string $name): string|false
        {
            if (null !== self::$override) {
                return (self::$override)();
            }

            return null === $name ? \session_name() : \session_name($name);
        }
    }
}
