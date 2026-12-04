<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Shared URL-synced filter bar (analytics/CRM pages).
 *
 * Renders the standard range preset (7d|30d|90d|365d|custom), the custom
 * date inputs (hidden unless the preset is `custom`, with the 365-day cap
 * message), the compare-to-previous-period toggle, plus per-page extra
 * filters from $params (type select|toggle — type preset is the built-in
 * range control and needs no markup here).
 *
 * Vars: id     (string) — id prefix → <div id="<id>-filter-bar" …>
 *       params (array)  — extra filters:
 *         [{key, label, type:'select'|'toggle', options?:[{value,label}], default?}]
 *
 * JS: XCRMAdmin.filters.init({$bar, params, onChange}) binds by the
 * data-filter attributes below and mirrors state to the URL. Reveal/hide
 * uses xcrm-hidden (remove/toggleClass — the class is !important, so
 * jQuery .show() will NOT reveal it).
 */
$id     = isset($id) && is_string($id) && $id !== '' ? $id : 'xcrm';
$params = isset($params) && is_array($params) ? $params : [];
?>
<div id="<?php echo esc_attr($id); ?>-filter-bar" class="xcrm-filter-bar" data-xcrm-filter-bar>
    <div class="xcrm-filter-item">
        <label class="xcrm-filter-label" for="<?php echo esc_attr($id); ?>-filter-range">بازه زمانی</label>
        <select id="<?php echo esc_attr($id); ?>-filter-range" class="xcrm-filter-select" data-filter="range">
            <option value="7d">۷ روز گذشته</option>
            <option value="30d">۳۰ روز گذشته</option>
            <option value="90d">۹۰ روز گذشته</option>
            <option value="365d">۳۶۵ روز گذشته</option>
            <option value="custom">سفارشی</option>
        </select>
    </div>

    <div class="xcrm-filter-item xcrm-filter-custom xcrm-hidden" data-filter-custom>
        <label class="xcrm-filter-label" for="<?php echo esc_attr($id); ?>-filter-from">از تاریخ</label>
        <input type="date" id="<?php echo esc_attr($id); ?>-filter-from" class="xcrm-filter-input" data-filter="from">
        <label class="xcrm-filter-label" for="<?php echo esc_attr($id); ?>-filter-to">تا تاریخ</label>
        <input type="date" id="<?php echo esc_attr($id); ?>-filter-to" class="xcrm-filter-input" data-filter="to">
        <span class="xcrm-filter-cap xcrm-hidden" id="<?php echo esc_attr($id); ?>-filter-cap" data-filter-cap role="alert">بازه نمی‌تواند بیش از ۳۶۵ روز باشد</span>
    </div>

    <div class="xcrm-filter-item">
        <label class="xcrm-filter-toggle" for="<?php echo esc_attr($id); ?>-filter-compare">
            <input type="checkbox" id="<?php echo esc_attr($id); ?>-filter-compare" data-filter="compare">
            مقایسه با دوره قبل
        </label>
    </div>

    <?php foreach ($params as $param) :
        if (!is_array($param) || empty($param['key']) || empty($param['label'])) {
            continue;
        }
        $pkey   = (string) $param['key'];
        $plabel = (string) $param['label'];
        $ptype  = isset($param['type']) ? (string) $param['type'] : 'select';
        if ($ptype === 'preset') {
            continue; // the built-in range control above already renders it
        }
        $pid = $id . '-filter-' . $pkey;
        if ($ptype === 'toggle') : ?>
        <div class="xcrm-filter-item">
            <label class="xcrm-filter-toggle" for="<?php echo esc_attr($pid); ?>">
                <input type="checkbox" id="<?php echo esc_attr($pid); ?>" data-filter="<?php echo esc_attr($pkey); ?>"<?php checked(!empty($param['default'])); ?>>
                <?php echo esc_html($plabel); ?>
            </label>
        </div>
        <?php else : ?>
        <div class="xcrm-filter-item">
            <label class="xcrm-filter-label" for="<?php echo esc_attr($pid); ?>"><?php echo esc_html($plabel); ?></label>
            <select id="<?php echo esc_attr($pid); ?>" class="xcrm-filter-select" data-filter="<?php echo esc_attr($pkey); ?>">
                <?php foreach ((array) (isset($param['options']) ? $param['options'] : []) as $opt) :
                    if (!is_array($opt) || !array_key_exists('value', $opt)) {
                        continue;
                    } ?>
                <option value="<?php echo esc_attr($opt['value']); ?>"><?php echo esc_html(isset($opt['label']) ? $opt['label'] : $opt['value']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif;
    endforeach; ?>
</div>
