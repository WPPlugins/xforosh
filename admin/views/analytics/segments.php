<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Segments page (Task 15) — segment list → per-segment detail drill-down on
 * the generic report pipeline.
 *
 * Data flow (admin/js/pages/segments.js):
 *   filter change → XCRMAdmin.filters.init state → reports.load('segments')
 *   → cards in #xcrm-segments-list → card click → reports.load(
 *   'segment_analytics', {segment_id}) → KPI cards in #xcrm-segments-detail
 *   (response fields only) → back link returns to the list.
 *
 * Route provenance comes from report_map() (a security whitelist that
 * carries no presentation strings) with design-doc fallbacks, so the JS
 * unavailable warning names the real backend route instead of a duplicated
 * literal. `segment_analytics` is demoted (docs/designs/probe-results.md —
 * 404, id unresolved) and therefore absent from the map: the click is still
 * issued (the JS never fakes detail data) and lands on the warning branch,
 * which names `analytics/segments/{id}/analytics/`.
 *
 * The list-level warning insight lives OUTSIDE #xcrm-content: A.showEmpty()
 * / A.showError() hide only the content block, so the route warning must
 * stay reachable in every state (reports/cohorts pattern). The detail panel
 * is INSIDE it and starts xcrm-hidden, so the list is the initial view —
 * both `#xcrm-segments-list` and `#xcrm-segments-detail` exist in the
 * initial markup and their hidden state is managed by class only.
 *
 * Persian labels live in THIS view and the page script — report_map() is a
 * whitelist and must not carry presentation strings (unknown report/field
 * ids fall back to their escaped raw id).
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_segment_map    = XCRM_Analytics_API::report_map();
$xcrm_segment_routes = [
    'segments'          => isset($xcrm_segment_map['segments']['path'])
        ? $xcrm_segment_map['segments']['path']
        : 'analytics/segments/',
    'segment_analytics' => isset($xcrm_segment_map['segment_analytics']['path'])
        ? $xcrm_segment_map['segment_analytics']['path']
        : 'analytics/segments/{id}/analytics/',
];

xcrm_partial('app-shell', [
    'page_title'       => 'بخش‌بندی کاربران',
    'page_description' => 'فهرست بخش‌ها و تحلیل هر بخش',
    'active'           => 'xcrm-segments',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'بخش‌بندی کاربران'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_segment_routes) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-segments']);
        xcrm_partial('filter-bar', ['id' => 'xcrm-segments', 'params' => []]);
        ?>

        <!-- List-level unavailable-route warning (segments.js →
             A.insight('warning', …)). Outside #xcrm-content so it stays
             visible in every state. -->
        <div id="xcrm-segments-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first segment list loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- List view: the card grid starts EMPTY (no fabricated rows).
                 JS hides this whole block while the detail is open. -->
            <div id="xcrm-segments-list">
                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header"
                         data-report="segments"
                         data-route="<?php echo esc_attr($xcrm_segment_routes['segments']); ?>">
                        <div>
                            <h2 class="xcrm-data-section-title">بخش‌های کاربران</h2>
                            <p class="xcrm-data-section-description">روی هر بخش کلیک کنید تا جزئیات آن نمایش داده شود؛ فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند و فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <p id="xcrm-segments-list-loading" class="xcrm-data-section-description xcrm-hidden">در حال بارگذاری فهرست بخش‌ها…</p>
                        <div id="xcrm-segments-cards" class="xcrm-stats-grid"></div>
                    </div>
                </div>
            </div>

            <!-- Detail view: revealed on card click (xcrm-hidden removed by
                 JS, never .show()); the KPI grid is filled from the response
                 fields only — a demoted route leaves it empty under the
                 warning insight instead of inventing numbers. -->
            <div id="xcrm-segments-detail" class="xcrm-hidden">
                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header"
                         data-report="segment_analytics"
                         data-route="<?php echo esc_attr($xcrm_segment_routes['segment_analytics']); ?>">
                        <div>
                            <h2 class="xcrm-data-section-title" id="xcrm-segments-detail-title">جزئیات بخش</h2>
                            <p class="xcrm-data-section-description" id="xcrm-segments-detail-subtitle"></p>
                        </div>
                        <div class="xcrm-widget-actions">
                            <button type="button" id="xcrm-segments-back" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm">بازگشت به فهرست</button>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <!-- Detail-level unavailable-route warning: inside the
                             panel so it names the route where it failed. -->
                        <div id="xcrm-segments-detail-insight" class="xcrm-hidden"></div>
                        <p id="xcrm-segments-detail-loading" class="xcrm-data-section-description xcrm-hidden">در حال بارگذاری جزئیات بخش…</p>
                        <!-- KPI cards: only fields the backend returned -->
                        <div id="xcrm-segments-detail-kpis" class="xcrm-kpi-grid"></div>
                        <p id="xcrm-segments-detail-note" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no segments -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">بخشی در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه زمانی انتخابی بخشی ثبت نشده است؛ بازه را تغییر دهید یا حالت داده نمونه را بررسی کنید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current view + filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-segments-retry']); ?>
        <?php
    },
]);
