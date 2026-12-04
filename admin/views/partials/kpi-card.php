<?php
if (!defined('WPINC')) {
    die;
}
/**
 * KPI card.
 *
 * Vars: label, value, unit, context, trend ('up'|'down'|'neutral'|null), trend_label
 */
$label       = $label ?? '';
$value       = $value ?? '';
$unit        = $unit ?? '';
$context     = $context ?? '';
$trend       = $trend ?? null;
$trend_label = $trend_label ?? '';
?>
<div class="xcrm-kpi">
    <div class="xcrm-kpi-label"><?php echo esc_html($label); ?></div>
    <div class="xcrm-kpi-value">
        <?php echo esc_html($value); ?>
        <?php if ($unit !== ''): ?>
            <span class="xcrm-kpi-unit"><?php echo esc_html($unit); ?></span>
        <?php endif; ?>
    </div>
    <?php if ($trend): ?>
        <span class="xcrm-kpi-trend xcrm-kpi-trend--<?php echo esc_attr($trend); ?>"><?php echo esc_html($trend_label); ?></span>
    <?php endif; ?>
    <?php if ($context): ?>
        <div class="xcrm-kpi-context"><?php echo esc_html($context); ?></div>
    <?php endif; ?>
</div>
