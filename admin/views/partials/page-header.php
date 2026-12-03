<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Page header: title, description, action area.
 *
 * Vars: page_title, page_description, page_actions (callable|null)
 */
$page_title       = $page_title ?? '';
$page_description = $page_description ?? '';
$page_actions     = $page_actions ?? null;
?>
<div class="xcrm-page-header">
    <div>
        <h1 class="xcrm-page-title"><?php echo esc_html($page_title); ?></h1>
        <?php if ($page_description): ?>
            <p class="xcrm-page-subtitle"><?php echo esc_html($page_description); ?></p>
        <?php endif; ?>
    </div>
    <?php if (is_callable($page_actions)): ?>
        <div class="xcrm-page-actions">
            <?php $page_actions(); ?>
        </div>
    <?php endif; ?>
</div>
