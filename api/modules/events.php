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
        return $this->api->post('events/ingest/', $data , true);
    }

    /**
     * ثبت چند رویداد به صورت دسته‌ای
     */
    public function track_batch($events) {
        return $this->api->post('events/ingest/', [
            'events' => $events,
        ], true);
    }
}
