jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var startTime = Date.now();

    $.get(ajaxurl, { action: 'xcrm_get_traffic_data', nonce: nonce })
        .done(function(response) {
            setTimeout(function() {
                hideSkeletons();
                if (response.success && response.data) {
                    var data = response.data;
                    if (!data.sources || data.sources.length === 0) {
                        $('#xcrm-empty-state').removeClass('xcrm-hidden');
                        return;
                    }
                    renderKPIs(data);
                    renderInsight(data);
                    renderTable(data);
                    $('#xcrm-content').removeClass('xcrm-hidden');
                } else {
                    $('#xcrm-error-state').removeClass('xcrm-hidden');
                }
            }, Math.max(0, 800 - (Date.now() - startTime)));
        })
        .fail(function() { hideSkeletons(); $('#xcrm-error-state').removeClass('xcrm-hidden'); });

    function hideSkeletons() { $('#xcrm-skeleton-kpi, #xcrm-skeleton-insight, #xcrm-skeleton-table').remove(); }

    function renderKPIs(data) {
        var totalVisits = 0, totalEvents = 0, maxRate = 0;
        data.sources.forEach(function(s) {
            totalVisits += s.visits || 0;
            totalEvents += s.events || 0;
            if (s.conversion_rate > maxRate) maxRate = s.conversion_rate;
        });
        var kpis = [
            { label: 'کل بازدیدها', value: fmt(totalVisits), unit: '', context: 'از تمام منابع' },
            { label: 'کل رویدادها', value: fmt(totalEvents), unit: '', context: 'رویداد ثبت شده توسط SDK' },
            { label: 'بهترین تعامل', value: fmt(maxRate), unit: '', context: 'بیشترین نرخ تعامل' }
        ];
        var html = '';
        kpis.forEach(function(k) {
            html += '<div class="xcrm-kpi"><div class="xcrm-kpi-label">' + k.label + '</div><div class="xcrm-kpi-value">' + k.value;
            if (k.unit) html += '<span class="xcrm-kpi-unit">' + k.unit + '</span>';
            html += '</div>';
            if (k.context) html += '<div class="xcrm-kpi-context">' + k.context + '</div>';
            html += '</div>';
        });
        $('#xcrm-kpi-grid').html(html);
    }

    function renderInsight(data) {
        if (!data.comparison) return;
        var html = '<div class="xcrm-insight xcrm-insight--info">';
        html += '<div class="xcrm-insight-header"><div class="xcrm-insight-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div>';
        html += '<div class="xcrm-insight-title">تحلیل ترافیک</div></div>';
        html += '<div class="xcrm-insight-body">' + data.comparison + '</div></div>';
        $('#xcrm-insight-container').html(html);
    }

    function renderTable(data) {
        var maxEvents = 0;
        data.sources.forEach(function(s) { if (s.events > maxEvents) maxEvents = s.events; });
        var html = '';
        data.sources.forEach(function(s) {
            var rate = s.conversion_rate || 0;
            var barW = maxEvents > 0 ? ((s.events / maxEvents) * 100) : 0;
            var badge = rate >= 100 ? 'xcrm-badge--success' : rate >= 50 ? 'xcrm-badge--warning' : 'xcrm-badge--neutral';
            html += '<tr><td class="xcrm-table-cell-primary">' + s.name + '</td>';
            html += '<td class="xcrm-table-cell-number">' + fmt(s.visits) + '</td>';
            html += '<td class="xcrm-table-cell-number">' + fmt(s.events) + '</td>';
            html += '<td><span class="xcrm-badge ' + badge + '">' + fmt(rate) + '</span></td>';
            html += '<td><div class="xcrm-conversion-bar"><div class="xcrm-conversion-bar-track"><div class="xcrm-conversion-bar-fill" style="width:' + barW + '%"></div></div></div></td></tr>';
        });
        $('#xcrm-traffic-tbody').html(html);
    }

    function fmt(n) { return n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ','); }

    // Demo toggle
    $('#xcrm-fake-data-toggle').on('change', function() {
        $.post(ajaxurl, { action: 'xcrm_toggle_demo_mode', nonce: nonce }, function(response) {
            if (response.success) {
                location.reload();
            }
        });
    });
});
