<?php
if (!defined('WPINC')) {
    die;
}

/**
 * LTV & Retention page (Task 11) — LTV curves (overall + by-channel lines)
 * and the retention curve/table on the generic report pipeline.
 *
 * Data flow (admin/js/pages/ltv.js):
 *   filter change / tab switch → XCRMAdmin.filters.init state →
 *   reports.load(<jobs of the active tab>) → wp_ajax_xcrm_run_report →
 *   XCRM_Analytics_API (report_map() whitelist) → charts.line() drawing the
 *   overall LTV curve merged with the per-channel lines into ONE chart (the
 *   kit renders the legend once there is more than one series), plus the
 *   defensive cohort/period tables built from the rows the backend returned.
 *
 * Report selection follows the active tab:
 *   LTV tab      → `ltv` (PRIMARY: only it decides content/empty/error) +
 *                  `ltv_by_channel` (SECONDARY: merges channel lines into the
 *                  same chart and may rescue an empty page, but never
 *                  overrides an error state — the cohorts compare pattern);
 *   Retention tab→ `retention` (primary for its tab).
 *
 * The tab switcher, both tab-scoped selects, the warning insight and the
 * skeleton live OUTSIDE #xcrm-content: A.showEmpty()/A.showError() hide only
 * the content block, so the controls must stay reachable in every state.
 * The tab PANELS live INSIDE it — their hidden state is managed by class
 * only (xcrm-hidden is !important, so .show() would never reveal them).
 *
 * `conversion_event` (LTV tab) and `period` (Retention tab) are rendered by
 * THIS view rather than by filter-bar's `params` slot, because their
 * visibility is tab-scoped: both carry `data-filter`, so filters.init binds
 * and URL-syncs them — it is handed the #xcrm-ltv-controls wrapper (shared
 * bar AND these controls) as its $bar, so range, conversion_event and period
 * live in one state object.
 *
 * Backend routes for the three reports come from report_map() (a security
 * whitelist that carries no presentation strings) so the JS unavailable
 * warning names the real route instead of a duplicated literal. Persian
 * labels live in THIS view and ltv.js — unknown ids fall back to their
 * escaped raw id.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_ltv_map    = XCRM_Analytics_API::report_map();
$xcrm_ltv_routes = [
    'ltv'            => $xcrm_ltv_map['ltv']['path'] ?? 'analytics/ltv/',
    'ltv_by_channel' => $xcrm_ltv_map['ltv_by_channel']['path'] ?? 'analytics/ltv/by-channel/',
    'retention'      => $xcrm_ltv_map['retention']['path'] ?? 'analytics/retention/',
];

// Local Persian labels for the conversion-event options (report_map() is a
// whitelist and must not carry presentation strings — same rule as the
// reports-page picker).
$xcrm_ltv_conversion_events = [
    'purchase'    => 'خرید',
    'signup'      => 'ثبت‌نام',
    'login'       => 'ورود',
    'form_submit' => 'ارسال فرم',
];

xcrm_partial('app-shell', [
    'page_title'       => 'ارزش عمر مشتری',
    'page_description' => 'منحنی درآمد مشتری و ماندگاری به تفکیک کانال',
    'active'           => 'xcrm-ltv',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'ارزش عمر مشتری'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_ltv_routes, $xcrm_ltv_conversion_events) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-ltv']);
        ?>

        <!-- Controls: tab switcher + shared range bar + the tab-scoped
             selects. Kept OUTSIDE #xcrm-content so they survive the
             empty/error states (A.showEmpty()/A.showError() hide only the
             content block). filters.init is handed this wrapper as $bar so
             range, conversion_event and period are one URL-synced state. -->
        <div id="xcrm-ltv-controls">
            <div class="xcrm-filter-bar" role="tablist" aria-label="زبانه‌های گزارش">
                <button type="button" id="xcrm-ltv-tab-ltv"
                        class="xcrm-btn xcrm-btn--sm xcrm-btn--primary"
                        role="tab" aria-selected="true"
                        aria-controls="xcrm-ltv-panel-curves"
                        data-ltv-tab="ltv">منحنی LTV</button>
                <button type="button" id="xcrm-ltv-tab-retention"
                        class="xcrm-btn xcrm-btn--sm xcrm-btn--ghost"
                        role="tab" aria-selected="false"
                        aria-controls="xcrm-ltv-panel-retention"
                        data-ltv-tab="retention">ماندگاری</button>
            </div>

            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-ltv', 'params' => []]); ?>

            <!-- Tab-scoped controls: the conversion-event select belongs to
                 the LTV tab, the retention period select to the Retention
                 tab; ltv.js toggles their wrappers with xcrm-hidden. -->
            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item" id="xcrm-ltv-conversion-wrap">
                    <label class="xcrm-filter-label" for="xcrm-ltv-conversion-event">رویداد تبدیل</label>
                    <select id="xcrm-ltv-conversion-event" class="xcrm-filter-select" data-filter="conversion_event">
                        <?php foreach ($xcrm_ltv_conversion_events as $xcrm_eid => $xcrm_elabel) : ?>
                        <option value="<?php echo esc_attr($xcrm_eid); ?>"<?php echo $xcrm_eid === 'purchase' ? ' selected' : ''; ?>><?php echo esc_html($xcrm_elabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="xcrm-filter-item xcrm-hidden" id="xcrm-ltv-retention-period-wrap">
                    <label class="xcrm-filter-label" for="xcrm-ltv-retention-period">دوره ماندگاری</label>
                    <select id="xcrm-ltv-retention-period" class="xcrm-filter-select" data-filter="period">
                        <option value="day" selected>روزانه</option>
                        <option value="week">هفتگی</option>
                        <option value="month">ماهانه</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (ltv.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-ltv-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first report loads) -->
        <div id="xcrm-content" class="xcrm-hidden">

            <!-- LTV tab: overall curve + by-channel lines in ONE chart (the
                 chart kit draws the legend) and the defensive cohort table.
                 Only fields the backend actually returned are rendered. -->
            <div id="xcrm-ltv-panel-curves" role="tabpanel" aria-labelledby="xcrm-ltv-tab-ltv">
                <p id="xcrm-ltv-summary" class="xcrm-data-section-description"></p>
                <!-- Channel names (ltv_by_channel) — also the route anchor the
                     JS unavailable warning names. -->
                <p id="xcrm-ltv-channel-note" class="xcrm-data-section-description xcrm-hidden"
                   data-report="ltv_by_channel"
                   data-route="<?php echo esc_attr($xcrm_ltv_routes['ltv_by_channel']); ?>"></p>

                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">منحنی ارزش عمر مشتری</h2>
                            <p class="xcrm-data-section-description">میانگین LTV همه کاربران و منحنی هر کانال؛ فقط داده‌هایی که سرور برگردانده است رسم می‌شود و داده غایب هرگز صفر فرض نمی‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div id="xcrm-ltv-chart"
                             data-report="ltv"
                             data-route="<?php echo esc_attr($xcrm_ltv_routes['ltv']); ?>"></div>
                    </div>
                </div>

                <!-- By-channel aggregates (ltv_by_channel returns rows, not
                     curves) — defensive union columns, hidden until rows
                     actually arrive. -->
                <div class="xcrm-data-section xcrm-hidden" id="xcrm-ltv-channels-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">کانال‌ها</h2>
                            <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div class="xcrm-table-wrapper">
                            <table class="xcrm-table">
                                <thead id="xcrm-ltv-channels-head"></thead>
                                <tbody id="xcrm-ltv-channels-body"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Cohort rows: column set follows the payload, cells for
                     absent fields render —. Section hides when no rows. -->
                <div class="xcrm-data-section xcrm-hidden" id="xcrm-ltv-table-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">کوهورت‌های LTV</h2>
                            <p class="xcrm-data-section-description">ستون‌ها از فیلدهای برگشتی ساخته می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div class="xcrm-table-wrapper">
                            <table class="xcrm-table">
                                <thead id="xcrm-ltv-table-head"></thead>
                                <tbody id="xcrm-ltv-table-body"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Retention tab: retention curve + the period table. -->
            <div id="xcrm-ltv-panel-retention" class="xcrm-hidden"
                 role="tabpanel" aria-labelledby="xcrm-ltv-tab-retention">
                <p id="xcrm-retention-summary" class="xcrm-data-section-description"></p>

                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">نرخ ماندگاری</h2>
                            <p class="xcrm-data-section-description">سهم کاربرانی که در هر دوره بازگشته‌اند؛ نرخ‌ها درصدی‌اند و فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div id="xcrm-retention-chart"
                             data-report="retention"
                             data-route="<?php echo esc_attr($xcrm_ltv_routes['retention']); ?>"></div>
                    </div>
                </div>

                <div class="xcrm-data-section xcrm-hidden" id="xcrm-retention-table-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">جدول ماندگاری</h2>
                            <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div class="xcrm-table-wrapper">
                            <table class="xcrm-table">
                                <thead id="xcrm-retention-table-head"></thead>
                                <tbody id="xcrm-retention-table-body"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the active tab's primary report ran but returned no
             chartable series and no rows -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">داده‌ای در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی رویداد تبدیلی ثبت نشده است؛ بازه زمانی، رویداد تبدیل یا دوره ماندگاری را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter + tab state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-ltv-retry']); ?>
        <?php
    },
]);
