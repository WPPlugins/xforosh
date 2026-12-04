<?php
/**
 * Plugin Name: XForosh
 * Plugin URI: https://xcrmforosh.com
 * Description: رفتار مشتریان سایت خود را بشناسید و فروش خود را افزایش دهید. این افزونه به حساب XForosh شما متصل می‌شود.
 * Version: 1.4.2
 * Requires at least: 5.9
 * Author: XForosh
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: xforosh
 * Domain Path: /languages
 */

// امنیت مستقیم دسترسی را مسدود می‌کند
if (!defined('WPINC')) {
    die;
}

// ثابت‌های پلاگین
define('XCRM_VERSION', '1.4.2');
define('XCRM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('XCRM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('XCRM_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('XCRM_DEBUG', false);
define('XCRM_API_KEY_HEADER', 'X-API-Key');
define('XCRM_API_BASE_URL', defined('XCRM_API_URL') ? XCRM_API_URL : 'https://xcrmforosh.com');
// define('XCRM_API_BASE_URL', defined('XCRM_API_URL') ? XCRM_API_URL : 'http://127.0.0.1:8000');

define('XCRM_CONSENT_OPTION', 'xcrm_data_consent');

add_filter(
        'plugin_row_meta',
        'xcrm_plugin_row_meta',
        10,
        4
    );

function xcrm_plugin_row_meta($links, $plugin_file, $plugin_data, $status) {

    if ($plugin_file !== plugin_basename(__FILE__)) {
        return $links;
    }

    $links[] = '<a href="https://xcrmforosh.com/docs" target="_blank">مستندات</a>';
    $links[] = '<a href="https://xcrmforosh.com/support" target="_blank">پشتیبانی</a>';

    return $links;
}

add_filter(
    'plugin_action_links_' . plugin_basename(__FILE__),
    'xcrm_plugin_action_links'
);

function xcrm_plugin_action_links($links) {

    $links[] = '<a href="' .
        esc_url(admin_url('admin.php?page=xcrm')) .
        '">داشبورد</a>';

    $links[] = '<a href="' .
        esc_url(admin_url('admin.php?page=xcrm-settings')) .
        '">تنظیمات</a>';

    return $links;
}

// کلاس اصلی پلاگین
class XCRM {
    private static $instance = null;

    /**
     * Centralized page registry (spec §6.3) — the SINGLE authoritative map of
     * every registered XForosh screen. Consumed by:
     *   - add_admin_menu()            → labels, capabilities, render callbacks, hidden routing
     *   - include_page_view()         → view file per slug (all render_*() methods)
     *   - render_analytics_page()     → view routing for the hidden analytics pages
     *   - enqueue_admin_scripts()     → page-script map + admin-hook allowlist
     * Never add a second slug→x map (views/scripts) anywhere else; extend this one.
     *
     * Keys:
     *   label    Persian/English menu title (sidebar + in-app header)
     *   view     file under admin/views/
     *   script   file under admin/js/pages/ ('' = no page script)
     *   callback XCRM method registered as the page renderer
     *   cap      capability the page requires (every page: manage_options)
     *   hidden   true → WP routes ?page=<slug> but drops the sidebar entry
     *            (the grouped in-app nav in partials/navigation.php is the entry)
     *
     * SLUGS ARE A CONTRACT — do not rename (AJAX/bookmarks/back-compat).
     * Order = sidebar order (hidden entries are removed after registration).
     */
    private const PAGE_REGISTRY = [
        // Visible pages (1 top-level + 9 submenus)
        'xcrm'                => ['label' => 'پیشخوان XForosh', 'view' => 'main.php', 'script' => 'main.js', 'callback' => 'render_admin_page', 'cap' => 'manage_options'],
        'xcrm-stats-revenue'  => ['label' => 'منابع درآمد', 'view' => 'stats/revenue.php', 'script' => 'stats-revenue.js', 'callback' => 'render_stats_revenue', 'cap' => 'manage_options'],
        'xcrm-stats-opportunity' => ['label' => 'فرصت فروش', 'view' => 'stats/opportunity.php', 'script' => 'stats-opportunity.js', 'callback' => 'render_stats_opportunity', 'cap' => 'manage_options'],
        'xcrm-stats-abandoned'=> ['label' => 'سبدهای رهاشده', 'view' => 'stats/abandoned.php', 'script' => 'stats-abandoned.js', 'callback' => 'render_stats_abandoned', 'cap' => 'manage_options'],
        'xcrm-stats-traffic'  => ['label' => 'منابع ترافیک', 'view' => 'stats/traffic.php', 'script' => 'stats-traffic.js', 'callback' => 'render_stats_traffic', 'cap' => 'manage_options'],
        'xcrm-stats-behavior' => ['label' => 'رفتار مشتریان', 'view' => 'stats/behavior.php', 'script' => 'stats-behavior.js', 'callback' => 'render_stats_behavior', 'cap' => 'manage_options'],
        'xcrm-stats-journey'  => ['label' => 'Customer Journey', 'view' => 'stats/journey.php', 'script' => 'stats-journey.js', 'callback' => 'render_stats_journey', 'cap' => 'manage_options'],
        'xcrm-stats-acquisition' => ['label' => 'مسیر ورود مشتری', 'view' => 'stats/acquisition.php', 'script' => 'stats-acquisition.js', 'callback' => 'render_stats_acquisition', 'cap' => 'manage_options'],
        'xcrm-settings'       => ['label' => 'تنظیمات', 'view' => 'settings.php', 'script' => 'settings.js', 'callback' => 'render_settings_page', 'cap' => 'manage_options'],
        'xcrm-health'         => ['label' => 'سلامت سیستم', 'view' => 'diagnostics.php', 'script' => 'diagnostics.js', 'callback' => 'render_health_page', 'cap' => 'manage_options'],
        'xcrm-failed-events'  => ['label' => 'رویدادهای ناموفق', 'view' => 'failed-events.php', 'script' => 'failed-events.js', 'callback' => 'render_failed_events_page', 'cap' => 'manage_options'],
        // Hidden pages (WP routes them, the in-app nav links to them)
        'xcrm-reports'        => ['label' => 'مرکز گزارش‌ها', 'view' => 'analytics/reports.php', 'script' => 'reports.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-funnels'        => ['label' => 'قیف‌های فروش', 'view' => 'analytics/funnels.php', 'script' => 'funnels.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => true],
        'xcrm-cohorts'        => ['label' => 'کوهورت‌ها', 'view' => 'analytics/cohorts.php', 'script' => 'cohorts.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-ltv'            => ['label' => 'ارزش عمر مشتری', 'view' => 'analytics/ltv.php', 'script' => 'ltv.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-rfm'            => ['label' => 'تحلیل RFM', 'view' => 'analytics/rfm.php', 'script' => 'rfm.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-paths'          => ['label' => 'تحلیل مسیر', 'view' => 'analytics/paths.php', 'script' => 'paths.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-sessions'       => ['label' => 'نشست‌ها', 'view' => 'analytics/sessions.php', 'script' => 'sessions.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-segments'       => ['label' => 'بخش‌بندی کاربران', 'view' => 'analytics/segments.php', 'script' => 'segments.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-clients'        => ['label' => 'مشتریان', 'view' => 'crm/clients.php', 'script' => 'clients.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-pipelines'      => ['label' => 'پیپ‌لاین فروش', 'view' => 'crm/pipelines.php', 'script' => 'pipelines.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
        'xcrm-campaigns'      => ['label' => 'کمپین‌ها', 'view' => 'crm/campaigns.php', 'script' => 'campaigns.js', 'callback' => 'render_analytics_page', 'cap' => 'manage_options', 'hidden' => false],
    ];

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks() {
        add_action('init', [$this, 'init']);
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_scripts']);
        add_action('admin_notices', [$this, 'show_wizard_notice']);
        add_action('plugins_loaded', [$this, 'init_woocommerce']);
        add_action('init', [$this, 'init_gravityforms']);
        add_action('wp_ajax_xcrm_save_wizard', [$this, 'save_wizard']);
        add_action('wp_ajax_xcrm_verify_register_otp', [$this, 'verify_register_otp']);
        add_action('wp_ajax_xcrm_login', [$this, 'login']);
        add_action('wp_ajax_xcrm_verify_login_2fa', [$this, 'verify_login_2fa']);
        add_action('wp_ajax_xcrm_logout', [$this, 'logout']);
        add_action('wp_ajax_xcrm_install_sdk', [$this, 'install_sdk']);
        add_action('wp_ajax_xcrm_recheck_sdk', [$this, 'recheck_sdk']);
        add_action('wp_ajax_xcrm_search_contacts', [$this, 'ajax_search_contacts']);
        add_action('wp_ajax_xcrm_get_journey', [$this, 'ajax_get_journey']);
        add_action('wp_ajax_xcrm_get_product_behavior', [$this, 'ajax_get_product_behavior']);
        add_action('wp_ajax_xcrm_get_customer_acquisition', [$this, 'ajax_get_customer_acquisition']);
        add_action('wp_ajax_xcrm_get_revenue_data', [$this, 'ajax_get_revenue_data']);
        add_action('wp_ajax_xcrm_get_opportunity_data', [$this, 'ajax_get_opportunity_data']);
        add_action('wp_ajax_xcrm_get_abandoned_data', [$this, 'ajax_get_abandoned_data']);
        add_action('wp_ajax_xcrm_get_traffic_data', [$this, 'ajax_get_traffic_data']);
        add_action('wp_ajax_xcrm_get_behavior_data', [$this, 'ajax_get_behavior_data']);
        add_action('wp_ajax_xcrm_sync_users', [$this, 'ajax_sync_users']);
        add_action('wp_ajax_xcrm_get_user_data', [$this, 'ajax_get_user_data']);
        add_action('wp_ajax_xcrm_get_data_readiness', [$this, 'ajax_get_data_readiness']);
        add_action('wp_ajax_xcrm_toggle_demo_mode', [$this, 'ajax_toggle_demo_mode']);
        add_action('wp_ajax_xcrm_get_pipeline_stages', [$this, 'ajax_get_pipeline_stages']);
        add_action('wp_ajax_xcrm_get_pipelines', [$this, 'ajax_get_pipelines']);
        add_action('wp_ajax_xcrm_get_groups', [$this, 'ajax_get_groups']);
        add_action('wp_ajax_xcrm_accept_consent', [$this, 'ajax_accept_consent']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'verify_api_key_daily']);
        add_action('user_register', [$this, 'sync_new_user'], 10, 2);
        add_action('profile_update', [$this, 'sync_updated_user'], 10, 2);
        add_action('wp_login', [$this, 'track_login'], 10, 2);
        add_action('user_register', [$this, 'track_signup'], 10, 2);

        // Background queue worker (WP-Cron): recurring + guarded single wake-up.
        add_action(XCRM_Queue::RECURRING_HOOK, [XCRM_Queue::class, 'run']);
        add_action(XCRM_Queue::SINGLE_HOOK, [XCRM_Queue::class, 'run']);
        add_action('init', [XCRM_Queue::class, 'register_cron']);

        // Event outbox: batched background delivery (never on the request path)
        add_action(XCRM_Event_Queue_Worker::HOOK, [XCRM_Event_Queue_Worker::class, 'run_hook']);
        // +30s chaining after a successful batch with rows still open.
        add_action(XCRM_Event_Queue_Worker::CHAINED_HOOK, [XCRM_Event_Queue_Worker::class, 'run_hook']);
        // Nightly 03:00 site-time failed-store recovery.
        add_action(XCRM_Event_Queue_Worker::RECOVERY_HOOK, [XCRM_Event_Queue_Worker::class, 'run_recovery_hook']);
        add_action('init', [XCRM_Event_Queue_Worker::class, 'register_cron']);
        // Consent withdrawal → purge locally stored event data.
        add_action('update_option_' . XCRM_CONSENT_OPTION, [XCRM_Event_Outbox::class, 'on_consent_updated'], 10, 2);
        add_action('delete_option_' . XCRM_CONSENT_OPTION, [XCRM_Event_Outbox::class, 'on_consent_deleted']);

        // Preferred execution: real server cron / WP-CLI
        //   wp xcrm events-run       → one worker pass
        //   wp xcrm failed-recover   → nightly recovery on demand
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('xcrm events-run', [XCRM_Event_Queue_Worker::class, 'cli_run']);
            WP_CLI::add_command('xcrm failed-recover', [XCRM_Event_Queue_Worker::class, 'cli_recover']);
        }

        // Diagnostics: manual dead-letter recovery (capability-checked).
        add_action('wp_ajax_xcrm_queue_retry_dead', [$this, 'ajax_queue_retry_dead']);
        // Event outbox diagnostics (protected: nonce + manage_options)
        add_action('wp_ajax_xcrm_events_queue_list', [$this, 'ajax_events_queue_list']);
        add_action('wp_ajax_xcrm_events_queue_inspect', [$this, 'ajax_events_queue_inspect']);
        add_action('wp_ajax_xcrm_events_queue_retry', [$this, 'ajax_events_queue_retry']);
        add_action('wp_ajax_xcrm_events_queue_recover', [$this, 'ajax_events_queue_recover']);
        // Failed-events admin (same protection contract)
        add_action('wp_ajax_xcrm_failed_events_list', [$this, 'ajax_failed_events_list']);
        add_action('wp_ajax_xcrm_failed_events_inspect', [$this, 'ajax_failed_events_inspect']);
        add_action('wp_ajax_xcrm_failed_events_retry', [$this, 'ajax_failed_events_retry']);
        add_action('wp_ajax_xcrm_failed_events_delete', [$this, 'ajax_failed_events_delete']);
        add_action('wp_ajax_xcrm_health_reset_metrics', [$this, 'ajax_health_reset_metrics']);

        // Company category + industry-aware analytics.
        add_action('wp_ajax_xcrm_get_categories', [$this, 'ajax_get_categories']);
        add_action('wp_ajax_xcrm_get_company_context', [$this, 'ajax_get_company_context']);
        add_action('wp_ajax_xcrm_set_company_category', [$this, 'ajax_set_company_category']);
        add_action('wp_ajax_xcrm_get_dashboard_kpis', [$this, 'ajax_get_dashboard_kpis']);
        add_action('wp_ajax_xcrm_run_report', [$this, 'ajax_run_report']);
    }

    /**
     * Dual-nonce check: the wizard uses xcrm_wizard_nonce, dashboard and
     * settings use xcrm_stats_nonce — both map to the same handlers.
     */
    private function check_analytics_nonce() {
        $ok = check_ajax_referer('xcrm_stats_nonce', 'nonce', false);
        if (!$ok) {
            $ok = check_ajax_referer('xcrm_wizard_nonce', 'nonce', false);
        }
        return (bool) $ok;
    }

    /** GET companies/categories/ → normalized catalog (server-driven). */
    public function ajax_get_categories() {
        if (!$this->check_analytics_nonce()) {
            wp_send_json_error(['message' => 'درخواست نامعتبر']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $catalog = XCRM_Company_CategoryService::get_catalog();
        wp_send_json_success([
            'state'   => $catalog['state'],
            'mains'   => $catalog['mains'],
            'message' => $catalog['message'] ?? '',
        ]);
    }

    /** Category + industry context for dashboard/settings screens. */
    public function ajax_get_company_context() {
        if (!$this->check_analytics_nonce()) {
            wp_send_json_error(['message' => 'درخواست نامعتبر']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $ctx = XCRM_AnalyticsResolver::context();
        wp_send_json_success([
            'category'      => $ctx['company'],
            'industry'      => $ctx['industry_label'],
            'config_state'  => $ctx['config_state'],
            'terminology'   => $ctx['terminology'],
            'company'       => self::get_company_brief(),
        ]);
    }

    /**
     * Set/switch company category (server-validated; backend re-validates
     * exists+is_active). Never overwrites implicitly — only on explicit call.
     */
    public function ajax_set_company_category() {
        if (!$this->check_analytics_nonce()) {
            wp_send_json_error(['message' => 'درخواست نامعتبر']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $sub_category_id = isset($_POST['sub_category_id']) ? (int) $_POST['sub_category_id'] : 0;
        $result = XCRM_Company_ProfileService::set_category($sub_category_id);

        if (!empty($result['ok'])) {
            XCRM_AnalyticsResolver::reset();
            wp_send_json_success([
                'message'  => 'دسته‌بندی کسب‌وکار ذخیره شد',
                'category' => $result['category'],
            ]);
        }
        wp_send_json_error(['message' => $result['message'] ?? 'خطا در ذخیره دسته‌بندی']);
    }

    /**
     * Dashboard industry KPI strip — ONE cached stats call
     * (server-side XCRM_Cache, 60s) evaluated against the industry KPI plan.
     */
    public function ajax_get_dashboard_kpis() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $ctx = XCRM_AnalyticsResolver::context();
        if (empty($ctx['integrations']['connected'])) {
            wp_send_json_success(['state' => 'unavailable', 'industry' => $ctx['industry_label'], 'kpis' => []]);
            return;
        }

        $endpoint = $ctx['primary_stats_endpoint'];
        $params   = get_option('xcrm_use_fake_data', false) ? ['demo' => 'true'] : [];
        $response = XCRM_API::get_instance()->get($endpoint, $params, true);

        if (empty($response['success'])) {
            wp_send_json_success([
                'state'     => 'unavailable',
                'industry'  => $ctx['industry_label'],
                'endpoint'  => $endpoint,
                'kpis'      => [],
            ]);
            return;
        }

        $kpis = XCRM_AnalyticsResolver::evaluate_kpi_plan($ctx['kpi_plan'], $response['data'] ?? []);
        wp_send_json_success([
            'state'    => $kpis ? 'ok' : 'no_data',
            'industry' => $ctx['industry_label'],
            'endpoint' => $endpoint,
            'kpis'     => $kpis,
        ]);
    }

    /**
     * Generic whitelisted report runner — the single AJAX entry point every
     * new analytics page calls:
     *   {action:'xcrm_run_report', report:'<id>', params:{…}, nonce}
     * → success: wp_send_json_success(['report'=>id,'data'=>…])
     * → transport failure: wp_send_json_success(['state'=>'unavailable',…])
     *   (success-wrapped like ajax_get_dashboard_kpis, so the JS error
     *   path stays one shape)
     * → request failure: wp_send_json_error(['code'=>…,'message'=>…])
     *   before any transport call.
     *
     * Order: nonce → capability → prepare() (sanitize + validate) → run().
     * `demo` is stripped from the prepared params: run() injects it
     * internally from xcrm_use_fake_data and rejects a caller-supplied key.
     */
    public function ajax_run_report() {
        if (!$this->check_analytics_nonce()) {
            wp_send_json_error(['message' => 'درخواست نامعتبر']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        // Lazy-load the analytics module (XCRM_Analytics_API is not eagerly required).
        xcrm_analytics();

        $report_id = isset($_POST['report']) ? sanitize_text_field(wp_unslash($_POST['report'])) : '';
        $params = (isset($_POST['params']) && is_array($_POST['params'])) ? wp_unslash($_POST['params']) : [];

        $prepared = XCRM_Analytics_API::prepare($report_id, $params);
        if (empty($prepared['ok'])) {
            wp_send_json_error([
                'code'    => $prepared['code'] ?? 'invalid_params',
                'message' => $prepared['error'] ?? 'درخواست نامعتبر',
            ]);
        }

        $run_params = $prepared['params'];
        unset($run_params['demo']); // run() injects demo from the option itself

        $response = XCRM_Analytics_API::run($report_id, $run_params);
        XCRM_Perf::increment('report_' . $report_id);

        if (!empty($response['success'])) {
            wp_send_json_success([
                'report' => $report_id,
                'data'   => $response['data'] ?? null,
            ]);
        }
        wp_send_json_success([
            'state'   => 'unavailable',
            'message' => $response['message'] ?? '',
        ]);
    }

    /** Company display info (name…), cached 1h — defensive field parsing. */
    private static function get_company_brief() {
        $cached = get_transient('xcrm_company_brief');
        if (is_array($cached)) {
            return $cached;
        }
        $brief = ['name' => ''];
        $company = xcrm_company();
        if ($company) {
            $response = $company->get_current_company();
            if (!empty($response['success'])) {
                $data = is_array($response['data']) ? $response['data'] : [];
                $brief['name'] = (string) ($data['name'] ?? $data['company_name'] ?? $data['title'] ?? '');
            }
        }
        set_transient('xcrm_company_brief', $brief, HOUR_IN_SECONDS);
        return $brief;
    }

    

   
    public function init_woocommerce() {
        if (class_exists('WooCommerce')) {
            xcrm_register_adapter(new XCRM_WooCommerce_Adapter());
        }
    }

    public function init_gravityforms() {
        new XCRM_GravityForms();
    }

    public function init() {
        xcrm_adapter_manager()->init_all();
    }

    public function add_admin_menu() {
        $dashboard = self::PAGE_REGISTRY['xcrm'];

        add_menu_page(
            $dashboard['label'],
            $dashboard['label'],
            $dashboard['cap'],
            'xcrm',
            [$this, $dashboard['callback']],
            'dashicons-groups',
            30
        );

        // Every submenu comes from PAGE_REGISTRY, in registry order — so the
        // sidebar shows exactly what the registry declares (labels, slugs,
        // capabilities, renderers) and hidden pages are routed-but-hidden.
        foreach (self::PAGE_REGISTRY as $slug => $page) {
            if ($slug === 'xcrm') {
                continue; // already registered as the top-level menu
            }

            if (!empty($page['hidden'])) {
                $this->register_hidden_submenu($slug, $page);
                continue;
            }

            add_submenu_page(
                'xcrm',
                $page['label'],
                $page['label'],
                $page['cap'],
                $slug,
                [$this, $page['callback']]
            );
        }
    }

    /**
     * Register a page WP routes but the sidebar hides (canonical hidden-page
     * pattern): add_submenu_page() with a NULL parent registers the page
     * WITHOUT any menu entry — hook `admin_page_{slug}` lands in
     * $_registered_pages + add_action, so direct ?page=<slug> links pass
     * user_can_access_admin_page() and resolve their render hook.
     *
     * Why not add+remove: removing the entry from $submenu makes
     * get_admin_page_parent() return '' at access time, so the computed
     * hookname (`admin_page_{slug}`) never matched the one registered under
     * parent 'xcrm' — every hidden analytics/CRM page died with WP's
     * "you are not allowed to access this page". Verified against WP core's
     * plugin.php with a registration/access probe.
     *
     * @param string $slug Page slug (menu slug + ?page= value).
     * @param array  $page PAGE_REGISTRY entry for the slug (label/cap/callback).
     */
    private function register_hidden_submenu(string $slug, array $page) {
        add_submenu_page(
            null,
            $page['label'],
            $page['label'],
            $page['cap'],
            $slug,
            [$this, $page['callback']]
        );
    }

    public function render_admin_page() {
        if ($this->show_wizard()) {
            $this->render_wizard();
            return;
        }

        $this->include_page_view('xcrm');
    }

    /**
     * Include the PAGE_REGISTRY view for $slug (admin/views/<view>) — the only
     * place a page view path is resolved, so menu ↔ renderer ↔ enqueue can
     * never drift apart. No gating here: each render_* method applies its own.
     */
    private function include_page_view(string $slug) {
        $view = self::PAGE_REGISTRY[$slug]['view'] ?? '';
        if ($view === '') {
            return;
        }
        include XCRM_PLUGIN_DIR . 'admin/views/' . $view;
    }

    private function check_api_key() {
        $api_key = get_option('xcrm_api_key', '');
        
        if (empty($api_key)) {
        wp_safe_redirect(admin_url('admin.php?page=xcrm'));
        exit;
        }
    }

    public function render_stats_revenue() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-revenue');
    }

    public function render_stats_opportunity() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-opportunity');
    }

    public function render_stats_abandoned() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-abandoned');
    }

    public function render_stats_traffic() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-traffic');
    }

    public function render_stats_behavior() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-behavior');
    }

    public function render_stats_journey() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-journey');
    }

    public function render_stats_acquisition() {
        $this->check_api_key();
        $this->include_page_view('xcrm-stats-acquisition');
    }

    public function render_settings_page() {
        $this->check_api_key();
        $this->include_page_view('xcrm-settings');
    }

    public function render_health_page() {
        // Diagnostics are useful precisely when the backend is down —
        // do NOT redirect to the dashboard when no API key exists.
        $this->include_page_view('xcrm-health');
    }

    public function render_failed_events_page() {
        // Failed events matter most while the backend is broken —
        // same no-redirect rationale as diagnostics.
        $this->include_page_view('xcrm-failed-events');
    }

    /**
     * Generic renderer for the hidden analytics pages: gate on the API key,
     * lazy-load the analytics module (views call XCRM_Analytics_API::report_map()
     * for the report picker — same lazy pattern as ajax_run_report()), then
     * resolve the current ?page= slug through PAGE_REGISTRY and include it.
     * The registry grows one line per page task.
     */
    public function render_analytics_page() {
        $this->check_api_key();

        // Lazy-load the analytics module (XCRM_Analytics_API is not eagerly required).
        xcrm_analytics();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug for view routing, not form processing.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $entry = self::PAGE_REGISTRY[$page] ?? null;

        // Only pages whose registered renderer is THIS one render here.
        if ($entry && ($entry['callback'] ?? '') === 'render_analytics_page') {
            $this->include_page_view($page);
        }
    }

    /** Manual recovery: requeue dead-letter jobs (bounded). */
    public function ajax_queue_retry_dead() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $retried = XCRM_Queue::retry_dead(50);
        wp_send_json_success(['message' => "{$retried} مورد به صف بازگردانده شد", 'retried' => $retried]);
    }

    // ── Event outbox diagnostics (§10) ────────────────────────
    // All four: stats nonce + manage_options. Responses never include
    // API credentials or auth material; payloads are admin-only inspect.

    /** Paginated event list with filters (status/event_name/luid/user). */
    public function ajax_events_queue_list() {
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
        $result = XCRM_Event_Outbox::list_events($filters, $page, 20);
        wp_send_json_success([
            'rows'  => $result['rows'],
            'total' => $result['total'],
            'page'  => $page,
            'pages' => (int) ceil($result['total'] / 20),
        ]);
    }

    /** Single event with its stored payload (admin investigation). */
    public function ajax_events_queue_inspect() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $row = XCRM_Event_Outbox::inspect((int) ($_POST['id'] ?? 0));
        if (!$row) {
            wp_send_json_error(['message' => 'رویداد یافت نشد']);
        }
        $decoded = json_decode($row->payload, true);
        wp_send_json_success([
            'row'     => $row,
            'payload' => is_array($decoded) ? $decoded : [],
            // Errors are truncated server-side (outbox stores ≤250 chars).
            'error'   => (string) $row->last_error,
        ]);
    }

    /** Manual retry of selected retrying events (bounded, ≤200; failed rows live on the Failed Events page). */
    public function ajax_events_queue_retry() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $retried = XCRM_Event_Outbox::retry_ids($ids);
        wp_send_json_success(['message' => "{$retried} رویداد مجدداً در صف قرار گرفت", 'retried' => $retried]);
    }

    /** Recover events stuck in processing past their lease (crash recovery). */
    public function ajax_events_queue_recover() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $recovered = XCRM_Event_Outbox::recover_expired(500);
        wp_send_json_success(['message' => "{$recovered} رویداد از قفل کهنه آزاد شد", 'recovered' => $recovered]);
    }

    // ── Failed-events admin (failed store) ────────────────────
    // Same contract as the outbox diagnostics block: stats nonce +
    // manage_options; rows never carry payloads (inspect fetches one).

    /** Paginated failed-event list with filters (event_name/retryable). */
    public function ajax_failed_events_list() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $filters = [
            'event_name' => sanitize_text_field(wp_unslash($_POST['event_name'] ?? '')),
            'retryable'  => sanitize_text_field(wp_unslash($_POST['retryable'] ?? '')),
        ];
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $result = XCRM_Event_Outbox::list_failed($filters, $page, 20);
        wp_send_json_success([
            'rows'  => $result['rows'],
            'total' => $result['total'],
            'page'  => $page,
            'pages' => (int) ceil($result['total'] / 20),
        ]);
    }

    /** Single failed row WITH its stored payload (admin investigation). */
    public function ajax_failed_events_inspect() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $row = XCRM_Event_Outbox::inspect_failed((int) ($_POST['id'] ?? 0));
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

    /** Manual requeue of selected failed rows (≤200) + immediate drain. */
    public function ajax_failed_events_retry() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $requeued = XCRM_Event_Outbox::retry_failed($ids);
        // Drain soon — but never stack a second chain while one is pending.
        if ($requeued > 0 && !wp_next_scheduled(XCRM_Event_Queue_Worker::CHAINED_HOOK)) {
            wp_schedule_single_event(time() + 5, XCRM_Event_Queue_Worker::CHAINED_HOOK);
        }
        wp_send_json_success(['message' => "{$requeued} رویداد مجدداً در صف قرار گرفت", 'requeued' => $requeued]);
    }

    /** Delete selected failed rows (≤200) — permanent, capability-checked. */
    public function ajax_failed_events_delete() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        $deleted = XCRM_Event_Outbox::delete_failed($ids);
        wp_send_json_success(['message' => "{$deleted} رویداد حذف شد", 'deleted' => $deleted]);
    }

    public function ajax_health_reset_metrics() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        XCRM_Perf::reset_counters();
        wp_send_json_success(['message' => 'متریک‌ها پاک شدند']);
    }

    public function register_settings() {
        register_setting('xcrm_settings', 'xcrm_sync_user', [
            'sanitize_callback' => function($value) {
                return $value ? 1 : 0;
            },
        ]);
    }

    /**
     * Hook suffixes of every registered XForosh screen. WP builds them as
     * "toplevel_page_{slug}" for the dashboard and "{parent}_page_{slug}"
     * ("xcrm_page_…") for each submenu — derived from PAGE_REGISTRY, so a new
     * page is covered automatically and unrelated admin screens get nothing.
     */
    /**
     * Does this admin_enqueue_scripts $hook belong to one of our pages?
     *
     * WP derives hook suffixes from the PARENT'S MENU TITLE, not the parent
     * slug: toplevel → `toplevel_page_xcrm`, visible submenus →
     * `{sanitized-parent-title}_page_{slug}` (e.g. `-xforosh_page_xcrm-settings`
     * for the «پیشخوان XForosh» title), null-parent hidden pages →
     * `admin_page_{slug}`. A hardcoded `xcrm_page_{slug}` list therefore
     * matched only the dashboard and silently dropped ALL shared assets from
     * every submenu screen (settings/health/stats looked completely
     * unstyled). Every shape ends in `_page_{slug}` — match that instead.
     */
    private static function is_admin_page_hook($hook) {
        $hook = (string) $hook;
        foreach (array_keys(self::PAGE_REGISTRY) as $slug) {
            if (str_ends_with($hook, '_page_' . $slug)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cache-busting version for a plugin asset: the file's own mtime, so a
     * rebuilt JS/CSS is never served from a stale browser/CDN cache.
     * Falls back to the plugin version when the file is missing.
     */
    private static function asset_version($relative_path) {
        $absolute = XCRM_PLUGIN_DIR . $relative_path;
        return file_exists($absolute) ? filemtime($absolute) : XCRM_VERSION;
    }

    public function enqueue_admin_scripts($hook) {
        if (!self::is_admin_page_hook($hook)) {
            return;
        }

        // Single compiled Tailwind stylesheet (admin/build/admin.min.css).
        wp_enqueue_style(
            'xcrm-admin',
            XCRM_PLUGIN_URL . 'admin/build/admin.min.css',
            [],
            self::asset_version('admin/build/admin.min.css')
        );

        // Shared runtime: theme toggle, toasts, safe renderers.
        wp_enqueue_script(
            'xcrm-admin',
            XCRM_PLUGIN_URL . 'admin/js/admin.js',
            ['jquery'],
            self::asset_version('admin/js/admin.js'),
            true
        );

        // Hand-rolled SVG chart kit (XCRMAdmin.charts) — pure math is unit
        // tested in tests/charts-math-test.js; styles for .xcrm-chart-tip /
        // .xcrm-chart-empty land with CSS 24c (task 6).
        wp_enqueue_script(
            'xcrm-charts',
            XCRM_PLUGIN_URL . 'admin/js/charts.js',
            ['xcrm-admin'],
            self::asset_version('admin/js/charts.js'),
            true
        );

        if ($this->show_wizard()) {
            wp_enqueue_script(
                'xcrm-wizard',
                XCRM_PLUGIN_URL . 'admin/js/wizard.js',
                ['jquery', 'xcrm-admin'],
                self::asset_version('admin/js/wizard.js'),
                true
            );

            wp_localize_script('xcrm-wizard', 'xcrm_wizard', [
                'nonce' => wp_create_nonce('xcrm_wizard_nonce'),
            ]);

            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug for asset loading, not form processing.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        $stats_nonce = wp_create_nonce('xcrm_stats_nonce');
        $sdk_nonce = wp_create_nonce('xcrm_sdk_nonce');
        $sync_nonce = wp_create_nonce('xcrm_sync_nonce');

        // Page script comes from the registry (no second slug→file map).
        $page_script = self::PAGE_REGISTRY[$page]['script'] ?? '';

        if ($page_script !== '') {
            wp_enqueue_script(
                'xcrm-page',
                XCRM_PLUGIN_URL . 'admin/js/pages/' . $page_script,
                ['jquery', 'xcrm-admin', 'xcrm-charts'],
                self::asset_version('admin/js/pages/' . $page_script),
                true
            );

            wp_localize_script('xcrm-page', 'xcrmPage', [
                'statsNonce' => $stats_nonce,
                'sdkNonce'   => $sdk_nonce,
                'syncNonce'  => $sync_nonce,
            ]);

            // Industry-aware analytics context (terminology, category state,
            // integrations) — resolved locally from caches; remote only when
            // the 1h profile cache is cold (admin-only, interactive profile).
            $xcrm_ctx = XCRM_AnalyticsResolver::context();
            wp_localize_script('xcrm-page', 'xcrmAnalytics', [
                'terms'         => $xcrm_ctx['terminology'],
                'industry'      => $xcrm_ctx['industry_label'],
                'categoryState' => $xcrm_ctx['company']['category_state'],
                'mainCode'      => $xcrm_ctx['company']['main_code'],
                'integrations'  => $xcrm_ctx['integrations'],
                'configState'   => $xcrm_ctx['config_state'],
            ]);
        }
    }

    public function enqueue_frontend_scripts() {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        wp_register_script(
            'xcrm-sdk',
            XCRM_PLUGIN_URL . 'assets/js/xcrm.min.js',
            [],
            XCRM_VERSION,
            true
        );
        wp_enqueue_script('xcrm-sdk');

        $public_company_id = get_option('xcrm_public_company_id', '');
        $nonce = wp_create_nonce('xcrm_user_data_nonce');
        $ajax_url = admin_url('admin-ajax.php?action=xcrm_get_user_data');
        $debug = (defined('XCRM_DEBUG') && XCRM_DEBUG);

        $config = wp_json_encode([
            'cpid'          => $public_company_id,
            'user-url'      => $ajax_url,
            'api-nonce'     => $nonce,
            'debug'         => $debug,
            'requireConsent'=> false,
        ]);

        wp_add_inline_script('xcrm-sdk', 'window.xcrmConfig = ' . $config . ';', 'before');
    }

    public function show_wizard_notice() {
        if (!$this->show_wizard()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug check, not form processing.
        if (isset($_GET['page']) && $_GET['page'] === 'xcrm') {
            return;
        }

        $admin_url = admin_url('admin.php?page=xcrm');
        ?>
        <div class="notice notice-info is-dismissible">
            <p><strong>XForosh:</strong> برای شروع کار با افزونه، مراحل راه‌اندازی را تکمیل کنید.</p>
            <p><a href="<?php echo esc_url($admin_url); ?>" class="button button-primary">شروع راه‌اندازی</a></p>
        </div>
        <?php
    }

    public function show_wizard() {
        $api_key = get_option('xcrm_api_key', '');
        return empty($api_key);
    }

    public function render_wizard() {
        include XCRM_PLUGIN_DIR . 'admin/views/wizard/wizard.php';
    }

    public function save_wizard() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $first_name = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
        $last_name = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized; wp_unslash() is the correct handling.
        $password = wp_unslash($_POST['password'] ?? '');
        $consent = isset($_POST['consent']) && $_POST['consent'] === '1';

        if (strlen($password) < 8) {
            wp_send_json_error([
                'message' => 'رمز عبور باید حداقل ۸ کاراکتر باشد'
            ]);
        }

        if (!$consent) {
            wp_send_json_error([
                'message' => 'برای ادامه باید با جمع‌آوری داده موافقت کنید'
            ]);
        }

        update_option('xcrm_data_consent', true);

        $response = xcrm_auth()->register_send_otp([
            'full_name' => $first_name . ' ' . $last_name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'user_type' => 'CEO',
        ]);

        if (isset($response['success']) && $response['success']) {
            update_option('xcrm_register_token', $response['data']['token'] ?? '');
            update_option('xcrm_register_phone', $phone);
            update_option('xcrm_register_first_name', $first_name);
            update_option('xcrm_register_last_name', $last_name);
            update_option('xcrm_register_email', $email);

            wp_send_json_success([
                'message' => $response['message'] ?? 'کد تایید ارسال شد',
                'requires_otp' => true
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public function verify_register_otp() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $token = get_option('xcrm_register_token', '');

        if (empty($token) || empty($code)) {
            wp_send_json_error([
                'message' => 'اطلاعات نامعتبر'
            ]);
        }

        $response = xcrm_auth()->register_confirm_otp([
            'token' => $token,
            'code' => $code,
        ]);

        if (isset($response['success']) && $response['success']) {
            $jwt = $response['data']['tokens']['access'] ?? '';
            $refresh = $response['data']['tokens']['refresh'] ?? '';

            update_option('xcrm_jwt_token', $jwt);
            update_option('xcrm_jwt_refresh', $refresh);

            $this->fetch_and_save_api_key($jwt);

            $user_id = get_current_user_id();
            $first_name = get_option('xcrm_register_first_name', '');
            $last_name = get_option('xcrm_register_last_name', '');
            $email = get_option('xcrm_register_email', '');
            $phone = get_option('xcrm_register_phone', '');

            wp_update_user([
                'ID' => $user_id,
                'first_name' => $first_name,
                'last_name' => $last_name,
                'user_email' => $email,
            ]);

            update_user_meta($user_id, 'xcrm_phone', $phone);
            update_option('xcrm_wizard_completed', true);
            update_option('xcrm_admin_user', $user_id);

            delete_option('xcrm_register_token');
            delete_option('xcrm_register_phone');
            delete_option('xcrm_register_first_name');
            delete_option('xcrm_register_last_name');
            delete_option('xcrm_register_email');

            wp_send_json_success([
                'message' => 'ثبت‌نام با موفقیت انجام شد'
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public function login() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized; wp_unslash() is the correct handling.
        $password = wp_unslash($_POST['password'] ?? '');
        $consent = isset($_POST['consent']) && $_POST['consent'] === '1';

        if (empty($phone) || empty($password)) {
            wp_send_json_error([
                'message' => 'لطفاً تمام فیلدها را پر کنید'
            ]);
        }

        if (!$consent) {
            wp_send_json_error([
                'message' => 'برای ادامه باید با جمع‌آوری داده موافقت کنید'
            ]);
        }

        update_option('xcrm_data_consent', true);

        $response = xcrm_auth()->login([
            'phone' => $phone,
            'password' => $password,
        ]);

        if (isset($response['success']) && $response['success']) {
            $data = $response['data'] ?? [];

            if (!empty($data['requires_2fa'])) {
                update_option('xcrm_login_2fa_token', $data['otp_token'] ?? '');
                update_option('xcrm_login_2fa_type', $data['otp_type'] ?? 'PHONE');

                wp_send_json_success([
                    'requires_2fa' => true,
                    'otp_type' => $data['otp_type'] ?? 'PHONE',
                    'message' => 'کد تایید دو مرحله‌ای ارسال شد'
                ]);
            } else {
                $jwt = $data['tokens']['access'] ?? '';
                $refresh = $data['tokens']['refresh'] ?? '';

                update_option('xcrm_jwt_token', $jwt);
                update_option('xcrm_jwt_refresh', $refresh);

                $this->fetch_and_save_api_key($jwt);

                $user_id = get_current_user_id();
                update_option('xcrm_wizard_completed', true);
                update_option('xcrm_admin_user', $user_id);

                wp_send_json_success([
                    'message' => 'ورود موفقیت‌آمیز بود'
                ]);
            }
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public function verify_login_2fa() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $token = get_option('xcrm_login_2fa_token', '');

        if (empty($token) || empty($code)) {
            wp_send_json_error([
                'message' => 'اطلاعات نامعتبر'
            ]);
        }

        $response = xcrm_auth()->login_confirm_2fa([
            'token' => $token,
            'code' => $code,
        ]);

        if (isset($response['success']) && $response['success']) {
            $jwt = $response['data']['tokens']['access'] ?? '';
            $refresh = $response['data']['tokens']['refresh'] ?? '';

            update_option('xcrm_jwt_token', $jwt);
            update_option('xcrm_jwt_refresh', $refresh);

            $this->fetch_and_save_api_key($jwt);

            $user_id = get_current_user_id();
            update_option('xcrm_wizard_completed', true);
            update_option('xcrm_admin_user', $user_id);

            delete_option('xcrm_login_2fa_token');
            delete_option('xcrm_login_2fa_type');

            wp_send_json_success([
                'message' => 'ورود موفقیت‌آمیز بود'
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    private function fetch_and_save_api_key($jwt) {
        $response = xcrm_auth()->create_api_key($jwt, [
            'api_key_type' => 'wordpress',
        ]);
        
        
        if (isset($response['success']) && $response['success'] && isset($response['data']['raw_key'])) {
            $api_key = $response['data']['raw_key'];
            
            update_option('xcrm_api_key', $api_key);
        }

        $jwt_data = $this->decode_jwt($jwt);
        if ($jwt_data) {
            if (isset($jwt_data['company_id'])) {
                update_option('xcrm_company_id', $jwt_data['company_id']);
            }
            if (isset($jwt_data['company_pid'])) {
                update_option('xcrm_public_company_id', $jwt_data['company_pid']);
            }

            // ست کردن URL شرکت
            if (isset($jwt_data['company_id'])) {
                $site_url = home_url();
                xcrm_client()->update_company($jwt, $jwt_data['company_id'], [
                    'website' => $site_url,
                ]);
            }
        }

        // Authenticated now → resolve the canonical company category once
        // (post-registration and post-login paths both land here).
        XCRM_Company_ProfileService::warm_after_auth();
    }

    public function decode_jwt($jwt) {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }

        $payload = base64_decode(strtr($parts[1], '-_', '+/'));
        return json_decode($payload, true);
    }

    public function logout() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $this->do_logout();

        wp_send_json_success([
            'message' => 'با موفقیت از حساب خارج شدید'
        ]);
    }

    public function install_sdk() {
        check_ajax_referer('xcrm_sdk_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if ($this->is_sdk_script_present()) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_error([
                'message' => 'SDK قبلاً نصب شده است. برای به روز رسانی صفحه را بروزرسانی کنید'
            ]);
        }

        $sdk_path = XCRM_PLUGIN_DIR . 'assets/js/xcrm.min.js';

        if (file_exists($sdk_path)) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_success([
                'message' => 'SDK با موفقیت نصب شد'
            ]);
        } else {
            wp_send_json_error([
                'message' => 'فایل SDK یافت نشد'
            ]);
        }
    }

    private function is_sdk_script_present() {
        $installed = get_option('xcrm_sdk_installed', false);
        if ($installed) {
            return true;
        }
        $sdk_path = XCRM_PLUGIN_DIR . 'assets/js/xcrm.min.js';
        return file_exists($sdk_path);
    }

    private function add_sdk_to_theme($sdk_link) {
        update_option('xcrm_sdk_link', $sdk_link);
    }

    public function recheck_sdk() {
        check_ajax_referer('xcrm_sdk_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if ($this->is_sdk_script_present()) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_success([
                'message' => 'SDK در قالب شناسایی شد و وضعیت بروزرسانی شد'
            ]);
        } else {
            update_option('xcrm_sdk_installed', false);
            wp_send_json_error([
                'message' => 'SDK در قالب یافت نشد'
            ]);
        }
    }

    public function ajax_search_contacts() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $query = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
        
        if (strlen($query) < 2) {
            wp_send_json_error([
                'message' => 'حداقل ۲ کاراکتر وارد کنید'
            ]);
        }

        $response = xcrm_stats()->search_contacts($query);
        
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در جستجو'
            ]);
        }
    }

    public function ajax_get_revenue_data() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->get_revenue_sources();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error(['message' => $response['error'] ?? 'خطا']);
        }
    }

    public function ajax_get_opportunity_data() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->get_sales_opportunities();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error(['message' => $response['error'] ?? 'خطا']);
        }
    }

    public function ajax_get_abandoned_data() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->get_abandoned_carts();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error(['message' => $response['error'] ?? 'خطا']);
        }
    }

    public function ajax_get_traffic_data() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->get_traffic_sources();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error(['message' => $response['error'] ?? 'خطا']);
        }
    }

    public function ajax_get_behavior_data() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->get_customer_behavior();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error(['message' => $response['error'] ?? 'خطا']);
        }
    }

    public function ajax_get_journey() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $contact_id = intval($_GET['contact_id'] ?? 0);
        
        if (!$contact_id) {
            wp_send_json_error([
                'message' => 'شناسه مشتری نامعتبر است'
            ]);
        }

        $response = xcrm_stats()->get_customer_journey($contact_id);
        
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت اطلاعات'
            ]);
        }
    }

    public function ajax_get_product_behavior() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $product_id = intval($_GET['product_id'] ?? 0);

        if (!$product_id) {
            wp_send_json_error([
                'message' => 'شناسه محصول نامعتبر است'
            ]);
        }

        $response = xcrm_stats()->get_product_behavior($product_id);

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت اطلاعات'
            ]);
        }
    }

    public function ajax_get_customer_acquisition() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $customer_id = intval($_GET['customer_id'] ?? 0);

        if (!$customer_id) {
            wp_send_json_error([
                'message' => 'شناسه مشتری نامعتبر است'
            ]);
        }

        $response = xcrm_stats()->get_customer_acquisition($customer_id);

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت اطلاعات'
            ]);
        }
    }

    public function ajax_sync_users() {
        check_ajax_referer('xcrm_sync_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            wp_send_json_error(['message' => 'ابتدا با جمع‌آوری داده موافقت کنید']);
        }

        // Prevent concurrent sync jobs (double-click / parallel tabs).
        if (get_transient('xcrm_sync_lock')) {
            wp_send_json_error(['message' => 'همگام‌سازی قبلاً در حال اجراست']);
        }
        set_transient('xcrm_sync_lock', 1, 30);

        $offset = intval($_POST['offset'] ?? 0);
        $batch_size = 10; // bounded batch — no full customer list ever loads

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

            // Enqueue only — remote registration happens in the queue worker.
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
        if ($percent > 100) $percent = 100;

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

    public function track_login($user_login, $user) {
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
            'location' => ['ip' => $this->get_client_ip(), 'country' => '', 'city' => ''],
            'marketing' => ['channel' => '', 'utm' => ['source' => '', 'medium' => '', 'campaign' => ''], 'campaign_id' => '', 'journey_id' => ''],
            'dynamic' => [
                'event_properties' => [
                    'method'    => 'wordpress',
                    'email'     => $user->user_email,
                    'phone'     => get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
                    'success'   => true,
                    'ip_address' => $this->get_client_ip(),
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
            // Durable outbox capture — login never waits on XCRM and never
            // issues HTTP here; the batch worker delivers it later.
            XCRM_Event_Factory::enqueue('login', $event, ['user_id' => (int) $user->ID]);
        } catch (\Throwable $e) {
        }
    }

    public function track_signup($user_id, $userdata = []) {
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
            'location' => ['ip' => $this->get_client_ip(), 'country' => '', 'city' => ''],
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
            // One signup event per user — durable outbox capture.
            XCRM_Event_Factory::enqueue('signup', $event, ['user_id' => (int) $user_id]);
        } catch (\Throwable $e) {
        }
    }

    private function get_client_ip() {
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

    public function sync_new_user($user_id, $userdata = []) {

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
            // Background sync — never blocks user registration.
            XCRM_Queue::push('sync_user', ['user_id' => (int) $user_id], self::sync_dedupe_key($user), 5);
        } catch (\Throwable $e) {
            return;
        }
    }

    public function sync_updated_user($user_id, $old_user_data) {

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

        // Profile changed → invalidate the cached identity payload the SDK reads.
        delete_transient('xcrm_id_' . $user_id);

        try {
            XCRM_Queue::push('sync_user', ['user_id' => (int) $user_id], self::sync_dedupe_key($user), 5);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Profile-hash dedupe: identical consecutive syncs collapse; a real
     * profile change produces a new key and re-syncs.
     */
    private static function sync_dedupe_key($user) {
        $fingerprint = md5(implode('|', [
            $user->user_email,
            $user->first_name,
            $user->last_name,
            get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
        ]));
        return 'sync:' . (int) $user->ID . ':' . substr($fingerprint, 0, 24);
    }

    public function ajax_get_user_data() {
        if (!is_user_logged_in()) {
            status_header(404);
            nocache_headers();
            wp_send_json([], 404);
            return;
        }

        check_ajax_referer('xcrm_user_data_nonce', 'nonce');

        $user = wp_get_current_user();

        // Identity cache: the SDK may call this on every page view — serve a
        // short-lived per-user copy instead of rebuilding profile reads.
        // Keyed per user (private data never crosses users), 5-minute TTL.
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

    public function ajax_get_data_readiness() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $response = xcrm_stats()->get_data_readiness();

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت وضعیت آمادگی',
            ]);
        }
    }

    public function ajax_toggle_demo_mode() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $current = get_option('xcrm_use_fake_data', false);
        $new_value = !$current;
        update_option('xcrm_use_fake_data', $new_value);

        // Cached analytics are demo-isolated by key — flush to be safe.
        XCRM_Cache::flush_group();

        wp_send_json_success([
            'use_fake_data' => $new_value,
        ]);
    }

    public function ajax_get_pipeline_stages() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $pipeline_id = intval($_GET['pipeline_id'] ?? 0);
        if (!$pipeline_id) {
            wp_send_json_error(['message' => 'شناسه پایپلاین نامعتبر است']);
        }

        $response = xcrm_pipelines()->get_stages($pipeline_id);

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت مراحل',
            ]);
        }
    }

    public function ajax_get_pipelines() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $response = xcrm_pipelines()->get_pipelines();

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت فرایندهای فروش',
            ]);
        }
    }

    public function ajax_get_groups() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $response = xcrm_pipelines()->get_groups();

        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        } else {
            wp_send_json_error([
                'message' => $response['error'] ?? 'خطا در دریافت گروه‌ها',
            ]);
        }
    }

    public function ajax_accept_consent() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        update_option('xcrm_data_consent', true);

        wp_send_json_success([
            'message' => 'موافقت ثبت شد',
        ]);
    }

    public function verify_api_key_daily() {
        $api_key = get_option('xcrm_api_key', '');
        if (empty($api_key)) {
            return;
        }

        $last_check = get_transient('xcrm_api_key_last_check');
        if ($last_check !== false) {
            return;
        }

        $response = xcrm_auth()->verify_api_key();

        set_transient('xcrm_api_key_last_check', true, DAY_IN_SECONDS);

        if (isset($response['success']) && $response['success'] && isset($response['data']['valid'])) {
            if ($response['data']['valid'] === false) {
                $this->do_logout();
            }
        } elseif (isset($response['http_code']) && $response['http_code'] === 401) {
            $this->do_logout();
        } elseif (isset($response['error'])) {
        }
    }

    private function do_logout() {
        delete_option('xcrm_api_key');
        delete_option('xcrm_jwt_token');
        delete_option('xcrm_jwt_refresh');
        delete_option('xcrm_wizard_completed');
        delete_option('xcrm_admin_user');
        delete_option('xcrm_company_id');
        delete_option('xcrm_public_company_id');
        delete_option('xcrm_sync_user');
        delete_option('xcrm_use_fake_data');
        delete_option('xcrm_sdk_installed');
        delete_option('xcrm_sdk_version');
        delete_option('xcrm_sdk_link');
        // Cached reads from the old company must not leak to the next login.
        XCRM_Cache::flush_group();
    }
}

// راه‌اندازی پلاگین
function xcrm() {
    return XCRM::get_instance();
}

// بارگذاری API
require_once XCRM_PLUGIN_DIR . 'api/class-xcrm-api.php';
require_once XCRM_PLUGIN_DIR . 'api/api-loader.php';
require_once XCRM_PLUGIN_DIR . 'admin/user-meta.php';
require_once XCRM_PLUGIN_DIR . 'admin/views/partials/partials.php';

// بارگذاری زیرسیستم‌های عملکرد (کش، صف پس‌زمینه، متریک‌ها)
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-perf.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-cache.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-queue.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-worker.php';

// Durable event outbox + batched delivery (server-side events)
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-event-outbox.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-event-factory.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-event-queue-worker.php';

// بارگذاری شرکت/دسته‌بندی و پیکربندی تحلیل‌های صنعتی
require_once XCRM_PLUGIN_DIR . 'includes/Company/CompanyCategoryService.php';
require_once XCRM_PLUGIN_DIR . 'includes/Company/CompanyProfileService.php';
require_once XCRM_PLUGIN_DIR . 'includes/Analytics/AnalyticsRegistry.php';
require_once XCRM_PLUGIN_DIR . 'includes/Analytics/IndustryConfigRepository.php';
require_once XCRM_PLUGIN_DIR . 'includes/Analytics/AnalyticsResolver.php';

// بارگذاری اداپتورها
require_once XCRM_PLUGIN_DIR . 'adapters/class-xcrm-adapter.php';
require_once XCRM_PLUGIN_DIR . 'adapters/class-xcrm-woocommerce.php';
require_once XCRM_PLUGIN_DIR . 'adapters/class-xcrm-gravityforms.php';

// اجرای پلاگین
xcrm();

// فعال‌سازی پلاگین
register_activation_hook(__FILE__, function() {
    delete_option('xcrm_wizard_completed');
    add_option('xcrm_sync_user', 0);

    // Durable queue table + worker schedule.
    if (class_exists('XCRM_Queue')) {
        XCRM_Queue::maybe_create_table();
        XCRM_Queue::register_cron();
    }
    // Event outbox table + batch worker schedule (multisite-safe: $wpdb->prefix).
    if (class_exists('XCRM_Event_Outbox')) {
        XCRM_Event_Outbox::maybe_create_table();
        XCRM_Event_Queue_Worker::register_cron();
    }
});

// غیرفعال‌سازی: متوقف کردن cron (جدول برای داده‌های ماندگار باقی می‌ماند)
register_deactivation_hook(__FILE__, function() {
    if (class_exists('XCRM_Queue')) {
        XCRM_Queue::unschedule();
    }
    if (class_exists('XCRM_Event_Queue_Worker')) {
        XCRM_Event_Queue_Worker::unschedule();
    }
});
