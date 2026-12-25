<?php
if (!defined('WPINC')) {
    die;
}

xcrm_partial('app-shell', [
    'page_title'       => 'مارکتینگ اتومیشن',
    'page_description' => 'با Xcrm فروش و n8n اختصاصی، بازاریابی خودکار سایت وردپرسی‌تان را روشن کنید',
    'active'           => 'xcrm-market-automation',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'مارکتینگ اتومیشن'],
    ],
    'content'          => function () {
        ?>

        <!-- Hero -->
        <section class="xcrm-plugin-intro xf-mb-5" aria-labelledby="xcrm-ma-hero-title">
            <div class="xcrm-plugin-intro-banner">
                <div class="xcrm-plugin-intro-icon" aria-hidden="true">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2v4"/><path d="M12 18v4"/><path d="M4.93 4.93l2.83 2.83"/><path d="M16.24 16.24l2.83 2.83"/><path d="M2 12h4"/><path d="M18 12h4"/><path d="M4.93 19.07l2.83-2.83"/><path d="M16.24 7.76l2.83-2.83"/>
                    </svg>
                </div>
                <div class="xcrm-plugin-intro-copy">
                    <span class="xcrm-badge xcrm-badge--primary">مارکتینگ اتومیشن</span>
                    <h2 class="xcrm-plugin-intro-title" id="xcrm-ma-hero-title">بازاریابی خودکار برای سایت وردپرسی شما</h2>
                    <p class="xcrm-plugin-intro-desc">
                        این افزونه به سایت شما <strong>n8n اختصاصی</strong> اضافه می‌کند و
                        <strong>مارکتینگ اتومیشن</strong> را فعال می‌کند.
                    </p>
                </div>
            </div>

            <div class="xf-grid xf-grid-cols-1 md:xf-grid-cols-3 xf-gap-3 xf-px-7 xf-pt-5 xf-pb-5">
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-transparent xf-bg-primary xf-text-white xf-shadow-primary-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-glow-primary"
                   href="https://dashboard.xcrmforosh.com/automation/n8n" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-white/20 xf-shrink-0" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><path d="M8.2 7.5L10.5 15.5"/><path d="M15.8 7.5L13.5 15.5"/><path d="M8.5 6h7"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug">ورود به n8n اختصاصی</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-white/85">اتوماسیون سایت شما</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-80 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-info/30 xf-bg-surface-light xf-text-main-text-light xf-shadow-card-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover"
                   href="https://xcrmforosh.com/" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-info-soft xf-text-info xf-shrink-0" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v10"/><path d="M9 10h6"/><path d="M9 14h6"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug">Xcrm فروش چیست؟</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-muted-text-light">xcrmforosh.com</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-70 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
                <a class="xf-flex xf-items-center xf-gap-4 xf-p-5 xf-rounded-card-lg xf-border xf-border-success/30 xf-bg-surface-light xf-text-main-text-light xf-shadow-card-shadow xf-transition-all xf-duration-220 xf-ease-xcrm-standard hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover"
                   href="https://dashboard.xcrmforosh.com/" target="_blank" rel="noopener noreferrer">
                    <span class="xf-flex xf-items-center xf-justify-center xf-w-[52px] xf-h-[52px] xf-rounded-card-md xf-bg-success-soft xf-text-success xf-shrink-0" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
                    </span>
                    <span class="xf-flex xf-flex-col xf-gap-1 xf-min-w-0 xf-flex-1">
                        <span class="xf-text-[15px] xf-font-extrabold xf-leading-snug">داشبورد کامل</span>
                        <span class="xf-text-xs xf-leading-relaxed xf-text-muted-text-light">تحلیل و کمپین</span>
                    </span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="xf-opacity-70 xf-shrink-0" aria-hidden="true"><path d="M7 17L17 7"/><path d="M8 7h9v9"/></svg>
                </a>
            </div>
        </section>

        <!-- 3 steps -->
        <section class="xcrm-data-section xf-mb-5" aria-labelledby="xcrm-ma-how-title">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title" id="xcrm-ma-how-title">۳ گام تا اتوماسیون</h2>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xf-flex xf-flex-col xf-gap-3">
                    <div class="xf-flex xf-items-start xf-gap-4 xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow">
                        <span class="xf-flex xf-items-center xf-justify-center xf-w-9 xf-h-9 xf-rounded-full xf-bg-primary xf-text-white xf-text-sm xf-font-extrabold xf-shrink-0">۱</span>
                        <div class="xf-min-w-0">
                            <h3 class="xf-m-0 xf-mb-1.5 xf-text-sm xf-font-extrabold xf-text-main-text-light">اتصال افزونه</h3>
                            <p class="xf-m-0 xf-text-[13px] xf-leading-loose xf-text-highlight-text-light">حساب Xcrm فروش را وصل کنید و SDK را نصب کنید — رویدادها خودکار ثبت می‌شوند.</p>
                        </div>
                    </div>
                    <div class="xf-flex xf-items-start xf-gap-4 xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow">
                        <span class="xf-flex xf-items-center xf-justify-center xf-w-9 xf-h-9 xf-rounded-full xf-bg-primary xf-text-white xf-text-sm xf-font-extrabold xf-shrink-0">۲</span>
                        <div class="xf-min-w-0">
                            <h3 class="xf-m-0 xf-mb-1.5 xf-text-sm xf-font-extrabold xf-text-main-text-light">ورود به n8n اختصاصی</h3>
                            <p class="xf-m-0 xf-text-[13px] xf-leading-loose xf-text-highlight-text-light">بدون سرور جداگانه، گردش‌کارهای خود را بسازید.</p>
                        </div>
                    </div>
                    <div class="xf-flex xf-items-start xf-gap-4 xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow">
                        <span class="xf-flex xf-items-center xf-justify-center xf-w-9 xf-h-9 xf-rounded-full xf-bg-primary xf-text-white xf-text-sm xf-font-extrabold xf-shrink-0">۳</span>
                        <div class="xf-min-w-0">
                            <h3 class="xf-m-0 xf-mb-1.5 xf-text-sm xf-font-extrabold xf-text-main-text-light">سناریوی خودکار</h3>
                            <p class="xf-m-0 xf-text-[13px] xf-leading-loose xf-text-highlight-text-light">سبد رهاشده، خوش‌آمد، پیشنهاد هوشمند، بازگشت مشتری — هر فلویی که بخواهید.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Short facts -->
        <section class="xcrm-data-section" aria-labelledby="xcrm-ma-facts-title">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title" id="xcrm-ma-facts-title">چرا Xcrm فروش؟</h2>
                    <p class="xcrm-data-section-description">رفتار واقعی مشتری، نه فقط بازدید</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xf-grid xf-grid-cols-1 xsm:xf-grid-cols-2 lg:xf-grid-cols-3 xf-gap-3">
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">n8n اختصاصی</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">یک n8n شخصی روی سایت وردپرسی شما.</p>
                    </div>
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">رهگیری رفتار</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">بازدید، محصول، سبد، پرداخت، خرید.</p>
                    </div>
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">ووکامرس</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">رویدادهای سروری سفارش و سبد.</p>
                    </div>
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">قیف و مسیر مشتری</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">نقاط ریزش و منبع درآمد را ببینید.</p>
                    </div>
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">سبد رهاشده</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">مشتری‌های نیمه‌کاره را برگردانید.</p>
                    </div>
                    <div class="xf-p-4 xf-rounded-card-md xf-border xf-bg-surface-light xf-shadow-card-shadow xf-transition-all xf-duration-180 hover:-xf-translate-y-0.5 hover:xf-shadow-card-hover">
                        <h3 class="xf-m-0 xf-mb-2 xf-text-[13px] xf-font-extrabold xf-text-main-text-light">بخش‌بندی و کمپین</h3>
                        <p class="xf-m-0 xf-text-xs xf-leading-relaxed xf-text-highlight-text-light">پیام درست، برای آدم درست.</p>
                    </div>
                </div>
            </div>
        </section>

        <?php
    },
]);
