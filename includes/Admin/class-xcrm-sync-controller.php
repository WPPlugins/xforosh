<?php
if (!defined('WPINC')) {
    die;
}

/**
 * User sync, login/signup tracking, consent/demo/readiness, identity AJAX.
 * Extracted from XCRM god class — all methods static.
 */
class XCRM_Sync_Controller {

    public static function ajax_sync_users() {
        check_ajax_referer('xcrm_sync_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            wp_send_json_error(['message' => 'ابتدا با جمع‌آوری داده موافقت کنید']);
        }

        if (get_transient('xcrm_sync_lock')) {
            wp_send_json_error(['message' => 'همگام‌سازی قبلاً در حال اجراست']);
        }
        set_transient('xcrm_sync_lock', 1, 30);

        $offset = intval($_POST['offset'] ?? 0);
        $batch_size = 10;

        $args = [
            'offset' => $offset,
            'number' => $batch_size,
            'fields' => ['ID'],
        ];

        $users = get_users($args);
        $total_users = count_users()['total_users'];
        $queued = 0;
        $skipped = 0;

        foreach ($users as $user_obj) {
            $user_id = (int) $user_obj->ID;
            $client_id = get_user_meta($user_id, 'xcrm_client_id', true);
            $client_pid = get_user_meta($user_id, 'xcrm_client_pid', true);

            if (!empty($client_id) && !empty($client_pid)) {
                $skipped++;
                continue;
            }

            $user_data = get_userdata($user_id);
            if (!$user_data) {
                $skipped++;
                continue;
            }

            $result = XCRM_Queue::push('sync_user', ['user_id' => $user_id], self::sync_dedupe_key($user_data), 5);
            if ($result === 'inserted' || $result === 'duplicate') {
                $queued++;
            } else {
                $skipped++;
            }
        }

        $next_offset = $offset + $batch_size;
        $has_more = $next_offset < $total_users;
        $percent = $total_users > 0 ? round(($next_offset / $total_users) * 100) : 100;
        if ($percent > 100) {
            $percent = 100;
        }

        if (!$has_more) {
            delete_transient('xcrm_sync_lock');
        }

        wp_send_json_success([
            'message' => "همگام‌سازی: {$queued} ارسال شد، {$skipped} رد شد",
            'offset' => $next_offset,
            'has_more' => $has_more,
            'percent' => $percent,
        ]);
    }

    public static function track_login($user_login, $user) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        if (!is_a($user, 'WP_User')) {
            return;
        }

        if (user_can($user, 'manage_options')) {
            return;
        }

        $company_pid = get_option('xcrm_company_id', '');
        $client_pid = get_user_meta($user->ID, 'xcrm_client_pid', true);

        if (empty($client_pid)) {
            return;
        }

        $event = [
            'company_pid' => (int) $company_pid,
            'luid' => '',
            'session_id' => '',
            'event_name' => 'login',
            'event_time' => gmdate('c'),
            'device' => ['platform' => 'web', 'os' => ['name' => '', 'version' => ''], 'browser' => ['name' => '', 'version' => ''], 'manufacturer' => '', 'model' => '', 'carrier' => ''],
            'location' => ['ip' => self::client_ip(), 'country' => '', 'city' => ''],
            'marketing' => ['channel' => '', 'utm' => ['source' => '', 'medium' => '', 'campaign' => ''], 'campaign_id' => '', 'journey_id' => ''],
            'dynamic' => [
                'event_properties' => [
                    'method'    => 'wordpress',
                    'email'     => $user->user_email,
                    'phone'     => get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
                    'success'   => true,
                    'ip_address' => self::client_ip(),
                ],
                'user_attributes' => [
                    'first_name' => $user->first_name,
                    'last_name'  => $user->last_name,
                    'email'      => $user->user_email,
                    'client_pid' => $client_pid ? (string) $client_pid : null,
                ],
            ],
        ];

        try {
            XCRM_Event_Factory::enqueue('login', $event, ['user_id' => (int) $user->ID]);
        } catch (\Throwable $e) {
        }
    }

    public static function track_signup($user_id, $userdata = []) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user || is_wp_error($user)) {
            return;
        }

        if (user_can($user, 'manage_options')) {
            return;
        }

        $client_pid = get_user_meta($user_id, 'xcrm_client_pid', true);
        if (empty($client_pid)) {
            return;
        }

        $company_pid = get_option('xcrm_company_id', '');

        $event = [
            'company_pid' => (int) $company_pid,
            'luid' => '',
            'client_pid' => (string) $client_pid,
            'session_id' => '',
            'event_name' => 'signup',
            'event_time' => gmdate('c'),
            'device' => ['platform' => 'web', 'os' => ['name' => '', 'version' => ''], 'browser' => ['name' => '', 'version' => ''], 'manufacturer' => '', 'model' => '', 'carrier' => ''],
            'location' => ['ip' => self::client_ip(), 'country' => '', 'city' => ''],
            'marketing' => ['channel' => '', 'utm' => ['source' => '', 'medium' => '', 'campaign' => ''], 'campaign_id' => '', 'journey_id' => ''],
            'dynamic' => [
                'event_properties' => [
                    'method' => 'wordpress',
                    'email'  => $user->user_email,
                    'phone'  => get_user_meta($user_id, 'xcrm_phone', true) ?: '',
                ],
                'user_attributes' => [
                    'first_name' => $user->first_name,
                    'last_name'  => $user->last_name,
                    'email'      => $user->user_email,
                    'client_pid' => (string) $client_pid,
                ],
            ],
        ];

        try {
            XCRM_Event_Factory::enqueue('signup', $event, ['user_id' => (int) $user_id]);
        } catch (\Throwable $e) {
        }
    }

    public static function sync_new_user($user_id, $userdata = []) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        if (!get_option('xcrm_sync_user')) {
            return;
        }

        $client_id = get_user_meta($user_id, 'xcrm_client_id', true);
        $client_pid = get_user_meta($user_id, 'xcrm_client_pid', true);

        if (!empty($client_id) && !empty($client_pid)) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user || is_wp_error($user)) {
            return;
        }

        try {
            XCRM_Queue::push('sync_user', ['user_id' => (int) $user_id], self::sync_dedupe_key($user), 5);
        } catch (\Throwable $e) {
            return;
        }
    }

    public static function sync_updated_user($user_id, $old_user_data) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        if (!get_option('xcrm_sync_user')) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user || is_wp_error($user)) {
            return;
        }

        delete_transient('xcrm_id_' . $user_id);

        try {
            XCRM_Queue::push('sync_user', ['user_id' => (int) $user_id], self::sync_dedupe_key($user), 5);
        } catch (\Throwable $e) {
        }
    }

    private static function sync_dedupe_key($user) {
        $fingerprint = md5(implode('|', [
            $user->user_email,
            $user->first_name,
            $user->last_name,
            get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
        ]));
        return 'sync:' . (int) $user->ID . ':' . substr($fingerprint, 0, 24);
    }

    public static function ajax_get_user_data() {
        if (!is_user_logged_in()) {
            status_header(404);
            nocache_headers();
            wp_send_json([], 404);
            return;
        }

        check_ajax_referer('xcrm_user_data_nonce', 'nonce');

        $user = wp_get_current_user();

        $cache_key = 'xcrm_id_' . $user->ID;
        $cached = get_transient($cache_key);
        if (is_array($cached) && !empty($cached['_cached'])) {
            nocache_headers();
            wp_send_json($cached);
            return;
        }

        $client_pid = get_user_meta($user->ID, 'xcrm_client_pid', true);
        $payload = [
            'client_pid'  => $client_pid ? (string) $client_pid : null,
            'CUID'        => (string) $user->ID,
            'name'        => $user->display_name,
            'first_name'  => $user->first_name,
            'last_name'   => $user->last_name,
            'email'       => $user->user_email,
            'phone'       => get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
            'gender'      => get_user_meta($user->ID, 'xcrm_gender', true) ?: '',
            'city'        => get_user_meta($user->ID, 'xcrm_city', true) ?: '',
            'country'     => get_user_meta($user->ID, 'xcrm_country', true) ?: '',
        ];

        $to_cache = $payload;
        $to_cache['_cached'] = 1;
        set_transient($cache_key, $to_cache, 5 * MINUTE_IN_SECONDS);
        XCRM_Perf::increment('identity_fresh');

        nocache_headers();
        wp_send_json($payload);
    }

    public static function ajax_toggle_demo_mode() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $current = get_option('xcrm_use_fake_data', false);
        $new_value = !$current;
        update_option('xcrm_use_fake_data', $new_value);

        XCRM_Cache::flush_group();

        wp_send_json_success([
            'use_fake_data' => $new_value,
        ]);
    }

    public static function ajax_accept_consent() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        update_option('xcrm_data_consent', true);

        wp_send_json_success([
            'message' => 'موافقت ثبت شد',
        ]);
    }

    public static function client_ip() {
        $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER[$key]));
                $parts = explode(',', $ip);
                return trim($parts[0]);
            }
        }
        return '';
    }
}
