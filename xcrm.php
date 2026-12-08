<?php
/**
 * Plugin Name: XForosh
 * Plugin URI: https://xcrmforosh.com
 * Description: رفتار مشتریان سایت خود را بشناسید و فروش خود را افزایش دهید. این افزونه به حساب XForosh شما متصل می‌شود.
 * Version: 1.4.3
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
define('XCRM_VERSION', '1.4.3');
define('XCRM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('XCRM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('XCRM_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('XCRM_DEBUG', false);
define('XCRM_API_KEY_HEADER', 'X-API-Key');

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
        add_action('plugins_loaded', [$this, 'init_woocommerce']);
        add_action('init', [$this, 'init_gravityforms']);
        add_action('admin_init', [$this, 'register_settings']);

        // ── Auth / wizard / SDK (XCRM_Auth_Controller) ──────────
        add_action('admin_notices', [XCRM_Auth_Controller::class, 'show_wizard_notice']);
        add_action('wp_ajax_xcrm_save_wizard', [XCRM_Auth_Controller::class, 'save_wizard']);
        add_action('wp_ajax_xcrm_verify_register_otp', [XCRM_Auth_Controller::class, 'verify_register_otp']);
        add_action('wp_ajax_xcrm_login', [XCRM_Auth_Controller::class, 'login']);
        add_action('wp_ajax_xcrm_verify_login_2fa', [XCRM_Auth_Controller::class, 'verify_login_2fa']);
        add_action('wp_ajax_xcrm_logout', [XCRM_Auth_Controller::class, 'logout']);
        add_action('wp_ajax_xcrm_install_sdk', [XCRM_Auth_Controller::class, 'install_sdk']);
        add_action('wp_ajax_xcrm_recheck_sdk', [XCRM_Auth_Controller::class, 'recheck_sdk']);
        add_action('admin_init', [XCRM_Auth_Controller::class, 'verify_api_key_daily']);

        // ── Stats / reports / company / pipelines (XCRM_Stats_Controller) ──
        add_action('wp_ajax_xcrm_get_categories', [XCRM_Stats_Controller::class, 'ajax_get_categories']);
        add_action('wp_ajax_xcrm_get_company_context', [XCRM_Stats_Controller::class, 'ajax_get_company_context']);
        add_action('wp_ajax_xcrm_set_company_category', [XCRM_Stats_Controller::class, 'ajax_set_company_category']);
        add_action('wp_ajax_xcrm_get_dashboard_kpis', [XCRM_Stats_Controller::class, 'ajax_get_dashboard_kpis']);
        add_action('wp_ajax_xcrm_run_report', [XCRM_Stats_Controller::class, 'ajax_run_report']);
        add_action('wp_ajax_xcrm_search_contacts', [XCRM_Stats_Controller::class, 'ajax_search_contacts']);
        add_action('wp_ajax_xcrm_get_journey', [XCRM_Stats_Controller::class, 'ajax_get_journey']);
        add_action('wp_ajax_xcrm_get_product_behavior', [XCRM_Stats_Controller::class, 'ajax_get_product_behavior']);
        add_action('wp_ajax_xcrm_get_customer_acquisition', [XCRM_Stats_Controller::class, 'ajax_get_customer_acquisition']);
        add_action('wp_ajax_xcrm_get_revenue_data', [XCRM_Stats_Controller::class, 'ajax_get_revenue_data']);
        add_action('wp_ajax_xcrm_get_opportunity_data', [XCRM_Stats_Controller::class, 'ajax_get_opportunity_data']);
        add_action('wp_ajax_xcrm_get_abandoned_data', [XCRM_Stats_Controller::class, 'ajax_get_abandoned_data']);
        add_action('wp_ajax_xcrm_get_traffic_data', [XCRM_Stats_Controller::class, 'ajax_get_traffic_data']);
        add_action('wp_ajax_xcrm_get_behavior_data', [XCRM_Stats_Controller::class, 'ajax_get_behavior_data']);
        add_action('wp_ajax_xcrm_get_data_readiness', [XCRM_Stats_Controller::class, 'ajax_get_data_readiness']);
        add_action('wp_ajax_xcrm_get_pipeline_stages', [XCRM_Stats_Controller::class, 'ajax_get_pipeline_stages']);
        add_action('wp_ajax_xcrm_get_pipelines', [XCRM_Stats_Controller::class, 'ajax_get_pipelines']);
        add_action('wp_ajax_xcrm_get_groups', [XCRM_Stats_Controller::class, 'ajax_get_groups']);

        // ── Sync / tracking / consent / demo (XCRM_Sync_Controller) ──
        add_action('wp_ajax_xcrm_sync_users', [XCRM_Sync_Controller::class, 'ajax_sync_users']);
        add_action('wp_ajax_xcrm_get_user_data', [XCRM_Sync_Controller::class, 'ajax_get_user_data']);
        add_action('wp_ajax_xcrm_toggle_demo_mode', [XCRM_Sync_Controller::class, 'ajax_toggle_demo_mode']);
        add_action('wp_ajax_xcrm_accept_consent', [XCRM_Sync_Controller::class, 'ajax_accept_consent']);
        add_action('user_register', [XCRM_Sync_Controller::class, 'sync_new_user'], 10, 2);
        add_action('profile_update', [XCRM_Sync_Controller::class, 'sync_updated_user'], 10, 2);
        add_action('wp_login', [XCRM_Sync_Controller::class, 'track_login'], 10, 2);
        add_action('user_register', [XCRM_Sync_Controller::class, 'track_signup'], 10, 2);

        // ── Diagnostics / queue browser (XCRM_Diagnostics_Controller) ──
        add_action('wp_ajax_xcrm_queue_retry_dead', [XCRM_Diagnostics_Controller::class, 'ajax_queue_retry_dead']);
        add_action('wp_ajax_xcrm_events_queue_list', [XCRM_Diagnostics_Controller::class, 'ajax_events_queue_list']);
        add_action('wp_ajax_xcrm_events_queue_inspect', [XCRM_Diagnostics_Controller::class, 'ajax_events_queue_inspect']);
        add_action('wp_ajax_xcrm_events_queue_retry', [XCRM_Diagnostics_Controller::class, 'ajax_events_queue_retry']);
        add_action('wp_ajax_xcrm_events_queue_recover', [XCRM_Diagnostics_Controller::class, 'ajax_events_queue_recover']);
        add_action('wp_ajax_xcrm_failed_events_list', [XCRM_Diagnostics_Controller::class, 'ajax_failed_events_list']);
        add_action('wp_ajax_xcrm_failed_events_inspect', [XCRM_Diagnostics_Controller::class, 'ajax_failed_events_inspect']);
        add_action('wp_ajax_xcrm_failed_events_retry', [XCRM_Diagnostics_Controller::class, 'ajax_failed_events_retry']);
        add_action('wp_ajax_xcrm_failed_events_delete', [XCRM_Diagnostics_Controller::class, 'ajax_failed_events_delete']);
        add_action('wp_ajax_xcrm_health_reset_metrics', [XCRM_Diagnostics_Controller::class, 'ajax_health_reset_metrics']);
        add_action('wp_ajax_xcrm_test_event', [XCRM_Diagnostics_Controller::class, 'ajax_test_event']);

        // ── Background queue (WP-Cron): 15-min batch + guarded single wake ──
        // RECURRING → full pass (event batches + oneshot).
        // SINGLE    → quick pass (oneshot/sync_user ONLY — never event batches).
        add_action(XCRM_Queue::RECURRING_HOOK, [XCRM_Queue::class, 'run']);
        add_action(XCRM_Queue::SINGLE_HOOK, [XCRM_Queue::class, 'run_quick']);
        add_action('init', [XCRM_Queue::class, 'register_cron']);
        add_action('update_option_' . XCRM_CONSENT_OPTION, [XCRM_Queue::class, 'on_consent_updated'], 10, 2);
        add_action('delete_option_' . XCRM_CONSENT_OPTION, [XCRM_Queue::class, 'on_consent_deleted']);

        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('xcrm events-run', function () {
                XCRM_Queue::run();
                WP_CLI::success('XCRM queue worker pass complete');
            });
            WP_CLI::add_command('xcrm failed-recover', function () {
                $n = XCRM_Queue::recover_failed_events(500);
                XCRM_Queue::run();
                WP_CLI::success("Requeued {$n} dead event jobs and ran worker");
            });
        }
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
        if (XCRM_Auth_Controller::show_wizard()) {
            XCRM_Auth_Controller::render_wizard();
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

        if (XCRM_Auth_Controller::show_wizard()) {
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

}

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
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-log.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-cache.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-queue.php';
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-worker.php';

// Durable event capture (queue job_type=event, batched delivery)
require_once XCRM_PLUGIN_DIR . 'includes/class-xcrm-event-factory.php';

// Admin controllers (split from the XCRM god class)
require_once XCRM_PLUGIN_DIR . 'includes/Admin/class-xcrm-auth-controller.php';
require_once XCRM_PLUGIN_DIR . 'includes/Admin/class-xcrm-stats-controller.php';
require_once XCRM_PLUGIN_DIR . 'includes/Admin/class-xcrm-diagnostics-controller.php';
require_once XCRM_PLUGIN_DIR . 'includes/Admin/class-xcrm-sync-controller.php';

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

    // Single durable queue table + 15-min cron + one-shot outbox migration.
    if (class_exists('XCRM_Queue')) {
        XCRM_Queue::maybe_create_table();
        XCRM_Queue::register_cron();
    }
});

// غیرفعال‌سازی: متوقف کردن cron (جدول برای داده‌های ماندگار باقی می‌ماند)
register_deactivation_hook(__FILE__, function() {
    if (class_exists('XCRM_Queue')) {
        XCRM_Queue::unschedule();
    }
});
