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
        $.get(ajaxurl, { action: 'xcrm_get_behavior_data', nonce: nonce })
            .done(function (response) {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-funnel']);
                if (response.success && response.data) {
                    var data = response.data;
                    if (!data.funnel || data.funnel.length === 0) {
                        A.showEmpty();
                        return;
                    }
                    renderKPIs(data);
                    renderFunnel('#xcrm-funnel', data.funnel);
                    renderDropoffs(data);
                    renderInsights(data);
                    A.showContent();
                } else {
                    A.showError(response.data && response.data.message);
                }
            })
            .fail(function () {
                A.hideSkeletons(['#xcrm-skeleton-kpi', '#xcrm-skeleton-funnel']);
                A.showError();
            })
            .always(function () {
                loading = false;
                $retry.removeClass('is-loading').prop('disabled', false);
            });
    }

    function renderKPIs(data) {
        var f = data.funnel;
        var first = f[0] || { count: 0 };
        var last = f[f.length - 1] || { count: 0 };
        var convRate = first.count > 0 ? ((last.count / first.count) * 100).toFixed(1) : '0';
        var dropRate = data.drop_offs && data.drop_offs.length > 0 ? data.drop_offs[0].drop : 0;

        A.renderKPIs($('#xcrm-kpi-grid'), [
            { label: 'کل بازدیدکنندگان', value: A.formatNumber(first.count), context: 'ورود به قیف' },
            { label: (terms.conversion || 'خرید') + ' نهایی', value: A.formatNumber(last.count), context: convRate + '% نرخ ' + (terms.conversion || 'تبدیل') + ' کل' },
            {
                label: 'بیشترین ریزش',
                value: dropRate + '%',
                context: data.drop_offs && data.drop_offs.length > 0
                    ? data.drop_offs[0].from + ' → ' + data.drop_offs[0].to
                    : ''
            }
        ]);
    }

    function renderFunnel(target, funnel) {
        var maxCount = (funnel[0] && funnel[0].count) || 1;
        var html = '<div class="xcrm-funnel">';
        funnel.forEach(function (stage) {
            var width = (stage.count / maxCount) * 100;
            html += '<div class="xcrm-funnel-stage">';
            html += '<div class="xcrm-funnel-label">' + A.esc(stage.stage) + '</div>';
            html += '<div class="xcrm-funnel-bar-wrapper">';
            html += '<div class="xcrm-funnel-bar" style="width:' + width + '%"></div>';
            html += '<div class="xcrm-funnel-count">' + A.formatNumber(stage.count) + '</div>';
            html += '<div class="xcrm-funnel-percentage">' + A.esc(stage.percentage) + '%</div>';
            html += '</div></div>';
        });
        html += '</div>';
        $(target).html(html);
    }

    function renderDropoffs(data) {
        if (!data.drop_offs || data.drop_offs.length === 0) {
            $('#xcrm-dropoffs-container').addClass('xcrm-hidden');
            return;
        }
        var html = '';
        data.drop_offs.forEach(function (d) {
            var cls = d.drop > 50 ? 'danger' : d.drop > 30 ? 'warning' : 'neutral';
            html += '<tr>';
            html += '<td class="xcrm-table-cell-primary">' + A.esc(d.from) + '</td>';
            html += '<td class="xcrm-table-cell-primary">' + A.esc(d.to) + '</td>';
            html += '<td>' + A.badge(cls, d.drop + '%') + '</td>';
            html += '<td>' + A.esc(d.description) + '</td>';
            html += '</tr>';
        });
        $('#xcrm-dropoffs-tbody').html(html);
    }

    function insightsHtml(insights) {
        var html = '';
        Object.keys(insights).forEach(function (key) {
            html += A.insight('info', 'نکته', insights[key]);
        });
        return html;
    }

    function renderInsights(data) {
        if (!data.insights) return;
        $('#xcrm-insights-container').html(
            '<div class="xcrm-data-section">' +
            '<div class="xcrm-data-section-header"><div><h2 class="xcrm-data-section-title">تحلیل رفتار</h2></div></div>' +
            '<div class="xcrm-data-section-body">' + insightsHtml(data.insights) + '</div></div>'
        );
    }

    $('#xcrm-search-product-behavior').on('click', function () {
        var productId = $('#xcrm-product-id-input').val().trim();
        if (!productId) {
            A.toast('warning', 'شناسه محصول را وارد کنید');
            return;
        }
        var $btn = $(this);
        $btn.addClass('is-loading').prop('disabled', true).text('در حال بررسی...');

        $.get(ajaxurl, { action: 'xcrm_get_product_behavior', nonce: nonce, product_id: productId })
            .done(function (response) {
                $btn.removeClass('is-loading').prop('disabled', false).text('بررسی رفتار');
                if (response.success && response.data) {
                    var d = response.data;
                    var html = '';
                    if (d.product) {
                        html += '<div style="margin-bottom:16px">';
                        html += '<h3 style="margin:0 0 4px;font-size:17px;font-weight:700">' + A.esc(d.product.name) + '</h3>';
                        html += '<p class="xcrm-muted" style="font-size:13px">' + A.formatNumber(d.product.price) + ' تومان · ' + A.esc(d.product.category) + '</p></div>';
                    }
                    if (d.funnel) {
                        var wrap = $('<div></div>');
                        renderFunnel(wrap, d.funnel);
                        html += wrap.html();
                    }
                    if (d.insights) {
                        html += '<div class="xcrm-data-section" style="margin-top:20px">' +
                            '<div class="xcrm-data-section-header"><h2 class="xcrm-data-section-title">تحلیل این محصول</h2></div>' +
                            '<div class="xcrm-data-section-body">' + insightsHtml(d.insights) + '</div></div>';
                    }
                    if (d.stats) {
                        html += '<div class="xcrm-data-section" style="margin-top:20px">' +
                            '<div class="xcrm-data-section-header"><h2 class="xcrm-data-section-title">آمار کلی</h2></div>' +
                            '<div class="xcrm-data-section-body"><div class="xcrm-table-wrapper"><table class="xcrm-table"><tbody>' +
                            row('کل بازدید', A.formatNumber(d.stats.total_views)) +
                            row('افزودن به سبد', A.formatNumber(d.stats.total_cart)) +
                            row('تعداد خرید', A.formatNumber(d.stats.total_purchases)) +
                            row('کل درآمد', A.formatNumber(d.stats.total_revenue) + ' تومان') +
                            row('میانگین ارزش سفارش', A.formatNumber(d.stats.avg_order_value) + ' تومان') +
                            '</tbody></table></div></div></div>';
                    }
                    $('#xcrm-product-behavior-content').html(html);
                    $('#xcrm-product-behavior-result').removeClass('xcrm-hidden');
                } else {
                    A.toast('error', (response.data && response.data.message) || 'خطا در دریافت اطلاعات');
                }
            })
            .fail(function () {
                $btn.removeClass('is-loading').prop('disabled', false).text('بررسی رفتار');
                A.toast('error', 'خطا در ارتباط با سرور');
            });
    });

    function row(label, value) {
        return '<tr><td class="xcrm-table-cell-primary">' + A.esc(label) +
            '</td><td class="xcrm-table-cell-number">' + A.esc(value) + '</td></tr>';
    }

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-retry-btn', load);
    load();
});
