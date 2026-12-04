<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Cohorts page (Task 10) — retention heatmap, per-cohort retention curves and
 * A/B cohort compare on the generic report pipeline.
 *
 * Data flow (admin/js/pages/cohorts.js):
 *   filter change → XCRMAdmin.filters.init state → reports.load('cohorts')
 *   (+ 'cohorts_compare' while the compare toggle is on) →
 *   wp_ajax_xcrm_run_report → XCRM_Analytics_API (report_map() whitelist) →
 *   charts.heatmap() grid + charts.line() curve overlay + charts.compareCurves()
 *   on the A/B delta, plus the defensive cohort table built from the rows the
 *   backend actually returned.
 *
 * `period` / `cohort_type` are rendered by THIS view (ids `xcrm-cohort-period`
 * / `xcrm-cohort-type`) rather than by filter-bar's `params` slot, because the
 * brief pins `#xcrm-cohort-period` and filter-bar derives its ids as
 * `<id>-filter-<key>`. Both selects still carry `data-filter`, so filters.init
 * binds and URL-syncs them: it is handed the #xcrm-cohort-controls wrapper
 * (which contains the shared bar AND these controls) as its `$bar`, so range,
 * compare, period and cohort_type all live in one state object.
 *
 * The compare pickers, the saved-cohort selector and the warning insight live
 * OUTSIDE #xcrm-content: A.showEmpty()/A.showError() hide only the content
 * block, so the A/B panel must stay reachable while the heatmap is empty
 * (the backend routinely returns `cohorts: []` for a fresh range).
 *
 * Backend routes for the three reports come from report_map() (a security
 * whitelist that carries no presentation strings) so the JS unavailable
 * warning names the real route instead of a duplicated literal.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_cohort_map    = XCRM_Analytics_API::report_map();
$xcrm_cohort_routes = [
    'cohorts'         => isset($xcrm_cohort_map['cohorts']['path']) ? $xcrm_cohort_map['cohorts']['path'] : 'analytics/cohorts/',
    'cohorts_compare' => isset($xcrm_cohort_map['cohorts_compare']['path']) ? $xcrm_cohort_map['cohorts_compare']['path'] : 'analytics/cohorts/compare/',
    'cohorts_saved'   => isset($xcrm_cohort_map['cohorts_saved']['path']) ? $xcrm_cohort_map['cohorts_saved']['path'] : 'analytics/cohorts/saved/',
];

xcrm_partial('app-shell', [
    'page_title'       => 'کوهورت‌ها',
    'page_description' => 'ماندگاری گروه‌های کاربران به تفکیک دوره',
    'active'           => 'xcrm-cohorts',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'کوهورت‌ها'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_cohort_routes) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-cohorts']);
        ?>

        <!-- Filter scope: filters.init is handed this wrapper as $bar so the
             shared bar (range/compare) and the page-owned period/cohort-type
             controls are one URL-synced state. Kept OUTSIDE #xcrm-content so
             they never disappear with the empty/error states. -->
        <div id="xcrm-cohort-controls">
            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-cohorts', 'params' => []]); ?>

            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-cohort-period">دوره کوهورت</label>
                    <select id="xcrm-cohort-period" class="xcrm-filter-select" data-filter="period">
                        <option value="day">روزانه</option>
                        <option value="week">هفتگی</option>
                        <option value="month" selected>ماهانه</option>
                    </select>
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-cohort-type">نوع کوهورت</label>
                    <select id="xcrm-cohort-type" class="xcrm-filter-select" data-filter="cohort_type">
                        <option value="registration">بر اساس ثبت‌نام</option>
                        <option value="first_event" selected>اولین رویداد</option>
                        <option value="custom">سفارشی</option>
                    </select>
                </div>
                <!-- Revealed only for cohort_type=custom; page-level input so it
                     survives the empty/error states (filters.init does not bind
                     text inputs — cohorts.js listens for `change` itself). -->
                <div class="xcrm-filter-item xcrm-hidden" id="xcrm-cohort-event-wrap">
                    <label class="xcrm-filter-label" for="xcrm-cohort-event">نام رویداد</label>
                    <input type="text" id="xcrm-cohort-event" class="xcrm-input"
                           data-cohort-field="event_name" placeholder="event_name"
                           aria-label="نام رویداد کوهورت">
                </div>
                <p id="xcrm-cohort-event-hint" class="xcrm-data-section-description xcrm-hidden"></p>
            </div>
        </div>

        <!-- Unavailable-route warning (cohorts.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-cohorts-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first cohort set loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- Only fields the backend actually returned; JS leaves this
             empty rather than inventing a cohort count. -->
            <p id="xcrm-cohort-summary" class="xcrm-data-section-description"></p>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">نقشه حرارتی ماندگاری</h2>
                        <p class="xcrm-data-section-description">هر سلول سهم کاربران آن کوهورت در دوره مشخص است؛ سلول خالی یعنی داده‌ای برنگشته است.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-cohort-heatmap"
                         data-report="cohorts"
                         data-route="<?php echo esc_attr($xcrm_cohort_routes['cohorts']); ?>"></div>
                </div>
            </div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">منحنی ماندگاری</h2>
                        <p class="xcrm-data-section-description">منحنی هر کوهورت روی یک نمودار (حداکثر ۱۰ کوهورت).</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-cohort-retention-chart"></div>
                </div>
            </div>

            <!-- Result table: head/body start EMPTY (no fabricated rows) -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">جزئیات کوهورت‌ها</h2>
                        <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        <p id="xcrm-cohort-table-note" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead id="xcrm-cohort-table-head"></thead>
                            <tbody id="xcrm-cohort-table-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- A/B compare: OUTSIDE #xcrm-content so it stays usable while the
             heatmap is empty. Revealed only while the compare toggle is on. -->
        <div id="xcrm-cohort-compare-panel" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">مقایسه دو کوهورت</h2>
                        <p class="xcrm-data-section-description">بازه هر کوهورت را تعیین کنید؛ نمودار بر پایه تفاوت منحنی‌ها رسم می‌شود.</p>
                        <!-- saved-list load failure hint (never blocks the page) -->
                        <p id="xcrm-saved-cohort-hint" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                    <div class="xcrm-widget-actions">
                        <label class="xcrm-filter-label" for="xcrm-saved-cohort">کوهورت ذخیره‌شده</label>
                        <select id="xcrm-saved-cohort" class="xcrm-filter-select"
                                data-report="cohorts_saved"
                                data-route="<?php echo esc_attr($xcrm_cohort_routes['cohorts_saved']); ?>">
                            <option value="">کوهورت ذخیره‌شده‌ای بارگذاری نشده است</option>
                        </select>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-filter-bar" data-cohort-picker="a">
                        <div class="xcrm-filter-item">
                            <span class="xcrm-filter-label">کوهورت الف</span>
                            <label class="xcrm-filter-label" for="xcrm-cohort-a-from">از تاریخ</label>
                            <input type="date" id="xcrm-cohort-a-from" class="xcrm-filter-input" data-cohort-field="from">
                            <label class="xcrm-filter-label" for="xcrm-cohort-a-to">تا تاریخ</label>
                            <input type="date" id="xcrm-cohort-a-to" class="xcrm-filter-input" data-cohort-field="to">
                            <label class="xcrm-filter-label" for="xcrm-cohort-a-event">رویداد</label>
                            <input type="text" id="xcrm-cohort-a-event" class="xcrm-input"
                                   data-cohort-field="event_name" placeholder="event_name (اختیاری)"
                                   aria-label="رویداد کوهورت الف">
                        </div>
                    </div>

                    <div class="xcrm-filter-bar" data-cohort-picker="b">
                        <div class="xcrm-filter-item">
                            <span class="xcrm-filter-label">کوهورت ب</span>
                            <label class="xcrm-filter-label" for="xcrm-cohort-b-from">از تاریخ</label>
                            <input type="date" id="xcrm-cohort-b-from" class="xcrm-filter-input" data-cohort-field="from">
                            <label class="xcrm-filter-label" for="xcrm-cohort-b-to">تا تاریخ</label>
                            <input type="date" id="xcrm-cohort-b-to" class="xcrm-filter-input" data-cohort-field="to">
                            <label class="xcrm-filter-label" for="xcrm-cohort-b-event">رویداد</label>
                            <input type="text" id="xcrm-cohort-b-event" class="xcrm-input"
                                   data-cohort-field="event_name" placeholder="رویداد (اختیاری)"
                                   aria-label="رویداد کوهورت ب">
                        </div>
                    </div>

                    <p id="xcrm-cohort-compare-summary" class="xcrm-data-section-description"></p>
                    <div id="xcrm-cohort-compare-chart"
                         data-report="cohorts_compare"
                         data-route="<?php echo esc_attr($xcrm_cohort_routes['cohorts_compare']); ?>"></div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no cohorts to chart -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">کوهورتی در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی کاربری ثبت نشده است؛ بازه زمانی، دوره یا نوع کوهورت را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-cohorts-retry']); ?>
        <?php
    },
]);
