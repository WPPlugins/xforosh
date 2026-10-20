<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);
?>

<div class="xcrm-page">

    <!-- Page Header -->
    <div class="xcrm-page-header">
        <div class="xcrm-page-header-row">
            <div>
                <h1 class="xcrm-page-title">منابع درآمد</h1>
                <p class="xcrm-page-subtitle">درآمد شما از کدام منابع ترافیک می‌آید و هر منبع چقدر مؤثر است</p>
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

    <!-- Skeleton Loading: KPI Grid -->
    <div id="xcrm-skeleton-kpi" class="xcrm-kpi-grid">
        <div class="xcrm-skeleton-kpi">
            <div class="xcrm-skeleton xcrm-skeleton-text"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--xl"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--sm"></div>
        </div>
        <div class="xcrm-skeleton-kpi">
            <div class="xcrm-skeleton xcrm-skeleton-text"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--xl"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--sm"></div>
        </div>
        <div class="xcrm-skeleton-kpi">
            <div class="xcrm-skeleton xcrm-skeleton-text"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--xl"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text--sm"></div>
        </div>
    </div>

    <!-- Skeleton Loading: Insight -->
    <div id="xcrm-skeleton-insight" class="xcrm-insight">
        <div class="xcrm-insight-header">
            <div class="xcrm-skeleton xcrm-skeleton-circle" style="width:20px;height:20px"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:80px"></div>
        </div>
        <div class="xcrm-skeleton xcrm-skeleton-text--lg" style="width:70%"></div>
    </div>

    <!-- Skeleton Loading: Table -->
    <div id="xcrm-skeleton-table" class="xcrm-data-section">
        <div class="xcrm-data-section-header">
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:120px"></div>
        </div>
        <div class="xcrm-data-section-body">
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
            <div class="xcrm-skeleton-row"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:100%"></div></div>
        </div>
    </div>

    <!-- Content (hidden until loaded) -->
    <div id="xcrm-content" class="xcrm-hidden">

        <!-- KPI Grid -->
        <div id="xcrm-kpi-grid" class="xcrm-kpi-grid"></div>

        <!-- Insight -->
        <div id="xcrm-insight-container"></div>

        <!-- Revenue Table -->
        <div id="xcrm-revenue-table-container" class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">جزئیات درآمد بر اساس منبع</h2>
                    <p class="xcrm-data-section-description">مقایسه عملکرد هر منبع ترافیک در تولید درآمد</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-table-wrapper">
                    <table class="xcrm-table">
                        <thead>
                            <tr>
                                <th>منبع</th>
                                <th>بازدید</th>
                                <th>سبد خرید</th>
                                <th>خرید</th>
                                <th>درآمد</th>
                                <th>نرخ تبدیل</th>
                            </tr>
                        </thead>
                        <tbody id="xcrm-revenue-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <!-- Empty State -->
    <div id="xcrm-empty-state" class="xcrm-hidden">
        <div class="xcrm-empty-state">
            <div class="xcrm-empty-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                </svg>
            </div>
            <h3 class="xcrm-empty-state-title">هنوز داده درآمدی ثبت نشده</h3>
            <p class="xcrm-empty-state-description">
                وقتی مشتریان از منابع مختلف ترافیک وارد سایت شوند و خرید انجام دهند،
                تحلیل درآمدی هر منبع در اینجا نمایش داده می‌شود.
            </p>
        </div>
    </div>

    <!-- Error State -->
    <div id="xcrm-error-state" class="xcrm-hidden">
        <div class="xcrm-error-state">
            <div class="xcrm-error-state-icon">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
            </div>
            <h3 class="xcrm-error-state-title">خطا در دریافت اطلاعات</h3>
            <p class="xcrm-error-state-description">ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.</p>
            <button class="xcrm-btn xcrm-btn--primary" onclick="location.reload()">تلاش مجدد</button>
        </div>
    </div>

</div>
