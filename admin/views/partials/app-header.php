<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Application header: brand, connection status.
 *
 * `xcrm-app-header` is required for the CSS grid that pairs with the
 * sidebar (see navigation.php / admin.css section on .xcrm-app).
 *
 * Vars: connected (bool)
 */
$connected = $connected ?? false;
$xcrm_is_demo = (bool) get_option('xcrm_use_fake_data', false);
?>
<div class="xcrm-app-header">
    <div class="xcrm-app-brand">
        <span class="xcrm-app-logo" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
        </span>
        <div>
            <div class="xcrm-app-title">Xcrm Forosh</div>
            <div class="xcrm-app-subtitle">مارکتینگ اتومیشن و تحلیل رفتار مشتریان</div>
        </div>
    </div>
    <div class="xcrm-app-header-actions">
        <span class="xcrm-conn-pill<?php echo $connected ? '' : ' xcrm-conn-pill--offline'; ?>" id="xcrm-conn-pill">
            <span class="xcrm-conn-dot" aria-hidden="true"></span>
            <?php echo $connected ? 'متصل به Xcrm Forosh' : 'قطع اتصال'; ?>
        </span>
        <a class="xcrm-btn xcrm-btn--primary xcrm-btn--sm xf-text-white"
           href="https://dashboard.xcrmforosh.com/" target="_blank" rel="noopener noreferrer">
            <svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M0 0h24v24H0z" fill="none" />
                <path fill="currentColor" d="m12.71 12.71l5.5-5.5L21 10V3h-7l2.79 2.79l-5.5 5.5z" />
                <path fill="currentColor" d="M11 5V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-6h-2v6H5V5z" />
            </svg>
            ورود به داشبورد کامل
        </a>
        <?php xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]); ?>
    </div>
</div>
