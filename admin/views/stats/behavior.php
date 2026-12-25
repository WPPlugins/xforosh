<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'رفتار مشتریان',
    'page_description' => 'از این بخش میتوانید قیف تبدیل مشتریان خود را بشناسید، برای ساخت قیف های اختصاصی، از دکمه بالا وارد داشبورد کامل شوید',
    'active'           => 'xcrm-stats-behavior',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'رفتار مشتریان'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-behavior']);

        xcrm_partial('skeleton', ['kpi' => 3, 'funnel' => true]);
        ?>

        <div id="xcrm-content" class="xcrm-hidden">
            <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">قیف تبدیل</h2>
                        <p class="xcrm-data-section-description">مسیر مشتری از بازدید تا خرید نهایی</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-funnel"></div>
                </div>
            </div>

            <div id="xcrm-dropoffs-container" class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">نقاط ریزش</h2>
                        <p class="xcrm-data-section-description">مراحلی که بیشترین کاهش بازدیدکننده را دارند</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">از مرحله</th>
                                    <th scope="col">تا مرحله</th>
                                    <th scope="col">درصد ریزش</th>
                                    <th scope="col">توضیح</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-dropoffs-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="xcrm-insights-container"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">بررسی محصول خاص</h2>
                        <p class="xcrm-data-section-description">شناسه محصول را وارد کنید تا قیف تبدیل آن را ببینید</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xf-flex xf-flex-wrap xf-items-center xf-gap-3">
                        <input type="text" id="xcrm-product-id-input" placeholder="شناسه محصول (Product ID)"
                               class="xcrm-input" style="max-width:300px" inputmode="numeric">
                        <button type="button" id="xcrm-search-product-behavior" class="xcrm-btn xcrm-btn--primary">بررسی رفتار</button>
                    </div>
                    <div id="xcrm-product-behavior-result" class="xcrm-hidden" style="margin-top:24px">
                        <div id="xcrm-product-behavior-content"></div>
                    </div>
                </div>
            </div>
        </div>

        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">هنوز رفتاری ثبت نشده</h3>
                <p class="xcrm-empty-state-description">وقتی بازدیدکنندگان با سایت تعامل داشته باشند، قیف تبدیل و نقاط ریزش در اینجا نمایش داده می‌شود.</p>
            </div>
        </div>

        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-retry-btn']); ?>
        <?php
    },
]);
