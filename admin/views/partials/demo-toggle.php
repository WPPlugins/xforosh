<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Demo/real data segmented control.
 * Contract: #xcrm-fake-data-toggle `change` → XCRMAdmin.bindDemoToggle()
 * (xcrm_toggle_demo_mode + nonce, reload-on-success). Buttons drive that
 * hidden input and mirror aria-pressed. Vars: is_demo (bool).
 */
$is_demo = !empty($is_demo);
?>
<div class="xcrm-data-mode-toggle" id="xcrm-data-mode-toggle" title="برای آشنایی با امکانات پلاگین">
    <div class="xcrm-seg" role="group" aria-label="حالت نمایش داده">
        <input type="checkbox" id="xcrm-fake-data-toggle" class="xcrm-seg-input" hidden <?php checked($is_demo, true); ?>>
        <button type="button" class="xcrm-seg-btn<?php echo $is_demo ? '' : ' is-active'; ?>" data-mode="real" aria-pressed="<?php echo $is_demo ? 'false' : 'true'; ?>">داده واقعی</button>
        <button type="button" class="xcrm-seg-btn<?php echo $is_demo ? ' is-active' : ''; ?>" data-mode="demo" aria-pressed="<?php echo $is_demo ? 'true' : 'false'; ?>">داده نمونه</button>
    </div>
</div>
<script>
(function () {
    var root = document.getElementById('xcrm-data-mode-toggle'),
        input = document.getElementById('xcrm-fake-data-toggle'),
        btns = root && root.querySelectorAll('.xcrm-seg-btn');
    if (!input || !btns || !btns.length) return;

    function sync() {
        var demo = !!input.checked;
        root.classList.toggle('is-demo', demo);
        for (var i = 0; i < btns.length; i++) {
            var on = (btns[i].getAttribute('data-mode') === 'demo') === demo;
            btns[i].classList.toggle('is-active', on);
            btns[i].setAttribute('aria-pressed', on ? 'true' : 'false');
            btns[i].disabled = input.disabled;
        }
    }

    for (var i = 0; i < btns.length; i++) {
        btns[i].addEventListener('click', function () {
            if (input.disabled) return;
            var want = this.getAttribute('data-mode') === 'demo';
            if (!!input.checked === want) return;
            input.checked = want;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            sync();
        });
    }
    input.addEventListener('change', sync);

    // AJAX rollback does not fire 'change' — re-sync after toggle settles.
    if (window.jQuery) {
        jQuery(function ($) {
            $(document).ajaxComplete(function (e, xhr, s) {
                if (s && s.url && String(s.url).indexOf('xcrm_toggle_demo_mode') !== -1) sync();
            });
        });
    }
    sync();
})();
</script>
