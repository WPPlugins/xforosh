<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Reports & Export center (Task 8) — foundation-validation page for the
 * generic report pipeline that every later analytics page reuses
 * (register_hidden_submenu() + render_analytics_page() in xcrm.php).
 *
 * Data flow (admin/js/pages/reports.js):
 *   filter change → XCRMAdmin.filters.init state → reports.load(<id>,
 *   range params) → wp_ajax_xcrm_run_report → XCRM_Analytics_API
 *   (report_map() whitelist) → defensive preview table built from the
 *   returned rows → exportCSV downloads those SAME rows client-side
 *   (never a second export request — see task-3 ruling).
 *
 * The picker is populated SERVER-SIDE from report_map() with local Persian
 * labels: report_map() is a security boundary (fixed backend paths, never
 * client input) and must not carry presentation strings — labels live in
 * this view's $xcrm_report_labels map; an unknown id falls back to its
 * (escaped) raw id. Each option carries data-route for the unavailable
 * warning insight that names the backend route.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

// Local presentation labels for report ids (report_map() has none).
$xcrm_report_labels = [
    'cohorts'              => 'کوهورت‌ها',
    'cohorts_compare'      => 'مقایسه کوهورت‌ها',
    'cohorts_saved'        => 'کوهورت‌های ذخیره‌شده',
    'funnels'              => 'قیف فروش',
    'funnels_compare'      => 'مقایسه قیف فروش',
    'funnels_saved'        => 'قیف‌های ذخیره‌شده',
    'ltv'                  => 'ارزش عمر مشتری',
    'ltv_by_channel'       => 'ارزش عمر به تفکیک کانال',
    'retention'            => 'نرخ ماندگاری',
    'rfm'                  => 'تحلیل RFM',
    'paths'                => 'تحلیل مسیر کاربران',
    'sessions_duration'    => 'مدت زمان نشست',
    'segments'             => 'بخش‌بندی کاربران',
    'pipeline_conversion'  => 'نرخ تبدیل پیپ‌لاین',
    'pipeline_distribution'=> 'توزیع مراحل پیپ‌لاین',
    'pipeline_funnel'      => 'قیف مراحل پیپ‌لاین',
    'pipeline_removed'     => 'مخاطبان حذف‌شده',
    'export'               => 'خروجی کلی (CSV)',
];

$xcrm_report_map = XCRM_Analytics_API::report_map();

xcrm_partial('app-shell', [
    'page_title'       => 'مرکز گزارش‌ها',
    'page_description' => 'پیش‌نمایش گزارش‌ها و خروجی CSV',
    'active'           => 'xcrm-reports',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'مرکز گزارش‌ها'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_report_labels, $xcrm_report_map) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-reports']);
        xcrm_partial('filter-bar', ['id' => 'xcrm-reports', 'params' => []]);
        ?>

        <!-- Report picker + CSV export. Kept OUTSIDE #xcrm-content so both
             stay reachable in the empty/error states (A.showEmpty/showError
             hide only the content block). -->
        <div class="xcrm-table-toolbar">
            <div class="xcrm-filter-item">
                <label class="xcrm-filter-label" for="xcrm-report-picker">گزارش</label>
                <select id="xcrm-report-picker" class="xcrm-filter-select">
                    <?php foreach ($xcrm_report_map as $xcrm_rid => $xcrm_rspec) : ?>
                    <option value="<?php echo esc_attr($xcrm_rid); ?>" data-route="<?php echo esc_attr(isset($xcrm_rspec['path']) ? $xcrm_rspec['path'] : $xcrm_rid); ?>"><?php echo esc_html(isset($xcrm_report_labels[$xcrm_rid]) ? $xcrm_report_labels[$xcrm_rid] : $xcrm_rid); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" id="xcrm-reports-export" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" disabled>خروجی CSV</button>
        </div>

        <!-- Unavailable-route warning (reports.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-reports-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first report loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">پیش‌نمایش گزارش</h2>
                        <p class="xcrm-data-section-description">جدول از همان داده‌های بارگذاری‌شده ساخته می‌شود؛ خروجی CSV نیز همین سطرهاست.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table id="xcrm-reports-table" class="xcrm-table">
                            <thead id="xcrm-reports-table-head"></thead>
                            <tbody id="xcrm-reports-table-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no tabular rows -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v18H3z"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">داده‌ای برای این گزارش وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه زمانی انتخابی چیزی ثبت نشده است؛ بازه را تغییر دهید یا گزارش دیگری را بررسی کنید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current report + filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-reports-retry']); ?>
        <?php
    },
]);
