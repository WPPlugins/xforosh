<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Shared application shell.
 *
 * The admin is light-only: the root always renders data-theme="light" and
 * color-scheme: light is pinned in admin.css — there is no theme boot
 * script, no localStorage preference and no dark token block.
 *
 * Vars:
 * - page_title (string)
 * - page_description (string, optional)
 * - active (string) current admin page slug for nav highlighting
 * - breadcrumbs (array) optional list of ['label' => ..., 'url' => ...]
 * - page_actions (callable|null) optional action area markup
 * - content (callable) page body markup
 * - show_chrome (bool, default true) render header/nav/breadcrumbs/page-header
 */
$show_chrome  = isset($show_chrome) ? (bool) $show_chrome : true;
$page_title   = $page_title ?? '';
$active       = $active ?? '';
$connected    = !empty(get_option('xcrm_api_key', ''));
?>
<div id="xcrm-admin-root" data-theme="light" dir="rtl">
    <div class="xcrm-app xcrm-theme-scope">
        <?php if ($show_chrome): ?>
            <?php xcrm_partial('app-header', ['connected' => $connected]); ?>
            <?php xcrm_partial('navigation', ['active' => $active]); ?>
        <?php endif; ?>
        <div class="xcrm-app-content">
            <?php if ($show_chrome): ?>
                <?php if (!empty($breadcrumbs)): ?>
                    <?php xcrm_partial('breadcrumbs', ['items' => $breadcrumbs]); ?>
                <?php endif; ?>
                <?php xcrm_partial('page-header', [
                    'page_title'       => $page_title,
                    'page_description' => $page_description ?? '',
                    'page_actions'     => $page_actions ?? null,
                ]); ?>
            <?php endif; ?>
            <?php if (isset($content) && is_callable($content)): ?>
                <?php $content(); ?>
            <?php endif; ?>
        </div>
        <?php xcrm_partial('toast-container'); ?>
    </div>
</div>
