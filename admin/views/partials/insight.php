<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Insight banner.
 *
 * Vars: variant (success|info|warning|danger), title, body (string|callable)
 */
$variant = $variant ?? 'info';
$title   = $title ?? '';
$body    = $body ?? '';
?>
<div class="xcrm-insight xcrm-insight--<?php echo esc_attr($variant); ?>">
    <div class="xcrm-insight-header">
        <div class="xcrm-insight-icon" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        </div>
        <?php if ($title): ?>
            <div class="xcrm-insight-title"><?php echo esc_html($title); ?></div>
        <?php endif; ?>
    </div>
    <div class="xcrm-insight-body">
        <?php if (is_callable($body)): ?>
            <?php $body(); ?>
        <?php else: ?>
            <?php echo esc_html($body); ?>
        <?php endif; ?>
    </div>
</div>
