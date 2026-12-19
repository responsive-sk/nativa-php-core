<?php

declare(strict_types = 1);

/**
 * Session configuration.
 *
 * Sessions are started LAZILY — middleware (CSRF, auth) and services call
 * session_start() only when they actually need the session.
 */

use Modules\Core\Infrastructure\Env;
use Modules\Core\Infrastructure\Session\FileSessionHandler;

require_once __DIR__ . '/../src/Modules/Core/Infrastructure/Session/FileSessionHandler.php';

$sessionName = Env::get('SESSION_NAME', 'nativa_core') ?? 'nativa_core';
$sessionLifetime = Env::int('SESSION_LIFETIME', 1209600);

$sessionSecureValue = Env::get('SESSION_SECURE');
$sessionSecure = (null === $sessionSecureValue || '' === $sessionSecureValue)
    ? Env::isHttps()
    : Env::bool('SESSION_SECURE', false);

ini_set('session.name', $sessionName);
ini_set('session.use_strict_mode', '1');
// The cookie travels on the Response, not in a PHP header. Cache limiter
// headers would force every response that touches the session uncacheable.
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '1');
ini_set('session.cache_limiter', '');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $sessionSecure ? '1' : '0');
ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
ini_set('session.lazy_write', '1');
ini_set('session.auto_start', '0');
ini_set('session.serialize_handler', 'php_serialize');

// Session storage directory.
$sessionPath = APP_BASE_PATH . '/storage/sessions';
if (!is_dir($sessionPath)) {
    if (!@mkdir($sessionPath, 0o775, true) && !is_dir($sessionPath)) {
        error_log('[session] Failed to create session save path: ' . $sessionPath . ' — falling back to system temp.');
        $sessionPath = sys_get_temp_dir();
    }
}
ini_set('session.save_path', $sessionPath);

// Session files written by PHP's legacy `php` handler store concatenated
// `key|serialized-value` pairs; `php_serialize` expects one serialized array.
// The current request's file is converted once before PHP opens the session.
$serializedEnd = static function (string $payload, int $offset) use (&$serializedEnd): ?int {
    $length = strlen($payload);

    if ($offset < 0 || $offset >= $length) {
        return null;
    }

    $type = $payload[$offset];

    if ('N' === $type) {
        return ';' === ($payload[$offset + 1] ?? '') ? $offset + 2 : null;
    }

    if (in_array($type, ['b', 'i', 'd', 'r', 'R'], true)) {
        $end = strpos($payload, ';', $offset);

        return false === $end ? null : $end + 1;
    }

    if ('s' === $type || 'E' === $type) {
        $pattern = 's' === $type ? '/\Gs:(\d+):"/' : '/\GE:(\d+):"/';

        if (1 !== preg_match($pattern, $payload, $match, 0, $offset)) {
            return null;
        }

        $start = $offset + strlen($match[0]);
        $end = $start + (int) $match[1];

        if ($end + 2 > $length || '";' !== substr($payload, $end, 2)) {
            return null;
        }

        return $end + 2;
    }

    if ('a' === $type) {
        if (1 !== preg_match('/\Ga:(\d+):\{/', $payload, $match, 0, $offset)) {
            return null;
        }

        $position = $offset + strlen($match[0]);

        for ($i = 0, $pairs = (int) $match[1] * 2; $i < $pairs; $i++) {
            $position = $serializedEnd($payload, $position);

            if (null === $position) {
                return null;
            }
        }

        return '}' === ($payload[$position] ?? '') ? $position + 1 : null;
    }

    if ('O' === $type) {
        if (1 !== preg_match('/\GO:(\d+):"/', $payload, $match, 0, $offset)) {
            return null;
        }

        $start = $offset + strlen($match[0]);
        $classEnd = $start + (int) $match[1];

        if ($classEnd + 2 > $length || '":' !== substr($payload, $classEnd, 2)) {
            return null;
        }

        $colon = strpos($payload, ':', $classEnd + 2);

        if (false === $colon) {
            return null;
        }

        $countRaw = substr($payload, $classEnd + 2, $colon - $classEnd - 2);

        if (1 !== preg_match('/^\d+$/', $countRaw) || '{' !== ($payload[$colon + 1] ?? '')) {
            return null;
        }

        $position = $colon + 2;
        $count = (int) $countRaw;

        for ($i = 0; $i < $count * 2; $i++) {
            $position = $serializedEnd($payload, $position);

            if (null === $position) {
                return null;
            }
        }

        return '}' === ($payload[$position] ?? '') ? $position + 1 : null;
    }

    return null;
};

$migrateLegacySession = static function (string $payload) use ($serializedEnd): ?string {
    $length = strlen($payload);
    $offset = 0;
    $data = [];

    while ($offset < $length) {
        $pipe = strpos($payload, '|', $offset);

        if (false === $pipe || $pipe === $offset) {
            return null;
        }

        $key = substr($payload, $offset, $pipe - $offset);
        $offset = $pipe + 1;
        $end = $serializedEnd($payload, $offset);

        if (null === $end) {
            return null;
        }

        $raw = substr($payload, $offset, $end - $offset);
        $value = @unserialize($raw);

        if (false === $value && 'b:0;' !== $raw) {
            return null;
        }

        $data[$key] = $value;
        $offset = $end;
    }

    return serialize($data);
};

// An inbound session ID must name a stored file that is still inside the
// configured lifetime. PHP's native file handler checks that the file exists
// (strict mode) but not how old it is, so an expired file that GC has not yet
// removed could still resume. Unknown, malformed or expired IDs are refused
// before PHP opens the session; an expired file is removed.
$sessionId = $_COOKIE[$sessionName] ?? null;

if (null !== $sessionId) {
    $sessionFile = is_string($sessionId) && FileSessionHandler::isValidId($sessionId)
        ? FileSessionHandler::pathFor($sessionPath, $sessionId)
        : null;

    if (null === $sessionFile || !is_file($sessionFile)) {
        unset($_COOKIE[$sessionName]);
    } else {
        $sessionModified = @filemtime($sessionFile);

        if (false === $sessionModified || $sessionModified < time() - $sessionLifetime) {
            @unlink($sessionFile);
            unset($_COOKIE[$sessionName]);
        } else {
            $handle = @fopen($sessionFile, 'c+');

            if (false !== $handle) {
                if (flock($handle, LOCK_EX)) {
                    $prefix = fread($handle, 2);

                    if (is_string($prefix) && 'a:' !== $prefix) {
                        $raw = $prefix . stream_get_contents($handle);
                        $migrated = '' === $raw ? null : $migrateLegacySession($raw);

                        if (null !== $migrated) {
                            rewind($handle);
                            ftruncate($handle, 0);
                            fwrite($handle, $migrated);
                            fflush($handle);
                        }
                    }

                    flock($handle, LOCK_UN);
                }

                fclose($handle);
            }
        }
    }
}

// The custom handler preserves PHP's shutdown write and GC, while saving
// only modified or resumed sessions. The inbound cookie, when valid, becomes
// the session ID PHP opens lazily on the first session_start().
$sessionHandler = new FileSessionHandler($sessionPath, $sessionLifetime);
session_set_save_handler($sessionHandler, true);

if (isset($_COOKIE[$sessionName]) && is_string($_COOKIE[$sessionName]) && FileSessionHandler::isValidId($_COOKIE[$sessionName])) {
    session_id($_COOKIE[$sessionName]);
}

// NOTE: session_start() is intentionally NOT called here.
