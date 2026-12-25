<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);

xcrm_partial('app-shell', [
    'page_title'       => 'Customer Journey',
    'page_description' => 'سفر مشتری از اولین بازدید تا خرید نهایی را مشاهده کنید',
    'active'           => 'xcrm-stats-journey',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'Customer Journey'],
    ],
    'content'          => function () use ($xcrm_is_demo) {
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
        xcrm_partial('cross-nav', ['current' => 'xcrm-stats-journey']);
        ?>

        <!-- Search -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">جستجوی مشتری</h2>
                    <p class="xcrm-data-section-description">نام یا شماره تماس مشتری را جستجو کنید</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-search-input-wrapper">
                    <span class="xcrm-search-input-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </span>
                    <input type="text" id="xcrm-contact-search" placeholder="جستجوی مشتری (نام یا شماره تماس)..."
                           class="xcrm-search-input" autocomplete="off" role="combobox"
                           aria-expanded="false" aria-controls="xcrm-search-results" aria-label="جستجوی مشتری">
                    <span class="xcrm-search-input-enter" aria-hidden="true">Enter</span>
                    <span class="xcrm-search-input-loading" aria-hidden="true"></span>
                    <div id="xcrm-search-results" class="xcrm-dropdown xcrm-hidden" role="listbox"></div>
                </div>
            </div>
        </div>

        <!-- Journey Timeline -->
        <div id="xcrm-journey-container" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title" id="xcrm-journey-title"></h2>
                        <p class="xcrm-data-section-description">تمام نقاط تماس مشتری با کسب‌وکار شما</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-journey-timeline" class="xcrm-timeline"></div>
                </div>
            </div>
        </div>

        <!-- Empty (initial state) -->
        <div id="xcrm-journey-empty">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">مشتری را جستجو کنید</h3>
                <p class="xcrm-empty-state-description">نام یا شماره تماس مشتری را در فیلد جستجو وارد کنید تا سفر او را ببینید.</p>
            </div>
        </div>

        <!-- Journey-level error (retry reloads journey request via JS) -->
        <div id="xcrm-journey-error" class="xcrm-hidden">
            <div class="xcrm-error-state" role="alert">
                <div class="xcrm-error-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <h3 class="xcrm-error-state-title">خطا در دریافت اطلاعات</h3>
                <p class="xcrm-error-state-description">ارتباط با سرور برقرار نشد.</p>
                <button type="button" id="xcrm-journey-retry" class="xcrm-btn xcrm-btn--primary">تلاش مجدد</button>
            </div>
        </div>
        <?php
    },
]);
