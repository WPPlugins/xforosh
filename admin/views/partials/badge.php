<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Badge.
 *
 * Vars: variant (success|info|warning|danger|neutral|primary), text
 */
$variant = $variant ?? 'neutral';
$text    = $text ?? '';
?>
<span class="xcrm-badge xcrm-badge--<?php echo esc_attr($variant); ?>"><?php echo esc_html($text); ?></span>
