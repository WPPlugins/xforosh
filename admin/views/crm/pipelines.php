<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Pipelines page (Task 17) — CRM: ONE pipeline at a time, its stage
 * distribution, conversion funnel, stage-to-stage transitions and the
 * removed-contact breakdown.
 *
 * Data flow (admin/js/pages/pipelines.js):
 *   filter change → XCRMAdmin.filters.init state → pipeline LIST job →
 *   selector populated (URL `pipeline=`, else the first pipeline the list
 *   returns) → the four per-pipeline reports, each carrying the REQUIRED
 *   `pipeline_id` (+ range) → wp_ajax_xcrm_run_report → XCRM_Analytics_API
 *   (report_map() whitelist) → hbar / funnel / defensive tables.
 *
 * Pre-flight ruling: validate_params() marks `pipeline_id` REQUIRED (int)
 * for every pipeline_* report — this view's selector is the ONLY source of
 * that id and the JS never issues a pipeline_* report without one.
 *
 * The list (`pipelines`) and the stage strip (`pipeline_stages`) are CRM
 * reads that are not whitelisted in report_map() yet: the view renders a
 * server-side `data-mapped` flag per carrier so the JS uses
 * `A.reports.load()` once the id is mapped and the plugin's dedicated
 * `xcrm_get_pipelines` / `xcrm_get_pipeline_stages` actions (same backend
 * route) until then — never a request that can only fail.
 *
 * `pipeline_contacts` is DEMOTED (probe: 403 with api_key and with demo) and
 * is therefore not mapped either: no request is ever made for it, and the
 * section below renders the availability warning naming its route instead —
 * nothing is faked for a report the backend refuses.
 *
 * The pipeline selector, the warning insight and the demoted-contacts
 * section live OUTSIDE #xcrm-content: A.showEmpty()/A.showError() hide only
 * the content block, so those must stay reachable in every state.
 *
 * Backend routes come from report_map() where the id is mapped (a security
 * whitelist that carries no presentation strings) so the JS unavailable
 * warning names the real route instead of a duplicated literal.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_pipe_map    = XCRM_Analytics_API::report_map();
$xcrm_pipe_routes = [
    // CRM reads (probe §2.2) — dedicated WP actions until whitelisted.
    'pipelines'             => 'groups/pipelines/',
    'pipeline_stages'       => 'groups/pipelines/{id}/stages/',
    'pipeline_contacts'     => 'groups/pipelines/all-contacts/',
    // Analytics pipeline health — paths from the whitelist when mapped.
    'pipeline_distribution' => isset($xcrm_pipe_map['pipeline_distribution']['path'])
        ? $xcrm_pipe_map['pipeline_distribution']['path']
        : 'analytics/pipeline/distribution/',
    'pipeline_conversion'   => isset($xcrm_pipe_map['pipeline_conversion']['path'])
        ? $xcrm_pipe_map['pipeline_conversion']['path']
        : 'analytics/pipeline/conversion/',
    'pipeline_funnel'       => isset($xcrm_pipe_map['pipeline_funnel']['path'])
        ? $xcrm_pipe_map['pipeline_funnel']['path']
        : 'analytics/pipeline/funnel/',
    'pipeline_removed'      => isset($xcrm_pipe_map['pipeline_removed']['path'])
        ? $xcrm_pipe_map['pipeline_removed']['path']
        : 'analytics/pipeline/removed/',
];
$xcrm_pipe_mapped = [
    'pipelines'       => isset($xcrm_pipe_map['pipelines']),
    'pipeline_stages' => isset($xcrm_pipe_map['pipeline_stages']),
];

xcrm_partial('app-shell', [
    'page_title'       => 'پیپ‌لاین فروش',
    'page_description' => 'مراحل، توزیع و نرخ تبدیل پیپ‌لاین',
    'active'           => 'xcrm-pipelines',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'پیپ‌لاین فروش'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_pipe_routes, $xcrm_pipe_mapped) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-pipelines']);
        ?>

        <!-- Filter scope: filters.init is handed this wrapper as $bar, so the
             shared bar (range/compare) and the pipeline selector are ONE
             URL-synced state (`range` defaults to 30d, `pipeline` carries the
             selected id). Kept OUTSIDE #xcrm-content so the controls never
             disappear with the empty/error states. -->
        <div id="xcrm-pipelines-controls">
            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-pipelines', 'params' => []]); ?>

            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-pipeline-select">فرایند فروش</label>
                    <!-- data-filter binds + URL-syncs it; data-report/data-route
                         feed routeFor(); data-mapped picks the transport. -->
                    <select id="xcrm-pipeline-select" class="xcrm-filter-select"
                            data-filter="pipeline"
                            data-report="pipelines"
                            data-route="<?php echo esc_attr($xcrm_pipe_routes['pipelines']); ?>"
                            data-mapped="<?php echo $xcrm_pipe_mapped['pipelines'] ? '1' : '0'; ?>"
                            aria-label="فرایند فروش">
                        <option value="">در حال بارگذاری فرایندهای فروش…</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (pipelines.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-pipelines-insight" class="xcrm-hidden"></div>

        <!-- Demoted report (probe: 403 api_key AND demo → not mapped in
             report_map()). Never requested, never faked: pipelines.js renders
             the warning naming its route. Outside #xcrm-content so the
             explanation survives the empty/error states. -->
        <div class="xcrm-data-section" id="xcrm-pipeline-contacts-section"
             data-report="pipeline_contacts"
             data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_contacts']); ?>">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">مخاطبان فرایند فروش</h2>
                    <p class="xcrm-data-section-description">فهرست مخاطبان سراسری فرایندهای فروش در این بخش نمایش داده می‌شود.</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div id="xcrm-pipeline-contacts-warning"></div>
            </div>
        </div>

        <?php xcrm_partial('skeleton', ['kpi' => 4, 'table' => 5, 'funnel' => true]); ?>

        <!-- Content (hidden until the first pipeline report lands) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- KPI cards: only fields the backend actually returned; a report
                 that never answered contributes nothing (never a 0). -->
            <div id="xcrm-pipeline-kpis" class="xcrm-kpi-grid"></div>
            <!-- Summary from metadata only when the backend sent it. -->
            <p id="xcrm-pipeline-summary" class="xcrm-data-section-description"></p>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">توزیع مخاطبان در مراحل</h2>
                        <p class="xcrm-data-section-description">تعداد مخاطبان هر مرحله در بازه انتخابی؛ سلول خالی یعنی داده‌ای برنگشته است.</p>
                        <!-- Stage-order strip from pipeline_stages (non-blocking). -->
                        <div id="xcrm-pipeline-stages"
                             data-report="pipeline_stages"
                             data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_stages']); ?>"
                             data-mapped="<?php echo $xcrm_pipe_mapped['pipeline_stages'] ? '1' : '0'; ?>"></div>
                        <p id="xcrm-pipeline-stages-hint" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-pipeline-distribution"
                         data-report="pipeline_distribution"
                         data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_distribution']); ?>"></div>
                </div>
            </div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">قیف تبدیل</h2>
                        <p class="xcrm-data-section-description">تعداد مخاطبان و نرخ تبدیل در هر گام فرایند فروش.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-pipeline-conversion"
                         data-report="pipeline_funnel"
                         data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_funnel']); ?>"></div>

                    <!-- Stage-to-stage transitions (pipeline_conversion); the
                         wrapper starts hidden and is revealed only with rows
                         the backend actually returned. -->
                    <div id="xcrm-pipeline-transitions" class="xcrm-table-wrapper xcrm-hidden"
                         data-report="pipeline_conversion"
                         data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_conversion']); ?>">
                        <table class="xcrm-table">
                            <thead id="xcrm-pipeline-transitions-head"></thead>
                            <tbody id="xcrm-pipeline-transitions-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">مخاطبان حذف‌شده از فرایند فروش</h2>
                        <p class="xcrm-data-section-description">مرحله‌ای که مخاطبان در آن حذف شده‌اند و سهم هر مرحله.</p>
                        <p id="xcrm-pipeline-removed-note" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper"
                         data-report="pipeline_removed"
                         data-route="<?php echo esc_attr($xcrm_pipe_routes['pipeline_removed']); ?>">
                        <table class="xcrm-table">
                            <thead id="xcrm-pipeline-removed-head"></thead>
                            <tbody id="xcrm-pipeline-removed-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: no pipeline to chart, or none in this range -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">داده‌ای برای نمایش وجود ندارد</h3>
                <p class="xcrm-empty-state-description">فرایند فروشی در حساب شما ثبت نشده یا در بازه انتخابی رویدادی ثبت نشده است؛ بازه زمانی یا فرایند فروش را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-pipelines-retry']); ?>
        <?php
    },
]);
