<?php
if (!defined('WPINC')) {
    die;
}
?>

<div class="xcrm-page">

    <!-- Page Header -->
    <div class="xcrm-page-header">
        <div class="xcrm-page-header-row">
            <div>
                <h1 class="xcrm-page-title">داشبورد تحلیلی</h1>
                <p class="xcrm-page-subtitle">رفتار مشتریان، منابع درآمد و فرصت‌های فروش خود را بشناسید</p>
            </div>
        </div>
    </div>

    <!-- Stats Cards Grid -->
    <div class="xcrm-stats-grid">

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-revenue')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: var(--xcrm-success-bg); color: var(--xcrm-success);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">منابع درآمد</h3>
                <p class="xcrm-stats-card-description">بفهمید پول شما از کجا می‌آید و هر منبع چقدر درآمد ایجاد کرده</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-opportunity')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: var(--xcrm-warning-bg); color: var(--xcrm-warning);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">فرصت‌های فروش</h3>
                <p class="xcrm-stats-card-description">محصولات و مشتریانی که فرصت فروش دارند شناسایی کنید</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-behavior')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: var(--xcrm-info-bg); color: var(--xcrm-info);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">رفتار مشتریان</h3>
                <p class="xcrm-stats-card-description">قیف تبدیل و نقاط ریزش رفتار مشتریان را تحلیل کنید</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-abandoned')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: var(--xcrm-danger-bg); color: var(--xcrm-danger);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">سبدهای رهاشده</h3>
                <p class="xcrm-stats-card-description">سبدهای خرید رهاشده را شناسایی کنید</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-traffic')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: var(--xcrm-primary-bg); color: var(--xcrm-primary);">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">منابع ترافیک</h3>
                <p class="xcrm-stats-card-description">ببینید کاربران از کجا وارد سایت شده‌اند</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-journey')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: #E0F2FE; color: #0284C7;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">Customer Journey</h3>
                <p class="xcrm-stats-card-description">سفر مشتری از اولین بازدید تا خرید نهایی را ببینید</p>
            </div>
        </a>

        <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-stats-acquisition')); ?>" class="xcrm-stats-card">
            <div class="xcrm-stats-card-icon" style="background: #F0F9FF; color: #0369A1;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </div>
            <div class="xcrm-stats-card-content">
                <h3 class="xcrm-stats-card-title">مسیر ورود مشتری</h3>
                <p class="xcrm-stats-card-description">هر مشتری چطور به سایت شما رسیده و چه مسیری طی کرده</p>
            </div>
        </a>

    </div>

</div>
