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
                <h1 class="xcrm-page-title">رفتار مشتریان</h1>
                <p class="xcrm-page-subtitle">قیف تبدیل مشتریان را بشناسید و نقاط ریزش را کشف کنید</p>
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
    </div>

    <div id="xcrm-skeleton-funnel" class="xcrm-data-section">
        <div class="xcrm-data-section-header"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:120px"></div></div>
        <div class="xcrm-data-section-body">
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:80%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:60%"></div></div>
        </div>
    </div>

    <!-- Content -->
    <div id="xcrm-content" class="xcrm-hidden">

        <!-- KPI Grid -->
        <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>

        <!-- Funnel -->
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

        <!-- Drop-offs -->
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
                        <thead><tr><th>از مرحله</th><th>تا مرحله</th><th>درصد ریزش</th><th>توضیح</th></tr></thead>
                        <tbody id="xcrm-dropoffs-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Insights -->
        <div id="xcrm-insights-container"></div>

        <!-- Product Search -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">بررسی محصول خاص</h2>
                    <p class="xcrm-data-section-description">شناسه محصول را وارد کنید تا قیف تبدیل آن را ببینید</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div style="display:flex;gap:var(--xcrm-space-3);align-items:center;flex-wrap:wrap">
                    <input type="text" id="xcrm-product-id-input" placeholder="شناسه محصول (Product ID)" class="xcrm-search-input" style="max-width:300px;padding-inline-start:16px">
                    <button id="xcrm-search-product-behavior" class="xcrm-btn xcrm-btn--primary">بررسی رفتار</button>
                </div>
                <div id="xcrm-product-behavior-result" class="xcrm-hidden" style="margin-top:var(--xcrm-space-6)"></div>
            </div>
        </div>

    </div>

    <!-- Empty -->
    <div id="xcrm-empty-state" class="xcrm-hidden">
        <div class="xcrm-empty-state">
            <div class="xcrm-empty-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">هنوز رفتاری ثبت نشده</h3>
            <p class="xcrm-empty-state-description">وقتی بازدیدکنندگان با سایت تعامل داشته باشند، قیف تبدیل و نقاط ریزش در اینجا نمایش داده می‌شود.</p>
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
