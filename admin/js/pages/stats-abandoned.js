jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var startTime = Date.now();

    $.get(ajaxurl, { action: 'xcrm_get_abandoned_data', nonce: nonce })
        .done(function(response) {
            setTimeout(function() {
                $('#xcrm-skeleton-kpi, #xcrm-skeleton-table').remove();
                if (response.success && response.data) {
                    var data = response.data;
                    var hasCarts = data.carts && data.carts.length > 0;
                    if (!hasCarts && (!data.summary || data.summary.total_count === 0)) {
                        $('#xcrm-empty-state').removeClass('xcrm-hidden');
                        return;
                    }
                    renderKPIs(data.summary);
                    if (hasCarts) renderTable(data.carts);
                    $('#xcrm-content').removeClass('xcrm-hidden');
                } else {
                    $('#xcrm-error-state').removeClass('xcrm-hidden');
                }
            }, Math.max(0, 800 - (Date.now() - startTime)));
        })
        .fail(function() { $('#xcrm-skeleton-kpi, #xcrm-skeleton-table').remove(); $('#xcrm-error-state').removeClass('xcrm-hidden'); });

    function renderKPIs(s) {
        if (!s) return;
        var kpis = [
            { label: 'سبد رهاشده', value: fmt(s.total_count), unit: '', context: 'تعداد کل' },
            { label: 'ارزش کل', value: fmtCurrency(s.total_value), unit: 'تومان', context: 'مبلغ رهاشده' },
            { label: 'میانگین ارزش', value: fmtCurrency(s.avg_value), unit: 'تومان', context: 'به ازای هر سبد' }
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

    function renderTable(carts) {
        var html = '';
        carts.forEach(function(c) {
            html += '<tr>';
            html += '<td><div class="xcrm-table-cell-primary">' + c.user_name + '</div><div class="xcrm-table-cell-muted">' + c.user_email + '</div></td>';
            html += '<td><span class="xcrm-badge xcrm-badge--info">' + c.items_count + ' قلم</span><div class="xcrm-table-cell-muted" style="margin-top:4px;max-width:200px">' + c.items_summary + '</div></td>';
            html += '<td class="xcrm-table-cell-number xcrm-table-cell-highlight">' + fmtCurrency(c.total_value) + '</td>';
            html += '<td><div style="font-size:var(--xcrm-text-sm)">' + c.abandoned_at + '</div><div class="xcrm-badge xcrm-badge--danger" style="margin-top:4px">' + c.hours_ago + ' ساعت پیش</div></td>';
            html += '</tr>';
        });
        $('#xcrm-abandoned-tbody').html(html);
    }

    function fmtCurrency(n) {
        if (n >= 1000000000) return (n / 1000000000).toFixed(1).replace(/\.0$/, '') + 'B';
        if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
        if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        return n.toString();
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
