<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Durable background job queue — the SINGLE table for all async work.
 *
 * Job types (new installs / post-migration):
 *   event        server-side business events (batched delivery via track_batch)
 *   sync_user    WP user register/update sync (one HTTP per job)
 * Legacy types still drained after migration:
 *   event_order, register_client
 *
 * Design:
 * - Unique dedupe_key → idempotent enqueue.
 * - Atomic claim + lease token; leases expire → back to pending.
 * - Exponential backoff + jitter; max attempts → dead-letter.
 * - Events: claimed in batches, ONE HTTP per batch (events/ingest/batch/),
 *   per-event ack (accepted|rejected) applied to each row.
 * - Non-events: one HTTP per job (existing XCRM_Worker handlers).
 * - Bounded depth; critical types never shed under pressure.
 * - Retention: done 7d, dead 14d.
 *
 * Cron: recurring every 15 minutes (batch window for large sites) +
 * guarded single wake ~15s after a sync_user push (manual sync UX).
 * Event pushes do NOT single-wake — they accumulate for the batch.
 */
class XCRM_Queue {

    const RECURRING_HOOK = 'xcrm_queue_worker';
    const SINGLE_HOOK = 'xcrm_queue_worker_single';
    const CRON_INTERVAL = 'xcrm_fifteen_minutes';

    const PENDING_CAP = 20000;     // open jobs (pending+processing) before shed
    const PAYLOAD_MAX_BYTES = 65536;
    const LEASE_SECONDS = 180;
    const WORKER_TIME_BUDGET = 8;  // seconds for non-event jobs per run
    const WORKER_BATCH = 10;
    const RETENTION_DONE_DAYS = 7;
    const RETENTION_DEAD_DAYS = 14;

    /** Never shed under pressure. */
    const CRITICAL_TYPES = ['event', 'sync_user', 'event_order', 'register_client'];

    /** Batch delivery settings (filterable). */
    private static $event_defaults = [
        'default_batch_size'   => 50,
        'max_batch_size'       => 100,
        'max_payload_size'     => 524288,
        'max_runtime'          => 120,
        'max_attempts'         => 3,
        'attempt_timeouts'     => [10, 20, 40],
        'attempt_delay'        => 60,
        'max_queue_age_days'   => 7,
        'delivered_retention_days' => 14,
        'dead_retention_days'  => 30,
    ];

    const CONFIG_ERROR_OPTION = 'xcrm_events_config_error';
    const AUTH_PAUSE_OPTION   = 'xcrm_events_auth_pause_until';
    const AUTH_PAUSE_SECONDS  = 900;

    private static $table_checked = false;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'xcrm_queue';
    }

    public static function event_settings() {
        return apply_filters('xcrm_event_worker_settings', self::$event_defaults);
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
            self::ensure_event_columns($table);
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
            event_name VARCHAR(64) NOT NULL DEFAULT '',
            luid VARCHAR(64) NOT NULL DEFAULT '',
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
            KEY status_lease (status, lease_until),
            KEY job_status (job_type, status),
            KEY event_name (event_name)
        ) {$charset};";
        dbDelta($sql);
        self::$table_checked = true;
    }

    /** Older queue tables lack event_name/luid — add once (dbDelta-safe). */
    private static function ensure_event_columns($table) {
        global $wpdb;
        $cols = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);
        $cols = array_map('strtolower', (array) $cols);
        if (!in_array('event_name', $cols, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN event_name VARCHAR(64) NOT NULL DEFAULT '' AFTER payload");
        }
        if (!in_array('luid', $cols, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN luid VARCHAR(64) NOT NULL DEFAULT '' AFTER event_name");
        }
        if (!in_array('job_status', array_map('strtolower', (array) $wpdb->get_col("SHOW INDEX FROM {$table}", 2)), true)) {
            // Best-effort composite index; ignore failure if name differs.
            $wpdb->query("ALTER TABLE {$table} ADD KEY job_status (job_type, status)");
        }
    }

    // ── Scheduling ────────────────────────────────────────────

    public static function register_cron() {
        add_filter('cron_schedules', [__CLASS__, 'add_cron_schedule']);
        if (!wp_next_scheduled(self::RECURRING_HOOK)) {
            wp_schedule_event(time() + 90, self::CRON_INTERVAL, self::RECURRING_HOOK);
        }
        // One-shot migration from legacy outbox (idempotent).
        if (!get_option('xcrm_queue_migrated_from_outbox', false)) {
            self::migrate_from_outbox();
        }
    }

    public static function add_cron_schedule($schedules) {
        if (!isset($schedules[self::CRON_INTERVAL])) {
            $schedules[self::CRON_INTERVAL] = [
                'interval' => 900,
                'display'  => 'Every 15 minutes (XCRM queue)',
            ];
        }
        // Legacy names still registered so old cron entries keep working
        // until WP rewrites them on the next schedule refresh.
        if (!isset($schedules['xcrm_five_minutes'])) {
            $schedules['xcrm_five_minutes'] = [
                'interval' => 300,
                'display'  => 'Every 5 minutes (XCRM queue, legacy)',
            ];
        }
        if (!isset($schedules['xcrm_one_minute'])) {
            $schedules['xcrm_one_minute'] = [
                'interval' => 60,
                'display'  => 'Every minute (XCRM, legacy)',
            ];
        }
        return $schedules;
    }

    public static function unschedule() {
        $timestamp = wp_next_scheduled(self::RECURRING_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::RECURRING_HOOK);
        }
        wp_clear_scheduled_hook(self::SINGLE_HOOK);
        // Legacy outbox hooks (pre-merge installs).
        wp_clear_scheduled_hook('xcrm_events_outbox');
        wp_clear_scheduled_hook('xcrm_events_outbox_chained');
        wp_clear_scheduled_hook('xcrm_failed_events_recovery');
    }

    /**
     * Guarded near-real-time wake — ONLY for non-event jobs (sync_user).
     * Events wait for the 15-minute batch window (large-site design).
     */
    private static function schedule_wake($job_type = '') {
        if ($job_type === 'event') {
            return;
        }
        $next = (int) get_option('xcrm_queue_next_run', 0);
        if ($next > time()) {
            return;
        }
        $at = time() + 15;
        wp_schedule_single_event($at, self::SINGLE_HOOK);
        update_option('xcrm_queue_next_run', $at, false);
    }

    // ── Push ──────────────────────────────────────────────────

    /**
     * @param string   $job_type     event|sync_user|event_order|register_client
     * @param array    $payload      JSON-serializable (< 64KB).
     * @param string   $dedupe_key   Stable idempotency key (≤64 chars).
     * @param int      $max_attempts Retry budget.
     * @param int      $delay        Seconds until available.
     * @param array    $meta         Optional denormalized columns: {event_name, luid}
     * @return string 'inserted' | 'duplicate' | 'dropped'
     */
    public static function push($job_type, array $payload, $dedupe_key, $max_attempts = 5, $delay = 0, array $meta = []) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();

        $json = wp_json_encode($payload);
        if ($json === false || strlen($json) > self::PAYLOAD_MAX_BYTES) {
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }

        $dedupe_key = substr($dedupe_key, 0, 64);

        $depth = self::depth();
        $total = array_sum($depth);
        if ($total >= self::PENDING_CAP && !in_array($job_type, self::CRITICAL_TYPES, true)) {
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }
        if ($total >= self::PENDING_CAP * 2) {
            XCRM_Perf::increment('queue_dropped');
            return 'dropped';
        }

        $now = gmdate('Y-m-d H:i:s');
        $available = gmdate('Y-m-d H:i:s', time() + max(0, (int) $delay));

        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$table}
                (job_type, dedupe_key, payload, event_name, luid, status, attempts, max_attempts, available_at, lease_token, last_error, created_at, updated_at)
             VALUES (%s, %s, %s, %s, %s, 'pending', 0, %d, %s, '', '', %s, %s)",
            $job_type,
            $dedupe_key,
            $json,
            substr((string) ($meta['event_name'] ?? ''), 0, 64),
            substr((string) ($meta['luid'] ?? ''), 0, 64),
            max(1, (int) $max_attempts),
            $available,
            $now,
            $now
        ));

        if ($inserted) {
            XCRM_Perf::increment('queue_pushed');
            if ($job_type === 'event') {
                XCRM_Perf::increment('event_outbox_inserted');
            }
            self::schedule_wake($job_type);
            return 'inserted';
        }
        return 'duplicate';
    }

    /** Convenience: one behavioral event job (batched delivery). */
    public static function push_event(array $envelope, array $ctx, $dedupe_key = null) {
        $event_name = (string) ($envelope['event_name'] ?? '');
        $luid = (string) ($envelope['luid'] ?? '');
        if ($dedupe_key === null) {
            $dedupe_key = 'evt:' . wp_generate_uuid4();
        }
        $settings = self::event_settings();
        return self::push(
            'event',
            ['envelope' => $envelope, 'ctx' => $ctx],
            $dedupe_key,
            (int) $settings['max_attempts'],
            0,
            ['event_name' => $event_name, 'luid' => $luid]
        );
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

    /** Event-job status counts (diagnostics / failed page). */
    public static function event_counts() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $counts = ['pending' => 0, 'processing' => 0, 'retrying' => 0, 'delivered' => 0, 'dead' => 0];
        // Map queue statuses → outbox-shaped labels for the UI.
        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) AS c FROM {$table} WHERE job_type = 'event' GROUP BY status",
            ARRAY_A
        );
        foreach ((array) $rows as $row) {
            $s = $row['status'];
            if ($s === 'done') {
                $counts['delivered'] = (int) $row['c'];
            } elseif ($s === 'pending') {
                // pending covers both first attempt and scheduled retry.
                $counts['pending'] += (int) $row['c'];
            } elseif (isset($counts[$s])) {
                $counts[$s] = (int) $row['c'];
            }
        }
        return $counts;
    }

    public static function oldest_event_pending_age() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $oldest = $wpdb->get_var(
            "SELECT MIN(created_at) FROM {$table}
             WHERE job_type = 'event' AND status IN ('pending','processing')"
        );
        if (!$oldest) {
            return null;
        }
        $ts = strtotime($oldest . ' +00:00');
        return $ts ? max(0, time() - $ts) : null;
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

    /**
     * Latest queue rows for the health page (no full payload — status +
     * event_properties extracted from the envelope for display).
     *
     * @return array<int, array{id:int, job_type:string, status:string, attempts:int, event_name:string, event_properties:array, last_error:string, updated_at:string}>
     */
    public static function list_jobs($limit = 100, $status = '') {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $limit = max(1, min(200, (int) $limit));

        $where = '';
        $args = [];
        $allowed = ['pending', 'processing', 'done', 'dead'];
        if ($status !== '' && in_array($status, $allowed, true)) {
            $where = ' WHERE status = %s';
            $args[] = $status;
        }

        if ($args) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, job_type, status, attempts, event_name, payload, last_error, updated_at
                 FROM {$table}{$where}
                 ORDER BY id DESC
                 LIMIT %d",
                array_merge($args, [$limit])
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, job_type, status, attempts, event_name, payload, last_error, updated_at
                 FROM {$table}
                 ORDER BY id DESC
                 LIMIT %d",
                $limit
            ), ARRAY_A);
        }

        $out = [];
        foreach ((array) $rows as $row) {
            $props = [];
            $name = (string) $row['event_name'];
            if ($row['job_type'] === 'event' && !empty($row['payload'])) {
                $decoded = json_decode($row['payload'], true);
                if (is_array($decoded)) {
                    $envelope = $decoded['envelope'] ?? [];
                    if ($name === '' && !empty($envelope['event_name'])) {
                        $name = (string) $envelope['event_name'];
                    }
                    $props = isset($envelope['dynamic']['event_properties'])
                        && is_array($envelope['dynamic']['event_properties'])
                        ? $envelope['dynamic']['event_properties']
                        : [];
                }
            }
            $out[] = [
                'id'              => (int) $row['id'],
                'job_type'        => (string) $row['job_type'],
                'status'          => (string) $row['status'],
                'attempts'        => (int) $row['attempts'],
                'event_name'      => $name,
                'event_properties'=> $props,
                'last_error'      => (string) $row['last_error'],
                'updated_at'      => (string) $row['updated_at'],
            ];
        }
        return $out;
    }

    /** Manual recovery: dead → pending (attempts reset). Returns rows affected. */
    public static function retry_dead($limit = 50, $job_type = null) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $limit = max(1, min(200, (int) $limit));
        if ($job_type !== null) {
            $affected = $wpdb->query($wpdb->prepare(
                "UPDATE {$table}
                 SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, updated_at=%s
                 WHERE status='dead' AND job_type=%s ORDER BY updated_at ASC LIMIT %d",
                $now, $now, (string) $job_type, $limit
            ));
        } else {
            $affected = $wpdb->query($wpdb->prepare(
                "UPDATE {$table}
                 SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, updated_at=%s
                 WHERE status='dead' ORDER BY updated_at ASC LIMIT %d",
                $now, $now, $limit
            ));
        }
        if ($affected) {
            XCRM_Perf::increment('queue_retried_dead', (int) $affected);
            // Full pass when events are involved (run_quick skips event batches).
            self::run();
        }
        return (int) $affected;
    }

    // ── Event browser (admin AJAX) ────────────────────────────

    /**
     * Paginated event-job list (payload excluded).
     *
     * @param array $filters {status?, event_name?, luid?}
     * @return array{rows: array, total: int}
     */
    public static function list_events(array $filters = [], $page = 1, $per_page = 20) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $per_page = max(1, min(100, (int) $per_page));
        $page = max(1, (int) $page);

        $where = ["job_type = 'event'"];
        $args = [];
        // UI sends 'delivered'; queue stores 'done'. Normalize both.
        $status = (string) ($filters['status'] ?? '');
        if ($status === 'delivered') {
            $status = 'done';
        }
        $allowed = ['pending', 'processing', 'done', 'dead'];
        if ($status !== '' && in_array($status, $allowed, true)) {
            $where[] = 'status = %s';
            $args[] = $status;
        }
        if (!empty($filters['event_name'])) {
            $where[] = 'event_name = %s';
            $args[] = substr((string) $filters['event_name'], 0, 64);
        }
        if (!empty($filters['luid'])) {
            $where[] = 'luid = %s';
            $args[] = substr((string) $filters['luid'], 0, 64);
        }
        $where_sql = ' WHERE ' . implode(' AND ', $where);

        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}{$where_sql}",
            $args
        ));

        $args[] = $per_page;
        $args[] = ($page - 1) * $per_page;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, job_type, event_name, luid, status, attempts, max_attempts,
                    available_at, lease_until, last_error, created_at, updated_at
             FROM {$table}{$where_sql}
             ORDER BY id DESC
             LIMIT %d OFFSET %d",
            $args
        ));

        // Shape rows for the existing diagnostics JS contract.
        $shaped = [];
        foreach ((array) $rows as $row) {
            $shaped[] = [
                'id'           => (int) $row->id,
                'event_name'   => (string) $row->event_name,
                'luid'         => (string) $row->luid,
                'status'       => self::ui_status((string) $row->status),
                'attempts'     => (int) $row->attempts,
                'event_time'   => (string) $row->created_at,
                'last_http_code' => 0,
                'last_error'   => (string) $row->last_error,
            ];
        }
        return ['rows' => $shaped, 'total' => $total];
    }

    /** Map queue status → UI label used by diagnostics/failed JS. */
    private static function ui_status($status) {
        switch ($status) {
            case 'done':
                return 'delivered';
            case 'pending':
                return 'pending';
            case 'processing':
                return 'processing';
            case 'dead':
                return 'dead';
            default:
                return $status;
        }
    }

    /** Single event job row WITH payload (admin inspect). */
    public static function inspect_event($id) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d AND job_type = 'event'",
            (int) $id
        ));
        if (!$row) {
            return null;
        }
        // Shape for inspect JS: expose envelope fields at top level.
        $decoded = json_decode($row->payload, true);
        $envelope = is_array($decoded) && isset($decoded['envelope']) && is_array($decoded['envelope'])
            ? $decoded['envelope'] : [];
        return (object) [
            'id'           => (int) $row->id,
            'event_name'   => (string) ($row->event_name ?: ($envelope['event_name'] ?? '')),
            'luid'         => (string) ($row->luid ?: ($envelope['luid'] ?? '')),
            'status'       => self::ui_status((string) $row->status),
            'attempts'     => (int) $row->attempts,
            'event_time'   => (string) ($envelope['event_time'] ?? $row->created_at),
            'last_error'   => (string) $row->last_error,
            'created_at'   => (string) $row->created_at,
            'payload'      => (string) $row->payload,
        ];
    }

    /** Manual retry of selected event jobs (dead/pending-failed → pending). */
    public static function retry_event_ids(array $ids) {
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $in = implode(',', array_map('intval', array_slice(array_unique($ids), 0, 200)));
        $affected = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, last_error=''
             WHERE status IN ('dead','pending') AND job_type='event' AND id IN ({$in})",
            $now
        ));
        if ($affected) {
            XCRM_Perf::increment('event_outbox_manual_retry', $affected);
        }
        return $affected;
    }

    /** Free event jobs stuck in processing past their lease. */
    public static function recover_expired($limit = 500) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $limit = max(1, min(500, (int) $limit));
        $affected = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='pending', lease_token='', lease_until=NULL, available_at=%s, updated_at=%s
             WHERE job_type='event' AND status='processing'
               AND lease_until IS NOT NULL AND lease_until < %s
             LIMIT %d",
            $now, $now, $now, $limit
        ));
        return $affected;
    }

    // ── Failed events page (dead event jobs) ──────────────────

    public static function failed_counts() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $counts = ['failed' => 0, 'retryable' => 0, 'exhausted' => 0, 'oldest_failed_age' => null];
        $counts['failed'] = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE job_type='event' AND status='dead'"
        );
        // Queue dead rows are always retryable via retry_dead (manual/nightly).
        $counts['retryable'] = $counts['failed'];
        $counts['exhausted'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE job_type='event' AND status='dead' AND attempts >= %d",
            10
        ));
        $oldest = $wpdb->get_var(
            "SELECT MIN(updated_at) FROM {$table} WHERE job_type='event' AND status='dead'"
        );
        if ($oldest) {
            $ts = strtotime($oldest . ' +00:00');
            $counts['oldest_failed_age'] = $ts ? max(0, time() - $ts) : null;
        }
        return $counts;
    }

    public static function list_failed(array $filters = [], $page = 1, $per_page = 20) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $per_page = max(1, min(100, (int) $per_page));
        $page = max(1, (int) $page);

        $where = ["job_type = 'event'", "status = 'dead'"];
        $args = [];
        if (!empty($filters['event_name'])) {
            $where[] = 'event_name = %s';
            $args[] = substr((string) $filters['event_name'], 0, 64);
        }
        $where_sql = ' WHERE ' . implode(' AND ', $where);

        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}{$where_sql}",
            $args
        ));

        $args[] = $per_page;
        $args[] = ($page - 1) * $per_page;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, event_name, luid, status, attempts, last_error, created_at, updated_at
             FROM {$table}{$where_sql}
             ORDER BY id DESC
             LIMIT %d OFFSET %d",
            $args
        ));

        $shaped = [];
        foreach ((array) $rows as $row) {
            $shaped[] = [
                'id'         => (int) $row->id,
                'event_name' => (string) $row->event_name,
                'luid'       => (string) $row->luid,
                'status'     => 'failed',
                'retryable'  => 1,
                'attempts'   => (int) $row->attempts,
                'reason'     => (string) $row->last_error,
                'last_error' => (string) $row->last_error,
                'failed_at'  => (string) $row->updated_at,
                'created_at' => (string) $row->created_at,
            ];
        }
        return ['rows' => $shaped, 'total' => $total];
    }

    public static function inspect_failed($id) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE id = %d AND job_type = 'event' AND status = 'dead'",
            (int) $id
        ));
        if (!$row) {
            return null;
        }
        $decoded = json_decode($row->payload, true);
        $envelope = is_array($decoded) && isset($decoded['envelope']) && is_array($decoded['envelope'])
            ? $decoded['envelope'] : [];
        return (object) [
            'id'         => (int) $row->id,
            'event_name' => (string) ($row->event_name ?: ($envelope['event_name'] ?? '')),
            'luid'       => (string) ($row->luid ?: ($envelope['luid'] ?? '')),
            'status'     => 'failed',
            'retryable'  => 1,
            'attempts'   => (int) $row->attempts,
            'reason'     => (string) $row->last_error,
            'last_error' => (string) $row->last_error,
            'failed_at'  => (string) $row->updated_at,
            'created_at' => (string) $row->created_at,
            'payload'    => (string) $row->payload,
        ];
    }

    /** Requeue selected dead event jobs + drain immediately (full batch pass). */
    public static function retry_failed(array $ids) {
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $in = implode(',', array_map('intval', array_slice(array_unique($ids), 0, 200)));
        $affected = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, last_error=''
             WHERE status='dead' AND job_type='event' AND id IN ({$in})",
            $now
        ));
        if ($affected) {
            XCRM_Perf::increment('event_outbox_manual_retry', $affected);
            // Full pass (events + oneshot) — NOT run_quick, which skips events.
            self::run();
        }
        return $affected;
    }

    public static function delete_failed(array $ids) {
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $in = implode(',', array_map('intval', array_slice(array_unique($ids), 0, 200)));
        $deleted = (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE status='dead' AND job_type='event' AND id IN ({$in})"
        ));
        if ($deleted) {
            XCRM_Perf::increment('event_outbox_failed_deleted', $deleted);
        }
        return $deleted;
    }

    /** Nightly/manual recovery: requeue up to 500 dead event jobs. */
    public static function recover_failed_events($limit = 500) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $limit = max(1, min(500, (int) $limit));
        $requeued = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='pending', attempts=0, available_at=%s, lease_token='', lease_until=NULL, last_error=''
             WHERE status='dead' AND job_type='event'
             ORDER BY updated_at ASC LIMIT %d",
            $now, $limit
        ));
        if ($requeued) {
            XCRM_Perf::increment('event_outbox_failed_requeued', $requeued);
            // Full pass so requeued events leave immediately (run_quick skips events).
            self::run();
        }
        return $requeued;
    }

    // ── Consent purge (privacy) ───────────────────────────────

    public static function on_consent_updated($old_value, $value) {
        if (empty($value)) {
            self::purge_events();
        }
    }

    public static function on_consent_deleted($value = null) {
        self::purge_events();
    }

    /** Delete ALL stored event jobs (consent withdrawal). Bounded loops. */
    public static function purge_events() {
        if (!self::table_exists()) {
            return 0;
        }
        global $wpdb;
        $table = self::table();
        $deleted = 0;
        do {
            $n = (int) $wpdb->query(
                "DELETE FROM {$table} WHERE job_type = 'event' ORDER BY id ASC LIMIT 1000"
            );
            $deleted += $n;
        } while ($n >= 1000);
        if ($deleted) {
            XCRM_Perf::increment('event_outbox_purged', $deleted);
        }
        return $deleted;
    }

    private static function table_exists() {
        global $wpdb;
        $table = self::table();
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $found === $table;
    }

    // ── Migration from legacy outbox ──────────────────────────

    /**
     * One-shot: copy open + failed outbox rows into this queue as event
     * jobs, then DROP the outbox tables. Idempotent (guarded by option).
     * Old plugin versions keep their own tables until they upgrade —
     * no cross-version interference.
     */
    public static function migrate_from_outbox() {
        global $wpdb;
        $outbox = $wpdb->prefix . 'xcrm_outbox';
        $failed = $wpdb->prefix . 'xcrm_failed_events';
        $legacy = $wpdb->prefix . 'xcrm_event_queue';

        $outbox_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $outbox)) === $outbox);
        $failed_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $failed)) === $failed);
        $legacy_exists = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $legacy)) === $legacy);

        if (!$outbox_exists && !$failed_exists && !$legacy_exists) {
            update_option('xcrm_queue_migrated_from_outbox', 1, false);
            return;
        }

        self::maybe_create_table();
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $migrated = 0;

        // 1) Open outbox rows → event jobs (preserve original event_time in payload).
        if ($outbox_exists) {
            $rows = $wpdb->get_results(
                "SELECT id, company_pid, wp_user_id, client_pid, luid, event_name,
                        event_time, payload, status, attempts, created_at
                 FROM {$outbox}
                 WHERE status IN ('pending','processing','retrying')
                 ORDER BY id ASC LIMIT 5000",
                ARRAY_A
            );
            foreach ((array) $rows as $row) {
                $payload = (string) $row['payload'];
                // Queue payload shape already {envelope, ctx} — reuse as-is.
                $dedupe = 'mig:' . substr((string) $row['id'], 0, 50);
                $max_attempts = (int) self::event_settings()['max_attempts'];
                $available = $now;
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table}
                        (job_type, dedupe_key, payload, event_name, luid, status, attempts, max_attempts,
                         available_at, lease_token, last_error, created_at, updated_at)
                     VALUES ('event', %s, %s, %s, %s, 'pending', %d, %d, %s, '', '', %s, %s)",
                    $dedupe,
                    $payload,
                    substr((string) $row['event_name'], 0, 64),
                    substr((string) $row['luid'], 0, 64),
                    min((int) $row['attempts'], $max_attempts - 1),
                    $max_attempts,
                    $available,
                    (string) ($row['created_at'] ?: $now),
                    $now
                ));
                if ($inserted) {
                    $migrated++;
                }
            }
            // 2) Delivered outbox rows → done (keep history briefly).
            $wpdb->query(
                "INSERT IGNORE INTO {$table}
                    (job_type, dedupe_key, payload, event_name, luid, status, attempts, max_attempts,
                     available_at, lease_token, last_error, created_at, updated_at)
                 SELECT 'event', CONCAT('migd:', id), payload, event_name, luid, 'done', attempts, 3,
                        %s, '', '', created_at, %s
                 FROM {$outbox}
                 WHERE status = 'delivered'
                 ORDER BY id ASC LIMIT 5000",
                $now, $now
            );
            $wpdb->query("DROP TABLE IF EXISTS {$outbox}");
        }

        // 3) Failed store → dead event jobs.
        if ($failed_exists) {
            $rows = $wpdb->get_results(
                "SELECT id, luid, event_name, payload, attempts, reason, last_error, failed_at, created_at, retryable
                 FROM {$failed}
                 WHERE status = 'failed'
                 ORDER BY id ASC LIMIT 5000",
                ARRAY_A
            );
            foreach ((array) $rows as $row) {
                $status = ((int) $row['retryable'] === 1) ? 'dead' : 'dead';
                $dedupe = 'migf:' . substr((string) $row['id'], 0, 50);
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$table}
                        (job_type, dedupe_key, payload, event_name, luid, status, attempts, max_attempts,
                         available_at, lease_token, last_error, created_at, updated_at)
                     VALUES ('event', %s, %s, %s, %s, %s, %d, 3, %s, '', %s, %s, %s)",
                    $dedupe,
                    (string) $row['payload'],
                    substr((string) $row['event_name'], 0, 64),
                    substr((string) $row['luid'], 0, 64),
                    $status,
                    (int) $row['attempts'],
                    $now,
                    substr((string) ($row['last_error'] ?: $row['reason']), 0, 250),
                    (string) ($row['created_at'] ?: $now),
                    $now
                ));
                if ($inserted) {
                    $migrated++;
                }
            }
            $wpdb->query("DROP TABLE IF EXISTS {$failed}");
        }

        // 4) Legacy pre-outbox event queue table (very old installs).
        if ($legacy_exists) {
            $wpdb->query("DROP TABLE IF EXISTS {$legacy}");
        }

        delete_option('xcrm_outbox_db_version');
        delete_option('xcrm_event_queue_db_version');
        delete_option('xcrm_event_outbox_metrics');
        delete_option('xcrm_event_worker_lock');
        delete_option('xcrm_events_auth_pause_until');

        // Clear legacy cron entries.
        wp_clear_scheduled_hook('xcrm_events_outbox');
        wp_clear_scheduled_hook('xcrm_events_outbox_chained');
        wp_clear_scheduled_hook('xcrm_failed_events_recovery');

        update_option('xcrm_queue_migrated_from_outbox', 1, false);
        if ($migrated) {
            XCRM_Perf::increment('queue_pushed', $migrated);
        }
    }

    // ── Worker ────────────────────────────────────────────────

    public static function run() {
        self::maybe_create_table();
        $start = microtime(true);

        // Consent gate: purge stored events and skip delivery.
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            self::purge_events();
            return;
        }

        // Auth pause (config-class 401/403) — skip event delivery only.
        $auth_paused = (int) get_option(self::AUTH_PAUSE_OPTION, 0) > time();

        self::recover_expired_leases();
        self::recover_expired(); // event jobs stuck in processing

        // 1) Batch-deliver event jobs (the 15-minute batch window).
        if (!$auth_paused) {
            self::run_event_batches($start);
        }

        // 2) One-by-one non-event jobs (sync_user + legacy types).
        self::run_oneshot_jobs($start);

        // Cheap probabilistic retention sweep (~1 in 20 runs).
        if (wp_rand(1, 20) === 1) {
            self::cleanup();
        }
    }

    /**
     * Quick pass for the sync_user single-wake (SINGLE_HOOK).
     *
     * MUST NOT deliver event batches: those wait for the 15-minute
     * recurring window. Otherwise every user-sync wake would flush
     * events immediately and the batch window would be meaningless.
     */
    public static function run_quick() {
        self::maybe_create_table();
        $start = microtime(true);

        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            self::purge_events();
            return;
        }

        self::recover_expired_leases();
        self::run_oneshot_jobs($start);
    }

    /** Claim + deliver event jobs in batches (track_batch). */
    private static function run_event_batches($start) {
        $settings = self::event_settings();
        $budget = (float) $settings['max_runtime'];
        $batch_size = min(
            max(1, (int) $settings['default_batch_size']),
            max(1, (int) $settings['max_batch_size'])
        );

        while ((microtime(true) - $start) < $budget) {
            $token = bin2hex(random_bytes(8));
            $claimed = self::claim_events($batch_size, $token);
            if (!$claimed) {
                break;
            }
            $rows = self::claimed_events($token);
            if (!$rows) {
                continue;
            }

            $ready = [];
            foreach ($rows as $row) {
                if ((microtime(true) - $start) >= $budget) {
                    self::release_event($row, $token);
                    continue;
                }
                $prepared = self::prepare_event_row($row);
                if ($prepared['ready']) {
                    $ready[] = $prepared;
                } elseif (!empty($prepared['dead'])) {
                    self::mark_event_dead($row, $token, (string) $prepared['error']);
                } else {
                    self::fail_event($row, $token, (string) $prepared['error'], 0);
                }
            }

            foreach (self::chunk_events($ready, $batch_size, (int) $settings['max_payload_size']) as $chunk) {
                if ((microtime(true) - $start) >= $budget) {
                    foreach ($chunk as $item) {
                        self::release_event((object) ['id' => $item['id'], 'attempts' => $item['attempts']], $token);
                    }
                    continue;
                }
                $timeout = self::attempt_timeout($chunk[0]['attempts']);
                self::deliver_event_chunk($chunk, $token, $settings, $timeout);
            }
        }
    }

    /** Claim up to $limit event jobs (attempts++ at claim). */
    private static function claim_events($limit, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $lease = gmdate('Y-m-d H:i:s', time() + (int) self::event_settings()['max_runtime'] + 60);
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='processing', lease_token=%s, lease_until=%s, attempts=attempts+1, updated_at=%s
             WHERE job_type='event' AND status='pending' AND available_at <= %s
             ORDER BY id ASC
             LIMIT %d",
            $token, $lease, $now, $now, max(1, (int) $limit)
        ));
    }

    private static function claimed_events($token) {
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status='processing' AND lease_token=%s AND job_type='event' ORDER BY id ASC",
            $token
        ));
        return $rows ?: [];
    }

    private static function release_event($row, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='pending', lease_token='', lease_until=NULL, attempts=GREATEST(attempts-1,0), updated_at=%s
             WHERE id=%d AND lease_token=%s AND attempts > 0",
            $now, (int) $row->id, $token
        ));
    }

    private static function prepare_event_row($row) {
        $decoded = json_decode($row->payload, true);
        if (!is_array($decoded) || empty($decoded['envelope']) || !is_array($decoded['envelope'])) {
            return ['ready' => false, 'dead' => true, 'error' => 'invalid_payload'];
        }
        $envelope = $decoded['envelope'];
        $ctx = isset($decoded['ctx']) && is_array($decoded['ctx']) ? $decoded['ctx'] : [];

        $result = XCRM_Worker::outbox_prepare_identity($envelope, $ctx);
        if (empty($result['ok'])) {
            if (!empty($result['dead'])) {
                return ['ready' => false, 'dead' => true, 'error' => (string) ($result['error'] ?? 'identity_failed')];
            }
            return ['ready' => false, 'error' => (string) ($result['error'] ?? 'identity_failed')];
        }

        return [
            'ready'    => true,
            'id'       => (int) $row->id,
            'attempts' => (int) $row->attempts,
            'envelope' => $envelope,
            'order_id' => (int) ($ctx['order_id'] ?? 0),
            'meta_key' => (string) ($ctx['meta_key'] ?? ''),
        ];
    }

    private static function chunk_events(array $items, $max_count, $max_bytes) {
        $chunks = [];
        $current = [];
        $bytes = 2;
        foreach ($items as $item) {
            $item_bytes = strlen((string) wp_json_encode($item['envelope'])) + 1;
            if ($current && (count($current) >= $max_count || ($bytes + $item_bytes) > $max_bytes)) {
                $chunks[] = $current;
                $current = [];
                $bytes = 2;
            }
            $current[] = $item;
            $bytes += $item_bytes;
        }
        if ($current) {
            $chunks[] = $current;
        }
        return $chunks;
    }

    /** ONE track_batch HTTP per chunk → apply per-event ack to each job. */
    private static function deliver_event_chunk(array $chunk, $token, array $settings, $timeout) {
        if (!$chunk) {
            return;
        }

        $events_api = xcrm_events();
        if (!$events_api) {
            foreach ($chunk as $item) {
                self::fail_event_by_id($item['id'], $item['attempts'], $token, 'events_module_missing', 0);
            }
            return;
        }

        $envelopes = [];
        foreach ($chunk as $item) {
            $envelopes[] = $item['envelope'];
        }

        $response = $events_api->track_batch($envelopes, $timeout);
        XCRM_Perf::increment('requests');
        XCRM_Perf::increment('requests_events');

        $code = (int) ($response['http_code'] ?? 0);
        $success = !empty($response['success']);

        if (!empty($response['circuit_open'])) {
            self::retry_chunk($chunk, $token, 60, 'circuit_open', 0);
            return;
        }

        if ($success) {
            $ack = self::interpret_ack($response, $chunk);
            self::apply_event_ack($ack, $chunk, $token, $code);
            // Self-heal config banner on any success.
            delete_option(self::CONFIG_ERROR_OPTION);
            return;
        }

        $error = is_array($response)
            ? (string) ($response['message'] ?? $response['error'] ?? 'request_failed')
            : 'request_failed';
        if (is_array($response) && isset($response['error']) && is_string($response['error'])) {
            $error = $response['error'];
        }
        $error = 'http_' . $code . ': ' . $error;

        // Config/contract class → park dead + banner (no retry storm).
        if ($code === 400 || $code === 401 || $code === 403 || $code === 404
            || ($code >= 400 && $code < 500 && $code !== 408 && $code !== 413 && $code !== 429)) {
            update_option(self::CONFIG_ERROR_OPTION, [
                'code' => (int) $code, 'message' => $error, 'at' => time(),
            ], false);
            if ($code === 401 || $code === 403) {
                update_option(self::AUTH_PAUSE_OPTION, time() + self::AUTH_PAUSE_SECONDS, false);
            }
            foreach ($chunk as $item) {
                self::mark_event_dead_by_id($item['id'], $item['attempts'], $token, substr($error, 0, 250));
            }
            return;
        }
        if ($code === 429) {
            $retry_after = (int) ($response['retry_after'] ?? 0);
            self::retry_chunk($chunk, $token, $retry_after ?: (int) $settings['attempt_delay'], 'rate_limited', $code);
            return;
        }
        if ($code === 413) {
            // Split once down to singles, then give up on the single.
            if (count($chunk) > 1) {
                $half = (int) floor(count($chunk) / 2);
                self::deliver_event_chunk(array_slice($chunk, 0, $half), $token, $settings, $timeout);
                self::deliver_event_chunk(array_slice($chunk, $half), $token, $settings, $timeout);
                return;
            }
            foreach ($chunk as $item) {
                self::mark_event_dead_by_id($item['id'], $item['attempts'], $token, 'payload_too_large');
            }
            return;
        }
        // 408 / 5xx / transport → retry cycle.
        self::retry_chunk($chunk, $token, (int) $settings['attempt_delay'], $error, $code);
    }

    private static function interpret_ack(array $response, array $chunk) {
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $results = isset($data['results']) && is_array($data['results']) ? $data['results'] : null;
        if ($results === null) {
            return ['index_map' => [], 'all_accepted' => true];
        }
        $index_map = [];
        foreach ($results as $position => $result) {
            if (!is_array($result)) {
                continue;
            }
            $idx = isset($result['index']) ? (int) $result['index'] : (int) $position;
            $index_map[$idx] = $result;
        }
        return ['index_map' => $index_map, 'all_accepted' => false];
    }

    private static function apply_event_ack(array $ack, array $chunk, $token, $http_code) {
        if ($ack['all_accepted']) {
            foreach ($chunk as $item) {
                self::complete_event($item['id'], $token);
                if (!empty($item['order_id']) && !empty($item['meta_key'])) {
                    XCRM_Worker::mark_order_delivered($item['order_id'], $item['meta_key']);
                }
            }
            XCRM_Perf::increment('queue_done', count($chunk));
            return;
        }

        foreach ($chunk as $position => $item) {
            $result = $ack['index_map'][$position] ?? null;
            if ($result === null) {
                self::fail_event((object) ['id' => $item['id'], 'attempts' => $item['attempts']], $token, 'not_acknowledged', $http_code);
                continue;
            }
            $status = (string) ($result['status'] ?? '');
            if ($status === 'accepted' || $status === 'duplicate') {
                self::complete_event($item['id'], $token);
                if (!empty($item['order_id']) && !empty($item['meta_key'])) {
                    XCRM_Worker::mark_order_delivered($item['order_id'], $item['meta_key']);
                }
                XCRM_Perf::increment('queue_done');
            } else {
                self::mark_event_dead_by_id($item['id'], $item['attempts'], $token,
                    substr((string) ($result['error'] ?? $result['message'] ?? 'rejected'), 0, 250));
            }
        }
    }

    private static function complete_event($id, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='done', lease_token='', lease_until=NULL, last_error='', updated_at=%s
             WHERE id=%d AND lease_token=%s",
            $now, (int) $id, $token
        ));
    }

    private static function fail_event($row, $token, $error, $code, $delay = null) {
        self::fail_event_by_id((int) $row->id, (int) $row->attempts, $token, $error, $delay);
    }

    private static function fail_event_by_id($id, $attempts, $token, $error, $delay = null) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $settings = self::event_settings();
        $max = (int) $settings['max_attempts'];
        $attempts = (int) $attempts;

        if ($attempts >= $max) {
            self::mark_event_dead_by_id($id, $attempts, $token, $error);
            return;
        }

        if ($delay === null) {
            $base = min(300, 15 * (2 ** max(0, $attempts - 1)));
            $delay = $base + wp_rand(0, 10);
        }
        $delay = max(30, min(600, (int) $delay));
        $available = gmdate('Y-m-d H:i:s', time() + $delay);
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='pending', available_at=%s, lease_token='', lease_until=NULL,
             last_error=%s, updated_at=%s WHERE id=%d AND lease_token=%s",
            $available, substr((string) $error, 0, 250), $now, (int) $id, $token
        ));
        XCRM_Perf::increment('queue_retry');
    }

    private static function mark_event_dead($row, $token, $error) {
        self::mark_event_dead_by_id((int) $row->id, (int) $row->attempts, $token, $error);
    }

    private static function mark_event_dead_by_id($id, $attempts, $token, $error) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='dead', lease_token='', lease_until=NULL,
             last_error=%s, updated_at=%s WHERE id=%d AND lease_token=%s",
            substr((string) $error, 0, 250), $now, (int) $id, $token
        ));
        XCRM_Perf::increment('queue_dead');
        XCRM_Perf::increment('event_outbox_parked');
    }

    private static function retry_chunk(array $chunk, $token, $delay, $error, $code) {
        foreach ($chunk as $item) {
            self::fail_event((object) ['id' => $item['id'], 'attempts' => $item['attempts']], $token, $error, $code, $delay);
        }
    }

    /** Attempt N → timeout seconds (10/20/40). */
    public static function attempt_timeout($attempt) {
        $list = (array) (self::event_settings()['attempt_timeouts'] ?? [10, 20, 40]);
        $idx = max(1, (int) $attempt) - 1;
        return (int) ($list[$idx] ?? end($list));
    }

    /** Non-event jobs: existing one-by-one path (sync_user, legacy). */
    private static function run_oneshot_jobs($start) {
        $token = bin2hex(random_bytes(8));
        $claimed = self::claim(self::WORKER_BATCH, $token);
        $done = $failed = $dead = 0;

        foreach ($claimed as $job) {
            if ((microtime(true) - $start) >= self::WORKER_TIME_BUDGET) {
                break;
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
    }

    /** Claim non-event jobs only (events go through the batch path). */
    private static function claim($limit, $token) {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $lease = gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS);

        $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='processing', lease_token=%s, lease_until=%s, updated_at=%s
             WHERE status='pending' AND available_at <= %s AND job_type <> 'event'
             ORDER BY id ASC
             LIMIT %d",
            $token, $lease, $now, $now, (int) $limit
        ));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status='processing' AND lease_token=%s AND job_type <> 'event'",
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
                case 'sync_user':
                    return XCRM_Worker::handle_sync_user($payload);
                case 'event':
                case 'event_order':
                    // Legacy one-by-one event path (pre-batch rows still drain).
                    return XCRM_Worker::handle_event($payload);
                case 'register_client':
                    return XCRM_Worker::handle_register_client($payload);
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

    private static function recover_expired_leases() {
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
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
        $settings = self::event_settings();
        $done_before = gmdate('Y-m-d H:i:s', time() - self::RETENTION_DONE_DAYS * DAY_IN_SECONDS);
        $dead_before = gmdate('Y-m-d H:i:s', time() - max(self::RETENTION_DEAD_DAYS, (int) $settings['dead_retention_days']) * DAY_IN_SECONDS);
        $event_done_before = gmdate('Y-m-d H:i:s', time() - (int) $settings['delivered_retention_days'] * DAY_IN_SECONDS);

        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status='done' AND job_type <> 'event' AND updated_at < %s LIMIT 500", $done_before));
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status='done' AND job_type = 'event' AND updated_at < %s LIMIT 500", $event_done_before));
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE status='dead' AND updated_at < %s LIMIT 200", $dead_before));
    }

    /** Diagnostics snapshot (replaces the old outbox worker snapshot). */
    public static function diagnostics_snapshot() {
        $settings = self::event_settings();
        $metrics = get_option('xcrm_event_outbox_metrics', []);
        return [
            'counts'            => self::event_counts(),
            'oldest_pending'    => self::oldest_event_pending_age(),
            'lock'              => ['held' => false],
            'metrics'           => is_array($metrics) ? $metrics : [],
            'auth_paused_until' => (int) get_option(self::AUTH_PAUSE_OPTION, 0),
            'settings'          => [
                'worker_interval'    => 900,
                'default_batch_size' => $settings['default_batch_size'],
                'max_batch_size'     => $settings['max_batch_size'],
                'max_payload_size'   => $settings['max_payload_size'],
                'max_runtime'        => $settings['max_runtime'],
                'max_attempts'       => $settings['max_attempts'],
                'attempt_timeouts'   => $settings['attempt_timeouts'],
                'attempt_delay'      => $settings['attempt_delay'],
            ],
            'config_error' => get_option(self::CONFIG_ERROR_OPTION, null),
        ];
    }

    /** Drop the queue table (uninstall only). */
    public static function drop_table() {
        global $wpdb;
        $table = self::table();
        $wpdb->query("DROP TABLE IF EXISTS {$table}");
    }
}
