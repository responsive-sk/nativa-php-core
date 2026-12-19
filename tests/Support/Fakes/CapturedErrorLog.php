<?php

declare(strict_types = 1);

namespace Tests\Support\Fakes;

use RuntimeException;

/**
 * CapturedErrorLog — collects error_log() lines for the length of a test.
 *
 * The tree logs through PHP's error_log() with no logger port, so the only
 * way to assert a log line is to point the ini setting at a probe file. This
 * fake does that once, reads the lines back and restores the previous target
 * on restore() or at destruction.
 */
final class CapturedErrorLog
{
    private string $file = '';

    private string|false $previous = false;

    private bool $active = false;

    public function __construct()
    {
        $file = tempnam(sys_get_temp_dir(), 'nativa-log-');

        if (false === $file) {
            throw new RuntimeException('Could not create a temporary error-log probe file.');
        }

        $this->file = $file;
        $this->previous = ini_get('error_log');

        // @mago-expect lint:no-ini-set
        ini_set('error_log', $this->file);
        $this->active = true;
    }

    /**
     * @return list<string>
     */
    public function messages(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $lines = file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return false === $lines ? [] : $lines;
    }

    public function contains(string $needle): bool
    {
        foreach ($this->messages() as $message) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function clear(): void
    {
        if (is_file($this->file)) {
            file_put_contents($this->file, '');
        }
    }

    public function restore(): void
    {
        if (!$this->active) {
            return;
        }

        // @mago-expect lint:no-ini-set
        ini_set('error_log', false === $this->previous ? '' : $this->previous);
        $this->active = false;

        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }

    public function __destruct()
    {
        $this->restore();
    }
}
