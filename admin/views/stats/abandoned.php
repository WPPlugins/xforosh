<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'سبدهای رهاشده',
    'page_description' => 'سبدهای خریدی که مشتریان بدون تکمیل خرید ترک کرده‌اند',
    'active'           => 'xcrm-stats-abandoned',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'سبدهای رهاشده'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-abandoned']);

        // Integration-aware: without WooCommerce this page shows a setup state
        // instead of an empty cart table (availability ≠ "no data yet").
        if (!class_exists('WooCommerce')) {
            xcrm_partial('availability-banner', [
                'state'       => 'integration_missing',
                'title'       => 'تحلیل سبدهای رهاشده نیازمند WooCommerce است',
                'description' => 'این بخش زمانی داده نشان می‌دهد که WooCommerce فعال باشد و رویدادهای سبد خرید ثبت شده باشند.',
            ]);
        }
        xcrm_partial('skeleton', ['kpi' => 4, 'table' => 3]);
        ?>

        <div id="xcrm-content" class="xcrm-hidden">
            <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">لیست سبدهای رهاشده</h2>
                        <p class="xcrm-data-section-description">سبدهای خریدی که مشتریان بدون تکمیل خرید ترک کرده‌اند</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">مشتری</th>
                                    <th scope="col">اقلام</th>
                                    <th scope="col">ارزش سبد</th>
                                    <th scope="col">زمان رها کردن</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-abandoned-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">سبد رهاشده‌ای وجود ندارد</h3>
                <p class="xcrm-empty-state-description">وقتی مشتریان سبد خرید خود را بدون تکمیل خرید ترک کنند، لیست آن‌ها در اینجا نمایش داده می‌شود.</p>
            </div>
        </div>

        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-retry-btn']); ?>
        <?php
    },
]);
