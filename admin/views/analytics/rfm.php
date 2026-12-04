<?php
if (!defined('WPINC')) {
    die;
}

/**
 * RFM page (Task 12) — recency/frequency/monetary segment matrix plus the
 * defensive segment table on the generic report pipeline.
 *
 * Data flow (admin/js/pages/rfm.js):
 *   filter change → XCRMAdmin.filters.init state → reports.load('rfm')
 *   (+ recency_bins/frequency_bins/monetary_bins read from the three range
 *   inputs below) → wp_ajax_xcrm_run_report → XCRM_Analytics_API
 *   (report_map(): POST analytics/rfm/) → charts.rfmMatrix() grid and the
 *   segment table built from the rows the backend actually returned.
 *
 * The bin sliders are page-owned controls (filter-bar's `params` slot only
 * renders selects/toggles), so they live in their OWN bar inside the
 * #xcrm-rfm-controls wrapper — together with the shared range bar and the
 * warning insight, all OUTSIDE #xcrm-content, because A.showEmpty() /
 * A.showError() hide only the content block and these controls must stay
 * reachable in every state.
 *
 * The probe fixture (tests/fixtures/reports/rfm.json) ships EMPTY segments
 * and no bin counts, and report_map() marks all three bin params optional
 * with no `default` — so this view pins no column set and no data default:
 * rfm.js reads whichever segment keys arrive, drops columns with no data
 * (absent → '—', never a fabricated 0) and only adopts backend-supplied bin
 * counts when the response actually carries them. The `distribution`
 * histogram (per-dimension counts) is not charted here — the matrix needs
 * the cross-dimension `segments` rows.
 *
 * The backend route used by the unavailable warning comes from
 * report_map() (a security whitelist that carries no presentation strings)
 * so the JS names the real route instead of a duplicated literal.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_rfm_map   = XCRM_Analytics_API::report_map();
$xcrm_rfm_route = isset($xcrm_rfm_map['rfm']['path']) ? $xcrm_rfm_map['rfm']['path'] : 'analytics/rfm/';

xcrm_partial('app-shell', [
    'page_title'       => 'تحلیل RFM',
    'page_description' => 'بخش‌بندی مشتریان بر اساس تازگی، دفعات و مبلغ خرید',
    'active'           => 'xcrm-rfm',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'تحلیل RFM'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_rfm_route) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-rfm']);
        ?>

        <!-- Filter scope: filters.init is handed this wrapper as $bar so the
             shared bar (range/compare) is one URL-synced state (its built-in
             default is range=30d). The three bin sliders sit beside it but
             are bound by rfm.js directly — they are transport params, not
             filter-bar state. Kept OUTSIDE #xcrm-content so they never
             disappear with the empty/error states. -->
        <div id="xcrm-rfm-controls">
            <?php xcrm_partial('filter-bar', ['id' => 'xcrm-rfm', 'params' => []]); ?>

            <div class="xcrm-filter-bar">
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-rfm-bin-recency">تعداد بازه تازگی</label>
                    <input type="range" id="xcrm-rfm-bin-recency" min="3" max="10" step="1" value="5"
                           data-rfm-bin="recency" aria-describedby="xcrm-rfm-bin-recency-out">
                    <output id="xcrm-rfm-bin-recency-out" for="xcrm-rfm-bin-recency">۵</output>
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-rfm-bin-frequency">تعداد بازه دفعات خرید</label>
                    <input type="range" id="xcrm-rfm-bin-frequency" min="3" max="10" step="1" value="5"
                           data-rfm-bin="frequency" aria-describedby="xcrm-rfm-bin-frequency-out">
                    <output id="xcrm-rfm-bin-frequency-out" for="xcrm-rfm-bin-frequency">۵</output>
                </div>
                <div class="xcrm-filter-item">
                    <label class="xcrm-filter-label" for="xcrm-rfm-bin-monetary">تعداد بازه مبلغ خرید</label>
                    <input type="range" id="xcrm-rfm-bin-monetary" min="3" max="10" step="1" value="5"
                           data-rfm-bin="monetary" aria-describedby="xcrm-rfm-bin-monetary-out">
                    <output id="xcrm-rfm-bin-monetary-out" for="xcrm-rfm-bin-monetary">۵</output>
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (rfm.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-rfm-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content (hidden until the first segment set loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- Only fields the backend actually returned; JS leaves this
                 empty rather than inventing an average or a client count. -->
            <p id="xcrm-rfm-summary" class="xcrm-data-section-description"></p>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">نقشه ترکیب‌های RFM</h2>
                        <p class="xcrm-data-section-description">هر سلول ترکیب امتیاز تازگی (R) و دفعات خرید (F) است؛ با کلیک روی سلول، جدول زیر به همان سطر و ستون فیلتر می‌شود و کلیک دوباره فیلتر را برمی‌دارد. سلول خالی یعنی داده‌ای برنگشته است.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-rfm-matrix"
                         data-report="rfm"
                         data-route="<?php echo esc_attr($xcrm_rfm_route); ?>"></div>
                </div>
            </div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">بخش‌های مشتریان</h2>
                        <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ ستون بی‌داده حذف و فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                        <p id="xcrm-rfm-table-note" class="xcrm-data-section-description xcrm-hidden"></p>
                    </div>
                    <div class="xcrm-widget-actions">
                        <button type="button" id="xcrm-rfm-filter-clear"
                                class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm xcrm-hidden">پاک کردن فیلتر سلول</button>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table" id="xcrm-rfm-table">
                            <thead id="xcrm-rfm-table-head"></thead>
                            <tbody id="xcrm-rfm-table-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the report ran but returned no segments to chart -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">بخش مشتری‌ای در این بازه وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی مشتری‌ای ثبت نشده است؛ بازه زمانی یا تعداد بازه‌های RFM را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-rfm-retry']); ?>
        <?php
    },
]);
