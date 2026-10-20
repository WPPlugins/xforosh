jQuery(document).ready(function($) {
    var settingsNonce = xcrmPage.statsNonce;
    var sdkNonce = xcrmPage.sdkNonce;
    var syncNonce = xcrmPage.syncNonce;

    // Install SDK
    $('#xcrm-install-sdk').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال نصب...');
        $.post(ajaxurl, { action: 'xcrm_install_sdk', nonce: sdkNonce }, function(response) {
            if (response.success) {
                showMsg('success', response.data.message);
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showMsg('danger', response.data.message || 'خطا در نصب SDK');
                $btn.prop('disabled', false).text('نصب SDK');
            }
        }).fail(function() {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.prop('disabled', false).text('نصب SDK');
        });
    });

    // Recheck SDK
    $('#xcrm-recheck-sdk').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال بررسی...');
        $.post(ajaxurl, { action: 'xcrm_recheck_sdk', nonce: sdkNonce }, function(response) {
            if (response.success) {
                showMsg('success', response.data.message);
                setTimeout(function() { location.reload(); }, 1000);
            } else {
                showMsg('danger', response.data.message || 'خطا در بررسی');
                $btn.prop('disabled', false).text('بازبینی مجدد');
            }
        }).fail(function() {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.prop('disabled', false).text('بازبینی مجدد');
        });
    });

    // Sync Users
    $('#xcrm-sync-users').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال همگام‌سازی...');
        $('#xcrm-sync-progress').removeClass('xcrm-hidden');
        syncBatch(0);
    });

    function syncBatch(offset) {
        $.post(ajaxurl, { action: 'xcrm_sync_users', nonce: syncNonce, offset: offset }, function(response) {
            if (response.success) {
                var d = response.data;
                $('#xcrm-sync-status').text(d.message);
                $('#xcrm-sync-bar').css('width', d.percent + '%');
                $('#xcrm-sync-percent').text(d.percent + '%');
                if (d.has_more) {
                    syncBatch(d.offset);
                } else {
                    $('#xcrm-sync-users').prop('disabled', false).text('شروع همگام‌سازی');
                    $('#xcrm-sync-status').text('همگام‌سازی کامل شد!');
                }
            } else {
                showMsg('danger', response.data.message || 'خطا در همگام‌سازی');
                $('#xcrm-sync-users').prop('disabled', false).text('شروع همگام‌سازی');
            }
        }).fail(function() {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $('#xcrm-sync-users').prop('disabled', false).text('شروع همگام‌سازی');
        });
    }

    // Logout
    $('#xcrm-logout').on('click', function() {
        if (!confirm('آیا مطمئن هستید؟ اتصال قطع خواهد شد و فرایند راه‌اندازی مجدداً نمایش داده می‌شود.')) return;
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال قطع اتصال...');
        $.post(ajaxurl, { action: 'xcrm_logout', nonce: settingsNonce }, function(response) {
            if (response.success) {
                showMsg('success', 'اتصال قطع شد');
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showMsg('danger', response.data.message || 'خطا');
                $btn.prop('disabled', false).text('Disconnect');
            }
        }).fail(function() {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.prop('disabled', false).text('Disconnect');
        });
    });

    function showMsg(type, msg) {
        var html = '<div class="xcrm-insight xcrm-insight--' + type + '"><div class="xcrm-insight-body">' + msg + '</div></div>';
        $('#xcrm-settings-message').html(html).removeClass('xcrm-hidden');
        setTimeout(function() { $('#xcrm-settings-message').addClass('xcrm-hidden'); }, 5000);
    }
});
