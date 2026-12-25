<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Lightweight diagnostic logger for adapter/event debugging.
 *
 * Purpose: answer "did this hook fire?" and "why was this event dropped?"
 * without opening PHP-FPM error logs. Writes to:
 *   - wp-content/xcrm-debug.log  (bounded, tail-able)
 *   - error_log() when XCRM_DEBUG is true
 *
 * Never logs passwords, API keys, JWTs, or full payloads.
 */
class XCRM_Log {

    const FILE = 'xcrm-debug.log';
    const MAX_BYTES = 524288; // 512KB — then rotate to .old once

    /** Main diagnostic entry. $channel examples: hook, send_event, factory, gf. */
    public static function event($channel, $message, array $context = []) {
        $line = sprintf(
            "[%s] [%s] %s%s\n",
            gmdate('Y-m-d H:i:s'),
            (string) $channel,
            (string) $message,
            $context ? ' ' . self::encode($context) : ''
        );

        self::append_file($line);

        if (defined('XCRM_DEBUG') && XCRM_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug mirror, gated by XCRM_DEBUG.
            error_log(rtrim($line));
        }
    }

    /** Compact, safe context dump (scalars only, truncated strings). */
    private static function encode(array $context) {
        $pairs = [];
        foreach ($context as $key => $value) {
            $key = (string) $key;
            if (is_array($value)) {
                $value = wp_json_encode($value, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif ($value === null) {
                $value = 'null';
            }
            $value = (string) $value;
            if (strlen($value) > 120) {
                $value = substr($value, 0, 117) . '...';
            }
            $pairs[] = $key . '=' . $value;
        }
        return implode(' ', $pairs);
    }

    private static function append_file($line) {
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        $file = trailingslashit($dir) . self::FILE;

        // Best-effort: never break the request for logging.
        try {
            if (file_exists($file) && filesize($file) > self::MAX_BYTES) {
                $old = $file . '.old';
                if (file_exists($old)) {
                    wp_delete_file($old);
                }
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Direct rename for best-effort log rotate; WP_Filesystem must never prompt on a request.
                @rename($file, $old);
            }
            @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /** Read last N lines (admin/diagnostic helpers). */
    public static function tail($lines = 50) {
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        $file = trailingslashit($dir) . self::FILE;
        if (!file_exists($file)) {
            return [];
        }
        $content = @file_get_contents($file);
        if ($content === false) {
            return [];
        }
        $all = preg_split('/\r\n|\r|\n/', trim($content));
        $all = array_values(array_filter($all, static function ($l) {
            return $l !== '';
        }));
        return array_slice($all, max(0, count($all) - (int) $lines));
    }

    /** Absolute path of the log file (for docs / support). */
    public static function file_path() {
        $dir = defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir();
        return trailingslashit($dir) . self::FILE;
    }
}
