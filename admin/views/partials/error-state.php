<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Error state with retryable action.
 *
 * Vars: id, title, description, retry_id (string|null) — JS binds a real
 *       request retry to this button id instead of reloading the page.
 */
$id          = $id ?? 'xcrm-error-state';
$title       = $title ?? 'خطا در دریافت اطلاعات';
$description = $description ?? 'ارتباط با سرور برقرار نشد. لطفاً دوباره تلاش کنید.';
$retry_id    = $retry_id ?? null;
?>
<div id="<?php echo esc_attr($id); ?>" class="xcrm-hidden">
    <div class="xcrm-error-state" role="alert">
        <div class="xcrm-error-state-icon" aria-hidden="true">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <h3 class="xcrm-error-state-title"><?php echo esc_html($title); ?></h3>
        <p class="xcrm-error-state-description"><?php echo esc_html($description); ?></p>
        <button type="button" class="xcrm-btn xcrm-btn--primary"
            <?php if ($retry_id): ?>id="<?php echo esc_attr($retry_id); ?>"<?php else: ?>data-xcrm-retry="1"<?php endif; ?>>
            تلاش مجدد
        </button>
    </div>
</div>
