<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Controlled background BATCH worker for the event outbox.
 *
 * One run: lock → recover leases → expire aged rows → claim a bounded
 * batch (atomic, leased, token-scoped) → per-row identity pre-processing
 * (off the request path) → assemble ONE backend-compatible batch envelope
 * → ONE HTTP request (per-attempt timeout) → interpret the acknowledgment
 * → delivered / scheduled retry / PARKED in the failed store / split on
 * 413 — all inside a fixed runtime budget. Never one request per event,
 * never the whole queue in memory, never unlimited concurrency.
 *
 * Attempt cycle: a row gets max_attempts (3) delivery tries — each run
 * uses the next timeout (10/20/40s) and a fixed attempt_delay (60s)
 * between tries — then PARKS in xcrm_failed_events (retryable flag says
 * whether nightly/manual recovery should requeue it). Config/contract
 * failures (400/401/403/404) park immediately + set a banner (stop +
 * alert), never enter the cycle.
 *
 * Scheduling: server cron / WP-CLI preferred (wp xcrm events-run),
 * WP-Cron fallback (60s recurring, registered exactly once).
 *
 * Batch contract (POST {API}/api2/v1/events/ingest/batch/, via
 * XCRM_Events_API::track_batch):
 *   request  {"events": [envelope, ...]}   ≤50 default / ≤100 max, ≤512 KB
 *   response 2xx with data.results = [{index, status:
 *            accepted|rejected, errors?}, ...] → PER-EVENT ack,
 *            INDEX-MAPPED (position is authoritative);
 *            accepted → delivered, rejected → PARKED retryable=0;
 *            an event missing from results → the attempt cycle.
 *            2xx WITHOUT data.results   → all-or-nothing ack: the whole
 *            batch is treated as accepted (documented backend dependency:
 *            partial acknowledgment requires results — see
 *            docs/systems/event-outbox.md).
 */
class XCRM_Event_Queue_Worker {

    const HOOK = 'xcrm_events_outbox';
    const CRON_INTERVAL = 'xcrm_one_minute';

    const LOCK_OPTION = 'xcrm_event_worker_lock';
    const AUTH_PAUSE_OPTION = 'xcrm_events_auth_pause_until';
    const METRICS_OPTION = 'xcrm_event_outbox_metrics';
    const AUTH_PAUSE_SECONDS = 900;

    /** Spec §4/§batch-contract initial settings — override via apply_filters. */
    private static $defaults = [
        'worker_interval'                => 60,
        'max_batch_size'                 => 100,       // hard ceiling (backend contract)
        'default_batch_size'             => 50,        // claim size (min(default, ceiling))
        'max_payload_size'               => 524288,    // 512 KB
        'max_runtime'                    => 120,       // seconds per run (fits a 40s attempt)
        'max_concurrent_workers'         => 1,
        'connection_timeout'             => 3,
        // Attempt cycle: each run of a row uses the next timeout (10/20/40s).
        'attempt_timeouts'               => [10, 20, 40],
        // Fixed delay between attempts of one row (no jitter).
        'attempt_delay'                  => 60,
        // Delivery tries before a row PARKS in the failed store.
        'max_attempts'                   => 3,
        'max_queue_age_days'             => 7,
        'delivered_payload_retention_days' => 3,
        'delivered_retention_days'       => 14,
        'dead_retention_days'            => 30,
        // Failed store: retention + nightly-recovery safety cap.
        'failed_retention_days'          => 30,
        'failed_max_recovery_attempts'   => 10,
    ];

    /** Config-error banner option (400/401/403/404 → stop + alert). */
    const CONFIG_ERROR_OPTION = 'xcrm_events_config_error';
    /** One-shot after-success chaining hook (post-run 30s follow-up). */
    const CHAINED_HOOK = 'xcrm_events_outbox_chained';
    /** Nightly failed-store recovery hook (03:00 site time). */
    const RECOVERY_HOOK = 'xcrm_failed_events_recovery';

    /** @var array per-run metric accumulator (persisted once per run) */
    private $metrics_delta = ['requests' => 0, 'delivered' => 0, 'retries' => 0, 'deads' => 0, 'batch_events' => 0];
    private $start_time = 0;
    private $auth_paused = false;

    public static function settings() {
        return apply_filters('xcrm_event_worker_settings', self::$defaults);
    }

    /** Settings snapshot for AJAX surfaces (admin pages read this). */
    public static function settings_snapshot() {
        return self::settings();
    }

    /**
     * Per-attempt timeout (seconds): attempt 1→10, 2→20, 3+→40 (clamped).
     * The 400/401/403/404 config class does not enter this cycle at all.
     */
    public function attempt_timeout($attempt) {
        $list = (array) (self::settings()['attempt_timeouts'] ?? [10, 20, 40]);
        $idx  = max(1, (int) $attempt) - 1;
        return (int) ($list[$idx] ?? end($list));
    }

    // ── Scheduling ────────────────────────────────────────────

    public static function register_cron() {
        add_filter('cron_schedules', [__CLASS__, 'add_cron_schedule']);
        if (!wp_next_scheduled(self::HOOK)) { // exactly once — never duplicate
            wp_schedule_event(time() + 90, self::CRON_INTERVAL, self::HOOK);
        }
        self::schedule_nightly(); // idempotent — next 03:00 site time
    }

    /**
     * Arm the nightly failed-store recovery at next 03:00 in the SITE
     * timezone (idempotent: only schedules when nothing is pending).
     */
    public static function schedule_nightly() {
        if (wp_next_scheduled(self::RECOVERY_HOOK)) {
            return;
        }
        $now  = new DateTimeImmutable('now', wp_timezone());
        $today_03 = $now->setTime(3, 0, 0);
        $next = ($now < $today_03) ? $today_03 : $now->modify('tomorrow 03:00');
        wp_schedule_single_event($next->getTimestamp(), self::RECOVERY_HOOK);
    }

    public static function add_cron_schedule($schedules) {
        if (!isset($schedules[self::CRON_INTERVAL])) {
            $schedules[self::CRON_INTERVAL] = [
                'interval' => 60,
                'display'  => 'Every minute (XCRM event outbox)',
            ];
        }
        return $schedules;
    }

    public static function unschedule() {
        wp_clear_scheduled_hook(self::HOOK);
        wp_clear_scheduled_hook(self::CHAINED_HOOK);
        wp_clear_scheduled_hook(self::RECOVERY_HOOK);
    }

    /**
     * Nightly/manual recovery of the failed store: requeue up to 500
     * eligible rows (ORIGINAL event_time/payload), run one worker pass
     * over them, re-arm the nightly hook. Consent-gated.
     *
     * @return array{requeued:int, delivered:int, elapsed:float}
     */
    public static function recover_failed() {
        $start = microtime(true);
        $stats = ['requeued' => 0, 'delivered' => 0, 'elapsed' => 0.0];

        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            $stats['elapsed'] = microtime(true) - $start;
            self::schedule_nightly();
            return $stats;
        }

        XCRM_Event_Outbox::maybe_create_table();
        $ids = XCRM_Event_Outbox::retryable_ids(500);
        foreach (array_chunk($ids, 200) as $chunk) { // retry_failed caps at 200/call
            $stats['requeued'] += (int) XCRM_Event_Outbox::retry_failed($chunk);
        }

        if ($stats['requeued'] > 0) {
            $run = (new self())->run();
            $stats['delivered'] = (int) ($run['delivered'] ?? 0);
        }

        // A full page of candidates → chain another recovery pass in 60s
        // (bounded follow-up, never a storm).
        if (count($ids) >= 500 && !wp_next_scheduled(self::CHAINED_HOOK)) {
            wp_schedule_single_event(time() + 60, self::CHAINED_HOOK);
        }

        self::schedule_nightly(); // re-arm for tomorrow 03:00
        $stats['elapsed'] = microtime(true) - $start;
        return $stats;
    }

    /** WP-Cron action entry for RECOVERY_HOOK. */
    public static function run_recovery_hook() {
        self::recover_failed();
    }

    /** WP-CLI entry: wp xcrm events-run [--format=summary|json] */
    public static function cli_run($args = [], $assoc_args = []) {
        $worker = new self();
        $stats = $worker->run();
        if (($assoc_args['format'] ?? '') === 'json') {
            echo wp_json_encode($stats) . "\n";
        } else {
            printf(
                "claimed=%d delivered=%d retried=%d parked=%d requests=%d elapsed=%.2fs\n",
                (int) $stats['claimed'], (int) $stats['delivered'], (int) $stats['retried'],
                (int) $stats['parked'], (int) $stats['requests'], (float) $stats['elapsed']
            );
        }
    }

    /** WP-CLI entry: wp xcrm failed-recover [--format=table|json] */
    public static function cli_recover($args = [], $assoc_args = []) {
        $stats = self::recover_failed();
        if (($assoc_args['format'] ?? '') === 'json') {
            echo wp_json_encode($stats) . "\n";
        } else {
            printf(
                "requeued=%d delivered=%d elapsed=%.2fs\n",
                (int) $stats['requeued'], (int) $stats['delivered'], (float) $stats['elapsed']
            );
        }
    }

    // ── Run ───────────────────────────────────────────────────

    /** WP-Cron action entry (static → instance run). */
    public static function run_hook() {
        $worker = new self();
        $worker->run();
    }

    /**
     * @return array run stats (also used by WP-CLI output)
     */
    public function run() {
        $settings = self::settings();
        $this->start_time = microtime(true);
        $stats = ['claimed' => 0, 'delivered' => 0, 'retried' => 0, 'parked' => 0, 'requests' => 0, 'elapsed' => 0.0];

        // Consent withdrawn → purge local event data and stop (privacy gate).
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            XCRM_Event_Outbox::purge_all();
            $stats['elapsed'] = microtime(true) - $this->start_time;
            return $stats;
        }

        // Auth failures pause delivery instead of retrying every event.
        $pause_until = (int) get_option(self::AUTH_PAUSE_OPTION, 0);
        if ($pause_until > time()) {
            $stats['paused_until'] = $pause_until;
            $stats['elapsed'] = microtime(true) - $this->start_time;
            return $stats;
        }

        XCRM_Event_Outbox::maybe_create_table();

        // Lease recovery + age expiry BEFORE claiming (bounded).
        XCRM_Event_Outbox::recover_expired();
        XCRM_Event_Outbox::expire_aged((int) $settings['max_queue_age_days']);

        $lock_ttl = (int) $settings['max_runtime'] + 30;
        $lock_token = self::acquire_lock($lock_ttl, (int) $settings['max_concurrent_workers']);
        if (!$lock_token) {
            $stats['skipped'] = 'locked';
            $stats['elapsed'] = microtime(true) - $this->start_time;
            return $stats;
        }

        try {
            $stats = $this->process($settings, $stats);
        } finally {
            self::release_lock($lock_token);
        }

        // A successful delivery clears the config-error banner (self-healing).
        if (!empty($stats['delivered'])) {
            delete_option(self::CONFIG_ERROR_OPTION);

            // Keep draining without waiting a full minute: if rows remain
            // open, chain one follow-up run at +30s (guarded — at most one
            // chain pending at any time).
            $counts = XCRM_Event_Outbox::counts();
            $open = (int) ($counts[XCRM_Event_Outbox::ST_PENDING] ?? 0)
                  + (int) ($counts[XCRM_Event_Outbox::ST_RETRYING] ?? 0);
            if ($open > 0 && !wp_next_scheduled(self::CHAINED_HOOK)) {
                wp_schedule_single_event(time() + 30, self::CHAINED_HOOK);
            }
        }

        // Persist metrics + bounded retention sweep (probabilistic, ~1/10 runs).
        $this->persist_metrics($stats);
        if (wp_rand(1, 10) === 1) {
            XCRM_Event_Outbox::cleanup($settings);
        }

        $stats['elapsed'] = microtime(true) - $this->start_time;
        return $stats;
    }

    private function process(array $settings, array $stats) {
        $budget = (float) $settings['max_runtime'];
        $batch_size = min(
            max(1, (int) ($settings['default_batch_size'] ?? 50)),
            max(1, (int) $settings['max_batch_size'])
        );

        while ((microtime(true) - $this->start_time) < $budget) {
            $token = bin2hex(random_bytes(8)); // unique batch lock token
            $claimed = XCRM_Event_Outbox::claim(
                $batch_size, $token,
                (int) $settings['max_runtime'] + 60 // lease = runtime budget + margin
            );
            if (!$claimed) {
                break; // queue drained for now
            }
            $rows = XCRM_Event_Outbox::claimed($token);
            if (!$rows) {
                continue; // concurrent worker took them — safe by design
            }
            $stats['claimed'] += count($rows);

            // Identity pre-processing (register / pid resolution) happens
            // HERE — off the customer-facing request path — before batching.
            $ready = [];
            foreach ($rows as $row) {
                if ((microtime(true) - $this->start_time) >= $budget) {
                    // Budget exhausted: unprocessed claimed rows go back to
                    // the schedule without burning their attempt.
                    $this->release_unprocessed($row, $token);
                    continue;
                }
                $prepared = $this->prepare_row($row);
                if ($prepared['ready']) {
                    $ready[] = $prepared;
                } elseif (!empty($prepared['dead'])) {
                    // Identity step permanent → PARK (never retried blindly).
                    XCRM_Event_Outbox::park(
                        [$row->id], $token,
                        'identity', 0, 0,
                        (string) $prepared['error']
                    );
                    $stats['parked']++;
                    $this->metrics_delta['deads']++;
                } else {
                    // Identity step transient → the row's own attempt cycle
                    // (schedules, or parks once max_attempts is spent).
                    $this->fail_item(
                        ['id' => (int) $row->id, 'attempts' => (int) $row->attempts],
                        $token, (string) $prepared['error'], 0, $stats
                    );
                }
            }

            // Assemble bounded batches (count + payload size) and send ONE
            // HTTP request per batch, timed for this row's attempt.
            foreach ($this->chunk($ready, $batch_size, (int) $settings['max_payload_size']) as $chunk) {
                if ((microtime(true) - $this->start_time) >= $budget) {
                    foreach ($chunk as $item) {
                        $this->release_unprocessed((object) ['id' => $item['id'], 'attempts' => $item['attempts']], $token);
                    }
                    continue;
                }
                $this->deliver_chunk($chunk, $token, $settings, $stats, $this->attempt_timeout($chunk[0]['attempts']));
            }
        }

        return $stats;
    }

    /** Return an already-claimed row to the schedule (no attempt burned). */
    private function release_unprocessed($row, $token) {
        global $wpdb;
        $table = XCRM_Event_Outbox::table();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='retrying', next_attempt_at=%s, attempts=attempts-1,
             lock_token='', locked_until=NULL WHERE id=%d AND lock_token=%s AND attempts > 0",
            $now, (int) $row->id, $token
        ));
    }

    /**
     * Per-row identity pre-processing (mirrors the legacy XCRM_Worker
     * semantics): GravityForms client registration and/or customer →
     * client_pid resolution. Returns {ready: bool, row data..., error?}.
     */
    private function prepare_row($row) {
        $decoded = json_decode($row->payload, true);
        if (!is_array($decoded) || empty($decoded['envelope']) || !is_array($decoded['envelope'])) {
            return ['ready' => false, 'error' => 'invalid_payload'];
        }
        $envelope = $decoded['envelope'];
        $ctx = isset($decoded['ctx']) && is_array($decoded['ctx']) ? $decoded['ctx'] : [];

        $result = XCRM_Worker::outbox_prepare_identity($envelope, $ctx);
        if (empty($result['ok'])) {
            // Permanent identity errors PARK the row (no HTTP ever issued);
            // transient errors retry on the row's own cycle. No side effects
            // here — process() applies the terminal action.
            if (!empty($result['dead'])) {
                return ['ready' => false, 'dead' => true, 'error' => (string) ($result['error'] ?? 'identity_failed')];
            }
            return ['ready' => false, 'error' => (string) ($result['error'] ?? 'identity_failed')];
        }

        return [
            'ready'     => true,
            'id'        => (int) $row->id,
            'attempts'  => (int) $row->attempts,
            'envelope'  => $envelope,
            'order_id'  => (int) ($ctx['order_id'] ?? 0),
            'meta_key'  => (string) ($ctx['meta_key'] ?? ''),
        ];
    }

    /**
     * Split prepared rows into batches bounded by count AND serialized
     * payload size (max_payload_size).
     *
     * @return array<int, array<int, array>> chunks of prepared rows
     */
    private function chunk(array $items, $max_count, $max_bytes) {
        $chunks = [];
        $current = [];
        $bytes = 2; // []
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

    // ── Delivery + acknowledgment ─────────────────────────────

    private function deliver_chunk(array $chunk, $token, array $settings, array &$stats, $timeout) {
        if (!$chunk) {
            return;
        }

        $envelopes = [];
        foreach ($chunk as $item) {
            $envelopes[] = $item['envelope'];
        }

        $events_api = xcrm_events();
        if (!$events_api) {
            foreach ($chunk as $item) {
                $this->fail_item($item, $token, 'events_module_missing', 0, $stats);
            }
            return;
        }

        $response = $events_api->track_batch($envelopes, $timeout);
        $this->metrics_delta['requests']++;
        $this->metrics_delta['batch_events'] += count($chunk);
        $stats['requests']++;

        $code = (int) ($response['http_code'] ?? 0);
        $success = !empty($response['success']);

        // ── Transport / circuit ────────────────────────────────
        if (!empty($response['circuit_open'])) {
            $this->retry_chunk($chunk, $token, $this->retry_delay(), 'circuit_open', 0, $stats);
            return;
        }

        // ── Success → interpret the ACTUAL acknowledgment ──────
        if ($success) {
            $ack = $this->interpret_ack($response, $chunk);
            $this->apply_ack($ack, $chunk, $token, $stats, $code);
            return;
        }

        // ── Classified failures ────────────────────────────────
        $error = is_array($response)
            ? (string) ($response['message'] ?? $response['error'] ?? 'request_failed')
            : 'request_failed';
        if (is_array($response) && isset($response['error']) && is_string($response['error'])) {
            $error = $response['error'];
        }
        $error = 'http_' . $code . ': ' . $error;

        // Config/contract class: 400/401/403/404 (and any other 4xx but
        // 429) → PARK the batch, set the banner, stop delivery + alert.
        // 401/403 additionally pause delivery (no retry storm on bad keys).
        if ($code === 400 || $code === 401 || $code === 403 || $code === 404
            || ($code >= 400 && $code < 500 && $code !== 408 && $code !== 413 && $code !== 429)) {
            $this->set_config_error($code, $error);
            if ($code === 401 || $code === 403) {
                // Credential-class: pause the whole queue (every request
                // would fail the same way while the key/permission is wrong).
                update_option(self::AUTH_PAUSE_OPTION, time() + self::AUTH_PAUSE_SECONDS, false);
                $this->auth_paused = true;
            }
            if ($code === 401) {
                // Recoverable after a key fix → retryable=1: nightly/manual
                // recovery requeues it.
                $this->park_chunk($chunk, $token, 'auth', 1, $code, $error, $stats);
            } else {
                $this->park_chunk($chunk, $token, 'config', 0, $code, $error, $stats);
            }
            return;
        }
        if ($code === 429) {
            $retry_after = (int) ($response['retry_after'] ?? 0);
            $this->retry_chunk($chunk, $token, $retry_after ?: $this->retry_delay(), 'rate_limited', $code, $stats);
            return;
        }
        if ($code === 413) {
            $this->split_chunk($chunk, $token, $settings, $stats, 0, $error, $code, $timeout);
            return;
        }
        // 408 / malformed 2xx / 5xx / transport (code 0: timeout,
        // connection refused) → transient: the attempt cycle (schedule,
        // or PARK once max_attempts is spent).
        $this->retry_chunk($chunk, $token, $this->retry_delay(), $error, $code, $stats);
    }

    /**
     * Read per-event results when the backend provides them; otherwise the
     * 2xx body IS an all-or-nothing acknowledgment (documented dependency).
     *
     * Index-mapped: `index` wins, array position is the fallback —
     * POSITION is authoritative.
     *
     * @return array{index_map: array<int,array>, all_accepted: bool}
     */
    private function interpret_ack(array $response, array $chunk) {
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

    private function apply_ack(array $ack, array $chunk, $token, array &$stats, $http_code) {
        if ($ack['all_accepted']) {
            $ids = array_column($chunk, 'id');
            XCRM_Event_Outbox::mark_delivered($ids, $token, $http_code);
            $this->after_delivered($chunk, $http_code, $stats);
            return;
        }

        $accepted = [];
        foreach ($chunk as $position => $item) {
            $result = $ack['index_map'][$position] ?? null;
            if ($result === null) {
                // Sent but never acknowledged → the attempt cycle (retry,
                // or PARK once the budget is spent). Never blind-accepted.
                $this->fail_item($item, $token, 'not_acknowledged', $http_code, $stats);
                continue;
            }
            $status = (string) ($result['status'] ?? '');
            // 'duplicate' kept for older backends that still dedup on
            // event_id — it means delivered, never a failure.
            if ($status === 'accepted' || $status === 'duplicate') {
                $accepted[] = $item;
            } else {
                // rejected (or unknown) → PARK: no blind retry of a
                // backend-rejected event; manual/nightly recovery decides.
                XCRM_Event_Outbox::park(
                    [$item['id']], $token,
                    'rejected', 0, $http_code,
                    (string) ($result['error'] ?? $result['message'] ?? 'rejected')
                );
                $stats['parked']++;
                $this->metrics_delta['deads']++;
            }
        }

        if ($accepted) {
            XCRM_Event_Outbox::mark_delivered(array_column($accepted, 'id'), $token, $http_code);
            $this->after_delivered($accepted, $http_code, $stats);
        }
    }

    /**
     * One row's delivery failure: schedule the next attempt, or PARK in
     * the failed store once the max_attempts budget is spent.
     */
    private function fail_item(array $item, $token, $error, $code, array &$stats, $delay = null) {
        $max_attempts = (int) self::settings()['max_attempts'];
        if ((int) $item['attempts'] >= $max_attempts) {
            XCRM_Event_Outbox::park([$item['id']], $token, 'delivery_failed', 1, (int) $code, (string) $error);
            $stats['parked']++;
            $this->metrics_delta['deads']++;
            return;
        }
        XCRM_Event_Outbox::schedule_retry($item['id'], $token, $delay ?? $this->retry_delay(), $error, (int) $code);
        $stats['retried']++;
        $this->metrics_delta['retries']++;
    }

    /** Park a whole chunk under one failure class (config / payload). */
    private function park_chunk(array $chunk, $token, $reason, $retryable, $code, $error, array &$stats) {
        XCRM_Event_Outbox::park(
            array_column($chunk, 'id'), $token,
            $reason, (int) $retryable, (int) $code, (string) $error
        );
        $stats['parked'] += count($chunk);
        $this->metrics_delta['deads'] += count($chunk);
    }

    /** Config-error banner (stops delivery + alerts; cleared on success). */
    private function set_config_error($code, $message) {
        update_option(self::CONFIG_ERROR_OPTION, [
            'code'    => (int) $code,
            'message' => (string) $message,
            'at'      => time(),
        ], false);
    }

    private function after_delivered(array $chunk, $http_code, array &$stats) {
        $stats['delivered'] += count($chunk);
        $this->metrics_delta['delivered'] += count($chunk);

        // Mark order meta ONLY after backend acceptance (legacy contract).
        foreach ($chunk as $item) {
            if ($item['order_id'] && $item['meta_key']) {
                XCRM_Worker::mark_order_delivered($item['order_id'], $item['meta_key']);
            }
        }
    }

    /** HTTP 413 → safe recursive split down to a single event. */
    private function split_chunk(array $chunk, $token, array $settings, array &$stats, $depth, $error, $code, $timeout) {
        if (count($chunk) > 1 && $depth < 6) {
            $half = (int) floor(count($chunk) / 2);
            $this->deliver_chunk(array_slice($chunk, 0, $half), $token, $settings, $stats, $timeout);
            $this->deliver_chunk(array_slice($chunk, $half), $token, $settings, $stats, $timeout);
            return;
        }
        // A single event the backend refuses → PARK (manual/nightly decides).
        $this->park_chunk($chunk, $token, 'payload_too_large', 0, $code, 'payload_too_large: ' . $error, $stats);
    }

    private function retry_chunk(array $chunk, $token, $delay, $error, $code, array &$stats) {
        foreach ($chunk as $item) {
            $this->fail_item($item, $token, $error, $code, $stats, $delay);
        }
    }

    // ── Retry policy (batch contract) ─────────────────────────

    /**
     * Fixed delay between attempts of one row (attempt_delay, default 60s,
     * filterable) — no jitter: the 10/20/40s TIMEOUT cycle is per run.
     */
    public function retry_delay() {
        $settings = self::settings();
        return max(1, (int) ($settings['attempt_delay'] ?? 60));
    }

    // ── Worker lock (concurrency cap) ─────────────────────────

    /**
     * Advisory CAS lock over a non-autoloaded option with expiry — the
     * atomic row claim below is the hard guarantee against double
     * delivery; this caps concurrent workers at max_concurrent_workers.
     *
     * @return string|null lock token (null = another worker holds it)
     */
    public static function acquire_lock($ttl, $max_workers = 1) {
        global $wpdb;
        if ($max_workers < 1) {
            return null;
        }
        $now = time();
        $current = get_option(self::LOCK_OPTION, null);
        $held = is_array($current) && !empty($current['token']) && (int) ($current['until'] ?? 0) > $now;
        if ($held) {
            return null;
        }

        $token = bin2hex(random_bytes(8));
        $fresh = ['token' => $token, 'until' => $now + (int) $ttl];

        if (!is_array($current)) {
            // Absent/expired-corrupt → atomic insert (UNIQUE option_name).
            return add_option(self::LOCK_OPTION, $fresh, '', false) ? $token : null;
        }
        // Expired → CAS on the exact serialized old value (race-safe).
        $affected = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            maybe_serialize($fresh),
            self::LOCK_OPTION,
            maybe_serialize($current)
        ));
        return $affected ? $token : null;
    }

    public static function release_lock($token) {
        $current = get_option(self::LOCK_OPTION, null);
        if (is_array($current) && !empty($current['token']) && $current['token'] === $token) {
            delete_option(self::LOCK_OPTION);
        }
    }

    public static function lock_status() {
        $current = get_option(self::LOCK_OPTION, null);
        if (!is_array($current) || empty($current['token'])) {
            return ['held' => false];
        }
        $expires = (int) ($current['until'] ?? 0);
        return [
            'held'    => $expires > time(),
            'expires' => $expires,
            'stale'   => $expires <= time(),
        ];
    }

    // ── Metrics (non-autoloaded option) ───────────────────────

    private function persist_metrics(array $stats) {
        $m = get_option(self::METRICS_OPTION, []);
        $m = is_array($m) ? $m : [];

        $m['total_requests'] = (int) ($m['total_requests'] ?? 0) + $this->metrics_delta['requests'];
        $m['total_delivered'] = (int) ($m['total_delivered'] ?? 0) + $this->metrics_delta['delivered'];
        $m['total_retries'] = (int) ($m['total_retries'] ?? 0) + $this->metrics_delta['retries'];
        $m['total_dead'] = (int) ($m['total_dead'] ?? 0) + $this->metrics_delta['deads'];
        $m['last_run'] = time();

        $batch_events = $this->metrics_delta['batch_events'];
        $requests = $this->metrics_delta['requests'];
        if ($requests > 0) {
            $batch_size = $batch_events / $requests;
            $batches = (int) ($m['batches'] ?? 0);
            $avg = (float) ($m['avg_batch_size'] ?? 0);
            $m['avg_batch_size'] = ($batches > 0) ? (($avg * $batches) + $batch_size) / ($batches + 1) : $batch_size;
            $m['batches'] = $batches + 1;
        }

        if (!empty($stats['delivered'])) {
            $m['last_success'] = ['time' => time(), 'count' => (int) $stats['delivered'], 'http' => 200];
        }
        if ($this->metrics_delta['requests'] > 0 && empty($stats['delivered']) && !empty($stats['retried'] + $stats['parked'])) {
            $m['last_failed'] = ['time' => time(), 'count' => (int) ($stats['claimed'] ?? 0)];
        }
        if ($this->auth_paused) {
            $m['last_http'] = 401;
        }

        update_option(self::METRICS_OPTION, $m, false); // NEVER autoloaded
    }

    public static function metrics() {
        $m = get_option(self::METRICS_OPTION, []);
        return is_array($m) ? $m : [];
    }

    /** Everything the diagnostics panel needs, in one call. */
    public static function diagnostics_snapshot() {
        $settings = self::settings();
        return [
            'counts'          => XCRM_Event_Outbox::counts(),
            'oldest_pending'  => XCRM_Event_Outbox::oldest_pending_age(),
            'lock'            => self::lock_status(),
            'metrics'         => self::metrics(),
            'auth_paused_until' => (int) get_option(self::AUTH_PAUSE_OPTION, 0),
            'settings'        => [
                'worker_interval'        => $settings['worker_interval'],
                'default_batch_size'     => $settings['default_batch_size'],
                'max_batch_size'         => $settings['max_batch_size'],
                'max_payload_size'       => $settings['max_payload_size'],
                'max_runtime'            => $settings['max_runtime'],
                'max_attempts'           => $settings['max_attempts'],
                'attempt_timeouts'       => $settings['attempt_timeouts'],
                'attempt_delay'          => $settings['attempt_delay'],
            ],
            'config_error'    => get_option(self::CONFIG_ERROR_OPTION, null),
        ];
    }
}
