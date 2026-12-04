<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Durable event outbox — the source of truth for server-side XCRM event
 * delivery (spec: capture → persist → claim → batch → deliver →
 * acknowledge → retry/dead-letter → retention cleanup).
 *
 * Design (mirrors XCRM_Queue's proven house patterns):
 * - One row per business event (no dedupe key — event_id was removed
 *   from the system; producers own their own double-hook guards).
 * - Atomic claim: UPDATE ... SET status='processing', lock_token=<batch>,
 *   attempts=attempts+1 ... ORDER BY id ASC LIMIT n — concurrent workers
 *   can never claim the same row (InnoDB row locks re-evaluate the WHERE).
 * - Leases (locked_until) expire: crashed workers' rows return to
 *   retrying/dead — never permanently stuck.
 * - All timestamps stored in UTC (gmdate('Y-m-d H:i:s')).
 * - Bounded payloads (per-event cap) and bounded queue depth (shed with
 *   no row inserted — same semantics as XCRM_Queue).
 * - No autoloaded options: counters/locks live in non-autoloaded options.
 * - Retention: bounded DELETE ... LIMIT sweeps, never one huge DELETE.
 *
 * Statuses (outbox): pending | processing | retrying | delivered
 * Failure parking: rows that exhaust their attempt cycle or are permanently
 * rejected MOVE to {$prefix}xcrm_failed_events (see park()) — the outbox
 * never keeps dead rows after the batch rework.
 */
class XCRM_Event_Outbox {

    const TABLE_VERSION = 3;
    const FAILED_TABLE_VERSION = 3;
    const VERSION_OPTION = 'xcrm_outbox_db_version';
    const LEGACY_VERSION_OPTION = 'xcrm_event_queue_db_version';
    const LEGACY_TABLE = 'xcrm_event_queue';

    const PENDING_CAP = 20000;      // total rows allowed in pending+processing+retrying
    const PAYLOAD_MAX_BYTES = 60000; // per-event bound (fits comfortably in MEDIUMTEXT batches)
    const LEASE_SECONDS = 120;      // claim lease — recovered by the worker

    const ST_PENDING   = 'pending';
    const ST_PROCESSING = 'processing';
    const ST_RETRYING  = 'retrying';
    const ST_DELIVERED = 'delivered';
    const ST_DEAD      = 'dead';

    private static $table_checked = false;

    // ── Schema ────────────────────────────────────────────────

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'xcrm_outbox';
    }

    public static function failed_table() {
        global $wpdb;
        return $wpdb->prefix . 'xcrm_failed_events';
    }

    public static function maybe_create_table() {
        if (self::$table_checked) {
            return;
        }
        global $wpdb;
        $table = self::table();
        $legacy = $wpdb->prefix . self::LEGACY_TABLE;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        $table_exists = ($found === $table);
        // v1 installs stored the version under the legacy option name.
        $version = (int) get_option(self::VERSION_OPTION, 0);
        if (!$version) {
            $version = (int) get_option(self::LEGACY_VERSION_OPTION, 0);
        }

        if ($table_exists && $version >= self::TABLE_VERSION) {
            self::$table_checked = true;
            return;
        }

        // Upgrade from v1: RENAME (never DROP) so queued rows survive.
        if (!$table_exists) {
            $legacy_found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $legacy));
            if ($legacy_found === $legacy) {
                $wpdb->query("RENAME TABLE {$legacy} TO {$table}");
                $table_exists = true;
            }
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        // dbDelta creates on first install and ALTERs in place on upgrade —
        // safe to run every time the stored version lags behind the code.
        // It CANNOT drop columns/indexes: the v2→v3 event_id removal below
        // runs as explicit ALTERs after dbDelta.
        $sql = [];
        $sql[] = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            company_pid BIGINT UNSIGNED NOT NULL DEFAULT 0,
            wp_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            client_pid VARCHAR(64) NOT NULL DEFAULT '',
            luid VARCHAR(64) NOT NULL DEFAULT '',
            event_name VARCHAR(64) NOT NULL,
            event_time DATETIME NOT NULL,
            payload MEDIUMTEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pending',
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            next_attempt_at DATETIME NOT NULL,
            locked_until DATETIME NULL,
            lock_token VARCHAR(32) NOT NULL DEFAULT '',
            last_http_code SMALLINT NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY status_next (status, next_attempt_at),
            KEY status_lock (status, locked_until),
            KEY event_name (event_name),
            KEY luid (luid),
            KEY wp_user_id (wp_user_id),
            KEY sent_at (sent_at)
        ) {$charset};";
        $failed_table = self::failed_table();
        $sql[] = "CREATE TABLE {$failed_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            company_pid BIGINT UNSIGNED NOT NULL DEFAULT 0,
            wp_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            client_pid VARCHAR(64) NOT NULL DEFAULT '',
            luid VARCHAR(64) NOT NULL DEFAULT '',
            event_name VARCHAR(64) NOT NULL,
            event_time DATETIME NOT NULL,
            payload MEDIUMTEXT NOT NULL,
            reason VARCHAR(32) NOT NULL DEFAULT '',
            retryable TINYINT(1) NOT NULL DEFAULT 1,
            status VARCHAR(16) NOT NULL DEFAULT 'failed',
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            last_http_code SMALLINT NOT NULL DEFAULT 0,
            last_error VARCHAR(255) NOT NULL DEFAULT '',
            failed_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            requeued_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY retryable_status (retryable, status),
            KEY event_name (event_name),
            KEY created_at (created_at)
        ) {$charset};";
        dbDelta($sql);

        // v2→v3: drop the removed event_id column + its UNIQUE index from
        // pre-existing installs (dbDelta only adds/alters, never drops).
        // Fresh v3 installs never have the column → SHOW COLUMNS no-ops.
        // Separate statements: MySQL drops the dependent unique index with
        // the column, and one missing object must not abort the other.
        foreach ([$table, $failed_table] as $t) {
            $has_col = $wpdb->get_var($wpdb->prepare(
                "SHOW COLUMNS FROM {$t} LIKE %s", 'event_id'
            ));
            if ($has_col === 'event_id') {
                $wpdb->query("ALTER TABLE {$t} DROP INDEX event_id");
                $wpdb->query("ALTER TABLE {$t} DROP COLUMN event_id");
            }
        }

        // Schema versioning — non-autoloaded (new name; legacy removed).
        if (get_option(self::VERSION_OPTION, null) === null) {
            add_option(self::VERSION_OPTION, self::TABLE_VERSION, '', false);
        } else {
            update_option(self::VERSION_OPTION, self::TABLE_VERSION, false);
        }
        delete_option(self::LEGACY_VERSION_OPTION);
        self::$table_checked = true;
    }

    // ── Insert (capture side — never touches the network) ─────

    /**
     * Persist one event. No dedupe key — every call inserts (producers
     * own their double-hook guards, e.g. Woo order meta).
     *
     * @param array $row {company_pid, wp_user_id, client_pid, luid,
     *                    event_name, event_time (UTC mysql), payload (string),
     *                    created_at (UTC mysql)}
     * @return string 'inserted' | 'dropped' | 'rejected'
     */
    public static function insert(array $row) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();

        $event_name = substr((string) ($row['event_name'] ?? ''), 0, 64);
        $payload = (string) ($row['payload'] ?? '');

        if ($event_name === '' || $payload === '') {
            return 'rejected';
        }
        if (strlen($payload) > self::PAYLOAD_MAX_BYTES) {
            return 'rejected'; // bounded payload — producer must shrink it
        }

        // Bounded queue: shed when full (no row, no silent unbounded growth).
        $depth = self::counts();
        $open = $depth[self::ST_PENDING] + $depth[self::ST_PROCESSING] + $depth[self::ST_RETRYING];
        if ($open >= self::PENDING_CAP) {
            XCRM_Perf::increment('event_outbox_shed');
            return 'dropped';
        }

        $now = gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table}
                (company_pid, wp_user_id, client_pid, luid, event_name,
                 event_time, payload, status, attempts, next_attempt_at,
                 locked_until, lock_token, last_http_code, last_error, created_at, sent_at)
             VALUES (%d, %d, %s, %s, %s, %s, %s, 'pending', 0, %s, NULL, '', 0, '', %s, NULL)",
            (int) ($row['company_pid'] ?? 0),
            (int) ($row['wp_user_id'] ?? 0),
            substr((string) ($row['client_pid'] ?? ''), 0, 64),
            substr((string) ($row['luid'] ?? ''), 0, 64),
            $event_name,
            $row['event_time'] ?? $now,
            $payload,
            $row['event_time'] ?? $now, // available immediately (UTC)
            $row['created_at'] ?? $now
        ));

        if ($inserted) {
            XCRM_Perf::increment('event_outbox_inserted');
            return 'inserted';
        }
        return 'rejected';
    }

    // ── Claim / fetch ─────────────────────────────────────────

    /**
     * Atomically claim up to $limit eligible rows for this batch.
     * attempts increments at claim (crashed runs still burn an attempt →
     * poison events terminate in dead-letter, never loop forever).
     *
     * @return int rows claimed
     */
    public static function claim($limit, $token, $lease_seconds = null) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $lease = gmdate('Y-m-d H:i:s', time() + (int) ($lease_seconds ?: self::LEASE_SECONDS));

        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='processing', lock_token=%s, locked_until=%s, attempts=attempts+1
             WHERE status IN ('pending','retrying') AND next_attempt_at <= %s
               AND (locked_until IS NULL OR locked_until <= %s)
             ORDER BY id ASC
             LIMIT %d",
            $token, $lease, $now, $now, max(1, (int) $limit)
        ));
        return (int) $claimed;
    }

    /** Rows claimed under a batch token (and only those). */
    public static function claimed($token) {
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status='processing' AND lock_token=%s ORDER BY id ASC",
            $token
        ));
        return $rows ?: [];
    }

    /**
     * Rows whose claim lease expired (worker crashed mid-flight).
     * Always returns them to `retrying` — a crashed worker is NOT a
     * delivery failure: the row keeps its attempt budget (re-claim
     * increments). Never dead, never parked here.
     */
    public static function recover_expired($limit = 500) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $affected = $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = 'retrying',
                 next_attempt_at = %s,
                 lock_token = '',
                 locked_until = NULL,
                 last_error = 'lease_expired',
                 last_http_code = 0
             WHERE status='processing' AND locked_until IS NOT NULL AND locked_until < %s
             ORDER BY id ASC
             LIMIT %d",
            $now, $now, max(1, (int) $limit)
        ));
        return (int) $affected;
    }

    // ── Outcome updates (delivery side) ───────────────────────

    /** Backend accepted these events → delivered. */
    public static function mark_delivered(array $ids, $token, $http_code = 200) {
        if (!$ids) {
            return 0;
        }
        global $wpdb;
        $table = self::table();
        $now = gmdate('Y-m-d H:i:s');
        $in = implode(',', array_map('intval', $ids));
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status='delivered', sent_at=%s, lock_token='', locked_until=NULL,
                 last_http_code=%d, last_error=''
             WHERE status='processing' AND lock_token=%s AND id IN ({$in})",
            $now, (int) $http_code, $token
        ));
    }

    /**
     * Park rows: MOVE them from the outbox into xcrm_failed_events.
     * Used for attempt-cycle exhaustion (retryable), permanent rejections
     * (retryable=0), auth/config failures and queue-age expiry.
     *
     * Token-scoped when $token !== null (delivery side); unscoped when null
     * (aged/identity side — any open row). The move is two statements; a
     * crash between them leaves the row in BOTH tables (no dedupe key —
     * cleanup() sweeps the stale copy).
     *
     * @return int rows moved out of the outbox
     */
    public static function park(array $ids, $token, $reason, $retryable, $http_code = 0, $error = '') {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $outbox = self::table();
        $failed = self::failed_table();
        $in = implode(',', $ids);
        $now = gmdate('Y-m-d H:i:s');
        $reason = substr((string) $reason, 0, 32);
        $error = substr((string) $error, 0, 250);
        $retryable = $retryable ? 1 : 0;
        $http_code = (int) $http_code;

        if ($token !== null) {
            $scope = "status='processing' AND lock_token=%s";
            $scope_args = [(string) $token];
        } else {
            $scope = "status IN ('pending','retrying','processing')";
            $scope_args = [];
        }

        // attempts in the failed store counts RECOVERY cycles (starts at 0),
        // not delivery attempts — the original event_time/payload travel
        // byte-for-byte (original timestamps contract).
        $ins = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$failed}
                (company_pid, wp_user_id, client_pid, luid, event_name,
                 event_time, payload, reason, retryable, status, attempts,
                 last_http_code, last_error, failed_at, created_at, requeued_at)
             SELECT company_pid, wp_user_id, client_pid, luid, event_name,
                    event_time, payload, %s, %d, 'failed', 0,
                    %d, %s, %s, created_at, NULL
             FROM {$outbox}
             WHERE id IN ({$in}) AND {$scope}",
            array_merge(
                [$reason, $retryable, $http_code, $error, $now],
                $scope_args
            )
        ));
        if (false === $ins) {
            return 0; // never delete what was not parked
        }
        $moved = (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$outbox} WHERE id IN ({$in}) AND {$scope}",
            $scope_args
        ));
        if ($moved) {
            XCRM_Perf::increment('event_outbox_parked', $moved);
        }
        return $moved;
    }

    /**
     * Retryable failure → back to the schedule (attempts already counted
     * at claim). NEVER dead-letters: exhaustion parks via park() — the
     * caller (worker fail_item) decides when the budget is spent.
     */
    public static function schedule_retry($id, $token, $delay_seconds, $error, $http_code = 0) {
        global $wpdb;
        $table = self::table();
        $next = gmdate('Y-m-d H:i:s', time() + max(0, (int) $delay_seconds));
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = 'retrying',
                 next_attempt_at=%s, lock_token='', locked_until=NULL,
                 last_http_code=%d, last_error=%s
             WHERE status='processing' AND lock_token=%s AND id=%d",
            $next, (int) $http_code, substr((string) $error, 0, 250), $token, (int) $id
        ));
    }

    /**
     * Expire queue rows past max age into the FAILED STORE before claiming
     * (bounded, retryable=0 — age expiry is not a delivery failure).
     * Returns rows parked.
     */
    public static function expire_aged($max_age_days) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(1, (int) $max_age_days) * DAY_IN_SECONDS);
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$table}
             WHERE status IN ('pending','retrying') AND created_at < %s
             ORDER BY id ASC LIMIT 500",
            $cutoff
        ));
        if (!$ids) {
            return 0;
        }
        return self::park(array_map('intval', $ids), null, 'expired', 0, 0, 'max_queue_age_exceeded');
    }

    // ── Introspection (diagnostics) ───────────────────────────

    /** @return array{pending:int, processing:int, retrying:int, delivered:int, dead:int} */
    public static function counts() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $counts = [
            self::ST_PENDING => 0,
            self::ST_PROCESSING => 0,
            self::ST_RETRYING => 0,
            self::ST_DELIVERED => 0,
            self::ST_DEAD => 0,
        ];
        $rows = $wpdb->get_results("SELECT status, COUNT(*) AS c FROM {$table} GROUP BY status", ARRAY_A);
        foreach ((array) $rows as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['c'];
            }
        }
        return $counts;
    }

    /** Age in seconds of the oldest undelivered event (null when empty). */
    public static function oldest_pending_age() {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $oldest = $wpdb->get_var(
            "SELECT MIN(created_at) FROM {$table} WHERE status IN ('pending','retrying')"
        );
        if (!$oldest) {
            return null;
        }
        $ts = strtotime($oldest . ' +00:00');
        return $ts ? max(0, time() - $ts) : null;
    }

    /**
     * Paginated event list (payload intentionally excluded — inspect
     * fetches one row at a time; never load the full history into memory).
     *
     * @param array $filters {status?, event_name?, luid?, wp_user_id?}
     * @return array{rows: array, total: int}
     */
    public static function list_events(array $filters = [], $page = 1, $per_page = 20) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $per_page = max(1, min(100, (int) $per_page));
        $page = max(1, (int) $page);

        $where = [];
        $args = [];
        if (!empty($filters['status']) && in_array($filters['status'], [self::ST_PENDING, self::ST_PROCESSING, self::ST_RETRYING, self::ST_DELIVERED, self::ST_DEAD], true)) {
            $where[] = 'status = %s';
            $args[] = $filters['status'];
        }
        if (!empty($filters['event_name'])) {
            $where[] = 'event_name = %s';
            $args[] = substr((string) $filters['event_name'], 0, 64);
        }
        if (!empty($filters['luid'])) {
            $where[] = 'luid = %s';
            $args[] = substr((string) $filters['luid'], 0, 64);
        }
        if (!empty($filters['wp_user_id'])) {
            $where[] = 'wp_user_id = %d';
            $args[] = (int) $filters['wp_user_id'];
        }
        $where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        if ($args) {
            $total = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}{$where_sql}",
                $args
            ));
        } else {
            $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        }

        $args[] = $per_page;
        $args[] = ($page - 1) * $per_page;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, company_pid, wp_user_id, client_pid, luid, event_name,
                    event_time, status, attempts, next_attempt_at, locked_until,
                    last_http_code, last_error, created_at, sent_at
             FROM {$table}{$where_sql}
             ORDER BY id DESC
             LIMIT %d OFFSET %d",
            $args
        ));

        return ['rows' => $rows ?: [], 'total' => $total];
    }

    /** Single row WITH payload (admin inspection, capability-gated upstream). */
    public static function inspect($id) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $id));
    }

    /**
     * Manual retry: `retrying` → pending with a fresh attempt budget
     * (outbox rows are never `dead` anymore — failures park into the
     * failed store; `dead` stays in the WHERE only for rows written
     * before the table rename).
     */
    public static function retry_ids(array $ids) {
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
             SET status='pending', attempts=0, next_attempt_at=%s, lock_token='', locked_until=NULL,
                 last_error=''
             WHERE status IN ('dead','retrying') AND id IN ({$in})",
            $now
        ));
        if ($affected) {
            XCRM_Perf::increment('event_outbox_manual_retry', $affected);
        }
        return $affected;
    }

    // ── Failed-events store (parked rows) ─────────────────────

    /**
     * @return array{failed:int, retryable:int, exhausted:int, oldest_failed_age:?int}
     *         `exhausted` = recovery attempts at/over the nightly cap.
     */
    public static function failed_counts() {
        self::maybe_create_table();
        global $wpdb;
        $failed = self::failed_table();
        $counts = [
            'failed' => 0,
            'retryable' => 0,
            'exhausted' => 0,
            'oldest_failed_age' => null,
        ];
        $counts['failed'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$failed} WHERE status = %s", 'failed'
        ));
        $counts['retryable'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$failed} WHERE status = %s AND retryable = %d", 'failed', 1
        ));
        $counts['exhausted'] = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$failed} WHERE status = %s AND attempts >= %d", 'failed', 10
        ));
        $oldest = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(failed_at) FROM {$failed} WHERE status = %s", 'failed'
        ));
        if ($oldest) {
            $ts = strtotime($oldest . ' +00:00');
            $counts['oldest_failed_age'] = $ts ? max(0, time() - $ts) : null;
        }
        return $counts;
    }

    /**
     * Paginated failed list (payload excluded — inspect fetches one row).
     *
     * @param array $filters {event_name?, retryable?}
     * @return array{rows: array, total: int}
     */
    public static function list_failed(array $filters = [], $page = 1, $per_page = 20) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::failed_table();
        $per_page = max(1, min(100, (int) $per_page));
        $page = max(1, (int) $page);

        $where = [];
        $args = [];
        if (!empty($filters['event_name'])) {
            $where[] = 'event_name = %s';
            $args[] = substr((string) $filters['event_name'], 0, 64);
        }
        if (isset($filters['retryable']) && $filters['retryable'] !== '') {
            $where[] = 'retryable = %d';
            $args[] = ((int) $filters['retryable']) ? 1 : 0;
        }
        $where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        if ($args) {
            $total = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}{$where_sql}",
                $args
            ));
        } else {
            $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        }

        $args[] = $per_page;
        $args[] = ($page - 1) * $per_page;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, company_pid, wp_user_id, client_pid, luid, event_name,
                    event_time, reason, retryable, status, attempts, last_http_code,
                    last_error, failed_at, created_at, requeued_at
             FROM {$table}{$where_sql}
             ORDER BY id DESC
             LIMIT %d OFFSET %d",
            $args
        ));

        return ['rows' => $rows ?: [], 'total' => $total];
    }

    /** Single failed row WITH payload (admin inspection). */
    public static function inspect_failed($id) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::failed_table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $id));
    }

    /**
     * Eligible failed ids for (nightly) recovery: retryable, still
     * `failed`, recovery cycles below the failed_max_recovery_attempts
     * cap. Bounded — recovery never runs away.
     *
     * @return int[]
     */
    public static function retryable_ids($limit = 500) {
        self::maybe_create_table();
        global $wpdb;
        $failed = self::failed_table();
        $cap = (int) (XCRM_Event_Queue_Worker::settings()['failed_max_recovery_attempts'] ?? 10);
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$failed}
             WHERE retryable = %d AND status = %s AND attempts < %d
             ORDER BY id ASC LIMIT %d",
            1, 'failed', $cap, max(1, (int) $limit)
        ));
        return array_map('intval', (array) $ids);
    }

    /**
     * Manual/nightly requeue: eligible rows (retryable, not already
     * requeued) re-enter the outbox with the ORIGINAL event_time/payload;
     * the failed row flips to `requeued` with one more recovery cycle
     * counted. Bounded to 200 ids.
     *
     * @return int rows requeued
     */
    public static function retry_failed(array $ids) {
        $ids = array_slice(array_unique(array_map('intval', $ids)), 0, 200);
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $outbox = self::table();
        $failed = self::failed_table();
        $in = implode(',', $ids);
        $now = gmdate('Y-m-d H:i:s');

        // Plain INSERT — no dedupe key: the status flip below (failed →
        // requeued) makes a repeat call a no-op; a concurrent double-requeue
        // can still insert twice (accepted with the event_id removal).
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$outbox}
                (company_pid, wp_user_id, client_pid, luid, event_name,
                 event_time, payload, status, attempts, next_attempt_at,
                 locked_until, lock_token, last_http_code, last_error, created_at, sent_at)
             SELECT company_pid, wp_user_id, client_pid, luid, event_name,
                    event_time, payload, 'pending', 0, %s, NULL, '', 0, '', created_at, NULL
             FROM {$failed}
             WHERE id IN ({$in}) AND retryable = %d AND status = %s",
            $now, 1, 'failed'
        ));
        $n = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$failed}
             SET status='requeued', attempts=attempts+1, requeued_at=%s
             WHERE id IN ({$in}) AND retryable = %d AND status = %s",
            $now, 1, 'failed'
        ));
        if ($n) {
            XCRM_Perf::increment('event_outbox_failed_requeued', $n);
        }
        return $n;
    }

    /** Manual delete from the failed store (≤200 ids, bounded). */
    public static function delete_failed(array $ids) {
        $ids = array_slice(array_unique(array_map('intval', $ids)), 0, 200);
        if (!$ids) {
            return 0;
        }
        self::maybe_create_table();
        global $wpdb;
        $table = self::failed_table();
        $in = implode(',', $ids);
        $n = (int) $wpdb->query("DELETE FROM {$table} WHERE id IN ({$in}) LIMIT 200");
        if ($n) {
            XCRM_Perf::increment('event_outbox_failed_deleted', $n);
        }
        return $n;
    }

    // ── Consent / privacy ─────────────────────────────────────

    /**
     * Consent withdrawn (option set falsy or deleted) → purge ALL locally
     * stored event data (payloads are personal data).
     */
    public static function purge_all() {
        global $wpdb;
        $deleted = 0;
        // Never create a table just to purge it (fresh installs, uninstall).
        foreach ([self::table(), self::failed_table()] as $table) {
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($found !== $table) {
                continue;
            }
            // Bounded loop — never one unbounded DELETE.
            do {
                $n = (int) $wpdb->query("DELETE FROM {$table} ORDER BY id ASC LIMIT 1000");
                $deleted += $n;
            } while ($n >= 1000);
        }
        if ($deleted) {
            XCRM_Perf::increment('event_outbox_purged', $deleted);
        }
        return $deleted;
    }

    // ── Retention (bounded sweeps) ────────────────────────────

    /**
     * @param array $settings worker settings
     * @return array{payloads_emptied:int, rows_deleted:int, failed_deleted:int}
     */
    public static function cleanup(array $settings) {
        self::maybe_create_table();
        global $wpdb;
        $table = self::table();
        $failed = self::failed_table();
        $payload_days = max(1, (int) $settings['delivered_payload_retention_days']);
        $delivered_days = max(1, (int) $settings['delivered_retention_days']);
        $dead_days = max(1, (int) $settings['dead_retention_days']);
        $failed_days = max(1, (int) ($settings['failed_retention_days'] ?? 30));

        $payload_cutoff = gmdate('Y-m-d H:i:s', time() - $payload_days * DAY_IN_SECONDS);
        $delivered_cutoff = gmdate('Y-m-d H:i:s', time() - $delivered_days * DAY_IN_SECONDS);
        $dead_cutoff = gmdate('Y-m-d H:i:s', time() - $dead_days * DAY_IN_SECONDS);
        $failed_cutoff = gmdate('Y-m-d H:i:s', time() - $failed_days * DAY_IN_SECONDS);

        // 1) Delivered payloads expire first (metadata stays for policy) —
        //    rows already past full retention are left for the DELETE below.
        $emptied = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET payload = ''
             WHERE status='delivered' AND sent_at IS NOT NULL AND sent_at < %s AND sent_at >= %s AND payload <> ''
             ORDER BY id ASC LIMIT 500",
            $payload_cutoff, $delivered_cutoff
        ));
        // 2) Delivered rows past full retention.
        $deleted = (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE status='delivered' AND sent_at < %s LIMIT 500",
            $delivered_cutoff
        ));
        // 3) Dead-letter rows past investigation window (legacy pre-park rows).
        $deleted += (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE status='dead' AND created_at < %s LIMIT 500",
            $dead_cutoff
        ));
        // 4) Failed-store retention (anchor = original capture time).
        $failed_deleted = (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$failed} WHERE created_at < %s LIMIT 500",
            $failed_cutoff
        ));

        return [
            'payloads_emptied' => $emptied,
            'rows_deleted' => $deleted,
            'failed_deleted' => $failed_deleted,
        ];
    }

    /** Drop the outbox + failed-events tables (uninstall only). */
    public static function drop_table() {
        global $wpdb;
        $table  = self::table();
        $failed = self::failed_table();
        $wpdb->query("DROP TABLE IF EXISTS {$table}");
        $wpdb->query("DROP TABLE IF EXISTS {$failed}");
        delete_option(self::VERSION_OPTION);
        delete_option(self::LEGACY_VERSION_OPTION);
    }

    // ── Consent withdrawal (privacy) ──────────────────────────

    /** update_option(xcrm_data_consent, falsy) → purge all stored events. */
    public static function on_consent_updated($old_value, $value) {
        if (empty($value)) {
            self::purge_all();
        }
    }

    /** delete_option(xcrm_data_consent) → the consent record no longer
     *  exists → get_option() falls back to false → withdrawal → purge. */
    public static function on_consent_deleted($value = null) {
        self::purge_all();
    }
}
