<?php

declare(strict_types = 1);

namespace Modules\Tooling {
    /**
     * Test seam for CurlRegistryTransport's curl_init() guard. The real
     * function returns a handle while the curl extension is loaded, so the
     * false branch is reached through this proxy instead.
     */
    function curl_init(?string $url = null): \CurlHandle|false
    {
        $result = \Tests\Support\Fakes\ToolingCurl::call(
            static fn (): \CurlHandle|false => null === $url ? \curl_init() : \curl_init($url),
            $url,
        );

        return $result instanceof \CurlHandle ? $result : false;
    }
}

namespace Tests\Support\Fakes {
    final class ToolingCurl
    {
        /** @var (\Closure(?string): (\CurlHandle|false))|null */
        private static ?\Closure $override = null;

        /**
         * @template T
         *
         * @param \Closure      $override
         * @param callable(): T $call
         *
         * @return T
         */
        public static function with(\Closure $override, callable $call): mixed
        {
            self::$override = $override;

            try {
                /** @var T $result */
                $result = $call();

                return $result;
            } finally {
                self::$override = null;
            }
        }

        public static function call(callable $fallback, ?string $url): mixed
        {
            if (null !== self::$override) {
                return (self::$override)($url);
            }

            return $fallback();
        }
    }
}
