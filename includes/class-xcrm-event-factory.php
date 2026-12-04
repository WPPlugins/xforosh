<?php
if (!defined('WPINC')) {
    die;
}

/**
 * EventFactory — the capture-side entry point between producer hooks
 * (WooCommerce / GravityForms / WordPress auth) and the durable outbox.
 *
 * Flow:  hook → EventFactory::enqueue() → DB insert → return.
 * NO network I/O happens here, ever: delivery is exclusively the batch
 * worker's job (XCRM_Event_Queue_Worker).
 *
 * Responsibilities:
 * - Consent gate (withdrawn → never persist).
 * - Validation of the envelope the backend requires (event_name and at
 *   least one identity: luid / client_pid / CUID).
 * - Original event occurrence time preserved (envelope event_time →
 *   UTC column); the queue insertion time never replaces it.
 * - Payload assembly: envelope + delivery context (identity resolution
 *   inputs, order meta marking) kept together but constructed apart
 *   from delivery.
 *
 * Envelope CONSTRUCTION stays with the producers (adapters, auth
 * handlers): their payloads are production-proven and must not drift
 * (compatibility rule). This factory only validates, identifies,
 * timestamps and persists.
 */
class XCRM_Event_Factory {

    /**
     * Persist one business event.
     *
     * @param string $event_name  Business event name (e.g. purchase, login).
     * @param array  $envelope    Full events/ingest envelope as built by the
     *                            producer (event_time ISO-8601, luid, ...).
     * @param array  $ctx         Delivery context: {customer, client_register,
     *                            order_id, meta_key, user_id} — consumed by the
     *                            worker BEFORE batching (identity resolution).
     * @return string 'inserted' | 'dropped' | 'rejected' | 'no_consent'
     */
    public static function enqueue($event_name, array $envelope, array $ctx = []) {
        // Consent is authoritative at capture time AND re-checked by the
        // worker; withdrawal also purges already-persisted rows.
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return 'no_consent';
        }

        $event_name = trim((string) $event_name);
        if ($event_name === '' || empty($envelope['event_name'])) {
            return 'rejected';
        }

        // The backend rejects events without any identity
        // ("At least one of luid, CUID, or client_pid is required").
        $has_identity = !empty($envelope['luid'])
            || !empty($envelope['client_pid'])
            || !empty($envelope['dynamic']['user_attributes']['CUID']);
        if (!$has_identity) {
            XCRM_Perf::increment('event_outbox_rejected_no_identity');
            return 'rejected';
        }

        // Original occurrence time — never the insertion time.
        $event_time = self::to_utc_mysql(isset($envelope['event_time']) ? $envelope['event_time'] : '');

        $payload = wp_json_encode([
            'envelope' => $envelope,
            'ctx'      => self::clean_ctx($ctx),
        ]);
        if ($payload === false) {
            return 'rejected';
        }

        return XCRM_Event_Outbox::insert([
            'company_pid' => (int) ($envelope['company_pid'] ?? 0),
            'wp_user_id'  => (int) ($ctx['user_id'] ?? 0),
            'client_pid'  => (string) ($envelope['client_pid'] ?? ''),
            'luid'        => (string) ($envelope['luid'] ?? ''),
            'event_name'  => $event_name,
            'event_time'  => $event_time,
            'payload'     => $payload,
            'created_at'  => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** ISO-8601 (any offset) → UTC MySQL datetime; falls back to now. */
    private static function to_utc_mysql($iso) {
        $iso = trim((string) $iso);
        if ($iso !== '') {
            $ts = strtotime($iso);
            if ($ts !== false) {
                return gmdate('Y-m-d H:i:s', $ts);
            }
        }
        return gmdate('Y-m-d H:i:s');
    }

    /** Keep only the context keys the worker consumes (bounded, explicit). */
    private static function clean_ctx(array $ctx) {
        $clean = [];
        foreach (['customer', 'client_register', 'order_id', 'meta_key', 'user_id'] as $key) {
            if (array_key_exists($key, $ctx) && $ctx[$key] !== null && $ctx[$key] !== '') {
                $clean[$key] = $ctx[$key];
            }
        }
        return $clean;
    }
}
