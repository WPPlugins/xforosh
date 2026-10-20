jQuery(document).ready(function($) {
    var statsNonce = xcrmGfMapping.nonce;
    var selectedPipeline = $('#xcrm_pipeline_id').data('selected') || '0';
    var selectedGroup = $('#xcrm_group_id').data('selected') || '0';
    var selectedStage = $('#xcrm_stage_id').data('selected') || '0';

    // لود اولیه فرایندهای فروش
    function loadPipelines(selected, callback) {
        var $select = $('#xcrm_pipeline_id');
        $select.html('<option value="0">-- بارگذاری...</option>');
        $.get(ajaxurl, { action: 'xcrm_get_pipelines', nonce: statsNonce }, function(response) {
            var html = '<option value="0">-- انتخاب فرایند فروش --</option>';
            if (response.success && response.data) {
                var items = response.data.results || response.data;
                if (Array.isArray(items)) {
                    items.forEach(function(p) {
                        html += '<option value="' + p.id + '">' + p.name + '</option>';
                    });
                }
            }
            $select.html(html);
            if (selected && selected !== '0') {
                $select.val(selected);
            }
            if (callback) callback();
        }).fail(function() {
            $select.html('<option value="0">-- انتخاب فرایند فروش --</option>');
            if (callback) callback();
        });
    }

    // لود اولیه گروه‌ها
    function loadGroups(selected, callback) {
        var $select = $('#xcrm_group_id');
        $select.html('<option value="0">-- بارگذاری...</option>');
        $.get(ajaxurl, { action: 'xcrm_get_groups', nonce: statsNonce }, function(response) {
            var html = '<option value="0">-- انتخاب گروه --</option>';
            if (response.success && response.data) {
                var items = response.data.results || response.data;
                if (Array.isArray(items)) {
                    items.forEach(function(g) {
                        html += '<option value="' + g.id + '">' + g.name + '</option>';
                    });
                }
            }
            $select.html(html);
            if (selected && selected !== '0') {
                $select.val(selected);
            }
            if (callback) callback();
        }).fail(function() {
            $select.html('<option value="0">-- انتخاب گروه --</option>');
            if (callback) callback();
        });
    }

    // لود اولیه مراحل
    function loadStages(pipelineId, selected) {
        var $select = $('#xcrm_stage_id');
        if (!pipelineId || pipelineId === '0') {
            $select.html('<option value="0">-- انتخاب مرحله --</option>');
            return;
        }
        $select.html('<option value="0">-- بارگذاری...</option>');
        $.get(ajaxurl, { action: 'xcrm_get_pipeline_stages', nonce: statsNonce, pipeline_id: pipelineId }, function(response) {
            var html = '<option value="0">-- انتخاب مرحله --</option>';
            if (response.success && response.data) {
                var items = response.data.results || response.data;
                if (Array.isArray(items)) {
                    items.forEach(function(s) {
                        html += '<option value="' + s.id + '">' + s.name + '</option>';
                    });
                }
            }
            $select.html(html);
            if (selected && selected !== '0') {
                $select.val(selected);
            }
        }).fail(function() {
            $select.html('<option value="0">-- انتخاب مرحله --</option>');
        });
    }

    // لود اولیه
    loadPipelines(selectedPipeline);
    loadGroups(selectedGroup);
    if (selectedPipeline && selectedPipeline !== '0') {
        loadStages(selectedPipeline, selectedStage);
    }

    // تغییر پایپلاین → آپدیت مرحله
    $('#xcrm_pipeline_id').on('change', function() {
        var pipelineId = $(this).val();
        loadStages(pipelineId, '0');
    });

    // دکمه‌های به‌روزرسانی
    $('#xcrm-refresh-pipelines').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).text('⟳');
        var currentPipeline = $('#xcrm_pipeline_id').val();
        var currentStage = $('#xcrm_stage_id').val();
        loadPipelines(currentPipeline, function() {
            loadStages($('#xcrm_pipeline_id').val(), currentStage);
            $btn.prop('disabled', false).text('⟳');
        });
    });

    $('#xcrm-refresh-groups').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).text('⟳');
        loadGroups($('#xcrm_group_id').val(), function() {
            $btn.prop('disabled', false).text('⟳');
        });
    });
});
