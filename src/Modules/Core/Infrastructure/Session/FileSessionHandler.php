<?php

declare(strict_types = 1);

namespace Modules\Core\Infrastructure\Session;

/**
 * FileSessionHandler — custom session handler writing to a specific directory.
 *
 * Implements SessionHandlerInterface and SessionUpdateTimestampHandlerInterface
 * directly, bypassing PHP's session.save_path which FPM pools can override via
 * php_admin_value. All session data goes to the configured directory with
 * strict filename validation to prevent path traversal.
 *
 * An unmodified resumed session only touches the file timestamp through
 * updateTimestamp(); the stored bytes stay as they were. A new session with no
 * data leaves no file behind. The handler validates an inbound ID against the
 * store and the configured lifetime, so an expired file cannot resume.
 */
final readonly class FileSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    private string $dir;

    private int $maxLifetime;

    public function __construct(string $dir, int $maxLifetime = 0)
    {
        $this->dir = rtrim($dir, '/');
        $this->maxLifetime = $maxLifetime > 0
            ? $maxLifetime
            : (int) (ini_get('session.gc_maxlifetime') ?: 0);
    }

    /**
     * Whether an ID is safe to use as a single path segment.
     */
    public static function isValidId(string $id): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9,-]{1,256}$/', $id);
    }

    /**
     * File path for one session ID. Invalid IDs fall back to a hash so a
     * malformed value can never leave the configured directory.
     */
    public static function pathFor(string $dir, string $id): string
    {
        $safe = self::isValidId($id) ? $id : hash('sha256', $id);

        return rtrim($dir, '/') . '/sess_' . $safe;
    }

    public function open(string $path, string $name): bool
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0o755, true);
        }

        return is_dir($this->dir);
    }

    public function close(): bool
    {
        return true;
    }

    /**
     * A fresh session ID for session.use_strict_mode. Php 9.0 requires the
     * method, and Php 8.4 and newer warn when it is missing. The alphabet and
     * length follow the session.sid_bits_per_character and session.sid_length
     * settings, and the result always fits isValidId().
     */
    public function create_sid(): string
    {
        $length = (int) (ini_get('session.sid_length') ?: 32);
        $bits = (int) (ini_get('session.sid_bits_per_character') ?: 4);

        if ($length < 22 || $length > 256) {
            $length = 32;
        }

        $alphabet = match ($bits) {
            5 => '0123456789abcdefghijklmnopqrstuv',
            6 => '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ,-',
            default => '0123456789abcdef',
        };
        $last = strlen($alphabet) - 1;
        $id = '';

        for ($i = 0; $i < $length; $i++) {
            $id .= $alphabet[random_int(0, $last)];
        }

        return $id;
    }

    public function read(string $id): string
    {
        $file = self::pathFor($this->dir, $id);

        if (!is_file($file)) {
            return '';
        }

        $data = @file_get_contents($file);

        return false !== $data ? $data : '';
    }

    public function write(string $id, string $data): bool
    {
        $file = self::pathFor($this->dir, $id);

        // A new session with no data is neither modified nor resumed, so it
        // creates no file. A resumed session that becomes empty still writes.
        if (serialize([]) === $data && !is_file($file)) {
            return true;
        }

        $result = @file_put_contents($file, $data, LOCK_EX);

        return false !== $result;
    }

    public function destroy(string $id): bool
    {
        $file = self::pathFor($this->dir, $id);

        if (is_file($file)) {
            return @unlink($file);
        }

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        if (!is_dir($this->dir)) {
            return 0;
        }

        $count = 0;
        $threshold = time() - $max_lifetime;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && str_starts_with($file->getFilename(), 'sess_') && $file->getMTime() < $threshold) {
                @unlink($file->getPathname());
                $count++;
            }
        }

        return $count;
    }

    /**
     * Strict-mode check: the ID must name a stored file that is still inside
     * the configured lifetime.
     */
    public function validateId(string $id): bool
    {
        if (!self::isValidId($id)) {
            return false;
        }

        $file = self::pathFor($this->dir, $id);

        if (!is_file($file)) {
            return false;
        }

        if ($this->maxLifetime > 0) {
            $modified = @filemtime($file);

            if (false === $modified || $modified < time() - $this->maxLifetime) {
                return false;
            }
        }

        return true;
    }

    /**
     * PHP calls this through session.lazy_write when the session data did not
     * change. Touch the file so its lifetime extends, without rewriting bytes.
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        $file = self::pathFor($this->dir, $id);

        if (is_file($file)) {
            return @touch($file);
        }

        return $this->write($id, $data);
    }
}
