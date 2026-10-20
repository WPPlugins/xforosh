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
                <h1 class="xcrm-page-title">فرصت‌های فروش</h1>
                <p class="xcrm-page-subtitle">محصولات و مشتریانی که فرصت فروش بیشتر دارند شناسایی کنید</p>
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

        <!-- Product Opportunities -->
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
                        <thead><tr><th>محصول</th><th>بازدید (بدون خرید)</th><th>سبد رهاشده</th><th>درآمد بالقوه</th><th>پیشنهاد</th></tr></thead>
                        <tbody id="xcrm-opp-products-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- General Opportunities -->
        <div id="xcrm-opp-general" class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">فرصت‌های کلی</h2>
                    <p class="xcrm-data-section-description">پیشنهادات هوشمند برای افزایش فروش</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div id="xcrm-opp-general-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:var(--xcrm-space-5)"></div>
            </div>
        </div>
    </div>

    <!-- Empty -->
    <div id="xcrm-empty-state" class="xcrm-hidden">
        <div class="xcrm-empty-state">
            <div class="xcrm-empty-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">هنوز فرصتی شناسایی نشده</h3>
            <p class="xcrm-empty-state-description">وقتی بازدیدکنندگان با محصولات تعامل داشته باشند، فرصت‌های فروش در اینجا نمایش داده می‌شود.</p>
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
