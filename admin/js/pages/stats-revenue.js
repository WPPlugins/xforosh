jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false; // single in-flight request per screen
    var terms = (window.xcrmAnalytics && xcrmAnalytics.terms) || {};

    function load() {
        if (loading) return; // no duplicate initial/retry requests
        loading = true;
        var $retry = $('#xcrm-retry-btn');
        $retry.addClass('is-loading').prop('disabled', true);
        $.get(ajaxurl, { action: 'xcrm_get_revenue_data', nonce: nonce })
            .done(function (response) {
                A.hideSkeletons();
                if (response.success && response.data) {
                    var data = response.data;
                    if (!data.sources || data.sources.length === 0) {
                        A.showEmpty();
                        return;
                    }
                    renderKPIs(data);
                    renderInsight(data);
                    renderTable(data);
                    A.showContent();
                } else {
                    A.showError(response.data && response.data.message);
                }
            })
            .fail(function () {
                A.hideSkeletons();
                A.showError();
            })
            .always(function () {
                loading = false;
                $retry.removeClass('is-loading').prop('disabled', false);
            });
    }

    function renderKPIs(data) {
        var totalRevenue = data.total_revenue || 0;
        var totalPurchases = 0;
        var totalVisits = 0;
        var bestSource = data.best_source || '—';

        (data.sources || []).forEach(function (s) {
            totalPurchases += s.purchases || 0;
            totalVisits += s.visits || 0;
        });

        var avgConversion = totalVisits > 0 ? ((totalPurchases / totalVisits) * 100).toFixed(2) : '0';

        A.renderKPIs($('#xcrm-kpi-grid'), [
            { label: 'کل درآمد', value: A.formatCurrency(totalRevenue), unit: 'تومان', context: 'مجموع درآمد از تمام منابع' },
            { label: 'بهترین منبع', value: bestSource, unit: '', context: 'بیشترین درآمد را تولید کرده' },
            { label: 'کل خریدها', value: A.formatNumber(totalPurchases), unit: 'سفارش', context: 'از ' + A.formatNumber(totalVisits) + ' بازدید' },
            { label: 'نرخ ' + (terms.conversion || 'تبدیل'), value: avgConversion, unit: '%', context: 'بازدید به ' + (terms.conversion || 'تبدیل') }
        ]);
    }

    function renderInsight(data) {
        if (!data.comparison) return;
        $('#xcrm-insight-container').html(A.insight('success', 'تحلیل هوشمند', data.comparison));
    }

    function renderTable(data) {
        var sources = data.sources || [];
        var maxRevenue = 0;
        sources.forEach(function (s) {
            if (s.revenue > maxRevenue) maxRevenue = s.revenue;
        });

        var html = '';
        sources.forEach(function (source) {
            var convRate = source.visits > 0 ? ((source.purchases / source.visits) * 100).toFixed(2) : '0';
            var barWidth = maxRevenue > 0 ? ((source.revenue / maxRevenue) * 100) : 0;
            var isTop = source.name === data.best_source;

            html += '<tr>';
            html += '<td><span class="xcrm-table-cell-primary">' + A.esc(source.name) + '</span>';
            if (isTop) html += ' ' + A.badge('primary', 'بهترین');
            html += '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatNumber(source.visits) + '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatNumber(source.add_to_cart) + '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatNumber(source.purchases) + '</td>';
            html += '<td>';
            html += '<div class="xcrm-table-cell-primary xcrm-table-cell-number">' + A.formatCurrency(source.revenue) + '</div>';
            html += '<div class="xcrm-conversion-bar"><div class="xcrm-conversion-bar-track"><div class="xcrm-conversion-bar-fill" style="width:' + barWidth + '%"></div></div></div>';
            html += '</td>';
            html += '<td>' + A.badge(getConversionBadge(convRate), convRate + '%') + '</td>';
            html += '</tr>';
        });

        $('#xcrm-revenue-tbody').html(html);
    }

    function getConversionBadge(rate) {
        var r = parseFloat(rate);
        if (r >= 3) return 'success';
        if (r >= 1.5) return 'warning';
        return 'neutral';
    }

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-retry-btn', load);
    load();
});
