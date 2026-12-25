<?php
/**
 * XForosh uninstall: remove plugin data safely.
 *
 * - Drops the background queue table (wp_xcrm_queue).
 * - Deletes plugin options (non-autoloaded counters/breaker included).
 * - Clears queue/cache-related transients.
 *
 * User meta (xcrm_client_id/pid, profile fields) is intentionally left in
 * place: it identifies customers in XCRM and may be reused on reactivation.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Queue table
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xcrm_queue');

// Event outbox + failed-events store (durable server-side event stores) —
// user analytics data: dropped entirely on uninstall per the
// retention/privacy policy. Legacy v1 table name kept for old uninstalls.
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xcrm_outbox');
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xcrm_failed_events');
$wpdb->query('DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xcrm_event_queue');
delete_option('xcrm_outbox_db_version');
delete_option('xcrm_event_queue_db_version');
delete_option('xcrm_event_outbox_metrics');
delete_option('xcrm_event_worker_lock');
delete_option('xcrm_events_auth_pause_until');
delete_option('xcrm_events_config_error');

// Plugin options
$xcrm_options = [
    'xcrm_api_key',
    'xcrm_token',
    'xcrm_jwt_token',
    'xcrm_jwt_refresh',
    'xcrm_wizard_completed',
    'xcrm_admin_user',
    'xcrm_company_id',
    'xcrm_public_company_id',
    'xcrm_sync_user',
    'xcrm_use_fake_data',
    'xcrm_sdk_installed',
    'xcrm_sdk_version',
    'xcrm_sdk_link',
    'xcrm_data_consent',
    'xcrm_namespace',
    'xcrm_register_token',
    'xcrm_register_phone',
    'xcrm_register_first_name',
    'xcrm_register_last_name',
    'xcrm_register_email',
    'xcrm_login_2fa_token',
    'xcrm_login_2fa_type',
    'xcrm_perf_counters',
    'xcrm_breaker',
    'xcrm_cache_gen',
    'xcrm_queue_next_run',
    'xcrm_queue_migrated_from_outbox',
    'xcrm_outbox_db_version',
    'xcrm_event_queue_db_version',
    'xcrm_event_outbox_metrics',
    'xcrm_event_worker_lock',
    'xcrm_events_auth_pause_until',
    'xcrm_events_config_error',
];
foreach ($xcrm_options as $option) {
    delete_option($option);
}

// Transients (stored in options table by default)
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '\_transient\_xcrm\_%'
        OR option_name LIKE '\_transient\_timeout\_xcrm\_%'"
);

// Diagnostic log file (adapter/event debugging)
$xcrm_log = (defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : sys_get_temp_dir()) . '/xcrm-debug.log';
if (file_exists($xcrm_log)) {
    wp_delete_file($xcrm_log);
}
if (file_exists($xcrm_log . '.old')) {
    wp_delete_file($xcrm_log . '.old');
}

// Remove cron events
$timestamp = wp_next_scheduled('xcrm_queue_worker');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'xcrm_queue_worker');
}
$timestamp = wp_next_scheduled('xcrm_queue_worker_single');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'xcrm_queue_worker_single');
}
$timestamp = wp_next_scheduled('xcrm_events_outbox');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'xcrm_events_outbox');
}
$timestamp = wp_next_scheduled('xcrm_events_outbox_chained');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'xcrm_events_outbox_chained');
}
$timestamp = wp_next_scheduled('xcrm_failed_events_recovery');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'xcrm_failed_events_recovery');
}
