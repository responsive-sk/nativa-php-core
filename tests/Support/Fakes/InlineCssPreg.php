<?php

declare(strict_types = 1);

namespace Modules\Core\Application\Services\View {
    /**
     * Test seam for InlineCss's preg_replace() calls. The unterminated @layer
     * branch needs a null replacement, which this proxy supplies while an
     * override is active.
     *
     * @return string|null
     */
    function preg_replace(
        string $pattern,
        string $replacement,
        string $subject,
        int $limit = -1,
        ?int &$count = null,
    ): string|null {
        return \Tests\Support\Fakes\InlineCssPreg::replace($pattern, $replacement, $subject, $limit, $count);
    }
}

namespace Tests\Support\Fakes {
    final class InlineCssPreg
    {
        /** @var (\Closure(string, string, string, int, ?int): (string|null))|null */
        private static ?\Closure $override = null;

        /**
         * @template T
         *
         * @param callable(string, string, string, int, ?int): (string|null) $override
         * @param callable(): T                                              $call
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

        public static function replace(
            string $pattern,
            string $replacement,
            string $subject,
            int $limit = -1,
            ?int &$count = null,
        ): string|null {
            if (null !== self::$override) {
                return (self::$override)($pattern, $replacement, $subject, $limit, $count);
            }

            $result = \preg_replace($pattern, $replacement, $subject, $limit, $count);

            return is_string($result) ? $result : null;
        }
    }
}
