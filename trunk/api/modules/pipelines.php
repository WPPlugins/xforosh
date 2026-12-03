<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_Pipelines_API {
    private $api;

    public function __construct() {
        $this->api = XCRM_API::get_instance();
    }

    /**
     * دریافت لیست فرایند فروش‌ها
     */
    public function get_pipelines() {
        return $this->api->get('groups/pipelines/', [], true);
    }

    /**
     * دریافت مراحل یک فرایند فروش
     */
    public function get_stages($pipeline_id) {
        return $this->api->get("groups/pipelines/{$pipeline_id}/stages/", [], true);
    }

    /**
     * دریافت لیست گروه‌ها (segmentها)
     */
    public function get_groups() {
        return $this->api->get('groups/segments/', [], true);
    }
}
