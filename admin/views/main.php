<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);
$xcrm_sdk_installed = get_option('xcrm_sdk_installed', false);
$xcrm_data_consent = (bool) get_option('xcrm_data_consent', false);
?>

<div class="xcrm-page">

    <div class="xcrm-page-header">
        <div class="xcrm-page-header-row">
            <div>
                <h1 class="xcrm-page-title">داشبورد XForosh</h1>
                <p class="xcrm-page-subtitle">خوش آمدید — دسترسی سریع به بخش‌های مختلف تحلیلی</p>
            </div>
        </div>
    </div>

    <!-- Data Consent -->
    <?php if (!$xcrm_data_consent): ?>
    <div class="xcrm-data-section">
        <div class="xcrm-data-section-header">
            <div>
                <h2 class="xcrm-data-section-title">موافقت با جمع‌آوری داده</h2>
                <p class="xcrm-data-section-description">برای فعال‌سازی ردیابی رفتار کاربران، باید موافقت خود را ثبت کنید</p>
            </div>
        </div>
        <div class="xcrm-data-section-body">
            <div style="padding:var(--xcrm-space-4);background:var(--xcrm-warning-bg);border:1px solid var(--xcrm-warning-light);border-radius:var(--xcrm-radius-md);margin-bottom:var(--xcrm-space-4)">
                <div style="display:flex;align-items:center;gap:var(--xcrm-space-3);margin-bottom:var(--xcrm-space-3)">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--xcrm-warning)" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-semibold);color:var(--xcrm-text)">درخواست موافقت</span>
                </div>
                <p style="margin:0 0 var(--xcrm-space-4) 0;font-size:var(--xcrm-text-sm);color:var(--xcrm-text-secondary);line-height:1.7">
                    XForosh برای تحلیل رفتار مشتریان، اطلاعاتی مانند صفحات بازدید شده، محصولات مشاهده شده و سبد خرید را جمع‌آوری می‌کند.
                    هیچ اطلاعات حساسی مانند شماره کارت یا رمز عبور ارسال نمی‌شود.
                    <a href="https://xcrmforosh.com/privacy-policy" target="_blank" style="color:var(--xcrm-primary)">سیاست حفظ حریم خصوصی</a>
                </p>
                <button id="xcrm-accept-consent" class="xcrm-btn xcrm-btn--primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    موافقم، فعال‌سازی کن
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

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

    <!-- Onboarding Progress -->
    <div id="xcrm-onboarding-section" class="xcrm-hidden">
        <div class="xcrm-onboarding-card">
            <div class="xcrm-onboarding-content">
                <div class="xcrm-onboarding-icon">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                </div>
                <div class="xcrm-onboarding-text">
                    <h3 class="xcrm-onboarding-title">در حال جمع‌آوری داده...</h3>
                    <p class="xcrm-onboarding-desc">SDK در حال ثبت فعالیت‌های بازدیدکنندگان شماست. هرچه داده بیشتری جمع‌آوری شود، تحلیل‌ها دقیق‌تر خواهند بود.</p>
                </div>
            </div>
            <div class="xcrm-onboarding-progress-wrapper">
                <div class="xcrm-onboarding-progress-bar">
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
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span>SDK هنوز نصب نشده. برای شروع جمع‌آوری رویدادها، آن را نصب کنید.</span>
                    <button id="xcrm-install-sdk-inline" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">نصب SDK</button>
                </div>
                <?php else: ?>
                <div class="xcrm-onboarding-tip">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>SDK نصب شده و در حال جمع‌آوری فعالیت‌هاست</span>
                </div>
                <?php endif; ?>
                <div class="xcrm-onboarding-tip">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span>بازدیدکنندگان سایت شما منبع اصلی داده‌ها هستند</span>
                </div>
            </div>
            <div id="xcrm-sdk-message" class="xcrm-hidden" style="margin-top:var(--xcrm-space-4)"></div>
        </div>
    </div>

    <!-- Celebration -->
    <div id="xcrm-celebration" class="xcrm-hidden">
        <div class="xcrm-celebration-card">
            <canvas id="xcrm-confetti-canvas"></canvas>
            <div class="xcrm-celebration-content">
                <div class="xcrm-celebration-check">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </div>
                <h2 class="xcrm-celebration-title">تبریک! داده‌های شما آماده است</h2>
                <p class="xcrm-celebration-desc">داده‌های کافی برای تحلیل جمع‌آوری شده. اکنون می‌توانید گزارش‌های دقیق رفتار مشتریان خود را ببینید.</p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-revenue')); ?>" class="xcrm-btn xcrm-btn--primary xcrm-celebration-btn">
                    مشاهده داشبورد تحلیلی
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                </a>
            </div>
        </div>
    </div>

    <!-- Quick Access -->
    <div id="xcrm-quick-access">
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">دسترسی سریع</h2>
                    <p class="xcrm-data-section-description">به هر بخش تحلیلی بروید</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-stats-grid">

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-revenue')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-success-bg);color:var(--xcrm-success)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">منابع درآمد</h3>
                            <p class="xcrm-stats-card-description">بفهمید پول شما از کجا می‌آید</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-opportunity')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-warning-bg);color:var(--xcrm-warning)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">فرصت‌های فروش</h3>
                            <p class="xcrm-stats-card-description">فرصت‌های فروش محصولات و مشتریان</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-behavior')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-info-bg);color:var(--xcrm-info)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">رفتار مشتریان</h3>
                            <p class="xcrm-stats-card-description">قیف تبدیل و نقاط ریزش</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-abandoned')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-danger-bg);color:var(--xcrm-danger)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">سبدهای رهاشده</h3>
                            <p class="xcrm-stats-card-description">شناسایی سبدهای خرید رهاشده</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-traffic')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-primary-bg);color:var(--xcrm-primary)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">منابع ترافیک</h3>
                            <p class="xcrm-stats-card-description">کاربران از کجا آمدند</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-journey')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:#E0F2FE;color:#0284C7">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">Customer Journey</h3>
                            <p class="xcrm-stats-card-description">سفر مشتری از بازدید تا خرید</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-acquisition')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:#F0F9FF;color:#0369A1">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">مسیر ورود مشتری</h3>
                            <p class="xcrm-stats-card-description">مشتری چطور به شما رسیده</p>
                        </div>
                    </a>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-settings')); ?>" class="xcrm-stats-card">
                        <div class="xcrm-stats-card-icon" style="background:var(--xcrm-border-light);color:var(--xcrm-text-secondary)">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        </div>
                        <div class="xcrm-stats-card-content">
                            <h3 class="xcrm-stats-card-title">تنظیمات</h3>
                            <p class="xcrm-stats-card-description">مدیریت SDK، همگام‌سازی و خروج</p>
                        </div>
                    </a>

                </div>
            </div>
        </div>
    </div>

</div>
