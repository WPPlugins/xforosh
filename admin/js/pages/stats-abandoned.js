jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false; // single in-flight request per screen
    var terms = (window.xcrmAnalytics && xcrmAnalytics.terms) || {};

    function load() {
        // Integration gate: no WooCommerce → setup state (banner is server-rendered),
        // never an empty cart table pretending to be "no data".
        var integrations = (window.xcrmAnalytics && xcrmAnalytics.integrations) || {};
        if (integrations.woocommerce === false) {
            $('#xcrm-skeleton-kpi, #xcrm-skeleton-table').remove();
            $('#xcrm-content, #xcrm-empty-state, #xcrm-error-state').addClass('xcrm-hidden');
            return;
        }
        if (loading) return; // no duplicate initial/retry requests
        loading = true;
        var $retry = $('#xcrm-retry-btn');
        $retry.addClass('is-loading').prop('disabled', true);
        $.get(ajaxurl, { action: 'xcrm_get_abandoned_data', nonce: nonce })
            .done(function (response) {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-table']);
                if (response.success && response.data) {
                    var data = response.data;
                    var hasCarts = data.carts && data.carts.length > 0;
                    if (!hasCarts && (!data.summary || data.summary.total_count === 0)) {
                        A.showEmpty();
                        return;
                    }
                    renderKPIs(data.summary);
                    if (hasCarts) renderTable(data.carts);
                    A.showContent();
                } else {
                    A.showError(response.data && response.data.message);
                }
            })
            .fail(function () {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-table']);
                A.showError();
            })
            .always(function () {
                loading = false;
                $retry.removeClass('is-loading').prop('disabled', false);
            });
    }

    function renderKPIs(s) {
        if (!s) return;
        A.renderKPIs($('#xcrm-kpi-grid'), [
            { label: terms.abandonment || 'سبد رهاشده', value: A.formatNumber(s.total_count), unit: '', context: 'تعداد کل' },
            { label: 'ارزش کل', value: A.formatCurrency(s.total_value), unit: 'تومان', context: 'مبلغ رهاشده' },
            { label: 'میانگین ارزش', value: A.formatCurrency(s.avg_value), unit: 'تومان', context: 'به ازای هر سبد' }
        ]);
    }

    function renderTable(carts) {
        var html = '';
        carts.forEach(function (c) {
            html += '<tr>';
            html += '<td><div class="xcrm-table-cell-primary">' + A.esc(c.user_name) + '</div>' +
                '<div class="xcrm-table-cell-muted xcrm-ltr">' + A.esc(c.user_email) + '</div></td>';
            html += '<td>' + A.badge('info', A.formatNumber(c.items_count) + ' قلم') +
                '<div class="xcrm-table-cell-muted" style="margin-top:4px;max-width:200px">' + A.esc(c.items_summary) + '</div></td>';
            html += '<td class="xcrm-table-cell-number xcrm-table-cell-highlight">' + A.formatCurrency(c.total_value) + '</td>';
            html += '<td><div style="font-size:12.5px">' + A.esc(c.abandoned_at) + '</div>' +
                '<div style="margin-top:4px">' + A.badge('danger', A.formatNumber(c.hours_ago) + ' ساعت پیش') + '</div></td>';
            html += '</tr>';
        });
        $('#xcrm-abandoned-tbody').html(html);
    }

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-retry-btn', load);
    load();
});
