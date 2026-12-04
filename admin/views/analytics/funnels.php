<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Funnels page (Task 9) — conversion path, step drop-off and period compare.
 *
 * Data flow (admin/js/pages/funnels.js):
 *   step editor / filter change → XCRMAdmin.filters.init state →
 *   reports.load('funnels' | 'funnels_compare') → wp_ajax_xcrm_run_report →
 *   XCRM_Analytics_API (report_map() whitelist) → charts.funnel() waterfall
 *   + charts.histogram() timing + charts.compareCurves() overlay + the
 *   defensive step table built from the returned rows.
 *
 * Report selection is a page toggle, not two parallel requests:
 *   compare OFF → `funnels` (steps/window_days travel in its own schema);
 *   compare ON  → `funnels_compare` (its `current` body is the same funnel
 *                 payload, so `data.current` feeds the waterfall — identical
 *                 data, one request instead of two).
 * `window_days` is part of the `funnels` schema and of the nested funnel
 * payload the compare route expects (report_map() documents
 * `{current, previous}` as "a full funnel payload (steps/window_days/
 * filters inside)"), so the conversion window is honoured in both modes.
 *
 * The step editor, the saved-funnel picker and the warning insight live
 * OUTSIDE #xcrm-content: A.showEmpty()/A.showError() hide only the content
 * block, so page-level inputs must never disappear with it (otherwise the
 * user is trapped in the empty state with no way to edit their steps).
 *
 * Backend routes for the three reports come from report_map() (a security
 * whitelist that carries no presentation strings) so the JS unavailable
 * warning names the real route instead of a duplicated literal.
 */

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

// Local Persian digit map for server-rendered row indices — matches
// XCRMAdmin.toPersianNumber() so the editor reads the same before/after JS.
$xcrm_fa_num = static function ($n) {
    return strtr((string) $n, [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ]);
};

$xcrm_funnel_map   = XCRM_Analytics_API::report_map();
$xcrm_funnel_routes = [
    'funnels'         => isset($xcrm_funnel_map['funnels']['path']) ? $xcrm_funnel_map['funnels']['path'] : 'analytics/funnels/',
    'funnels_compare' => isset($xcrm_funnel_map['funnels_compare']['path']) ? $xcrm_funnel_map['funnels_compare']['path'] : 'analytics/funnels/compare/',
    'funnels_saved'   => isset($xcrm_funnel_map['funnels_saved']['path']) ? $xcrm_funnel_map['funnels_saved']['path'] : 'analytics/funnels/saved/',
];

// Seed rows for the editor: inputs, not metrics — the verified event pair the
// probe ran (tests/probe-reports.php) so the first load carries a usable
// funnel instead of an empty `steps` array the backend would reject.
$xcrm_default_steps = [
    ['event_name' => 'page_view', 'label' => 'بازدید صفحه'],
    ['event_name' => 'purchase', 'label' => 'خرید'],
];

xcrm_partial('app-shell', [
    'page_title'       => 'قیف‌های فروش',
    'page_description' => 'مسیر تبدیل، ریزش گام‌ها و مقایسه قیف‌ها',
    'active'           => 'xcrm-funnels',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'قیف‌های فروش'],
    ],
    'content'          => function () use ($xcrm_is_demo, $xcrm_default_steps, $xcrm_funnel_routes, $xcrm_fa_num) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-funnels']);
        xcrm_partial('filter-bar', ['id' => 'xcrm-funnels', 'params' => [
            [
                'key'     => 'window_days',
                'label'   => 'پنجره تبدیل (روز)',
                'type'    => 'select',
                'default' => '30',
                'options' => [
                    ['value' => '7', 'label' => '۷ روز'],
                    ['value' => '14', 'label' => '۱۴ روز'],
                    ['value' => '30', 'label' => '۳۰ روز'],
                    ['value' => '90', 'label' => '۹۰ روز'],
                ],
            ],
        ]]);
        ?>

        <!-- Step editor + saved-funnel picker. Page-level inputs: kept OUTSIDE
             #xcrm-content so they survive the empty/error states. -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">گام‌های قیف</h2>
                    <p class="xcrm-data-section-description">رویداد هر گام را وارد کنید؛ ترتیب از بالا به پایین است و گام‌های خالی ارسال نمی‌شوند.</p>
                    <!-- saved-list load failure hint (never blocks the funnel) -->
                    <p id="xcrm-saved-funnel-hint" class="xcrm-data-section-description xcrm-hidden"></p>
                </div>
                <div class="xcrm-widget-actions">
                    <label class="xcrm-filter-label" for="xcrm-saved-funnel">قیف ذخیره‌شده</label>
                    <select id="xcrm-saved-funnel" class="xcrm-filter-select"
                            data-report="funnels_saved"
                            data-route="<?php echo esc_attr($xcrm_funnel_routes['funnels_saved']); ?>">
                        <option value="">قیف ذخیره‌شده‌ای بارگذاری نشده است</option>
                    </select>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-table-wrapper">
                    <table class="xcrm-table">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">رویداد</th>
                                <th scope="col">برچسب</th>
                                <th scope="col">عملیات</th>
                            </tr>
                        </thead>
                        <!-- id on tbody: the JS contract for collectSteps()/renumber() -->
                        <tbody id="xcrm-funnel-steps-editor">
                            <?php foreach ($xcrm_default_steps as $xcrm_step_i => $xcrm_step) : ?>
                            <tr data-step-row>
                                <td data-step-index><?php echo esc_html($xcrm_fa_num($xcrm_step_i + 1)); ?></td>
                                <td>
                                    <input type="text" class="xcrm-input" data-step-field="event_name"
                                           value="<?php echo esc_attr($xcrm_step['event_name']); ?>"
                                           placeholder="event_name" aria-label="نام رویداد گام">
                                </td>
                                <td>
                                    <input type="text" class="xcrm-input" data-step-field="label"
                                           value="<?php echo esc_attr($xcrm_step['label']); ?>"
                                           placeholder="برچسب (اختیاری)" aria-label="برچسب گام">
                                </td>
                                <td>
                                    <div class="xf-flex xf-gap-2">
                                        <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm"
                                                data-step-up aria-label="جابجایی گام به بالا">↑</button>
                                        <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm"
                                                data-step-down aria-label="جابجایی گام به پایین">↓</button>
                                        <button type="button" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm"
                                                data-step-remove aria-label="حذف گام">✕</button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <tr data-step-add-row>
                                <td colspan="4">
                                    <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm"
                                            data-step-add>افزودن گام</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Unavailable-route warning (funnels.js → A.insight('warning', …)).
             Outside #xcrm-content so it stays visible in every state. -->
        <div id="xcrm-funnels-insight" class="xcrm-hidden"></div>

        <?php xcrm_partial('skeleton', ['funnel' => true]); ?>

        <!-- Content (hidden until the first funnel loads) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <!-- Only fields the backend actually returned; JS leaves this
                 empty rather than inventing a conversion rate. -->
            <p id="xcrm-funnel-summary" class="xcrm-data-section-description"></p>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">آبشار تبدیل</h2>
                        <p class="xcrm-data-section-description">تعداد کاربران در هر گام؛ گام‌هایی با ریزش بیش از ۵۰٪ با رنگ هشدار نمایش داده می‌شوند.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-funnel-chart"
                         data-report="funnels"
                         data-route="<?php echo esc_attr($xcrm_funnel_routes['funnels']); ?>"></div>
                </div>
            </div>

            <!-- Timing: rendered only when the backend returns median_sec/p90_sec -->
            <div id="xcrm-funnel-timing-section" class="xcrm-hidden">
                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">زمان تبدیل</h2>
                            <p id="xcrm-funnel-timing-stats" class="xcrm-data-section-description"></p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div id="xcrm-funnel-timing-chart"></div>
                    </div>
                </div>
            </div>

            <!-- Compare: revealed only while the compare toggle is on -->
            <div id="xcrm-funnel-compare-section" class="xcrm-hidden">
                <div class="xcrm-data-section">
                    <div class="xcrm-data-section-header">
                        <div>
                            <h2 class="xcrm-data-section-title">مقایسه با دوره قبل</h2>
                            <p id="xcrm-funnel-compare-summary" class="xcrm-data-section-description"></p>
                        </div>
                    </div>
                    <div class="xcrm-data-section-body">
                        <div id="xcrm-funnel-compare-chart"
                             data-report="funnels_compare"
                             data-route="<?php echo esc_attr($xcrm_funnel_routes['funnels_compare']); ?>"></div>
                    </div>
                </div>
            </div>

            <!-- Step details: head/body start EMPTY (no fabricated rows) -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">جزئیات گام‌ها</h2>
                        <p class="xcrm-data-section-description">فقط فیلدهایی که سرور برگردانده است نمایش داده می‌شوند؛ فیلد غایب با — نشانه‌گذاری می‌شود.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead id="xcrm-funnel-table-head"></thead>
                            <tbody id="xcrm-funnel-table-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty state: the funnel ran but returned no steps to chart -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h18l-7 8v7l-4 2v-9z"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">داده‌ای برای این قیف وجود ندارد</h3>
                <p class="xcrm-empty-state-description">در بازه انتخابی هیچ رویدادی ثبت نشده است؛ گام‌های قیف یا بازه زمانی را تغییر دهید.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the current step/filter state) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-funnels-retry']); ?>
        <?php
    },
]);
