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
                <h1 class="xcrm-page-title">سبدهای رهاشده</h1>
                <p class="xcrm-page-subtitle">سبدهای خریدی که مشتریان بدون تکمیل خرید ترک کرده‌اند</p>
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

    <!-- Skeleton -->
    <div id="xcrm-skeleton-kpi" class="xcrm-kpi-grid">
        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl"></div></div>
        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl"></div></div>
        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl"></div></div>
        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl"></div></div>
    </div>

    <div id="xcrm-skeleton-table" class="xcrm-data-section">
        <div class="xcrm-data-section-header"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:120px"></div></div>
        <div class="xcrm-data-section-body">
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
        </div>
    </div>

    <!-- Content -->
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
                        <thead><tr><th>مشتری</th><th>اقلام</th><th>ارزش سبد</th><th>زمان رها کردن</th></tr></thead>
                        <tbody id="xcrm-abandoned-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty -->
    <div id="xcrm-empty-state" class="xcrm-hidden">
        <div class="xcrm-empty-state">
            <div class="xcrm-empty-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">سبد رهاشده‌ای وجود ندارد</h3>
            <p class="xcrm-empty-state-description">وقتی مشتریان سبد خرید خود را بدون تکمیل خرید ترک کنند، لیست آن‌ها در اینجا نمایش داده می‌شود.</p>
        </div>
    </div>

    <!-- Error -->
    <div id="xcrm-error-state" class="xcrm-hidden">
        <div class="xcrm-error-state">
            <div class="xcrm-error-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </div>
            <h3 class="xcrm-error-state-title">خطا در دریافت اطلاعات</h3>
            <p class="xcrm-error-state-description">ارتباط با سرور برقرار نشد.</p>
            <button class="xcrm-btn xcrm-btn--primary" onclick="location.reload()">تلاش مجدد</button>
        </div>
    </div>

</div>
