<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo       = (bool) get_option('xcrm_use_fake_data', false);
$xcrm_sdk_installed = get_option('xcrm_sdk_installed', false);
$xcrm_data_consent  = (bool) get_option('xcrm_data_consent', false);
$xcrm_is_connected  = !empty(get_option('xcrm_api_key', ''));

// Compact status: only surface problems on the dashboard. Full detail lives
// in Settings / Health — a healthy setup stays out of the way.
$xcrm_status_issues = [];
if (!$xcrm_is_connected) {
    $xcrm_status_issues[] = [
        'label' => 'اتصال',
        'desc'  => 'اتصال به سرور XForosh برقرار نیست',
        'href'  => admin_url('admin.php?page=xcrm-settings'),
        'cta'   => 'رفتن به تنظیمات',
    ];
}
if (!$xcrm_sdk_installed) {
    $xcrm_status_issues[] = [
        'label' => 'SDK ردیابی',
        'desc'  => 'SDK هنوز نصب نشده است',
        'href'  => '#xcrm-install-sdk-inline',
        'cta'   => 'نصب SDK',
    ];
}
if (!$xcrm_data_consent) {
    $xcrm_status_issues[] = [
        'label' => 'حریم خصوصی',
        'desc'  => 'موافقت جمع‌آوری داده ثبت نشده است',
        'href'  => admin_url('admin.php?page=xcrm-settings'),
        'cta'   => 'جزئیات',
    ];
}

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
        // xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]);
    },
    'content'          => function () use (
        $xcrm_sdk_installed, $xcrm_data_consent, $xcrm_is_connected,
        $xcrm_ctx, $xcrm_show_category_banner, $xcrm_cat_state, $xcrm_status_issues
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
                    <div class="xf-mt-3">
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
                    <div id="xcrm-banner-save-error" class="xcrm-hidden xf-mt-3"></div>
                    <div class="xf-flex xf-gap-2 xf-mt-4">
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

                <!-- Plugin intro / how-to — always visible; outside the #xcrm-content
             swap region so A.showContent()/A.showError() never hide it. -->
        <section class="xcrm-plugin-intro" id="xcrm-plugin-intro" aria-labelledby="xcrm-plugin-intro-title">
            <div class="xcrm-plugin-intro-banner">
                <div class="xcrm-plugin-intro-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3l2.2 4.5 5 .7-3.6 3.5.9 5L12 14.4 7.5 16.7l.9-5L4.8 8.2l5-.7L12 3z"/>
                    </svg>
                </div>
                <div class="xcrm-plugin-intro-copy">
                    <span class="xcrm-badge xcrm-badge--primary">Xcrm فروش</span>
                    <h2 class="xcrm-plugin-intro-title" id="xcrm-plugin-intro-title">سایت شما + n8n اختصاصی + مارکتینگ اتومیشن</h2>
                    <p class="xcrm-plugin-intro-desc">
                        این افزونه به سایت شما <strong>n8n اختصاصی</strong> اضافه می‌کند و بازاریابی خودکار را روشن می‌کند.
                    </p>
                </div>
            </div>
            <div class="xcrm-plugin-intro-features" role="list" aria-label="مزایای کلیدی">
                <div class="xcrm-plugin-intro-feature" role="listitem">
                    <span class="xcrm-plugin-intro-feature-icon xcrm-icon-tint--success" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                    </span>
                    <span class="xcrm-plugin-intro-feature-label">افزایش فروش</span>
                </div>
                <div class="xcrm-plugin-intro-feature" role="listitem">
                    <span class="xcrm-plugin-intro-feature-icon xcrm-icon-tint--info" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v10"/><path d="M9 10h6"/><path d="M9 14h6"/></svg>
                    </span>
                    <span class="xcrm-plugin-intro-feature-label">کاهش هزینه تبلیغات</span>
                </div>
                <div class="xcrm-plugin-intro-feature" role="listitem">
                    <span class="xcrm-plugin-intro-feature-icon xcrm-icon-tint--warn" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 5.6a5.2 5.2 0 0 0-7.4 0L12 7l-1.4-1.4a5.2 5.2 0 1 0-7.4 7.4l8.8 8.8 8.8-8.8a5.2 5.2 0 0 0 0-7.4z"/></svg>
                    </span>
                    <span class="xcrm-plugin-intro-feature-label">رضایت مشتری</span>
                </div>
                <div class="xcrm-plugin-intro-feature" role="listitem">
                    <span class="xcrm-plugin-intro-feature-icon xcrm-icon-tint--primary" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><path d="M20.5 15a9 9 0 1 1-2.1-9.4L23 10"/></svg>
                    </span>
                    <span class="xcrm-plugin-intro-feature-label">خرید مجدد</span>
                </div>
                <div class="xcrm-plugin-intro-feature" role="listitem">
                    <span class="xcrm-plugin-intro-feature-icon xcrm-icon-tint--success" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                    </span>
                    <span class="xcrm-plugin-intro-feature-label">مشتری وفادار</span>
                </div>
            </div>

            <div class="xf-grid xf-grid-cols-1 md:xf-grid-cols-3 xf-gap-3 xf-px-7 xf-pt-5 xf-pb-1">
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-transparent xf-bg-primary xf-text-white xf-shadow-primary-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-glow-primary"
                   href="https://dashboard.xcrmforosh.com/" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-white/20 xf-shrink-0 xf-text-white" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug xf-text-white">ورود به داشبورد کامل</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-white/85">تحلیل‌ها، گزارش‌ها و کمپین‌ها</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-80 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-info/30 xf-bg-surface-light xf-text-main-text-light xf-shadow-card-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover"
                   href="https://dashboard.xcrmforosh.com/automation/n8n" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-info-soft xf-text-info xf-shrink-0" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><path d="M8.2 7.5L10.5 15.5"/><path d="M15.8 7.5L13.5 15.5"/><path d="M8.5 6h7"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug">ورود به n8n اختصاصی</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-muted-text-light">اتوماسیون و گردش‌کار سایت شما</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-70 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-success/30 xf-bg-surface-light xf-text-main-text-light xf-shadow-card-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover"
                   href="https://chatgpt.com/?prompt=%D9%85%D9%86%20%D9%85%DB%8C%D8%AE%D9%88%D8%A7%D9%85%20%D8%A7%D8%B2%20%D9%85%D8%A7%D8%B1%DA%A9%D8%AA%DB%8C%D9%86%DA%AF%20%D8%A7%D8%AA%D9%88%D9%85%DB%8C%D8%B4%D9%86%20xcrmforosh.com%D8%A8%D8%B1%D8%A7%DB%8C%20%D8%B3%D8%A7%DB%8C%D8%AA%20%D9%88%D8%B1%D8%AF%D9%BE%D8%B1%D8%B3%DB%8C%D9%85%20%D8%A7%D8%B3%D8%AA%D9%81%D8%A7%D8%AF%D9%87%20%DA%A9%D9%86%D9%85%0A%D8%A7%D8%B2%D9%85%20%D8%B3%D9%88%D8%A7%D9%84%20%D8%A8%D9%BE%D8%B1%D8%B3%20%D9%88%20%D8%A8%D9%87%D9%85%20%D8%A8%DA%AF%D9%88%20%DA%86%D9%87%20%D9%85%D8%B2%D8%A7%DB%8C%D8%A7%DB%8C%20%D8%A8%D8%B1%D8%A7%DB%8C%20%D9%85%D9%86%20%D8%AF%D8%A7%D8%B1%D9%87" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-success-soft xf-text-success xf-shrink-0" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug">مشورت با ChatGPT</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-muted-text-light">سؤال بپرس، مزایا را ببین</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-70 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
            </div>
            <div class="xf-flex xf-flex-wrap xf-items-center xf-gap-3 xf-px-7 xf-pt-3 xf-pb-5">
                <a class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" href="<?php echo esc_url(admin_url('admin.php?page=xcrm-market-automation')); ?>">
                    درباره مارکتینگ اتومیشن
                </a>
                <span class="xf-text-xs xf-text-muted-text-light">جزئیات وضعیت سیستم در «تنظیمات» و «سلامت رهگیری»</span>
            </div>
        </section>

        <!-- Problem-only status (hidden when connection + SDK + consent are OK). -->
        <?php if ($xcrm_status_issues): ?>
            <div class="xf-grid xf-grid-cols-1 xsm:xf-grid-cols-2 xf-gap-3 xf-mb-5" role="list" aria-label="وضعیت سامانه">
                <?php foreach ($xcrm_status_issues as $xcrm_issue): ?>
                    <div class="xf-flex xf-items-start xf-gap-3 xf-p-4 xf-rounded-card-lg xf-border xf-border-warn/35 xf-bg-warn-soft xf-shadow-card-shadow" role="listitem">
                        <span class="xf-flex xf-items-center xf-justify-center xf-w-8 xf-h-8 xf-rounded-card-sm xf-bg-warn/15 xf-text-warn xf-shrink-0" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        </span>
                        <div class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                            <div class="xf-flex xf-items-center xf-justify-between xf-gap-2">
                                <span class="xf-text-[13px] xf-font-bold xf-text-main-text-light"><?php echo esc_html($xcrm_issue['label']); ?></span>
                                <a class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" href="<?php echo esc_url($xcrm_issue['href']); ?>">
                                    <?php echo esc_html($xcrm_issue['cta']); ?>
                                </a>
                            </div>
                            <p class="xf-text-xs xf-leading-relaxed xf-text-highlight-text-light xf-m-0"><?php echo esc_html($xcrm_issue['desc']); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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
                    <div id="xcrm-industry-kpis" class="xcrm-kpi-grid xcrm-kpi-grid--hero xf-mb-0">
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text xf-w-[45%]"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl xf-w-[75%]"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text xf-w-[45%]"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl xf-w-[75%]"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text xf-w-[45%]"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl xf-w-[75%]"></div></div>
                        <div class="xcrm-skeleton-kpi"><div class="xcrm-skeleton xcrm-skeleton-text xf-w-[45%]"></div><div class="xcrm-skeleton xcrm-skeleton-text--xl xf-w-[75%]"></div></div>
                    </div>
                    <div id="xcrm-industry-kpis-msg" class="xcrm-hidden xf-mt-1"></div>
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
                    <div class="xf-flex-1 xf-min-w-0">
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
                        <div class="xcrm-onboarding-progress-fill xf-w-0" id="xcrm-progress-fill"></div>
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
                <div id="xcrm-sdk-message" class="xcrm-hidden xcrm-message-slot" class="xf-mt-4"></div>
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
