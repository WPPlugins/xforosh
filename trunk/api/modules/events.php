<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_Events_API {
    private $api;

    public function __construct() {
        $this->api = XCRM_API::get_instance();
    }

    /**
     * ثبت رویداد
     */
    public function track($event_name, $data = []) {
        return $this->api->post('events/ingest/', $data, true, 'background');
    }

    /**
     * ثبت چند رویداد به صورت دسته‌ای — the outbox worker's transport.
     *
     * Contract (see docs/systems/event-outbox.md):
     *   POST events/ingest/batch/  {"events": [envelope, ...]}   ≤50 default / ≤100 max
     *   2xx + data.results = per-event acknowledgment (index-mapped);
     *   2xx without results = all-or-nothing acceptance.
     *
     * @param array $events list of full ingest envelopes
     * @param int|null $timeout per-attempt timeout override (10/20/40s cycle)
     * @return array XCRM_API response (success/http_code/data/retry_after/...)
     */
    public function track_batch($events, $timeout = null) {
        return $this->api->post('events/ingest/batch/', [
            'events' => $events,
        ], true, 'events', $timeout);
    }
}
