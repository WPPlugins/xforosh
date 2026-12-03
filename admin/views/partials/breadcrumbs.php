<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Breadcrumbs.
 *
 * Vars: items (array) list of ['label' => string, 'url' => string|null]
 */
$items = $items ?? [];
if (!$items) {
    return;
}
?>
<nav class="xcrm-breadcrumbs" aria-label="مسیر صفحه">
    <!-- <?php foreach ($items as $xcrm_i => $xcrm_crumb): ?>
        <?php if ($xcrm_i > 0): ?>
            <span aria-hidden="true">/</span>
        <?php endif; ?>
        <?php if (!empty($xcrm_crumb['url'])): ?>
            <a href="<?php echo esc_url($xcrm_crumb['url']); ?>"><?php echo esc_html($xcrm_crumb['label']); ?></a>
        <?php else: ?>
            <span class="current" aria-current="page"><?php echo esc_html($xcrm_crumb['label']); ?></span>
        <?php endif; ?>
    <?php endforeach; ?> -->
</nav>
