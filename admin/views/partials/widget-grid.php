<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Shared responsive widget grid (dashboard v2 / report pages).
 *
 * Renders a `.xcrm-widget-grid` of collapsible cards. Each widget becomes
 * `<section class="xcrm-widget" data-widget="id" data-span="n">` with a header
 * (title, desc, CSV export button), a skeleton body, and a hidden content slot
 * `#<prefix>-<id>-body` that page JS fills in.
 *
 * Vars: widgets (array) — list of:
 *         ['id'=>string, 'title'=>string, 'desc'=>string, 'span'=>1|2|3,
 *          'report'=>report_id|null, 'chart'=>chart_name|null]
 *       id_prefix (string) — ids/storage key prefix (default 'xcrm').
 *
 * Span: 1 = base card, 2 = `--wide` (2 columns), 3 = `--tall` (hero);
 * the `data-span` attribute is authoritative for grid placement (Task 6 CSS).
 *
 * Contract for page JS: fill `#<prefix>-<id>-body`, reveal it with
 * removeClass('xcrm-hidden') (the class is !important — jQuery .show() will
 * NOT reveal it), and remove the `.xcrm-skeleton` placeholders.
 *
 * Collapse state: the inline script below toggles `xcrm-widget--collapsed`
 * and persists collapsed ids as a JSON array in
 * localStorage['xcrm_widgets_<id_prefix>'] — applied on render. Malformed
 * JSON / unavailable localStorage never throws (try/catch → treat as []).
 *
 * Empty or unknown widgets (missing id/title, non-array entries) render
 * nothing: the early return exits only this include.
 */
$widgets    = isset($widgets) && is_array($widgets) ? $widgets : [];
$id_prefix  = isset($id_prefix) && is_string($id_prefix) && $id_prefix !== '' ? $id_prefix : 'xcrm';

$wg_valid = [];
foreach ($widgets as $wg_w) {
    if (!is_array($wg_w)) {
        continue;
    }
    $wg_id    = isset($wg_w['id']) && is_scalar($wg_w['id']) ? trim((string) $wg_w['id']) : '';
    $wg_title = isset($wg_w['title']) && is_scalar($wg_w['title']) ? trim((string) $wg_w['title']) : '';
    if ($wg_id === '' || $wg_title === '') {
        continue; // unknown/incomplete widget definition
    }
    $wg_desc   = isset($wg_w['desc']) && is_scalar($wg_w['desc']) ? (string) $wg_w['desc'] : '';
    $wg_span   = isset($wg_w['span']) && is_numeric($wg_w['span']) ? (int) $wg_w['span'] : 1;
    $wg_report = isset($wg_w['report']) && is_scalar($wg_w['report']) ? (string) $wg_w['report'] : '';
    $wg_chart  = isset($wg_w['chart']) && is_scalar($wg_w['chart']) ? (string) $wg_w['chart'] : '';
    if ($wg_span < 1 || $wg_span > 3) {
        $wg_span = 1; // span is 1|2|3 — clamp anything else
    }
    $wg_valid[] = [
        'id'     => $wg_id,
        'title'  => $wg_title,
        'desc'   => $wg_desc,
        'span'   => $wg_span,
        'report' => $wg_report,
        'chart'  => $wg_chart,
        'export' => $wg_report !== '' ? $wg_report : $wg_id,
    ];
}

if (!$wg_valid) {
    return; // empty/unknown input → nothing rendered (exits only this include)
}

$wg_grid_id     = $id_prefix . '-widget-grid';
$wg_storage_key = 'xcrm_widgets_' . $id_prefix;
?>
<div class="xcrm-widget-grid" id="<?php echo esc_attr($wg_grid_id); ?>">
    <?php foreach ($wg_valid as $wg) :
        $wg_mod  = $wg['span'] === 2 ? ' xcrm-widget--wide' : ($wg['span'] === 3 ? ' xcrm-widget--tall' : '');
        $wg_slot = $id_prefix . '-' . $wg['id'] . '-body';
        ?>
    <section class="xcrm-widget<?php echo esc_attr($wg_mod); ?>"
             data-widget="<?php echo esc_attr($wg['id']); ?>"
             data-span="<?php echo esc_attr($wg['span']); ?>"
             data-report="<?php echo esc_attr($wg['report']); ?>"
             data-chart="<?php echo esc_attr($wg['chart']); ?>">
        <div class="xcrm-widget-header">
            <div class="xcrm-widget-heading">
                <span class="xcrm-widget-title"><?php echo esc_html($wg['title']); ?></span>
                <?php if ($wg['desc'] !== '') : ?>
                <span class="xcrm-widget-desc"><?php echo esc_html($wg['desc']); ?></span>
                <?php endif; ?>
            </div>
            <div class="xcrm-widget-actions">
                <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" data-export="<?php echo esc_attr($wg['export']); ?>">خروجی CSV</button>
                <button type="button" class="xcrm-widget-collapse" aria-expanded="true" aria-controls="<?php echo esc_attr($wg_slot); ?>" aria-label="تغییر وضعیت کارت">
                    <svg class="xcrm-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                </button>
            </div>
        </div>
        <div class="xcrm-widget-body">
            <div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:65%"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:90%"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:70%"></div>
            <div class="xcrm-hidden" id="<?php echo esc_attr($wg_slot); ?>"></div>
        </div>
    </section>
    <?php endforeach; ?>
</div>
<script>
(function () {
    'use strict';
    var key = <?php echo wp_json_encode($wg_storage_key, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var grid = document.getElementById(<?php echo wp_json_encode($wg_grid_id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
    if (!grid) {
        return;
    }
    function readCollapsed() {
        try {
            var raw = window.localStorage.getItem(key);
            var list = raw ? JSON.parse(raw) : [];
            return Object.prototype.toString.call(list) === '[object Array]' ? list : [];
        } catch (e) {
            return []; // malformed JSON / storage unavailable → no collapse state
        }
    }
    function writeCollapsed(list) {
        try {
            window.localStorage.setItem(key, JSON.stringify(list));
        } catch (e) { /* quota/private mode — state just will not persist */ }
    }
    function setState(card, collapsed) {
        if (collapsed) {
            card.classList.add('xcrm-widget--collapsed');
        } else {
            card.classList.remove('xcrm-widget--collapsed');
        }
        var btn = card.querySelector('.xcrm-widget-collapse');
        if (btn) {
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        }
    }
    function bindToggle(card) {
        var btn = card.querySelector('.xcrm-widget-collapse');
        if (!btn) {
            return;
        }
        btn.addEventListener('click', function () {
            var collapsed = !card.classList.contains('xcrm-widget--collapsed');
            setState(card, collapsed);
            var list = readCollapsed();
            var at = list.indexOf(card.getAttribute('data-widget'));
            if (collapsed && at === -1) {
                list.push(card.getAttribute('data-widget'));
            } else if (!collapsed && at !== -1) {
                list.splice(at, 1);
            }
            writeCollapsed(list);
        });
    }
    var cards = grid.querySelectorAll('.xcrm-widget');
    var collapsedIds = readCollapsed();
    for (var i = 0; i < cards.length; i++) {
        setState(cards[i], collapsedIds.indexOf(cards[i].getAttribute('data-widget')) !== -1);
        bindToggle(cards[i]);
    }
})();
</script>
