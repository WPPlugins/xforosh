<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Grouped in-app analytics navigation — driven by the analytics registry
 * + industry resolver (category emphasis, integration gates).
 * WP admin menu is intentionally unchanged (back-compat).
 *
 * The classes `xcrm-app-nav` + `xcrm-app-nav--grouped` are required:
 * admin.css uses `.xcrm-app:has(> .xcrm-app-nav)` to place this as the
 * vertical sidebar (264px). Dropping them collapses the layout to a
 * messy top strip.
 *
 * Vars: active (string) current page slug
 */
$active = $active ?? '';
$ctx = XCRM_AnalyticsResolver::context();
$groups = $ctx['nav_groups'];
?>
<nav class="xcrm-app-nav xcrm-app-nav--grouped" aria-label="ناوبری XForosh">
    <?php foreach ($groups as $group): ?>
        <div class="xcrm-nav-group" role="group" aria-label="<?php echo esc_attr($group['label']); ?>">
            <span class="xcrm-nav-group-label"><?php echo esc_html($group['label']); ?></span>
            <div class="xcrm-nav-group-links">
                <?php foreach ($group['pages'] as $page): ?>
                    <?php $is_active = ($active === $page['slug']); ?>
                    <a class="xcrm-nav-link<?php echo $is_active ? ' is-active' : ''; ?>"
                       href="<?php echo esc_url(admin_url('admin.php?page=' . $page['slug'])); ?>"
                       title="<?php echo esc_attr($page['desc']); ?>"
                       <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
                        <?php echo esc_html($page['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</nav>
