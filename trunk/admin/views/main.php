<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo       = (bool) get_option('xcrm_use_fake_data', false);
$xcrm_sdk_installed = get_option('xcrm_sdk_installed', false);
$xcrm_data_consent  = (bool) get_option('xcrm_data_consent', false);
$xcrm_is_connected  = !empty(get_option('xcrm_api_key', ''));

$xcrm_ctx = XCRM_AnalyticsResolver::context();
$xcrm_cat_state = $xcrm_ctx['company']['category_state'];
$xcrm_show_category_banner = $xcrm_is_connected
    && in_array($xcrm_cat_state, ['missing', 'unknown', 'inactive'], true);

xcrm_partial('app-shell', [
    'page_title'       => 'داشبورد XForosh',
    'page_description' => $xcrm_ctx['config_state'] === 'configured'
        ? 'خوش آمدید — داشبورد ' . $xcrm_ctx['industry_label']
        : 'خوش آمدید — دسترسی سریع به بخش‌های مختلف تحلیلی',
    'active'           => 'xcrm',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'داشبورد'],
    ],
    // Demo segmented control lives in the page-header action slot — aligned
    // with the title. AJAX wiring is unchanged (XCRMAdmin.bindDemoToggle on
    // #xcrm-fake-data-toggle); the buttons are synced by demo-toggle.php.
    'page_actions'     => function () use ($xcrm_is_demo) {
        xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
    },
    'content'          => function () use (
        $xcrm_sdk_installed, $xcrm_data_consent, $xcrm_is_connected,
        $xcrm_ctx, $xcrm_show_category_banner, $xcrm_cat_state
    ) {
        ?>

        <!-- Data Consent -->
        <?php if (!$xcrm_data_consent): ?>
            <div class="xcrm-banner xcrm-banner--warn" role="alert">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <div>
                    <strong class="xcrm-banner-title">درخواست موافقت</strong>
                    XForosh برای تحلیل رفتار مشتریان، اطلاعاتی مانند صفحات بازدید شده، محصولات مشاهده شده و سبد خرید را جمع‌آوری می‌کند.
                    هیچ اطلاعات حساسی مانند شماره کارت یا رمز عبور ارسال نمی‌شود.
                    <a href="https://xcrmforosh.com/privacy-policy" target="_blank" rel="noopener noreferrer">سیاست حفظ حریم خصوصی</a>
                    <div style="margin-top:12px">
                        <button type="button" id="xcrm-accept-consent" class="xcrm-btn xcrm-btn--primary">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            موافقم، فعال‌سازی کن
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Category completion banner (existing accounts without a category) -->
        <?php if ($xcrm_show_category_banner): ?>
            <div class="xcrm-data-section" id="xcrm-category-banner">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">تکمیل پروفایل کسب‌وکار</h2>
                        <p class="xcrm-data-section-description">
                            <?php if ($xcrm_cat_state === 'missing'): ?>
                                برای دریافت تحلیل‌های متناسب با حوزه کاری، دسته‌بندی کسب‌وکار خود را انتخاب کنید.
                            <?php elseif ($xcrm_cat_state === 'inactive'): ?>
                                دسته‌بندی فعلی شما دیگر فعال نیست — لطفاً یک دسته‌بندی جدید انتخاب کنید.
                            <?php else: ?>
                                دسته‌بندی ثبت‌شده شما در فهرست فعلی یافت نشد. لطفاً دوباره انتخاب کنید.
                            <?php endif; ?>
                            (ترکیب قبلی حفظ می‌شود و داده‌های تاریخی دست‌نخورده می‌مانند.)
                        </p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <?php xcrm_partial('category-picker', ['context' => 'dashboard']); ?>
                    <div id="xcrm-banner-save-error" class="xcrm-hidden" style="margin-top:12px"></div>
                    <div class="xf-flex xf-gap-2 xf-mt-4" style="margin-top:16px">
                        <button type="button" id="xcrm-banner-save-category" class="xcrm-btn xcrm-btn--primary" disabled>
                            ذخیره دسته‌بندی
                        </button>
                        <button type="button" id="xcrm-banner-dismiss" class="xcrm-btn xcrm-btn--ghost">
                            بعداً
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Status strip — full-width, server-rendered from the real option
             state (connection / SDK / integration / consent), never faked. -->
        <div class="xcrm-status-strip" role="list" aria-label="وضعیت سامانه">
            <div class="xcrm-status-card" role="listitem">
                <span class="xcrm-status-icon xcrm-icon-tint--<?php echo $xcrm_is_connected ? 'success' : 'neutral'; ?>" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                </span>
                <div class="xcrm-status-body">
                    <div class="xcrm-status-head">
                        <span class="xcrm-status-label">وضعیت اتصال</span>
                        <?php if ($xcrm_is_connected): ?>
                            <span class="xcrm-badge xcrm-badge--success">متصل</span>
                        <?php else: ?>
                            <span class="xcrm-badge xcrm-badge--neutral">قطع</span>
                        <?php endif; ?>
                    </div>
                    <p class="xcrm-status-desc">اتصال به سرور XForosh</p>
                </div>
            </div>
            <div class="xcrm-status-card" role="listitem">
                <span class="xcrm-status-icon xcrm-icon-tint--<?php echo $xcrm_sdk_installed ? 'success' : 'warn'; ?>" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>
                </span>
                <div class="xcrm-status-body">
                    <div class="xcrm-status-head">
                        <span class="xcrm-status-label">SDK ردیابی</span>
                        <?php if ($xcrm_sdk_installed): ?>
                            <span class="xcrm-badge xcrm-badge--success">نصب شده</span>
                        <?php else: ?>
                            <span class="xcrm-badge xcrm-badge--warning">نیازمند نصب</span>
                        <?php endif; ?>
                    </div>
                    <p class="xcrm-status-desc">ثبت رویدادهای مرورگر بازدیدکنندگان</p>
                </div>
            </div>
            <div class="xcrm-status-card" role="listitem">
                <span class="xcrm-status-icon xcrm-icon-tint--info" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
                </span>
                <div class="xcrm-status-body">
                    <div class="xcrm-status-head">
                        <span class="xcrm-status-label">یکپارچه‌سازی‌ها</span>
                        <span class="xcrm-badge xcrm-badge--info">WooCommerce<?php echo class_exists('WooCommerce') ? ' ✓' : ''; ?></span>
                    </div>
                    <p class="xcrm-status-desc">رویدادهای سروری سبد و سفارش</p>
                </div>
            </div>
            <div class="xcrm-status-card" role="listitem">
                <span class="xcrm-status-icon xcrm-icon-tint--<?php echo $xcrm_data_consent ? 'success' : 'warn'; ?>" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </span>
                <div class="xcrm-status-body">
                    <div class="xcrm-status-head">
                        <span class="xcrm-status-label">حریم خصوصی</span>
                        <?php if ($xcrm_data_consent): ?>
                            <span class="xcrm-badge xcrm-badge--success">موافقت ثبت شده</span>
                        <?php else: ?>
                            <span class="xcrm-badge xcrm-badge--warning">در انتظار موافقت</span>
                        <?php endif; ?>
                    </div>
                    <p class="xcrm-status-desc">جمع‌آوری داده فقط با موافقت شما</p>
                </div>
            </div>
        </div>

        <!-- Global dashboard filters — URL-synced (XCRMAdmin.filters.init);
             the state mirrors into the query string and carries to every page. -->
        <?php xcrm_partial('filter-bar', ['id' => 'xcrm', 'params' => []]); ?>

        <!-- Dashboard content region — A.showContent()/A.showError() swap
             this block and the error card below (retry re-runs the KPI load). -->
        <div id="xcrm-content">
            <!-- Industry business overview KPIs (one cached stats call) -->
            <div class="xcrm-data-section" id="xcrm-industry-kpis-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">نمای کلی کسب‌وکار<?php echo $xcrm_ctx['config_state'] === 'configured' ? ' — ' . esc_html($xcrm_ctx['industry_label']) : ''; ?></h2>
                        <p class="xcrm-data-section-description">شاخص‌های اصلی حوزه فعالیت شما</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-industry-kpis" class="xcrm-kpi-grid xcrm-kpi-grid--hero" style="margin-bottom:0">
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:45%"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:75%"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:45%"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:75%"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:45%"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:75%"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text" style="width:45%"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:75%"></div></div>
                    </div>
                    <div id="xcrm-industry-kpis-msg" class="xcrm-hidden" style="margin-top:4px"></div>
                </div>
            </div>
        </div>

        <!-- Page-level report failure (A.showError target) with a real
             retry — the retry re-runs the KPI overview loader. -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-dashboard-retry']); ?>

        <!-- Onboarding Progress -->
        <div id="xcrm-onboarding-section" class="xcrm-hidden">
            <div class="xcrm-onboarding-card">
                <div class="xcrm-onboarding-content">
                    <div class="xcrm-onboarding-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    </div>
                    <div style="flex:1;min-width:0">
                        <div class="xf-flex xf-items-center xf-justify-between xf-gap-2 xf-flex-wrap">
                            <h3 class="xcrm-onboarding-title">در حال جمع‌آوری داده...</h3>
                            <button type="button" id="xcrm-readiness-refresh" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm">
                                بررسی مجدد
                            </button>
                        </div>
                        <p class="xcrm-onboarding-desc">SDK در حال ثبت فعالیت‌های بازدیدکنندگان شماست. هرچه داده بیشتری جمع‌آوری شود، تحلیل‌ها دقیق‌تر خواهند بود.</p>
                    </div>
                </div>
                <div class="xcrm-onboarding-progress-wrapper">
                    <div class="xcrm-onboarding-progress-bar" role="progressbar" aria-label="پیشرفت جمع‌آوری داده">
                        <div class="xcrm-onboarding-progress-fill" id="xcrm-progress-fill" style="width:0%"></div>
                    </div>
                    <div class="xcrm-onboarding-progress-info">
                        <span id="xcrm-progress-text">۰ از ۰ رویداد</span>
                        <span id="xcrm-progress-percent">۰٪</span>
                    </div>
                </div>
                <div class="xcrm-onboarding-tips">
                    <?php if (!$xcrm_sdk_installed): ?>
                        <div class="xcrm-onboarding-tip xcrm-onboarding-tip--action">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                            <span>SDK هنوز نصب نشده. برای شروع جمع‌آوری رویدادها، آن را نصب کنید.</span>
                            <button type="button" id="xcrm-install-sdk-inline" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">نصب SDK</button>
                        </div>
                    <?php else: ?>
                        <div class="xcrm-onboarding-tip">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            <span>SDK نصب شده و در حال جمع‌آوری فعالیت‌هاست</span>
                        </div>
                    <?php endif; ?>
                    <div class="xcrm-onboarding-tip">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                        <span>بازدیدکنندگان سایت شما منبع اصلی داده‌ها هستند</span>
                    </div>
                </div>
                <div id="xcrm-sdk-message" class="xcrm-hidden xcrm-message-slot" style="margin-top:16px"></div>
            </div>
        </div>

        <!-- Celebration -->
        <div id="xcrm-celebration" class="xcrm-hidden">
            <div class="xcrm-celebration-card">
                <canvas id="xcrm-confetti-canvas" aria-hidden="true"></canvas>
                <div class="xcrm-celebration-content">
                    <div class="xcrm-celebration-check">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </div>
                    <h2 class="xcrm-celebration-title">تبریک! داده‌های شما آماده است</h2>
                    <p class="xcrm-celebration-desc">داده‌های کافی برای تحلیل جمع‌آوری شده. اکنون می‌توانید گزارش‌های دقیق رفتار مشتریان خود را ببینید.</p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-revenue')); ?>" class="xcrm-btn xcrm-btn--primary xcrm-celebration-btn">
                        مشاهده داشبورد تحلیلی
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    </a>
                </div>
            </div>
        </div>

        <?php
    },
]);
