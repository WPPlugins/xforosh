<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Demo / real data mode toggle — polished two-option segmented control
 * (identical IDs across screens for JS binding).
 *
 * Contract: XCRMAdmin.bindDemoToggle() listens for `change` on
 * #xcrm-fake-data-toggle (xcrm_toggle_demo_mode + nonce + reload-on-success).
 * The visible <button type="button"> segments drive that hidden input and
 * mirror its state (aria-pressed), so the frozen AJAX contract is untouched.
 *
 * Vars: is_demo (bool)
 */
$is_demo = !empty($is_demo);
?>
<div class="xcrm-data-mode-toggle" id="xcrm-data-mode-toggle">
    <div class="xcrm-seg" role="group" aria-label="حالت نمایش داده">
        <input type="checkbox" id="xcrm-fake-data-toggle" class="xcrm-seg-input" hidden <?php checked($is_demo, true); ?>>
        <button type="button" class="xcrm-seg-btn<?php echo $is_demo ? '' : ' is-active'; ?>"
                data-mode="real" aria-pressed="<?php echo $is_demo ? 'false' : 'true'; ?>">
            <span>داده واقعی</span>
        </button>
        <button type="button" class="xcrm-seg-btn<?php echo $is_demo ? ' is-active' : ''; ?>"
                data-mode="demo" aria-pressed="<?php echo $is_demo ? 'true' : 'false'; ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10 2v7.31L4.5 18a2 2 0 0 0 1.7 3h11.6a2 2 0 0 0 1.7-3L14 9.31V2"/><path d="M8.5 2h7"/><path d="M7 16h10"/></svg>
            <span>داده نمونه</span>
        </button>
    </div>
    <span class="xcrm-seg-hint">برای آشنایی با امکانات پلاگین</span>
</div>
<script>
(function () {
    var root = document.getElementById('xcrm-data-mode-toggle');
    if (!root) return;
    var input = document.getElementById('xcrm-fake-data-toggle');
    var buttons = root.querySelectorAll('.xcrm-seg-btn');
    if (!input || !buttons.length) return;

    function sync() {
        var demo = !!input.checked;
        root.classList.toggle('is-demo', demo);
        for (var i = 0; i < buttons.length; i++) {
            var on = (buttons[i].getAttribute('data-mode') === 'demo') === demo;
            buttons[i].classList.toggle('is-active', on);
            buttons[i].setAttribute('aria-pressed', on ? 'true' : 'false');
            buttons[i].disabled = input.disabled;
        }
    }

    for (var i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', function () {
            if (input.disabled) return; // request in flight
            var want = this.getAttribute('data-mode') === 'demo';
            if (!!input.checked === want) return; // already active
            input.checked = want;
            // XCRMAdmin.bindDemoToggle (delegated on document) posts
            // xcrm_toggle_demo_mode and reloads on success / rolls the
            // input back on failure.
            input.dispatchEvent(new Event('change', { bubbles: true }));
            sync(); // reflect the in-flight (disabled) state immediately
        });
    }
    input.addEventListener('change', sync);

    // The AJAX handler rolls the checkbox back WITHOUT firing 'change' —
    // re-sync the segments once every toggle request has settled.
    if (window.jQuery) {
        window.jQuery(function ($) {
            $(document).ajaxComplete(function (e, xhr, settings) {
                if (settings && settings.url &&
                    String(settings.url).indexOf('xcrm_toggle_demo_mode') !== -1) {
                    sync();
                }
            });
        });
    }
    sync();
})();
</script>
