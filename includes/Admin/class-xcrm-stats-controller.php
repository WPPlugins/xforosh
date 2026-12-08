<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Stats/report/company/pipeline AJAX proxies — extracted from XCRM.
 * Dual-nonce helpers live here because every handler in this class needs them.
 */
class XCRM_Stats_Controller {

    /**
     * Dual-nonce: wizard uses xcrm_wizard_nonce, dashboard/settings use
     * xcrm_stats_nonce — both map to the same handlers.
     */
    public static function check_analytics_nonce() {
        $ok = check_ajax_referer('xcrm_stats_nonce', 'nonce', false);
        if (!$ok) {
            $ok = check_ajax_referer('xcrm_wizard_nonce', 'nonce', false);
        }
        return (bool) $ok;
    }

    /** GET companies/categories/ → normalized catalog (server-driven). */
    public static function ajax_get_categories() {
        if (!self::check_analytics_nonce()) {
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
    public static function ajax_get_company_context() {
        if (!self::check_analytics_nonce()) {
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

    public static function ajax_set_company_category() {
        if (!self::check_analytics_nonce()) {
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

    public static function ajax_get_dashboard_kpis() {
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

    public static function ajax_run_report() {
        if (!self::check_analytics_nonce()) {
            wp_send_json_error(['message' => 'درخواست نامعتبر']);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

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
        unset($run_params['demo']);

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

    // ── Stats page proxies ────────────────────────────────────

    public static function ajax_search_contacts() {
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

    public static function ajax_get_revenue_data() {
        self::stats_proxy('get_revenue_sources');
    }

    public static function ajax_get_opportunity_data() {
        self::stats_proxy('get_sales_opportunities');
    }

    public static function ajax_get_abandoned_data() {
        self::stats_proxy('get_abandoned_carts');
    }

    public static function ajax_get_traffic_data() {
        self::stats_proxy('get_traffic_sources');
    }

    public static function ajax_get_behavior_data() {
        self::stats_proxy('get_customer_behavior');
    }

    public static function ajax_get_data_readiness() {
        self::stats_proxy('get_data_readiness', 'خطا در دریافت وضعیت آمادگی');
    }

    /** Shared nonce → cap → xcrm_stats()->$method() → success/error envelope. */
    private static function stats_proxy($method, $fallback = 'خطا') {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }
        $response = xcrm_stats()->{$method}();
        if (isset($response['success']) && $response['success']) {
            wp_send_json_success($response['data']);
        }
        wp_send_json_error(['message' => $response['error'] ?? $fallback]);
    }

    public static function ajax_get_journey() {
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

    public static function ajax_get_product_behavior() {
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

    public static function ajax_get_customer_acquisition() {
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

    // ── Pipelines (GF mapping dropdowns) ──────────────────────

    public static function ajax_get_pipeline_stages() {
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

    public static function ajax_get_pipelines() {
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

    public static function ajax_get_groups() {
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
}
