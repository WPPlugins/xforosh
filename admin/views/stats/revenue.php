<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'منابع درآمد',
    'page_description' => 'درآمد شما از کدام منابع ترافیک می‌آید و هر منبع چقدر مؤثر است، برای گزارشات بیشتر از دکمه بالا وارد داشبورد کامل شوید',
    'active'           => 'xcrm-stats-revenue',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'منابع درآمد'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-revenue']);

        xcrm_partial('skeleton', ['kpi' => 4, 'insight' => true, 'table' => 5]);
        ?>

        <!-- Content (hidden until loaded) -->
        <div id="xcrm-content" class="xcrm-hidden">
            <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>
            <div id="xcrm-insight-container"></div>

            <div id="xcrm-revenue-table-container" class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">جزئیات درآمد بر اساس منبع</h2>
                        <p class="xcrm-data-section-description">مقایسه عملکرد هر منبع ترافیک در تولید درآمد</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">منبع</th>
                                    <th scope="col">بازدید</th>
                                    <th scope="col">سبد خرید</th>
                                    <th scope="col">خرید</th>
                                    <th scope="col">درآمد</th>
                                    <th scope="col"><?php echo esc_html(XCRM_AnalyticsResolver::term('conversion', 'تبدیل')); ?></th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-revenue-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">هنوز داده درآمدی ثبت نشده</h3>
                <p class="xcrm-empty-state-description">
                    وقتی مشتریان از منابع مختلف ترافیک وارد سایت شوند و خرید انجام دهند،
                    تحلیل درآمدی هر منبع در اینجا نمایش داده می‌شود.
                </p>
            </div>
        </div>

        <!-- Error State (retry re-runs the request) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-retry-btn']); ?>
        <?php
    },
]);
