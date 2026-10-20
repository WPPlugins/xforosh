<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);
?>

<div class="xcrm-page">

    <div class="xcrm-page-header">
        <div class="xcrm-page-header-row">
            <div>
                <h1 class="xcrm-page-title">مسیر ورود مشتری</h1>
                <p class="xcrm-page-subtitle">هر مشتری چطور به سایت شما رسیده و چه مسیری طی کرده</p>
            </div>
        </div>
    </div>

    <!-- Data Mode Toggle -->
    <div class="xcrm-data-mode-toggle" id="xcrm-data-mode-toggle">
        <span class="xcrm-toggle-label-off">داده واقعی</span>
        <label class="xcrm-toggle-switch">
            <input type="checkbox" id="xcrm-fake-data-toggle" <?php checked($xcrm_is_demo, true); ?>>
            <span class="xcrm-toggle-slider"></span>
        </label>
        <span class="xcrm-toggle-label-on">داده نمونه</span>
        <span class="xcrm-toggle-hint">برای آشنایی با امکانات پلاگین</span>
    </div>

    <!-- Search -->
    <div class="xcrm-data-section">
        <div class="xcrm-data-section-header">
            <div>
                <h2 class="xcrm-data-section-title">جستجوی مشتری</h2>
                <p class="xcrm-data-section-description">نام، ایمیل یا شماره تماس مشتری را جستجو کنید</p>
            </div>
        </div>
        <div class="xcrm-data-section-body">
            <div class="xcrm-search-input-wrapper" style="max-width:500px">
                <svg class="xcrm-search-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="xcrm-acq-search" placeholder="جستجوی مشتری (نام، ایمیل یا شماره تماس)..." class="xcrm-search-input" style="padding-inline-start:40px;padding-inline-end:50px">
                <span class="xcrm-search-input-enter">Enter</span>
                <span class="xcrm-search-input-loading"></span>
                <div id="xcrm-acq-search-results" class="xcrm-dropdown xcrm-hidden" ></div>
            </div>
        </div>
    </div>

    <!-- Result -->
    <div id="xcrm-acq-container" class="xcrm-hidden">

        <!-- Customer Header -->
        <div id="xcrm-acq-header"></div>

        <!-- Timeline -->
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

        <!-- Attribution -->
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

        <!-- Insight -->
        <div id="xcrm-acq-insight"></div>

    </div>

    <!-- Empty -->
    <div id="xcrm-acq-empty">
        <div class="xcrm-empty-state">
            <div class="xcrm-empty-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">مشتری را جستجو کنید</h3>
            <p class="xcrm-empty-state-description">نام، ایمیل یا شماره تماس مشتری را در فیلد جستجو وارد کنید تا مسیر ورود او را ببینید.</p>
        </div>
    </div>

</div>
