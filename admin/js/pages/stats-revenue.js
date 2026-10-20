jQuery(document).ready(function($) {
    var nonce = xcrmPage.statsNonce;
    var startTime = Date.now();

    $.get(ajaxurl, { action: 'xcrm_get_revenue_data', nonce: nonce })
        .done(function(response) {
            var elapsed = Date.now() - startTime;
            var remaining = Math.max(0, 800 - elapsed);

            setTimeout(function() {
                hideSkeletons();

                if (response.success && response.data) {
                    var data = response.data;
                    var hasData = data.sources && data.sources.length > 0;

                    if (!hasData) {
                        $('#xcrm-empty-state').removeClass('xcrm-hidden');
                        return;
                    }

                    renderKPIs(data);
                    renderInsight(data);
                    renderTable(data);
                    $('#xcrm-content').removeClass('xcrm-hidden');
                } else {
                    showError(response.data && response.data.message);
                }
            }, remaining);
        })
        .fail(function() {
            hideSkeletons();
            showError();
        });

    function hideSkeletons() {
        $('#xcrm-skeleton-kpi').remove();
        $('#xcrm-skeleton-insight').remove();
        $('#xcrm-skeleton-table').remove();
    }

    function showError(message) {
        if (message) {
            $('#xcrm-error-state .xcrm-error-state-description').text(message);
        }
        $('#xcrm-error-state').removeClass('xcrm-hidden');
    }

    function renderKPIs(data) {
        var totalRevenue = data.total_revenue || 0;
        var totalPurchases = 0;
        var totalVisits = 0;
        var bestSource = data.best_source || '—';

        if (data.sources) {
            data.sources.forEach(function(s) {
                totalPurchases += s.purchases || 0;
                totalVisits += s.visits || 0;
            });
        }

        var avgConversion = totalVisits > 0 ? ((totalPurchases / totalVisits) * 100).toFixed(2) : '0';

        var kpis = [
            {
                label: 'کل درآمد',
                value: formatCurrency(totalRevenue),
                unit: 'تومان',
                trend: null,
                context: 'مجموع درآمد از تمام منابع'
            },
            {
                label: 'بهترین منبع',
                value: bestSource,
                unit: '',
                trend: null,
                context: 'بیشترین درآمد را تولید کرده'
            },
            {
                label: 'کل خریدها',
                value: formatNumber(totalPurchases),
                unit: 'سفارش',
                trend: null,
                context: 'از ' + formatNumber(totalVisits) + ' بازدید'
            },
            {
                label: 'نرخ تبدیل میانگین',
                value: avgConversion,
                unit: '%',
                trend: null,
                context: 'بازدید به خرید'
            }
        ];

        var html = '';
        kpis.forEach(function(kpi) {
            html += '<div class="xcrm-kpi">';
            html += '<div class="xcrm-kpi-label">' + kpi.label + '</div>';
            html += '<div class="xcrm-kpi-value">' + kpi.value;
            if (kpi.unit) {
                html += '<span class="xcrm-kpi-unit">' + kpi.unit + '</span>';
            }
            html += '</div>';
            if (kpi.trend) {
                html += '<span class="xcrm-kpi-trend ' + kpi.trend.cls + '">' + kpi.trend.label + '</span>';
            }
            if (kpi.context) {
                html += '<div class="xcrm-kpi-context">' + kpi.context + '</div>';
            }
            html += '</div>';
        });

        $('#xcrm-kpi-grid').html(html);
    }

    function renderInsight(data) {
        if (!data.comparison) return;

        var html = '<div class="xcrm-insight xcrm-insight--success">';
        html += '<div class="xcrm-insight-header">';
        html += '<div class="xcrm-insight-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg></div>';
        html += '<div class="xcrm-insight-title">تحلیل هوشمند</div>';
        html += '</div>';
        html += '<div class="xcrm-insight-body">' + data.comparison + '</div>';
        html += '</div>';

        $('#xcrm-insight-container').html(html);
    }

    function renderTable(data) {
        var sources = data.sources || [];
        var maxRevenue = 0;

        sources.forEach(function(s) {
            if (s.revenue > maxRevenue) maxRevenue = s.revenue;
        });

        var html = '';
        sources.forEach(function(source) {
            var convRate = source.visits > 0 ? ((source.purchases / source.visits) * 100).toFixed(2) : '0';
            var barWidth = maxRevenue > 0 ? ((source.revenue / maxRevenue) * 100) : 0;
            var isTop = source.name === data.best_source;

            html += '<tr>';

            // Source name
            html += '<td>';
            html += '<span class="xcrm-table-cell-primary">' + source.name + '</span>';
            if (isTop) {
                html += ' <span class="xcrm-badge xcrm-badge--primary">بهترین</span>';
            }
            html += '</td>';

            // Visits
            html += '<td class="xcrm-table-cell-number">' + formatNumber(source.visits) + '</td>';

            // Add to cart
            html += '<td class="xcrm-table-cell-number">' + formatNumber(source.add_to_cart) + '</td>';

            // Purchases
            html += '<td class="xcrm-table-cell-number">' + formatNumber(source.purchases) + '</td>';

            // Revenue with bar
            html += '<td>';
            html += '<div class="xcrm-table-cell-primary xcrm-table-cell-number">' + formatCurrency(source.revenue) + '</div>';
            html += '<div class="xcrm-conversion-bar" style="margin-top:6px">';
            html += '<div class="xcrm-conversion-bar-track"><div class="xcrm-conversion-bar-fill" style="width:' + barWidth + '%"></div></div>';
            html += '</div>';
            html += '</td>';

            // Conversion rate
            html += '<td>';
            html += '<span class="xcrm-badge ' + getConversionBadgeClass(convRate) + '">' + convRate + '%</span>';
            html += '</td>';

            html += '</tr>';
        });

        $('#xcrm-revenue-tbody').html(html);
    }

    function getConversionBadgeClass(rate) {
        var r = parseFloat(rate);
        if (r >= 3) return 'xcrm-badge--success';
        if (r >= 1.5) return 'xcrm-badge--warning';
        return 'xcrm-badge--neutral';
    }

    function formatNumber(num) {
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function formatCurrency(num) {
        if (num >= 1000000000) {
            return (num / 1000000000).toFixed(1).replace(/\.0$/, '') + 'B';
        }
        if (num >= 1000000) {
            return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
        }
        if (num >= 1000) {
            return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        }
        return num.toString();
    }

    // Demo toggle
    $('#xcrm-fake-data-toggle').on('change', function() {
        $.post(ajaxurl, { action: 'xcrm_toggle_demo_mode', nonce: nonce }, function(response) {
            if (response.success) {
                location.reload();
            }
        });
    });
});
