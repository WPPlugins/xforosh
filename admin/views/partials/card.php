<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Card container.
 *
 * Vars: title, description, body (string|callable), actions (callable|null),
 *       variant ('' | 'primary' | 'hover')
 */
$title       = $title ?? '';
$description = $description ?? '';
$body        = $body ?? '';
$actions     = $actions ?? null;
$variant     = $variant ?? '';
?>
<div class="xcrm-card<?php echo $variant ? ' xcrm-card--' . esc_attr($variant) : ''; ?>">
    <?php if ($title || $description || $actions): ?>
        <div class="xcrm-data-section-header">
            <div>
                <?php if ($title): ?>
                    <h2 class="xcrm-data-section-title"><?php echo esc_html($title); ?></h2>
                <?php endif; ?>
                <?php if ($description): ?>
                    <p class="xcrm-data-section-description"><?php echo esc_html($description); ?></p>
                <?php endif; ?>
            </div>
            <?php if (is_callable($actions)): ?>
                <div class="xf-flex xf-gap-2"><?php $actions(); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="xcrm-card-body">
        <?php if (is_callable($body)): ?>
            <?php $body(); ?>
        <?php else: ?>
            <?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape their own content ?>
        <?php endif; ?>
    </div>
</div>
