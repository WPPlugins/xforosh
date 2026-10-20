jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var startTime = Date.now();

    $.get(ajaxurl, { action: 'xcrm_get_behavior_data', nonce: nonce })
        .done(function(response) {
            setTimeout(function() {
                $('#xcrm-skeleton-kpi, #xcrm-skeleton-funnel').remove();
                if (response.success && response.data) {
                    var data = response.data;
                    if (!data.funnel || data.funnel.length === 0) {
                        $('#xcrm-empty-state').removeClass('xcrm-hidden');
                        return;
                    }
                    renderKPIs(data);
                    renderFunnel(data);
                    renderDropoffs(data);
                    renderInsights(data);
                    $('#xcrm-content').removeClass('xcrm-hidden');
                } else {
                    $('#xcrm-error-state').removeClass('xcrm-hidden');
                }
            }, Math.max(0, 800 - (Date.now() - startTime)));
        })
        .fail(function() { $('#xcrm-skeleton-kpi, #xcrm-skeleton-funnel').remove(); $('#xcrm-error-state').removeClass('xcrm-hidden'); });

    function renderKPIs(data) {
        var f = data.funnel;
        var first = f[0] || { count: 0 };
        var last = f[f.length - 1] || { count: 0 };
        var convRate = first.count > 0 ? ((last.count / first.count) * 100).toFixed(1) : '0';
        var dropRate = data.drop_offs && data.drop_offs.length > 0 ? data.drop_offs[0].drop : 0;

        var kpis = [
            { label: 'کل بازدیدکنندگان', value: fmt(first.count), context: 'ورود به قیف' },
            { label: 'خرید نهایی', value: fmt(last.count), context: convRate + '% نرخ تبدیل کل' },
            { label: 'بیشترین ریزش', value: dropRate + '%', context: data.drop_offs && data.drop_offs.length > 0 ? data.drop_offs[0].from + ' → ' + data.drop_offs[0].to : '' }
        ];
        var html = '';
        kpis.forEach(function(k) {
            html += '<div class="xcrm-kpi"><div class="xcrm-kpi-label">' + k.label + '</div><div class="xcrm-kpi-value">' + k.value;
            html += '</div>';
            if (k.context) html += '<div class="xcrm-kpi-context">' + k.context + '</div>';
            html += '</div>';
        });
        $('#xcrm-kpi-grid').html(html);
    }

    function renderFunnel(data) {
        var maxCount = data.funnel[0].count || 1;
        var html = '<div class="xcrm-funnel">';
        data.funnel.forEach(function(stage) {
            var width = (stage.count / maxCount) * 100;
            html += '<div class="xcrm-funnel-stage">';
            html += '<div class="xcrm-funnel-label">' + stage.stage + '</div>';
            html += '<div class="xcrm-funnel-bar-wrapper">';
            html += '<div class="xcrm-funnel-bar" style="width:' + width + '%"></div>';
            html += '<div class="xcrm-funnel-count">' + fmt(stage.count) + '</div>';
            html += '<div class="xcrm-funnel-percentage">' + stage.percentage + '%</div>';
            html += '</div></div>';
        });
        html += '</div>';
        $('#xcrm-funnel').html(html);
    }

    function renderDropoffs(data) {
        if (!data.drop_offs || data.drop_offs.length === 0) {
            $('#xcrm-dropoffs-container').addClass('xcrm-hidden');
            return;
        }
        var html = '';
        data.drop_offs.forEach(function(d) {
            var cls = d.drop > 50 ? 'xcrm-badge--danger' : d.drop > 30 ? 'xcrm-badge--warning' : 'xcrm-badge--neutral';
            html += '<tr>';
            html += '<td class="xcrm-table-cell-primary">' + d.from + '</td>';
            html += '<td class="xcrm-table-cell-primary">' + d.to + '</td>';
            html += '<td><span class="xcrm-badge ' + cls + '">' + d.drop + '%</span></td>';
            html += '<td>' + d.description + '</td></tr>';
        });
        $('#xcrm-dropoffs-tbody').html(html);
    }

    function renderInsights(data) {
        if (!data.insights) return;
        var html = '<div class="xcrm-data-section"><div class="xcrm-data-section-header"><div><h2 class="xcrm-data-section-title">تحلیل رفتار</h2></div></div><div class="xcrm-data-section-body"><div style="display:flex;flex-direction:column;gap:var(--xcrm-space-3)">';
        Object.values(data.insights).forEach(function(insight) {
            html += '<div class="xcrm-insight xcrm-insight--info">';
            html += '<div class="xcrm-insight-header"><div class="xcrm-insight-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div>';
            html += '<div class="xcrm-insight-title">نکته</div></div>';
            html += '<div class="xcrm-insight-body">' + insight + '</div></div>';
        });
        html += '</div></div></div>';
        $('#xcrm-insights-container').html(html);
    }

    $('#xcrm-search-product-behavior').on('click', function() {
        var productId = $('#xcrm-product-id-input').val().trim();
        if (!productId) { alert('شناسه محصول را وارد کنید'); return; }
        var $btn = $(this);
        $btn.prop('disabled', true).text('در حال بررسی...');

        $.get(ajaxurl, { action: 'xcrm_get_product_behavior', nonce: nonce, product_id: productId })
            .done(function(response) {
                $btn.prop('disabled', false).text('بررسی رفتار');
                if (response.success && response.data) {
                    var d = response.data;
                    var html = '';
                    if (d.product) {
                        html += '<div style="margin-bottom:var(--xcrm-space-4)"><h3 style="margin:0 0 var(--xcrm-space-1) 0;font-size:var(--xcrm-text-lg);font-weight:600">' + d.product.name + '</h3>';
                        html += '<p style="margin:0;font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">' + fmt(d.product.price) + ' تومان · ' + d.product.category + '</p></div>';
                    }
                    if (d.funnel) {
                        var maxC = d.funnel[0].count || 1;
                        html += '<div class="xcrm-funnel">';
                        d.funnel.forEach(function(s) {
                            var w = (s.count / maxC) * 100;
                            html += '<div class="xcrm-funnel-stage"><div class="xcrm-funnel-label">' + s.stage + '</div>';
                            html += '<div class="xcrm-funnel-bar-wrapper"><div class="xcrm-funnel-bar" style="width:' + w + '%"></div>';
                            html += '<div class="xcrm-funnel-count">' + fmt(s.count) + '</div>';
                            html += '<div class="xcrm-funnel-percentage">' + s.percentage + '%</div></div></div>';
                        });
                        html += '</div>';
                    }
                    if (d.insights) {
                        html += '<div class="xcrm-data-section" style="margin-top:var(--xcrm-space-5)"><div class="xcrm-data-section-header"><h2 class="xcrm-data-section-title">تحلیل این محصول</h2></div><div class="xcrm-data-section-body"><div style="display:flex;flex-direction:column;gap:var(--xcrm-space-3)">';
                        Object.values(d.insights).forEach(function(ins) {
                            html += '<div class="xcrm-insight xcrm-insight--info"><div class="xcrm-insight-header"><div class="xcrm-insight-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div><div class="xcrm-insight-title">نکته</div></div><div class="xcrm-insight-body">' + ins + '</div></div>';
                        });
                        html += '</div></div></div>';
                    }
                    if (d.stats) {
                        html += '<div class="xcrm-data-section" style="margin-top:var(--xcrm-space-5)"><div class="xcrm-data-section-header"><h2 class="xcrm-data-section-title">آمار کلی</h2></div><div class="xcrm-data-section-body"><div class="xcrm-table-wrapper"><table class="xcrm-table"><tbody>';
                        html += '<tr><td class="xcrm-table-cell-primary">کل بازدید</td><td class="xcrm-table-cell-number">' + fmt(d.stats.total_views) + '</td></tr>';
                        html += '<tr><td class="xcrm-table-cell-primary">افزودن به سبد</td><td class="xcrm-table-cell-number">' + fmt(d.stats.total_cart) + '</td></tr>';
                        html += '<tr><td class="xcrm-table-cell-primary">تعداد خرید</td><td class="xcrm-table-cell-number">' + fmt(d.stats.total_purchases) + '</td></tr>';
                        html += '<tr><td class="xcrm-table-cell-primary">کل درآمد</td><td class="xcrm-table-cell-number">' + fmt(d.stats.total_revenue) + ' تومان</td></tr>';
                        html += '<tr><td class="xcrm-table-cell-primary">میانگین ارزش سفارش</td><td class="xcrm-table-cell-number">' + fmt(d.stats.avg_order_value) + ' تومان</td></tr>';
                        html += '</tbody></table></div></div></div>';
                    }
                    $('#xcrm-product-behavior-content').html(html);
                    $('#xcrm-product-behavior-result').removeClass('xcrm-hidden');
                } else {
                    alert(response.data.message || 'خطا در دریافت اطلاعات');
                }
            })
            .fail(function() { $btn.prop('disabled', false).text('بررسی رفتار'); alert('خطا در ارتباط با سرور'); });
    });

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
