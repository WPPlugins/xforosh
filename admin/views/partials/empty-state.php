<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Empty state.
 *
 * Vars: id (string|null), title, description, icon_svg (raw SVG string, optional)
 */
$id          = $id ?? null;
$title       = $title ?? '';
$description = $description ?? '';
$icon_svg    = $icon_svg ?? '<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
?>
<div <?php if ($id): ?>id="<?php echo esc_attr($id); ?>"<?php endif; ?>>
    <div class="xcrm-empty-state" role="status">
        <div class="xcrm-empty-state-icon" aria-hidden="true"><?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG markup ?></div>
        <h3 class="xcrm-empty-state-title"><?php echo esc_html($title); ?></h3>
        <p class="xcrm-empty-state-description"><?php echo esc_html($description); ?></p>
    </div>
</div>
