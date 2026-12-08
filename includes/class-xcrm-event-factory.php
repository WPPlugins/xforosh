<?php
if (!defined('WPINC')) {
    die;
}

/**
 * EventFactory — capture-side entry between producer hooks (WooCommerce /
 * GravityForms / WordPress auth) and the durable job queue.
 *
 * Flow:  hook → EventFactory::enqueue() → queue INSERT (job_type=event) → return.
 * NO network I/O here: delivery is exclusively the batch path inside
 * XCRM_Queue::run() (track_batch, one HTTP per ≤50 events).
 *
 * Responsibilities:
 * - Consent gate (withdrawn → never persist).
 * - Validation: event_name + at least one identity (luid / client_pid / CUID).
 * - Original event occurrence time preserved inside the envelope.
 * - Payload assembly: {envelope, ctx} — identity/order meta context kept
 *   with the job for the worker's pre-batch identity resolution.
 *
 * Envelope construction stays with the producers (compatibility rule).
 */
class XCRM_Event_Factory {

    /**
     * Persist one business event as a queue job.
     *
     * @param string $event_name  Business event name (e.g. purchase, login).
     * @param array  $envelope    Full events/ingest envelope (event_time ISO-8601, luid, ...).
     * @param array  $ctx         Delivery context: {customer, client_register, order_id, meta_key, user_id}.
     * @return string 'inserted' | 'dropped' | 'rejected' | 'no_consent' | 'duplicate'
     */
    public static function enqueue($event_name, array $envelope, array $ctx = []) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            XCRM_Perf::increment('event_outbox_no_consent');
            XCRM_Log::event('factory', 'DROP no_consent', ['event' => (string) $event_name]);
            return 'no_consent';
        }

        $event_name = trim((string) $event_name);
        if ($event_name === '' || empty($envelope['event_name'])) {
            XCRM_Log::event('factory', 'DROP missing_event_name', ['event' => (string) $event_name]);
            return 'rejected';
        }

        $has_identity = !empty($envelope['luid'])
            || !empty($envelope['client_pid'])
            || !empty($envelope['dynamic']['user_attributes']['CUID']);
        if (!$has_identity) {
            XCRM_Perf::increment('event_outbox_rejected_no_identity');
            XCRM_Log::event('factory', 'DROP no_identity', ['event' => (string) $event_name]);
            return 'rejected';
        }

        // Unique key per event (outbox had no event_id; producers own double-hook guards).
        $result = XCRM_Queue::push_event($envelope, self::clean_ctx($ctx));
        XCRM_Log::event('factory', 'enqueue', [
            'event'  => (string) $event_name,
            'result' => (string) $result,
            'luid'   => substr((string) ($envelope['luid'] ?? ''), 0, 12) . '…',
        ]);
        if ($result === 'inserted') {
            return 'inserted';
        }
        if ($result === 'duplicate') {
            return 'duplicate';
        }
        return 'dropped'; // shed / oversized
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
