<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Durable, bounded background job queue backed by a dedicated indexed
 * database table (NOT autoloaded options).
 *
 * Design:
 * - Unique dedupe_key gives idempotent enqueue (one purchase = one job).
 * - Atomic claim via UPDATE ... ORDER BY ... LIMIT with a lease token so
 *   concurrent workers never process the same row twice.
 * - Leases expire: crashed workers' jobs return to pending (counted as an
 *   attempt to guarantee termination).
 * - Exponential backoff with jitter; strict max attempts → dead-letter.
 * - Bounded queue: non-critical jobs are dropped when the cap is hit;
 *   critical job types (purchase/order/sync) are always accepted while
 *   capacity remains.
 * - Retention: done jobs kept 7 days (dedupe window), dead 14 days.
 *
 * Cron: recurring every 5 minutes + a guarded single event ~15s after a
 * push (never duplicates: guarded by the xcrm_queue_next_run option).
 */
class XCRM_Queue {

    const RECURRING_HOOK = 'xcrm_queue_worker';
    const SINGLE_HOOK = 'xcrm_queue_worker_single';
    const CRON_INTERVAL = 'xcrm_five_minutes';

    const PENDING_CAP = 5000;      // total rows allowed in pending+processing
    const PAYLOAD_MAX_BYTES = 65536;
    const LEASE_SECONDS = 120;
    const WORKER_TIME_BUDGET = 8;  // seconds per cron run
    const WORKER_BATCH = 10;
    const RETENTION_DONE_DAYS = 7;
    const RETENTION_DEAD_DAYS = 14;

    /** Job types that must never be dropped under pressure. */
    const CRITICAL_TYPES = ['event_order', 'sync_user', 'register_client'];

    private static $table_checked = false;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'xcrm_queue';
    }

    // ── Schema ────────────────────────────────────────────────

    public static function maybe_create_table() {
        if (self::$table_checked) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($found === $table) {
            self::$table_checked = true;
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_type VARCHAR(32) NOT NULL DEFAULT 'event',
            dedupe_key VARCHAR(64) NOT NULL,
            payload LONGTEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
            available_at DATETIME NOT NULL,
            lease_until DATETIME NULL,
            lease_token VARCHAR(32) NOT NULL DEFAULT '',
            last_error VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY dedupe_key (dedupe_key),
            KEY status_available (status, available_at),
            KEY status_lease (status, lease_until)
        ) {$charset};";
        dbDelta($sql);
        self::$table_checked = true;
    }

    // ── Scheduling ────────────────────────────────────────────

    public static function register_cron() {
        add_filter('cron_schedules', [__CLASS__, 'add_cron_schedule']);
        if (!wp_next_scheduled(self::RECURRING_HOOK)) {
            wp_schedule_event(time() + 60, self::CRON_INTERVAL, self::RECURRING_HOOK);
        }
    }

    public static function add_cron_schedule($schedules) {
        if (!isset($schedules[self::CRON_INTERVAL])) {
            $schedules[self::CRON_INTERVAL] = [
                'interval' => 300,
                'display'  => 'Every 5 minutes (XCRM queue)',
            ];
        }
        return $schedules;
    }

    public static function unschedule() {
        $timestamp = wp_next_scheduled(self::RECURRING_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::RECURRING_HOOK);
        }
    }

    /** Guarded near-real-time wake-up: one single event at a time. */
    private static function schedule_wake() {
        $next = (int) get_option('xcrm_queue_next_run', 0);
        if ($next > time()) {
            return; // already scheduled — never duplicate schedules
        }
        $at = time() + 15;
        wp_schedule_single_event($at, self::SINGLE_HOOK);
        update_option('xcrm_queue_next_run', $at, false);
    }

    // ── Push ──────────────────────────────────────────────────

    /**
     * @param string $job_type     event|event_order|register_client|sync_user
     * @param array  $payload      JSON-serializable job payload (< 64KB).
     * @param string $dedupe_key   Stable idempotency key (≤64 chars).
     * @param int    $max_attempts Retry budget.
     * @param int    $delay        Seconds until the job becomes available.
     * @return string 'inserted' | 'duplicate' (already queued/delivered) | 'dropped'
     */
    public static function push($job_type, array $payload, $dedupe_key, $max_attempts = 5, $delay = 0) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();

        $json = wp_json_encode($payload);
        if ($json === false || strlen($json) > self::PAYLOAD_MAX_BYTES) {
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }

        $dedupe_key = substr($dedupe_key, 0, 64);

        // Bounded queue: shed non-critical work when full.
        $depth = self::depth();
        $total = array_sum($depth);
        if ($total >= self::PENDING_CAP && !in_array($job_type, self::CRITICAL_TYPES, true)) {
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }
        if ($total >= self::PENDING_CAP * 2) {
            // Absolute hard cap — even critical jobs wait for room.
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }

        $now = gmdate('Y-m-d H:i:s');
        $available = gmdate('Y-m-d H:i:s', time() + max(0, (int) $delay));

        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$table}
                (job_type, dedupe_key, payload, status, attempts, max_attempts, available_at, lease_token, last_error, created_at, updated_at)
             VALUES (%s, %s, %s, 'pending', 0, %d, %s, '', '', %s, %s)",
            $job_type,
            $dedupe_key,
            $json,
            max(1, (int) $max_attempts),
            $available,
            $now,
            $now
        ));

        if ($inserted) {
            XCRM_Perf::increment('queue_pushed');
            self::schedule_wake();
            return 'inserted';
        }
        // Duplicate dedupe_key (already queued/delivered within retention) — success by design.
        return 'duplicate';
    }

    // ── Introspection ─────────────────────────────────────────

    public static function depth() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results("SELECT status, COUNT(*) AS c FROM {$table} GROUP BY status", ARRAY_A);
        $depth = ['pending' => 0, 'processing' => 0, 'done' => 0, 'dead' => 0];
        foreach ((array) $rows as $row) {
            $depth[$row['status']] = (int) $row['c'];
        }
        return $depth;
    }

    public static function recent_dead($limit = 10) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $limit = max(1, min(50, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, job_type, attempts, last_error, updated_at
             FROM {$table} WHERE status = 'dead' ORDER BY updated_at DESC LIMIT %d",
            $limit
        ), ARRAY_A);
        return $rows ?: [];
    }

    /** Manual recovery: dead → pending (attempts reset). Returns rows affected. */
    public static function retry_dead($limit = 50) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $affected = $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, updated_at=%s
             WHERE status='dead' ORDER BY updated_at ASC LIMIT %d",
            $now, $now, max(1, min(200, (int) $limit))
        ));
        if ($affected) {
            XCRM_Perf::increment('queue_retried_dead', (int) $affected);
            self::schedule_wake();
        }
        return (int) $affected;
    }

    // ── Worker ────────────────────────────────────────────────

    public static function run() {
        self::maybe_create_table();
        $start = microtime(true);

        self::recover_expired_leases();

        $token = bin2hex(random_bytes(8));
        $claimed = self::claim(self::WORKER_BATCH, $token);
        $done = $failed = $dead = 0;

        foreach ($claimed as $job) {
            if ((microtime(true) - $start) >= self::WORKER_TIME_BUDGET) {
                break; // leave the rest for the next run — bounded work
            }
            $result = self::execute($job);
            if (!empty($result['ok'])) {
                self::complete($job->id, $token);
                $done++;
            } elseif (!empty($result['dead'])) {
                self::mark_dead($job, $token, (string) ($result['error'] ?? 'failed'));
                $dead++;
            } else {
                self::fail($job, $token, (string) ($result['error'] ?? 'failed'), !empty($result['delay']));
                $failed++;
            }
        }

        if ($done) {
            XCRM_Perf::increment('queue_done', $done);
        }
        if ($failed) {
            XCRM_Perf::increment('queue_failed', $failed);
        }
        if ($dead) {
            XCRM_Perf::increment('queue_dead', $dead);
        }

        // Cheap probabilistic retention sweep (~1 in 20 runs).
        if (wp_rand(1, 20) === 1) {
            self::cleanup();
        }
    }

    /**
     * Atomic claim: flip pending → processing with a unique lease token.
     *
     * @return array<int, object>
     */
    private static function claim($limit, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $lease = gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS);

        $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='processing', lease_token=%s, lease_until=%s, updated_at=%s
             WHERE status='pending' AND available_at <= %s
             ORDER BY id ASC
             LIMIT %d",
            $token, $lease, $now, $now, (int) $limit
        ));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status='processing' AND lease_token=%s",
            $token
        ));
        return $rows ?: [];
    }

    private static function execute($job) {
        $payload = json_decode($job->payload, true);
        if (!is_array($payload)) {
            return ['ok' => false, 'dead' => true, 'error' => 'invalid_payload'];
        }
        try {
            switch ($job->job_type) {
                case 'event':
                case 'event_order':
                    return XCRM_Worker::handle_event($payload);
                case 'register_client':
                    return XCRM_Worker::handle_register_client($payload);
                case 'sync_user':
                    return XCRM_Worker::handle_sync_user($payload);
                default:
                    return ['ok' => false, 'dead' => true, 'error' => 'unknown_job_type'];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'dead' => false, 'error' => 'exception: ' . substr($e->getMessage(), 0, 120)];
        }
    }

    private static function complete($id, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='done', lease_token='', lease_until=NULL, last_error='', updated_at=%s
             WHERE id=%d AND lease_token=%s",
            $now, $id, $token
        ));
    }

    /**
     * Retryable failure → exponential backoff with jitter, or dead-letter
     * when the attempt budget is exhausted.
     */
    private static function fail($job, $token, $error, $explicit_delay = 0) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $attempts = (int) $job->attempts + 1;

        if ($attempts >= (int) $job->max_attempts) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status='dead', attempts=%d, lease_token='', lease_until=NULL,
                 last_error=%s, updated_at=%s WHERE id=%d AND lease_token=%s",
                $attempts, substr($error, 0, 250), $now, $job->id, $token
            ));
            XCRM_Perf::increment('queue_dead');
            return;
        }

        if ($explicit_delay) {
            $delay = max(30, min(600, (int) $explicit_delay));
        } else {
            $base = min(300, 15 * (2 ** ($attempts - 1)));
            $delay = $base + wp_rand(0, 10);
        }
        $available = gmdate('Y-m-d H:i:s', time() + $delay);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='pending', attempts=%d, available_at=%s,
             lease_token='', lease_until=NULL, last_error=%s, updated_at=%s
             WHERE id=%d AND lease_token=%s",
            $attempts, $available, substr($error, 0, 250), $now, $job->id, $token
        ));
        XCRM_Perf::increment('queue_retry');
    }

    private static function mark_dead($job, $token, $error) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='dead', attempts=%d, lease_token='', lease_until=NULL,
             last_error=%s, updated_at=%s WHERE id=%d AND lease_token=%s",
            (int) $job->attempts + 1, substr($error, 0, 250), $now, $job->id, $token
        ));
        XCRM_Perf::increment('queue_dead');
    }

    /** Return jobs whose lease expired (worker crashed mid-flight). */
    private static function recover_expired_leases() {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        // Count each expiry as an attempt so crashed jobs cannot loop forever.
        // NOTE: MySQL evaluates SET assignments left→right — status MUST be
        // assigned before attempts so the CASE sees the pre-increment value.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = CASE WHEN attempts + 1 >= max_attempts THEN 'dead' ELSE 'pending' END,
                 attempts = attempts + 1,
                 available_at = %s,
                 lease_token = '',
                 lease_until = NULL,
                 last_error = 'lease_expired',
                 updated_at = %s
             WHERE status='processing' AND lease_until IS NOT NULL AND lease_until < %s",
            $now, $now, $now
        ));
    }

    /** Retention sweep — bounded deletes. */
    public static function cleanup() {
        global $wpdb;
        $table = self::table();
        $done_before = gmdate('Y-m-d H:i:s', time() - self::RETENTION_DONE_DAYS * DAY_IN_SECONDS);
        $dead_before = gmdate('Y-m-d H:i:s', time() - self::RETENTION_DEAD_DAYS * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status='done' AND updated_at < %s LIMIT 500", $done_before));
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status='dead' AND updated_at < %s LIMIT 200", $dead_before));
    }

    /** Drop the queue table (uninstall only). */
    public static function drop_table() {
        global $wpdb;
        $table = self::table();
        $wpdb->query("DROP TABLE IF EXISTS {$table}");
    }
}
