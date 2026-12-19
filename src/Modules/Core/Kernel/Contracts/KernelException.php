<?php

declare(strict_types = 1);

namespace Modules\Core\Kernel\Contracts;

/**
 * KernelException — the kernel's own failure with its context and suggestion.
 *
 * Every runtime failure the kernel raises itself (boot, routing, dispatch,
 * render) is a `KernelException`: the class extends `\RuntimeException`, so
 * existing callers that catch the base type keep working, and implements
 * `ContextualError`, so the message, the context and the suggestion travel
 * together to the log and to a debug page.
 */
final class KernelException extends \RuntimeException implements ContextualError
{
    /**
     * @param array<string, string|int|bool|null> $context    facts that locate the failure
     * @param string|null                         $suggestion the one next step, or null
     * @param \Throwable|null                     $previous   the underlying failure, if any
     */
    public function __construct(
        string $message,
        private readonly array $context = [],
        private readonly ?string $suggestion = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function context(): array
    {
        return $this->context;
    }

    public function suggestion(): ?string
    {
        return $this->suggestion;
    }
}
