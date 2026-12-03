<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'فرصت‌های فروش',
    'page_description' => 'محصولات و مشتریانی که فرصت فروش بیشتر دارند شناسایی کنید',
    'active'           => 'xcrm-stats-opportunity',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'فرصت‌های فروش'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-opportunity']);

        xcrm_partial('skeleton', ['kpi' => 2, 'table' => 3]);
        ?>

        <div id="xcrm-content" class="xcrm-hidden">
            <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">فرصت‌های محصولات</h2>
                        <p class="xcrm-data-section-description">محصولاتی که بازدید بالا ولی تبدیل پایین دارند</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">محصول</th>
                                    <th scope="col">بازدید (بدون خرید)</th>
                                    <th scope="col">سبد رهاشده</th>
                                    <th scope="col">درآمد بالقوه</th>
                                    <th scope="col">پیشنهاد</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-opp-products-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="xcrm-opp-general" class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">فرصت‌های کلی</h2>
                        <p class="xcrm-data-section-description">پیشنهادات هوشمند برای افزایش فروش</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-opp-general-grid" class="xcrm-stats-grid"></div>
                </div>
            </div>
        </div>

        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">هنوز فرصتی شناسایی نشده</h3>
                <p class="xcrm-empty-state-description">وقتی بازدیدکنندگان با محصولات تعامل داشته باشند، فرصت‌های فروش در اینجا نمایش داده می‌شود.</p>
            </div>
        </div>

        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-retry-btn']); ?>
        <?php
    },
]);
