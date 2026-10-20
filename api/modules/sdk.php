<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_SDK_API {
    private $api;

    public function __construct() {
        $this->api = XCRM_API::get_instance();
    }
}
