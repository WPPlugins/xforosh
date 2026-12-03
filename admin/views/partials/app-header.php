<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Application header: brand, connection status.
 *
 * Vars: connected (bool)
 */
$connected = $connected ?? false;
?>
<div class="xcrm-app-header">
    <div class="xcrm-app-brand">
        <span class="xcrm-app-logo" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
        </span>
        <div>
            <div class="xcrm-app-title">Xcrm Forosh</div>
            <div class="xcrm-app-subtitle">مارکتنگ اتومیشن و تحلیل رفتار مشتریان</div>
        </div>
    </div>
    <div class="xcrm-app-header-actions">
        <span class="xcrm-conn-pill<?php echo $connected ? '' : ' xcrm-conn-pill--offline'; ?>" id="xcrm-conn-pill">
            <span class="xcrm-conn-dot" aria-hidden="true"></span>
            <?php echo $connected ? 'متصل به Xcrm Forosh' : 'قطع اتصال'; ?>
        </span>
    </div>
</div>
