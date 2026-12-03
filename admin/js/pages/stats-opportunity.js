jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false; // single in-flight request per screen

    function load() {
        if (loading) return; // no duplicate initial/retry requests
        loading = true;
        var $retry = $('#xcrm-retry-btn');
        $retry.addClass('is-loading').prop('disabled', true);
        $.get(ajaxurl, { action: 'xcrm_get_opportunity_data', nonce: nonce })
            .done(function (response) {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-table']);
                if (response.success && response.data) {
                    var data = response.data;
                    var hasProducts = data.products && data.products.length > 0;
                    var hasGeneral = data.general && data.general.length > 0;
                    if (!hasProducts && !hasGeneral) {
                        A.showEmpty();
                        return;
                    }
                    renderKPIs(data);
                    if (hasProducts) renderProducts(data.products);
                    if (hasGeneral) renderGeneral(data.general);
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

    function renderKPIs(data) {
        var products = data.products || [];
        var totalRevenue = 0;
        var totalViewers = 0;
        products.forEach(function (p) {
            totalRevenue += p.potential_revenue || 0;
            totalViewers += p.viewers_not_purchased || 0;
        });

        A.renderKPIs($('#xcrm-kpi-grid'), [
            { label: 'درآمد بالقوه', value: A.formatCurrency(totalRevenue), unit: 'تومان', context: 'از محصولات شناسایی شده' },
            { label: 'بازدیدکنندگان بدون خرید', value: A.formatNumber(totalViewers), unit: 'نفر', context: 'فرصت بازگرداندن' }
        ]);
    }

    function renderProducts(products) {
        var html = '';
        products.forEach(function (p) {
            html += '<tr>';
            html += '<td><div class="xcrm-table-cell-primary">' + A.esc(p.product_name) + '</div>' +
                '<div class="xcrm-table-cell-muted">' + A.formatNumber(p.price) + ' تومان</div></td>';
            html += '<td>' + A.badge('warning', A.formatNumber(p.viewers_not_purchased) + ' نفر') + '</td>';
            html += '<td>' + A.badge('danger', A.formatNumber(p.cart_abandoners) + ' نفر') + '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatCurrency(p.potential_revenue) + '</td>';
            html += '<td><div class="xcrm-muted" style="font-size:12.5px">' + A.esc(p.suggestion) + '</div></td>';
            html += '</tr>';
        });
        $('#xcrm-opp-products-tbody').html(html);
    }

    function renderGeneral(opps) {
        var html = '';
        opps.forEach(function (o) {
            html += '<div class="xcrm-card xcrm-card-body">';
            html += '<div class="xf-flex xf-items-center xf-gap-2 xf-mb-3">';
            html += '<span class="xcrm-stats-card-icon xcrm-icon-tint--warn" style="width:36px;height:36px" aria-hidden="true">' +
                '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg></span>';
            html += '<h4 style="margin:0;font-size:14px;font-weight:700">' + A.esc(o.title) + '</h4></div>';
            html += '<p style="margin:0 0 14px;font-size:13px;line-height:1.9" class="xcrm-secondary-text">' + A.esc(o.description) + '</p>';
            html += '<div class="xf-flex xf-justify-end" style="padding-top:12px;border-top:1px solid var(--xcrm-border)">';
            html += '<span style="font-size:13px;color:var(--xcrm-success);font-weight:700">' +
                A.formatCurrency(o.potential_revenue) + ' تومان</span></div></div>';
        });
        $('#xcrm-opp-general-grid').html(html);
    }

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-retry-btn', load);
    load();
});
