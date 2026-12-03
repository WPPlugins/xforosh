jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var statsNonce = xcrmPage.statsNonce;
    var sdkNonce = xcrmPage.sdkNonce;
    var syncNonce = xcrmPage.syncNonce;

    function showMsg(type, msg) {
        var variant = type === 'success' ? 'success' : 'danger';
        // Map legacy 'danger' naming onto the insight danger variant.
        $('#xcrm-settings-message')
            .html(A.insight(variant, null, msg))
            .removeClass('xcrm-hidden');
        setTimeout(function () {
            $('#xcrm-settings-message').addClass('xcrm-hidden');
        }, 5000);
    }

    // Install SDK
    $('#xcrm-install-sdk').on('click', function () {
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('در حال نصب...');
        $.post(ajaxurl, { action: 'xcrm_install_sdk', nonce: sdkNonce }, function (response) {
            if (response.success) {
                showMsg('success', response.data.message);
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                showMsg('danger', response.data.message || 'خطا در نصب SDK');
                $btn.removeClass('is-loading').prop('disabled', false).text('نصب SDK');
            }
        }).fail(function () {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.removeClass('is-loading').prop('disabled', false).text('نصب SDK');
        });
    });

    // Recheck SDK
    $('#xcrm-recheck-sdk').on('click', function () {
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('در حال بررسی...');
        $.post(ajaxurl, { action: 'xcrm_recheck_sdk', nonce: sdkNonce }, function (response) {
            if (response.success) {
                showMsg('success', response.data.message);
                setTimeout(function () { location.reload(); }, 1000);
            } else {
                showMsg('danger', response.data.message || 'خطا در بررسی');
                $btn.removeClass('is-loading').prop('disabled', false).text('بازبینی مجدد');
            }
        }).fail(function () {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.removeClass('is-loading').prop('disabled', false).text('بازبینی مجدد');
        });
    });

    // Sync Users
    $('#xcrm-sync-users').on('click', function () {
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('در حال همگام‌سازی...');
        $('#xcrm-sync-progress').removeClass('xcrm-hidden');
        syncBatch(0);
    });

    function syncBatch(offset) {
        $.post(ajaxurl, { action: 'xcrm_sync_users', nonce: syncNonce, offset: offset }, function (response) {
            if (response.success) {
                var d = response.data;
                $('#xcrm-sync-status').text(d.message);
                $('#xcrm-sync-bar').css('width', d.percent + '%');
                $('#xcrm-sync-percent').text(d.percent + '%');
                if (d.has_more) {
                    syncBatch(d.offset);
                } else {
                    $('#xcrm-sync-users')
                        .removeClass('is-loading')
                        .prop('disabled', false).text('شروع همگام‌سازی');
                    $('#xcrm-sync-status').text('همگام‌سازی کامل شد!');
                }
            } else {
                showMsg('danger', response.data.message || 'خطا در همگام‌سازی');
                $('#xcrm-sync-users')
                    .removeClass('is-loading')
                    .prop('disabled', false).text('شروع همگام‌سازی');
            }
        }).fail(function () {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $('#xcrm-sync-users')
                .removeClass('is-loading')
                .prop('disabled', false).text('شروع همگام‌سازی');
        });
    }

    // Logout
    $('#xcrm-logout').on('click', function () {
        if (!confirm('آیا مطمئن هستید؟ اتصال قطع خواهد شد و فرایند راه‌اندازی مجدداً نمایش داده می‌شود.')) return;
        var $btn = $(this);
        var originalLabel = $btn.html();
        $btn.addClass('is-loading').prop('disabled', true).text('در حال قطع اتصال...');
        $.post(ajaxurl, { action: 'xcrm_logout', nonce: statsNonce }, function (response) {
            if (response.success) {
                showMsg('success', 'اتصال قطع شد');
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                showMsg('danger', response.data.message || 'خطا');
                $btn.removeClass('is-loading').prop('disabled', false).html(originalLabel);
            }
        }).fail(function () {
            showMsg('danger', 'خطا در ارتباط با سرور');
            $btn.removeClass('is-loading').prop('disabled', false).html(originalLabel);
        });
    });

    // Demo toggle (settings also renders one)
    A.bindDemoToggle(statsNonce);

    // ── Company profile & category management ──────────────────
    var settingsSelection = null;
    var categoryPicker = null;

    function renderCategoryNote(state, industry) {
        var $note = $('#xcrm-category-state-note');
        if (state === 'configured') {
            $note.addClass('xcrm-hidden').empty();
            return;
        }
        var msg = '';
        if (state === 'missing') {
            msg = 'هنوز دسته‌بندی‌ای ثبت نشده است — برای دریافت تحلیل صنعتی، دسته‌بندی را انتخاب کنید.';
        } else if (state === 'inactive') {
            msg = 'دسته‌بندی فعلی غیرفعال شده است — لطفاً دسته‌بندی جدیدی انتخاب کنید.';
        } else if (state === 'unknown') {
            msg = 'دسته‌بندی ثبت‌شده در فهرست فعلی یافت نشد.';
        } else if (state === 'unavailable') {
            msg = 'اطلاعات دسته‌بندی از سرور دریافت نشد؛ بعداً دوباره بررسی کنید.';
        }
        if (msg) {
            $note.html(A.insight('warning', null, msg)).removeClass('xcrm-hidden');
            $('#xcrm-change-category').show();
        }
    }

    function loadCompanyContext() {
        $.post(ajaxurl, { action: 'xcrm_get_company_context', nonce: statsNonce })
            .done(function (res) {
                $('#xcrm-company-profile-loading').addClass('xcrm-hidden');
                if (!res || !res.success) {
                    $('#xcrm-company-profile-loading')
                        .text((res && res.data && res.data.message) || 'خطا در دریافت اطلاعات شرکت')
                        .removeClass('xcrm-hidden');
                    return;
                }
                var d = res.data;
                var cat = d.category || {};
                var company = d.company || {};

                $('#xcrm-company-name').text(company.name || '—');
                $('#xcrm-change-category').show();

                if (cat.category_state === 'configured') {
                    $('#xcrm-company-category').text(
                        (cat.sub_name || cat.sub_code || '—') +
                        (cat.main_name ? ' — ' + cat.main_name : '')
                    );
                    $('#xcrm-company-category-desc').text(cat.sub_description || d.industry || '');
                } else {
                    $('#xcrm-company-category').html(
                        A.badge('warning', 'تعریف نشده')
                    );
                    $('#xcrm-company-category-desc').text('');
                }
                renderCategoryNote(cat.category_state, d.industry);
                $('#xcrm-company-profile-view').removeClass('xcrm-hidden');
            })
            .fail(function () {
                $('#xcrm-company-profile-loading').text('خطا در ارتباط با سرور');
            });
    }

    $('#xcrm-change-category').on('click', function () {
        var $change = $('#xcrm-category-change');
        $change.removeClass('xcrm-hidden');
        $('#xcrm-settings-cat-error').addClass('xcrm-hidden');
        if (!categoryPicker) {
            categoryPicker = A.initCategoryPicker({
                nonce: statsNonce,
                onSelect: function (sel) {
                    settingsSelection = sel;
                    $('#xcrm-save-category').prop('disabled', !sel);
                }
            });
        } else {
            categoryPicker.reload();
        }
        var panel = $change[0];
        if (panel && typeof panel.scrollIntoView === 'function') {
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });

    $('#xcrm-cancel-category').on('click', function () {
        $('#xcrm-category-change').addClass('xcrm-hidden');
    });

    $('#xcrm-save-category').on('click', function () {
        if (!settingsSelection) return;
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('در حال ذخیره...');
        $('#xcrm-settings-cat-error').addClass('xcrm-hidden');
        A.saveCompanyCategory(settingsSelection.subId, statsNonce)
            .done(function (res) {
                if (res && res.success) {
                    A.toast('success', 'دسته‌بندی به‌روز شد — داشبورد و ناوبری متناسب با حوزه جدید می‌چینند');
                    setTimeout(function () { location.reload(); }, 1100);
                } else {
                    $btn.removeClass('is-loading').prop('disabled', false).text('ذخیره دسته‌بندی جدید');
                    $('#xcrm-settings-cat-error')
                        .html(A.insight('danger', null, (res && res.data && res.data.message) || 'خطا در ذخیره'))
                        .removeClass('xcrm-hidden');
                }
            })
            .fail(function () {
                $btn.removeClass('is-loading').prop('disabled', false).text('ذخیره دسته‌بندی جدید');
                $('#xcrm-settings-cat-error')
                    .html(A.insight('danger', null, 'خطا در ارتباط با سرور'))
                    .removeClass('xcrm-hidden');
            });
    });

    loadCompanyContext();
});
