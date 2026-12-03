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
        $.get(ajaxurl, { action: 'xcrm_get_traffic_data', nonce: nonce })
            .done(function (response) {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-insight', '#xcrm-skeleton-table']);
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
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-insight', '#xcrm-skeleton-table']);
                A.showError();
            })
            .always(function () {
                loading = false;
                $retry.removeClass('is-loading').prop('disabled', false);
            });
    }

    function renderKPIs(data) {
        var totalVisits = 0, totalEvents = 0, maxRate = 0;
        data.sources.forEach(function (s) {
            totalVisits += s.visits || 0;
            totalEvents += s.events || 0;
            if (s.conversion_rate > maxRate) maxRate = s.conversion_rate;
        });

        A.renderKPIs($('#xcrm-kpi-grid'), [
            { label: 'کل بازدیدها', value: A.formatNumber(totalVisits), unit: '', context: 'از تمام منابع' },
            { label: 'کل رویدادها', value: A.formatNumber(totalEvents), unit: '', context: 'رویداد ثبت شده توسط SDK' },
            { label: 'بهترین تعامل', value: A.formatNumber(maxRate), unit: '', context: 'بیشترین نرخ تعامل' }
        ]);
    }

    function renderInsight(data) {
        if (!data.comparison) return;
        $('#xcrm-insight-container').html(A.insight('info', 'تحلیل ترافیک', data.comparison));
    }

    function renderTable(data) {
        var maxEvents = 0;
        data.sources.forEach(function (s) { if (s.events > maxEvents) maxEvents = s.events; });

        var html = '';
        data.sources.forEach(function (s) {
            var rate = s.conversion_rate || 0;
            var barW = maxEvents > 0 ? ((s.events / maxEvents) * 100) : 0;
            var badge = rate >= 100 ? 'success' : rate >= 50 ? 'warning' : 'neutral';
            html += '<tr>';
            html += '<td class="xcrm-table-cell-primary">' + A.esc(s.name) + '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatNumber(s.visits) + '</td>';
            html += '<td class="xcrm-table-cell-number">' + A.formatNumber(s.events) + '</td>';
            html += '<td>' + A.badge(badge, A.formatNumber(rate)) + '</td>';
            html += '<td><div class="xcrm-conversion-bar"><div class="xcrm-conversion-bar-track"><div class="xcrm-conversion-bar-fill" style="width:' + barW + '%"></div></div></div></td>';
            html += '</tr>';
        });
        $('#xcrm-traffic-tbody').html(html);
    }

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-retry-btn', load);
    load();
});
