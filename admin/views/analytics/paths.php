<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Path Analysis page (Task 13) — transition diagram (link width ∝ count,
 * hover shows count + share) with a node-table fallback, on the generic
 * report pipeline.
 *
 * Data flow (admin/js/pages/paths.js):
 *   control/filter change → XCRMAdmin.filters.init state →
 *   reports.load('paths') → wp_ajax_xcrm_run_report → XCRM_Analytics_API
 *   (report_map() whitelist) → charts.pathDiagram() over the graph the JS
 *   derives from the payload, or the defensive node table when the graph
 *   has nodes but no transitions to draw.
 *
 * The five page controls (path type, start/end event, max steps, min
 * occurrences) render HERE with per-control marker attributes and live
 * OUTSIDE #xcrm-content: A.showEmpty()/A.showError() hide only the content
 * block, so the filters must stay reachable in every state (same ruling as
 * the cohorts/funnels pages). The path-type select also carries
 * data-filter so filters.init binds and URL-syncs it (declared in its
 * params with the schema default); the four plain inputs are bound by
 * paths.js on `change` — filters.init only binds selects and toggles.
 *
 * path_type options are rendered from report_map()'s enum (a security
 * boundary that carries no presentation strings) with local Persian
 * labels; an enum value this view does not know falls back to its
 * (escaped) raw id — the same rule the reports picker uses.
 *
 * The backend route for the unavailable warning comes from report_map()
 * (data-route on the diagram shell), never a duplicated literal.
 *
 * The compare toggle in the shared bar is inert here: report_map() has no
 * paths_compare route (same ruling as the reports page).
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_paths_map   = XCRM_Analytics_API::report_map();
$xcrm_paths_route = isset($xcrm_paths_map['paths']['path'])
    ? $xcrm_paths_map['paths']['path']
    : 'analytics/paths/';

// Local presentation labels for path_type (report_map() has none).
$xcrm_path_type_labels = [
    'page'   => 'صفحات',
    'event'  => 'رویدادها',
    'hybrid' => 'ترکیبی',
];

$xcrm_path_types = isset($xcrm_paths_map['paths']['params']['path_type']['enum'])
    && is_array($xcrm_paths_map['paths']['params']['path_type']['enum'])
    ? $xcrm_paths_map['paths']['params']['path_type']['enum']
    : ['page', 'event', 'hybrid'];

$xcrm_path_type_default = isset($xcrm_paths_map['paths']['params']['path_type']['default'])
    ? (string) $xcrm_paths_map['paths']['params']['path_type']['default']
    : 'event';

xcrm_partial('app-shell', [
    'page_title'       => 'تحلیل مسیر',
    'page_description' => 'نقشه گذارها و مسیرهای پرتردد کاربران',
    'active'           => 'xcrm-paths',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'تحلیل مسیر'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_paths_route, $xcrm_path_types, $xcrm_path_type_default, $xcrm_path_type_labels) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-paths']);
        ?>

        <!-- Filter scope: filters.init is handed this wrapper as $bar so the
             shared bar (range/compare) and the five page controls are one
             URL-synced state. Kept OUTSIDE #xcrm-content so they never
             disappear with the empty/error states. -->
        <div id="xcrm-path-controls">
            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-paths', 'params' => []]); ?>

            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-path-type">نوع مسیر</label>
                    <select id="xcrm-path-type" class="xcrm-filter-select"
                            data-filter="path_type" data-path-control="path_type"
                            data-default="<?php echo esc_attr($xcrm_path_type_default); ?>"
                            aria-label="نوع مسیر">
                        <?php foreach ($xcrm_path_types as $xcrm_pt) : ?>
                        <option value="<?php echo esc_attr($xcrm_pt); ?>"<?php echo selected($xcrm_pt, $xcrm_path_type_default, false); ?>><?php echo esc_html(isset($xcrm_path_type_labels[$xcrm_pt]) ? $xcrm_path_type_labels[$xcrm_pt] : $xcrm_pt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-path-start">رویداد شروع</label>
                    <input type="text" id="xcrm-path-start" class="xcrm-filter-input"
                           data-path-control="start_event"
                           placeholder="event_name (اختیاری)" aria-label="رویداد شروع مسیر">
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-path-end">رویداد پایان</label>
                    <input type="text" id="xcrm-path-end" class="xcrm-filter-input"
                           data-path-control="end_event"
                           placeholder="event_name (اختیاری)" aria-label="رویداد پایان مسیر">
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-path-max-steps">حداکثر گام (۲–۱۰)</label>
                    <input type="number" id="xcrm-path-max-steps" class="xcrm-filter-input"
                           data-path-control="max_steps"
                           min="2" max="10" step="1" value="5"
                           aria-label="حداکثر تعداد گام مسیر">
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-path-min-occurrences">حداقل تکرار (۱–۱۰۰)</label>
                    <input type="number" id="xcrm-path-min-occurrences" class="xcrm-filter-input"
                           data-path-control="min_occurrences"
                           min="1" max="100" step="1" value="1"
                           aria-label="حداقل تعداد تکرار مسیر">
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (paths.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-paths-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first path set loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- Only fields the backend actually returned; JS leaves this
                 empty rather than inventing a path count. -->
            <p id="xcrm-paths-summary" class="xcrm-data-section-description"></p>

            <div class="xcrm-data-section" id="xcrm-paths-diagram-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">نمودار گذارها</h2>
                        <p class="xcrm-data-section-description">هر پیوند گذار میان دو گام است؛ ضخامت با تعداد تکرار متناسب است و راهنما، تعداد و سهم را نشان می‌دهد.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-paths-diagram"
                         data-report="paths"
                         data-route="<?php echo esc_attr($xcrm_paths_route); ?>"></div>
                </div>
            </div>

            <!-- Node table: the fallback when the graph has nodes but no
                 transitions to draw (single-step paths / self-loops only) -->
            <div class="xcrm-data-section xcrm-hidden" id="xcrm-paths-table-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">گره‌های مسیر</h2>
                        <p class="xcrm-data-section-description">گذاری برای رسم نمودار وجود ندارد؛ گره‌ها با تعداد و سهم نمایش داده می‌شوند. فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead id="xcrm-paths-table-head"></thead>
                            <tbody id="xcrm-paths-table-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no paths to chart -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="M6 9v4a5 5 0 0 0 5 5h4"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">هیچ مسیری در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی رویدادی ثبت نشده است؛ بازه زمانی یا فیلترهای مسیر را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-paths-retry']); ?>
        <?php
    },
]);
