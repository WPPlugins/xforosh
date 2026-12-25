<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'مسیر ورود مشتری',
    'page_description' => 'هر مشتری چطور به سایت شما رسیده و چه مسیری طی کرده، برای گزارش کامل تر از دکمه بالا وارد داشبورد کامل شوید',
    'active'           => 'xcrm-stats-acquisition',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'مسیر ورود مشتری'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-acquisition']);
        ?>

        <!-- Search -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">جستجوی مشتری</h2>
                    <p class="xcrm-data-section-description">نام، ایمیل یا شماره تماس مشتری را جستجو کنید</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-search-input-wrapper">
                    <span class="xcrm-search-input-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </span>
                    <input type="text" id="xcrm-acq-search" placeholder="جستجوی مشتری (نام، ایمیل یا شماره تماس)..."
                           class="xcrm-search-input" autocomplete="off" role="combobox"
                           aria-expanded="false" aria-controls="xcrm-acq-search-results" aria-label="جستجوی مشتری">
                    <span class="xcrm-search-input-enter" aria-hidden="true">Enter</span>
                    <span class="xcrm-search-input-loading" aria-hidden="true"></span>
                    <div id="xcrm-acq-search-results" class="xcrm-dropdown xcrm-hidden" role="listbox"></div>
                </div>
            </div>
        </div>

        <!-- Result -->
        <div id="xcrm-acq-container" class="xcrm-hidden">
            <div id="xcrm-acq-header"></div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">زمان‌بندی تعاملات</h2>
                        <p class="xcrm-data-section-description">تمام نقاط تماس مشتری با کسب‌وکار شما به ترتیب زمانی</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-acq-timeline" class="xcrm-timeline"></div>
                </div>
            </div>

            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">تحلیل Attribution</h2>
                        <p class="xcrm-data-section-description">اولین و آخرین نقطه تماس و مسیر تبدیل مشتری</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-acq-attribution"></div>
                </div>
            </div>

            <div id="xcrm-acq-insight"></div>
        </div>

        <!-- Empty -->
        <div id="xcrm-acq-empty">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">مشتری را جستجو کنید</h3>
                <p class="xcrm-empty-state-description">نام، ایمیل یا شماره تماس مشتری را در فیلد جستجو وارد کنید تا مسیر ورود او را ببینید.</p>
            </div>
        </div>

        <!-- Error (failed acquisition request) -->
        <div id="xcrm-error-state" class="xcrm-hidden">
            <div class="xcrm-error-state" role="alert">
                <div class="xcrm-error-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <h3 class="xcrm-error-state-title">خطا در دریافت اطلاعات</h3>
                <p class="xcrm-error-state-description">ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.</p>
                <button type="button" id="xcrm-acq-retry" class="xcrm-btn xcrm-btn--primary">تلاش مجدد</button>
            </div>
        </div>
        <?php
    },
]);
