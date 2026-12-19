<?php

declare(strict_types = 1);

namespace Modules\Core\Kernel\Contracts;

/**
 * ContextualError — a failure that knows what it was doing and what to try.
 *
 * A message says what failed; it rarely says where or what to do next. This
 * contract lets an exception carry the facts a reader needs to act (its
 * context) and the next step (its suggestion), so a log line or a debug page
 * renders all three from one object instead of each caller assembling its
 * own story.
 *
 * Context values are diagnostics, never credentials or user data: a debug
 * page is read by whoever runs the request and the error log is kept by the
 * operator.
 */
interface ContextualError extends \Throwable
{
    /**
     * The facts that locate the failure: keys name the thing, values are
     * paths, class names, route names, counts or flags.
     *
     * @return array<string, string|int|bool|null>
     */
    public function context(): array;

    /**
     * The one next step a reader can take, or null when there is none.
     */
    public function suggestion(): ?string;
}
