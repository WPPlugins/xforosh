<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Centralized caching policy for XCRM remote reads.
 *
 * - Transient-based (works without a persistent object cache).
 * - Keys are normalized: company id + endpoint + params + demo mode are
 *   always part of the key (company/demo isolation).
 * - Stale-while-error: a longer-lived stale copy is kept so backend outages
 *   serve last-known analytics instead of failing.
 * - Stampede control: an atomic add_option() lock lets concurrent identical
 *   requests share one in-flight fetch (waiters poll briefly, then fall back
 *   to stale or proceed rather than deadlock).
 * - Never caches auth/OTP/JWT data — only GET reads of non-sensitive
 *   analytics/metadata endpoints.
 */
class XCRM_Cache {

    const LOCK_TTL_SECONDS = 15;
    const STALE_MULTIPLIER = 6;

    /** Per-endpoint TTL overrides (seconds). Default below. */
    private static $ttls = [
        'stats/data-readiness' => 30,
        'groups/'              => 1800,
    ];
    private static $default_ttl = 60;

    public static function ttl_for($endpoint) {
        foreach (self::$ttls as $prefix => $ttl) {
            if (strpos($endpoint, $prefix) === 0) {
                return $ttl;
            }
        }
        return self::$default_ttl;
    }

    private static function key_for(array $parts) {
        return 'xcrm_c_' . md5(wp_json_encode($parts));
    }

    /**
     * @param array    $parts Key components (company, endpoint, params, demo...).
     * @param int      $ttl   Fresh TTL in seconds.
     * @param callable $fetch Producer — must return the API response array.
     * @return mixed
     */
    public static function remember(array $parts, $ttl, $fetch) {
        $key = self::key_for($parts);
        $stale_key = $key . '_s';

        $cached = get_transient($key);
        if ($cached !== false) {
            XCRM_Perf::increment('cache_hit');
            return $cached;
        }
        XCRM_Perf::increment('cache_miss');

        // Atomic stampede lock (add_option INSERT is atomic in WP).
        $lock_key = $key . '_l';
        $got_lock = add_option($lock_key, time(), '', 'no');

        if (!$got_lock) {
            // Another identical request is fetching — wait briefly for it.
            for ($i = 0; $i < 6; $i++) {
                usleep(250000); // 250ms × 6 = max 1.5s
                $cached = get_transient($key);
                if ($cached !== false) {
                    XCRM_Perf::increment('cache_hit');
                    return $cached;
                }
            }
            // Lock holder is slow/gone: fall back to stale if we have it.
            $stale = get_transient($stale_key);
            if ($stale !== false) {
                XCRM_Perf::increment('cache_stale');
                return $stale;
            }
            // Proceed without lock — better a slow response than a deadlock.
        }

        try {
            $value = call_user_func($fetch);
        } catch (\Throwable $e) {
            delete_option($lock_key);
            $stale = get_transient($stale_key);
            if ($stale !== false) {
                XCRM_Perf::increment('cache_stale');
                return $stale;
            }
            throw $e;
        }

        $is_failure = is_array($value) && isset($value['success']) && $value['success'] === false;

        if (!$is_failure && $value !== null && $value !== false) {
            set_transient($key, $value, $ttl);
            set_transient($stale_key, $value, $ttl * self::STALE_MULTIPLIER);
        }

        delete_option($lock_key);

        if ($is_failure) {
            $stale = get_transient($stale_key);
            if ($stale !== false) {
                XCRM_Perf::increment('cache_stale');
                return $stale;
            }
        }

        return $value;
    }

    /** Drop cached reads (e.g. after demo-mode toggle or disconnect). */
    public static function flush_group($prefix = 'xcrm_c_') {
        // Transients have no wildcard delete without object-cache internals;
        // bump a generation token so old keys become unreachable instead.
        $gen = (int) get_option('xcrm_cache_gen', 0) + 1;
        update_option('xcrm_cache_gen', $gen, false);
    }

    public static function generation() {
        return (int) get_option('xcrm_cache_gen', 0);
    }

    /**
     * Include the cache generation in every key so flush_group() invalidates
     * all cached reads atomically.
     */
    public static function key_parts(array $parts) {
        return array_merge(['g' => self::generation()], $parts);
    }
}
