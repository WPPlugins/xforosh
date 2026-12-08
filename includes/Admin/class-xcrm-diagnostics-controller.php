<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Health / queue / failed-events / test-event AJAX — extracted from XCRM.
 */
class XCRM_Diagnostics_Controller {

    public static function ajax_queue_retry_dead() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $retried = XCRM_Queue::retry_dead(50);
        wp_send_json_success(['message' => "{$retried} مورد به صف بازگردانده شد", 'retried' => $retried]);
    }

    public static function ajax_events_queue_list() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $filters = [
            'status'      => sanitize_key(wp_unslash($_POST['status'] ?? '')),
            'event_name'  => sanitize_text_field(wp_unslash($_POST['event_name'] ?? '')),
            'luid'        => sanitize_text_field(wp_unslash($_POST['luid'] ?? '')),
            'wp_user_id'  => (int) ($_POST['wp_user_id'] ?? 0),
        ];
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $result = XCRM_Queue::list_events($filters, $page, 20);
        wp_send_json_success([
            'rows'  => $result['rows'],
            'total' => $result['total'],
            'page'  => $page,
            'pages' => (int) ceil($result['total'] / 20),
        ]);
    }

    public static function ajax_events_queue_inspect() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $row = XCRM_Queue::inspect_event((int) ($_POST['id'] ?? 0));
        if (!$row) {
            wp_send_json_error(['message' => 'رویداد یافت نشد']);
        }
        $decoded = json_decode($row->payload, true);
        wp_send_json_success([
            'row'     => $row,
            'payload' => is_array($decoded) ? $decoded : [],
            'error'   => (string) $row->last_error,
        ]);
    }

    public static function ajax_events_queue_retry() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $retried = XCRM_Queue::retry_event_ids($ids);
        wp_send_json_success(['message' => "{$retried} رویداد مجدداً در صف قرار گرفت", 'retried' => $retried]);
    }

    public static function ajax_events_queue_recover() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $recovered = XCRM_Queue::recover_expired(500);
        wp_send_json_success(['message' => "{$recovered} رویداد از قفل کهنه آزاد شد", 'recovered' => $recovered]);
    }

    public static function ajax_failed_events_list() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $filters = [
            'event_name' => sanitize_text_field(wp_unslash($_POST['event_name'] ?? '')),
            'retryable'  => sanitize_text_field(wp_unslash($_POST['retryable'] ?? '')),
        ];
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $result = XCRM_Queue::list_failed($filters, $page, 20);
        wp_send_json_success([
            'rows'  => $result['rows'],
            'total' => $result['total'],
            'page'  => $page,
            'pages' => (int) ceil($result['total'] / 20),
        ]);
    }

    public static function ajax_failed_events_inspect() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $row = XCRM_Queue::inspect_failed((int) ($_POST['id'] ?? 0));
        if (!$row) {
            wp_send_json_error(['message' => 'رویداد یافت نشد']);
        }
        $decoded = json_decode($row->payload, true);
        wp_send_json_success([
            'row'     => $row,
            'payload' => is_array($decoded) ? $decoded : [],
            'error'   => (string) $row->last_error,
        ]);
    }

    public static function ajax_failed_events_retry() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $requeued = XCRM_Queue::retry_failed($ids);
        wp_send_json_success(['message' => "{$requeued} رویداد مجدداً در صف قرار گرفت", 'requeued' => $requeued]);
    }

    public static function ajax_failed_events_delete() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $deleted = XCRM_Queue::delete_failed($ids);
        wp_send_json_success(['message' => "{$deleted} رویداد حذف شد", 'deleted' => $deleted]);
    }

    public static function ajax_health_reset_metrics() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        XCRM_Perf::reset_counters();
        wp_send_json_success(['message' => 'متریک‌ها پاک شدند']);
    }

    /**
     * Diagnose the server-event pipeline and enqueue one synthetic event.
     * Reports every gate that would drop a real WooCommerce event, then
     * attempts a queue insert so the admin can see the path end-to-end.
     */
    public static function ajax_test_event() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $namespace = get_option('xcrm_namespace', 'xcrm');
        $cookie_luid = '';
        if (!empty($_COOKIE[$namespace . '_luid'])) {
            $cookie_luid = sanitize_text_field(wp_unslash($_COOKIE[$namespace . '_luid']));
        }

        $consent   = (bool) get_option(XCRM_CONSENT_OPTION, false);
        $company   = (int) get_option('xcrm_company_id', 0);
        $api_key   = (string) get_option('xcrm_api_key', '');
        $demo      = (bool) get_option('xcrm_use_fake_data', false);

        $gates = [
            'consent'   => ['ok' => $consent,   'label' => 'اجازه جمع‌آوری داده (consent)'],
            'company'   => ['ok' => $company > 0, 'label' => 'شناسه شرکت (company_pid)'],
            'api_key'   => ['ok' => $api_key !== '', 'label' => 'کلید API متصل'],
            'luid'      => ['ok' => $cookie_luid !== '', 'label' => 'کوکی LUID مرورگر (SDK)'],
        ];

        $blocked = [];
        foreach ($gates as $key => $gate) {
            if (!$gate['ok']) {
                $blocked[] = $key;
            }
        }

        $hard_block = [];
        if (!$consent) {
            $hard_block[] = 'consent';
        }
        if ($company <= 0) {
            $hard_block[] = 'company';
        }

        if ($hard_block) {
            wp_send_json_error([
                'message' => 'رویداد تست ثبت نشد — گیت‌های بسته: ' . implode(', ', $hard_block),
                'gates'   => $gates,
                'blocked' => $blocked,
                'demo'    => $demo,
                'result'  => 'blocked',
            ]);
        }

        $luid = $cookie_luid !== '' ? $cookie_luid : ('test-' . wp_generate_uuid4());
        $luid_source = $cookie_luid !== '' ? 'cookie' : 'synthetic';

        $envelope = [
            'company_pid' => $company,
            'luid'        => $luid,
            'client_pid'  => null,
            'session_id'  => '',
            'event_name'  => 'admin_test_event',
            'event_time'  => gmdate('c'),
            'device'      => [
                'platform' => 'web',
                'os'       => ['name' => '', 'version' => ''],
                'browser'  => ['name' => '', 'version' => ''],
                'manufacturer' => '',
                'model'    => '',
                'carrier'  => '',
            ],
            'location'    => [
                'ip'      => XCRM_Sync_Controller::client_ip(),
                'country' => '',
                'city'    => '',
            ],
            'marketing'   => [
                'channel' => 'wordpress',
                'utm'     => ['source' => '', 'medium' => '', 'campaign' => ''],
                'campaign_id' => '',
                'journey_id'  => '',
            ],
            'dynamic'     => [
                'event_properties' => [
                    'source'       => 'health_page_test',
                    'luid_source'  => $luid_source,
                    'demo_mode'    => $demo,
                ],
                'user_attributes'  => [
                    'CUID' => 'admin-test',
                    'email' => '',
                    'phone' => '',
                    'first_name' => '',
                    'last_name' => '',
                    'city' => '',
                    'country' => '',
                    'client_pid' => null,
                ],
            ],
        ];

        $result = XCRM_Event_Factory::enqueue('admin_test_event', $envelope, [
            'user_id' => get_current_user_id(),
        ]);

        if ($result === 'inserted' || $result === 'duplicate') {
            $message = $luid_source === 'cookie'
                ? 'رویداد تست با LUID مرورگر در صف ثبت شد'
                : 'رویداد تست با LUID مصنوعی ثبت شد — رویدادهای واقعی بدون کوکی SDK حذف می‌شوند';
            wp_send_json_success([
                'message'      => $message,
                'gates'        => $gates,
                'blocked'      => $blocked,
                'demo'         => $demo,
                'result'       => $result,
                'luid_source'  => $luid_source,
            ]);
        }

        wp_send_json_error([
            'message' => 'ثبت رویداد تست ناموفق بود: ' . $result,
            'gates'   => $gates,
            'blocked' => $blocked,
            'demo'    => $demo,
            'result'  => $result,
        ]);
    }
}
