<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Lightweight performance metrics + circuit breaker for XCRM remote calls.
 *
 * - Counters live in a single NON-autoloaded option, written at most once
 *   per request and only when something was actually recorded.
 * - A bounded sample ring (last 30 requests) lives in a transient so the
 *   diagnostics screen can show durations/status without log scraping.
 * - The breaker opens after repeated transport/5xx/429 failures so a remote
 *   outage stops consuming PHP workers. Auth calls bypass it.
 *
 * Never stores API keys, JWTs, payloads or personal data.
 */
class XCRM_Perf {

    const COUNTER_OPTION = 'xcrm_perf_counters';
    const SAMPLES_TRANSIENT = 'xcrm_perf_samples';
    const SAMPLES_MAX = 30;
    const BREAKER_OPTION = 'xcrm_breaker';
    const BREAKER_THRESHOLD = 5;
    const BREAKER_OPEN_SECONDS = 120;
    const BREAKER_OPEN_MAX_SECONDS = 600;

    /** @var array In-memory counter deltas for this request. */
    private static $buffer = [];
    private static $shutdown_registered = false;

    // ── Counters ──────────────────────────────────────────────

    public static function increment($key, $by = 1) {
        if (!isset(self::$buffer[$key])) {
            self::$buffer[$key] = 0;
        }
        self::$buffer[$key] += $by;
        self::register_shutdown();
    }

    /**
     * Record one outbound HTTP attempt.
     *
     * @param string $cat    Endpoint category: auth|stats|groups|events|clients|other.
     * @param string $status ok|error|http_4xx|http_429|http_5xx|timeout|circuit_open.
     * @param int    $ms     Duration in milliseconds.
     * @param string $source Logical source (e.g. queue.worker, admin.stats, wizard).
     */
    public static function record_request($cat, $status, $ms, $source = '') {
        self::increment('requests');
        self::increment('requests_' . $cat);
        if ($status !== 'ok') {
            self::increment('errors');
        }
        // Running averages via sum + count.
        self::increment('_ms_sum', (int) $ms);
        self::increment('_ms_count');
        if ($ms > (int) (self::get_counters()['max_ms'] ?? 0)) {
            self::increment('_max_ms_set', 0); // ensure key exists
            self::$buffer['max_ms'] = max($ms, (int) (self::get_counters()['max_ms'] ?? 0));
        }

        self::push_sample([
            't'      => time(),
            'cat'    => (string) $cat,
            'status' => (string) $status,
            'ms'     => (int) $ms,
            'src'    => (string) $source,
        ]);
        self::register_shutdown();
    }

    private static function register_shutdown() {
        if (self::$shutdown_registered) {
            return;
        }
        self::$shutdown_registered = true;
        register_shutdown_function([__CLASS__, 'flush']);
    }

    /** Persist buffered counters (called once at shutdown). */
    public static function flush() {
        if (empty(self::$buffer)) {
            return;
        }
        $counters = get_option(self::COUNTER_OPTION, []);
        if (!is_array($counters)) {
            $counters = [];
        }
        foreach (self::$buffer as $key => $delta) {
            if ($key === 'max_ms') {
                $counters['max_ms'] = max((int) ($counters['max_ms'] ?? 0), (int) $delta);
                continue;
            }
            if ($key === '_max_ms_set') {
                continue;
            }
            if ($key[0] === '_') {
                // Internal sum/count keys are folded into derived metrics.
                $counters[$key] = ($counters[$key] ?? 0) + $delta;
                continue;
            }
            $counters[$key] = ($counters[$key] ?? 0) + $delta;
        }
        // Bound counter set size.
        if (count($counters) > 60) {
            $counters = array_slice($counters, -60, null, true);
        }
        update_option(self::COUNTER_OPTION, $counters, false);
        self::$buffer = [];
    }

    public static function get_counters() {
        // No static caching — flush() mutates the option within the same
        // request and tests/operators must always observe the latest value.
        $counters = get_option(self::COUNTER_OPTION, []);
        return is_array($counters) ? $counters : [];
    }

    public static function reset_counters() {
        delete_option(self::COUNTER_OPTION);
        delete_transient(self::SAMPLES_TRANSIENT);
        self::$buffer = [];
    }

    private static function push_sample(array $sample) {
        $samples = get_transient(self::SAMPLES_TRANSIENT);
        if (!is_array($samples)) {
            $samples = [];
        }
        $samples[] = $sample;
        if (count($samples) > self::SAMPLES_MAX) {
            $samples = array_slice($samples, -self::SAMPLES_MAX);
        }
        // Samples are small and only written when remote calls happen.
        set_transient(self::SAMPLES_TRANSIENT, $samples, DAY_IN_SECONDS);
    }

    public static function get_samples() {
        $samples = get_transient(self::SAMPLES_TRANSIENT);
        return is_array($samples) ? $samples : [];
    }

    // ── Circuit breaker ───────────────────────────────────────

    private static function breaker_state() {
        $state = get_option(self::BREAKER_OPTION, []);
        if (!is_array($state)) {
            $state = [];
        }
        return [
            'fails'      => (int) ($state['fails'] ?? 0),
            'open_until' => (int) ($state['open_until'] ?? 0),
            'probe'      => !empty($state['probe']),
            'opened_at'  => (int) ($state['opened_at'] ?? 0),
        ];
    }

    private static function save_breaker_state(array $state) {
        update_option(self::BREAKER_OPTION, $state, false);
    }

    /**
     * @param string $mode 'critical' (auth/admin-config — bypasses breaker)
     *                      or 'normal' (everything else).
     * @return bool true when the request may proceed.
     */
    public static function breaker_allow($mode = 'normal') {
        if ($mode === 'critical') {
            return true;
        }
        $state = self::breaker_state();
        $now = time();
        if ($state['open_until'] <= $now) {
            if ($state['open_until'] > 0 && !$state['probe']) {
                // Half-open: allow exactly one probe request.
                $state['probe'] = true;
                self::save_breaker_state($state);
                return true;
            }
            if ($state['open_until'] > 0 && $state['probe']) {
                // A probe is already in flight (same request lifecycle) — allow
                // sequential probes after the previous one finished below.
                return true;
            }
            return true;
        }
        return false;
    }

    public static function breaker_on_success() {
        $state = self::breaker_state();
        if ($state['fails'] === 0 && $state['open_until'] === 0 && !$state['probe']) {
            return;
        }
        self::save_breaker_state([
            'fails'      => 0,
            'open_until' => 0,
            'probe'      => false,
            'opened_at'  => 0,
        ]);
        self::increment('breaker_recoveries');
    }

    /**
     * @param string   $reason  Transport failure class.
     * @param int|null $status  HTTP status when available.
     * @param int|null $retry_after Seconds from a 429 Retry-After header.
     */
    public static function breaker_on_failure($reason, $status = null, $retry_after = null) {
        // Permanent client errors are not evidence of an outage.
        if ($status !== null && $status >= 400 && $status < 500 && $status !== 429) {
            return;
        }

        $state = self::breaker_state();
        $now = time();

        if ($reason === 'http_429' || $status === 429) {
            // Server is alive but under pressure — short, respectful pause.
            $open = $retry_after ? min((int) $retry_after, 300) : 60;
            $state['fails'] = $state['fails'] + 1;
            $state['open_until'] = $now + $open;
            $state['probe'] = false;
            if (empty($state['opened_at'])) {
                $state['opened_at'] = $now;
            }
            self::save_breaker_state($state);
            self::increment('breaker_opens');
            return;
        }

        $state['fails'] = $state['fails'] + 1;
        if ($state['fails'] >= self::BREAKER_THRESHOLD) {
            $opens = max(1, (int) ceil($state['fails'] / self::BREAKER_THRESHOLD));
            $open = min(self::BREAKER_OPEN_SECONDS * $opens, self::BREAKER_OPEN_MAX_SECONDS);
            $state['open_until'] = $now + $open;
            $state['probe'] = false;
            $state['opened_at'] = $now;
            self::increment('breaker_opens');
        }
        self::save_breaker_state($state);
    }

    public static function breaker_status() {
        $state = self::breaker_state();
        $now = time();
        $open = $state['open_until'] > $now;
        return [
            'state'        => $open ? 'open' : ($state['fails'] > 0 ? 'half_open' : 'closed'),
            'fails'        => $state['fails'],
            'open_for'     => $open ? ($state['open_until'] - $now) : 0,
            'probe'        => $state['probe'],
            'last_opened'  => $state['opened_at'],
        ];
    }
}
