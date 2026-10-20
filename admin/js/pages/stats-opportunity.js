jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var startTime = Date.now();

    $.get(ajaxurl, { action: 'xcrm_get_opportunity_data', nonce: nonce })
        .done(function(response) {
            setTimeout(function() {
                $('#xcrm-skeleton-kpi, #xcrm-skeleton-table').remove();
                if (response.success && response.data) {
                    var data = response.data;
                    var hasProducts = data.products && data.products.length > 0;
                    var hasGeneral = data.general && data.general.length > 0;
                    if (!hasProducts && !hasGeneral) {
                        $('#xcrm-empty-state').removeClass('xcrm-hidden');
                        return;
                    }
                    renderKPIs(data);
                    if (hasProducts) renderProducts(data.products);
                    if (hasGeneral) renderGeneral(data.general);
                    $('#xcrm-content').removeClass('xcrm-hidden');
                } else {
                    $('#xcrm-error-state').removeClass('xcrm-hidden');
                }
            }, Math.max(0, 800 - (Date.now() - startTime)));
        })
        .fail(function() { $('#xcrm-skeleton-kpi, #xcrm-skeleton-table').remove(); $('#xcrm-error-state').removeClass('xcrm-hidden'); });

    function renderKPIs(data) {
        var products = data.products || [];
        var totalRevenue = 0;
        var totalViewers = 0;
        products.forEach(function(p) {
            totalRevenue += p.potential_revenue || 0;
            totalViewers += p.viewers_not_purchased || 0;
        });
        var kpis = [
            { label: 'درآمد بالقوه', value: fmtCurrency(totalRevenue), unit: 'تومان', context: 'از محصولات شناسایی شده' },
            { label: 'بازدیدکنندگان بدون خرید', value: fmt(totalViewers), unit: 'نفر', context: 'فرصت بازگرداندن' }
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

    function renderProducts(products) {
        var html = '';
        products.forEach(function(p) {
            html += '<tr>';
            html += '<td><div class="xcrm-table-cell-primary">' + p.product_name + '</div><div class="xcrm-table-cell-muted">' + fmt(p.price) + ' تومان</div></td>';
            html += '<td><span class="xcrm-badge xcrm-badge--warning">' + p.viewers_not_purchased + ' نفر</span></td>';
            html += '<td><span class="xcrm-badge xcrm-badge--danger">' + p.cart_abandoners + ' نفر</span></td>';
            html += '<td class="xcrm-table-cell-number">' + fmtCurrency(p.potential_revenue) + '</td>';
            html += '<td><div style="font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">' + p.suggestion + '</div></td>';
            html += '</tr>';
        });
        $('#xcrm-opp-products-tbody').html(html);
    }

    function renderGeneral(opps) {
        var html = '';
        opps.forEach(function(o) {
            html += '<div style="background:var(--xcrm-bg);border:1px solid var(--xcrm-border);border-radius:var(--xcrm-radius-lg);padding:var(--xcrm-space-5)">';
            html += '<div style="display:flex;align-items:center;gap:var(--xcrm-space-2);margin-bottom:var(--xcrm-space-3)">';
            html += '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--xcrm-warning)" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>';
            html += '<h4 style="margin:0;font-size:var(--xcrm-text-md);font-weight:600">' + o.title + '</h4></div>';
            html += '<p style="margin:0 0 var(--xcrm-space-4) 0;font-size:var(--xcrm-text-sm);color:var(--xcrm-text-secondary);line-height:1.6">' + o.description + '</p>';
            html += '<div style="display:flex;justify-content:flex-end;align-items:center;padding-top:var(--xcrm-space-3);border-top:1px solid var(--xcrm-border-light)">';
            html += '<span style="font-size:var(--xcrm-text-sm);color:var(--xcrm-success);font-weight:600">' + fmtCurrency(o.potential_revenue) + ' تومان</span>';
            html += '</div></div>';
        });
        $('#xcrm-opp-general-grid').html(html);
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
