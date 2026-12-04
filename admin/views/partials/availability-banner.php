<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Availability banner — distinguishes integration/state problems from
 * "no data yet" (which real empty states handle after a data fetch).
 *
 * Vars: state (integration_missing|unsupported|unavailable),
 *       title, description, cta_url, cta_label
 */
$state = $state ?? 'integration_missing';
$title = $title ?? 'این بخش نیازمند یکپارچه‌سازی است';
$description = $description ?? '';
$cta_url = $cta_url ?? admin_url('admin.php?page=xcrm-settings');
$cta_label = $cta_label ?? 'رفتن به تنظیمات';
?>
<div class="xcrm-banner xcrm-banner--info" role="status">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
    </svg>
    <div>
        <strong class="xcrm-banner-title"><?php echo esc_html($title); ?></strong>
        <?php if ($description): ?>
            <span><?php echo esc_html($description); ?></span>
        <?php endif; ?>
        <?php if ($state === 'integration_missing' && $cta_url): ?>
            <div style="margin-top:10px">
                <a href="<?php echo esc_url($cta_url); ?>" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">
                    <?php echo esc_html($cta_label); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>
