<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Sessions page (Task 14) — session KPI cards, duration histogram, the
 * day-range switch (7/30/90) and the trend line on the generic report
 * pipeline.
 *
 * Data flow (admin/js/pages/sessions.js):
 *   filter change → XCRMAdmin.filters.init state (range) → reports.load
 *   ['sessions_duration', 'sessions_stats'] with {range, days} →
 *   wp_ajax_xcrm_run_report → XCRM_Analytics_API (report_map() whitelist) →
 *   charts.histogram() on the duration buckets + charts.line() when a
 *   payload carries a trend series + A.renderKPIs() for the scalar fields
 *   the backend actually returned.
 *
 * Probe facts (docs/designs/probe-results.md): `sessions_duration` survived
 * (GET, 200); `sessions_stats` is DEMOTED (backend 500) and therefore NOT in
 * report_map() — its request fails closed as `unknown_report` before any
 * transport. sessions.js degrades EVERY flavour of that failure to a
 * non-blocking A.insight('warning', …) naming `analytics/sessions/stats/`:
 * a hard error would hide #xcrm-content and the duration histogram that
 * loaded normally. The KPI grid keeps its muted note below — no stat is
 * ever invented (an absent field is never rendered as 0).
 *
 * Days window: the page-owned select (id `xcrm-sessions-days`) writes the
 * shared `range` state (7d|30d|90d, URL default range=30d) and sessions.js
 * derives the numeric `days` param both routes read (pre-flight ruling:
 * sessions_* reads `days`, not resolved dates — exact key in report_map()).
 * The shared bar's wider preset (365d/custom + date inputs) and the compare
 * toggle do not apply to these reports and are hidden by the page script;
 * the bar element itself stays (its id is part of the page contract and
 * filters.init still binds the hidden range select for state validation).
 *
 * Controls and the warning insight live OUTSIDE #xcrm-content:
 * A.showEmpty()/A.showError() hide only the content block, so the warning
 * stays visible in every state.
 *
 * Backend routes for the two reports come from report_map() (a security
 * whitelist that carries no presentation strings) with the probe-verified
 * path as the fallback for the unmapped demoted id, so the JS unavailable
 * warning names the real route instead of a duplicated literal.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_sessions_map    = XCRM_Analytics_API::report_map();
$xcrm_sessions_routes = [
    // sessions_stats is probe-demoted → intentionally absent from the
    // whitelist; the fallback below is the probe-verified path, used ONLY
    // to name the route inside the unavailable warning insight.
    'sessions_stats'    => isset($xcrm_sessions_map['sessions_stats']['path'])
        ? $xcrm_sessions_map['sessions_stats']['path']
        : 'analytics/sessions/stats/',
    'sessions_duration' => isset($xcrm_sessions_map['sessions_duration']['path'])
        ? $xcrm_sessions_map['sessions_duration']['path']
        : 'analytics/sessions/duration/',
];

xcrm_partial('app-shell', [
    'page_title'       => 'نشست‌ها',
    'page_description' => 'مدت زمان نشست، شاخص‌های بازدید و روند روزانه',
    'active'           => 'xcrm-sessions',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'نشست‌ها'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_sessions_routes) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-sessions']);
        ?>

        <!-- Filter scope: filters.init is handed this wrapper as $bar so the
             shared bar (range/compare) and the page-owned days preset are
             one URL-synced state. Kept OUTSIDE #xcrm-content so it never
             disappears with the empty/error states. -->
        <div id="xcrm-sessions-controls">
            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-sessions', 'params' => []]); ?>

            <!-- Day-range switch (7/30/90): option values ARE range presets,
                 so filters.init's data-filter="range" binding stores them in
                 the shared `range` state (URL default range=30d); sessions.js
                 derives the numeric `days` transport param from it. -->
            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-sessions-days">بازه زمانی نشست</label>
                    <select id="xcrm-sessions-days" class="xcrm-filter-select" data-filter="range">
                        <option value="7d">۷ روز گذشته</option>
                        <option value="30d">۳۰ روز گذشته</option>
                        <option value="90d">۹۰ روز گذشته</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (sessions.js → A.insight('warning', …),
             naming report_map()'s path). Outside #xcrm-content so it stays
             visible in every state — including while the duration histogram
             renders normally next to the demoted stats warning. -->
        <div id="xcrm-sessions-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['kpi' => 3, 'table' => 5]); ?>

        <!-- Content (hidden until the first report loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- KPI cards: only fields sessions_stats actually returned; the
                 muted note stands in until then — an absent stat is never
                 invented as 0. -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">شاخص‌های نشست</h2>
                        <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود و هرگز صفر فرض نمی‌شود.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-sessions-kpis" class="xcrm-kpi-grid"
                         data-report="sessions_stats"
                         data-route="<?php echo esc_attr($xcrm_sessions_routes['sessions_stats']); ?>">
                        <p id="xcrm-sessions-kpis-note" class="xcrm-data-section-description">هنوز شاخصی از سرور دریافت نشده است؛ داده غایب هرگز به شکل صفر نمایش داده نمی‌شود.</p>
                    </div>
                </div>
            </div>

            <!-- Duration distribution (sessions_duration — the probe-survived
                 route) -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">توزیع مدت زمان نشست</h2>
                        <p class="xcrm-data-section-description">هر ستون تعداد نشست‌ها در آن بازه از مدت زمان را نشان می‌دهد.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-sessions-histogram"
                         data-report="sessions_duration"
                         data-route="<?php echo esc_attr($xcrm_sessions_routes['sessions_duration']); ?>"></div>
                </div>
            </div>

            <!-- Trend line: rendered only from a series the backend actually
                 sent; without one the chart kit states the absence itself. -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">روند نشست‌ها</h2>
                        <p class="xcrm-data-section-description">هر نقطه تعداد نشست‌های همان روز در بازه انتخابی است.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-sessions-trend"></div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no buckets/fields to chart -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">نشستی در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی داده‌ای برنگشته است؛ بازه زمانی را تغییر دهید یا چند لحظه بعد دوباره تلاش کنید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-sessions-retry']); ?>
        <?php
    },
]);
