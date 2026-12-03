jQuery(document).ready(function ($) {
    'use strict';

    // Localized by adapters/class-xcrm-gravityforms.php (xcrmGfMapping.nonce
    // = xcrm_stats_nonce — the same action the three endpoints verify).
    var cfg = window.xcrmGfMapping || {};
    var statsNonce = cfg.nonce || '';

    var $pipeline = $('#xcrm_pipeline_id');
    var $group = $('#xcrm_group_id');
    var $stage = $('#xcrm_stage_id');

    // The mapping form is only rendered for a connected account — stay
    // inert (no requests, no listeners) when the screen isn't present.
    if (!$pipeline.length || !$group.length || !$stage.length) {
        return;
    }

    var selectedPipeline = $pipeline.data('selected') || '0';
    var selectedGroup = $group.data('selected') || '0';
    var selectedStage = $stage.data('selected') || '0';

    /* ── error surface ───────────────────────────────────────────────────
     * admin.js (XCRMAdmin.toast) IS enqueued on this screen since the
     * admin-repair pass (gf-mapping.js depends on xcrm-admin) — use the
     * toast when present, else fall back to an inline alert next to the
     * form. Either way a failed load is never silent. */
    function serverMessage(xhr) {
        var data = xhr && xhr.responseJSON && xhr.responseJSON.data;
        return (data && data.message) || '';
    }

    function notifyError(message) {
        if (window.XCRMAdmin && typeof window.XCRMAdmin.toast === 'function') {
            window.XCRMAdmin.toast('error', message);
            return;
        }
        var $box = $('#xcrm-gf-load-error');
        if (!$box.length) {
            $box = $('<div id="xcrm-gf-load-error" class="xcrm-banner xcrm-banner--error" role="alert"></div>');
            var $form = $('form.xcrm-gf-card').first();
            if ($form.length) {
                $box.insertBefore($form);
            } else {
                $box.insertBefore($pipeline.closest('.xcrm-gf-row'));
            }
        }
        $box.empty().append($('<span></span>').text(message));
    }

    function clearError() {
        $('#xcrm-gf-load-error').remove();
    }

    /** A rejected envelope (nonce / capability / backend down) reaches
     *  .done() with success:false — surface it instead of rendering an
     *  empty list that looks like "no pipelines exist". */
    function loadFailed($select, placeholder, message) {
        setOptions($select, placeholder, [], null);
        notifyError(message);
    }

    function setOptions($select, placeholder, items, selected, valueKey, labelKey) {
        var html = '<option value="0">' + placeholder + '</option>';
        if (Array.isArray(items)) {
            items.forEach(function (item) {
                var id = item[valueKey || 'id'];
                var name = item[labelKey || 'name'];
                // Options are rebuilt from server data — escape labels.
                html += '<option value="' + String(id).replace(/"/g, '&quot;') + '">' +
                    $('<div></div>').text(name || '').html() + '</option>';
            });
        }
        $select.html(html);
        if (selected && selected !== '0') {
            $select.val(String(selected));
        }
    }

    function loadPipelines(selected, callback) {
        var $select = $pipeline;
        $select.prop('disabled', true);
        $select.html('<option value="0">-- بارگذاری...</option>');
        clearError();
        $.get(ajaxurl, { action: 'xcrm_get_pipelines', nonce: statsNonce })
            .done(function (response) {
                if (!response || !response.success) {
                    loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                        (response && response.data && response.data.message) || 'خطا در دریافت فرایندهای فروش');
                    return;
                }
                var items = (response.data && response.data.results) || response.data || [];
                setOptions($select, '-- انتخاب فرایند فروش --', items, selected);
            })
            .fail(function (xhr) {
                loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                    serverMessage(xhr) || 'خطا در دریافت فرایندهای فروش');
            })
            .always(function () {
                $select.prop('disabled', false);
                if (callback) callback();
            });
    }

    function loadGroups(selected, callback) {
        var $select = $group;
        $select.prop('disabled', true);
        $select.html('<option value="0">-- بارگذاری...</option>');
        clearError();
        $.get(ajaxurl, { action: 'xcrm_get_groups', nonce: statsNonce })
            .done(function (response) {
                if (!response || !response.success) {
                    loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                        (response && response.data && response.data.message) || 'خطا در دریافت گروه‌ها');
                    return;
                }
                var items = (response.data && response.data.results) || response.data || [];
                setOptions($select, '-- انتخاب گروه --', items, selected);
            })
            .fail(function (xhr) {
                loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                    serverMessage(xhr) || 'خطا در دریافت گروه‌ها');
            })
            .always(function () {
                $select.prop('disabled', false);
                if (callback) callback();
            });
    }

    function loadStages(pipelineId, selected) {
        var $select = $stage;
        if (!pipelineId || pipelineId === '0') {
            setOptions($select, '-- انتخاب مرحله --', [], null);
            return;
        }
        $select.prop('disabled', true);
        $select.html('<option value="0">-- بارگذاری...</option>');
        clearError();
        $.get(ajaxurl, { action: 'xcrm_get_pipeline_stages', nonce: statsNonce, pipeline_id: pipelineId })
            .done(function (response) {
                if (!response || !response.success) {
                    loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                        (response && response.data && response.data.message) || 'خطا در دریافت مراحل');
                    return;
                }
                var items = (response.data && response.data.results) || response.data || [];
                setOptions($select, '-- انتخاب مرحله --', items, selected);
            })
            .fail(function (xhr) {
                loadFailed($select, '-- بارگذاری ناموفق، دوباره تلاش کنید --',
                    serverMessage(xhr) || 'خطا در دریافت مراحل');
            })
            .always(function () {
                $select.prop('disabled', false);
            });
    }

    // Initial load (saved selection restored from data-selected)
    loadPipelines(selectedPipeline);
    loadGroups(selectedGroup);
    if (selectedPipeline && selectedPipeline !== '0') {
        loadStages(selectedPipeline, selectedStage);
    }

    // Pipeline change → reload stages
    $pipeline.on('change', function () {
        loadStages($(this).val(), '0');
    });

    // Refresh buttons (type="button" in the view — icon-only, aria-labeled)
    $('#xcrm-refresh-pipelines').on('click', function () {
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('…');
        var currentPipeline = $pipeline.val();
        var currentStage = $stage.val();
        loadPipelines(currentPipeline, function () {
            loadStages($pipeline.val(), currentStage);
            $btn.removeClass('is-loading').prop('disabled', false).text('⟳');
        });
    });

    $('#xcrm-refresh-groups').on('click', function () {
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('…');
        loadGroups($group.val(), function () {
            $btn.removeClass('is-loading').prop('disabled', false).text('⟳');
        });
    });

    /* ── save flow (plain POST back to this screen) ───────────────────────
     * A select disabled while its list is loading is OMITTED from the POST
     * body — the PHP handler would then intval() it to 0 and silently wipe
     * the saved pipeline/stage/group. Re-enable every select at submit
     * time, show the loading state on the save button, and collapse
     * duplicate submits into one. The button is deliberately NOT disabled:
     * the submitter's name/value (xcrm_save_mapping) must stay in the
     * request — the loading flag below is the re-entrancy guard. */
    var saving = false;
    $('form.xcrm-gf-card').on('submit', function () {
        if (saving) return false;
        saving = true;
        $(this).find('select').prop('disabled', false);
        $(this).find('[name="xcrm_save_mapping"]')
            .addClass('is-loading')
            .attr('aria-busy', 'true');
        return true;
    });

    // Restored from bfcache (or a cancelled navigation) — arm the form again.
    window.addEventListener('pageshow', function () {
        if (!saving) return;
        saving = false;
        $('form.xcrm-gf-card select').prop('disabled', false);
        $('form.xcrm-gf-card [name="xcrm_save_mapping"]')
            .removeClass('is-loading').removeAttr('aria-busy');
    });
});
