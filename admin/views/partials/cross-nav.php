<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Cross-navigation chips: related analytics pages from the registry.
 *
 * Vars: current (string) current page slug
 */
$current = $current ?? '';
$related = XCRM_AnalyticsRegistry::related($current);
if (!$related) {
    return;
}
$ctx = XCRM_AnalyticsResolver::context();
$visible_slugs = [];
foreach ($ctx['nav_groups'] as $group) {
    foreach ($group['pages'] as $page) {
        $visible_slugs[$page['slug']] = $page['label'];
    }
}
$chips = [];
foreach ($related as $slug) {
    if (isset($visible_slugs[$slug])) {
        $chips[] = ['slug' => $slug, 'label' => $visible_slugs[$slug]];
    }
}
if (!$chips) {
    return;
}
?>
<div class="xcrm-cross-nav" aria-label="صفحات مرتبط">
    <!-- <span class="xcrm-cross-nav-label">صفحات مرتبط:</span>
    <?php foreach ($chips as $chip): ?>
        <a class="xcrm-nav-chip" href="<?php echo esc_url(admin_url('admin.php?page=' . $chip['slug'])); ?>">
            <?php echo esc_html($chip['label']); ?>
        </a>
    <?php endforeach; ?> -->
</div>
