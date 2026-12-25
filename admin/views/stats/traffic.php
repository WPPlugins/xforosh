<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'منابع ترافیک',
    'page_description' => 'ببینید کاربران شما از کجا آمده‌اند و کدام منبع بیشترین تعامل را ایجاد کرده، برای گزارش کامل تر از دکمه بالا وارد داشبورد کامل شوید',
    'active'           => 'xcrm-stats-traffic',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'منابع ترافیک'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-traffic']);

        xcrm_partial('skeleton', ['kpi' => 3, 'insight' => true, 'table' => 4]);
        ?>

        <div id="xcrm-content" class="xcrm-hidden">
            <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>
            <div id="xcrm-insight-container"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">جزئیات منابع ترافیک</h2>
                        <p class="xcrm-data-section-description">عملکرد هر منبع در جذب بازدیدکننده و ایجاد تعامل</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">منبع</th>
                                    <th scope="col">بازدید</th>
                                    <th scope="col">رویداد ثبتی</th>
                                    <th scope="col">نرخ تعامل</th>
                                    <th scope="col">عملکرد</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-traffic-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">هنوز ترافیکی ثبت نشده</h3>
                <p class="xcrm-empty-state-description">وقتی بازدیدکنندگان وارد سایت شوند و SDK رویدادها را ثبت کند، منابع ترافیک در اینجا نمایش داده می‌شود.</p>
            </div>
        </div>

        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-retry-btn']); ?>
        <?php
    },
]);
