jQuery(document).ready(function($) {
    var searchTimeout;
    var nonce = xcrmPage.statsNonce;
    var $input = $('#xcrm-acq-search');
    var $results = $('#xcrm-acq-search-results');

    $input.on('input', function() {
        var query = $(this).val().trim();
        clearTimeout(searchTimeout);
        if (query.length < 2) {
            $results.addClass('xcrm-hidden').empty();
            $input.removeClass('is-loading');
            return;
        }
        $input.addClass('is-loading');
        searchTimeout = setTimeout(function() {
            doSearch(query);
        }, 500);
    });

    $input.on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(searchTimeout);
            var query = $(this).val().trim();
            if (query.length >= 2) {
                $input.addClass('is-loading');
                doSearch(query);
            }
        }
    });

    function doSearch(query) {
        $.get(ajaxurl, { action: 'xcrm_search_contacts', nonce: nonce, q: query })
            .done(function(response) {
                if (response.success && response.data.contacts && response.data.contacts.length > 0) {
                    var html = '';
                    response.data.contacts.forEach(function(c) {
                        html += '<div class="xcrm-dropdown-item" data-id="' + c.id + '">';
                        html += '<div class="xcrm-dropdown-item-name">' + c.name + '</div>';
                        html += '<div class="xcrm-dropdown-item-meta">' + c.phone + '</div></div>';
                    });
                    $results.html(html).removeClass('xcrm-hidden');
                } else {
                    $results.html('<div class="xcrm-search-input-no-results">نتیجه‌ای یافت نشد</div>').removeClass('xcrm-hidden');
                }
            })
            .fail(function() {
                $results.html('<div class="xcrm-search-input-no-results">خطا در جستجو</div>').removeClass('xcrm-hidden');
            })
            .always(function() {
                $input.removeClass('is-loading');
            });
    }

    $(document).on('click', '.xcrm-dropdown-item[data-id]', function() {
        var customerId = $(this).data('id');
        $results.addClass('xcrm-hidden').empty();
        $input.val($(this).find('.xcrm-dropdown-item-name').text());
        loadAcquisition(customerId);
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.xcrm-search-input-wrapper').length) {
            $results.addClass('xcrm-hidden');
        }
    });

    function loadAcquisition(customerId) {
        $('#xcrm-acq-empty').addClass('xcrm-hidden');
        $('#xcrm-acq-container').addClass('xcrm-hidden');

        $.get(ajaxurl, { action: 'xcrm_get_customer_acquisition', nonce: nonce, customer_id: customerId }, function(response) {
            if (response.success && response.data) {
                var d = response.data;
                renderHeader(d.customer, d.first_source, d.first_product);
                renderTimeline(d.timeline);
                renderAttribution(d.attribution);
                renderInsight(d.insight);
                $('#xcrm-acq-container').removeClass('xcrm-hidden');
            }
        });
    }

    function renderHeader(customer, source, product) {
        if (!customer) return;
        var html = '<div class="xcrm-data-section"><div class="xcrm-data-section-body">';
        html += '<h2 style="margin:0 0 var(--xcrm-space-2) 0;font-size:var(--xcrm-text-xl);font-weight:700">Customer #' + customer.id + ' — ' + customer.name + '</h2>';
        html += '<p style="margin:0 0 var(--xcrm-space-4) 0;font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">' + customer.email + ' · ' + customer.phone + '</p>';
        html += '<div style="display:flex;gap:var(--xcrm-space-4);flex-wrap:wrap">';
        html += '<div><span style="font-size:var(--xcrm-text-xs);color:var(--xcrm-text-muted);display:block;margin-bottom:4px">اولین ورود</span><span class="xcrm-badge xcrm-badge--primary">' + source + '</span></div>';
        html += '<div><span style="font-size:var(--xcrm-text-xs);color:var(--xcrm-text-muted);display:block;margin-bottom:4px">اولین محصول</span><span class="xcrm-badge xcrm-badge--success">' + product + '</span></div>';
        html += '</div></div></div>';
        $('#xcrm-acq-header').html(html);
    }

    function renderTimeline(timeline) {
        if (!timeline || timeline.length === 0) return;
        var dotClass = { entry: 'visit', view: 'view', cart: 'cart', exit: 'exit', return: 'return', purchase: 'purchase' };
        var html = '';
        timeline.forEach(function(ev, idx) {
            var isLast = idx === timeline.length - 1;
            html += '<div class="xcrm-timeline-event">';
            if (!isLast) html += '<div class="xcrm-timeline-line"></div>';
            html += '<div class="xcrm-timeline-dot xcrm-timeline-dot--' + (dotClass[ev.type] || 'visit') + '">' + (ev.icon || '') + '</div>';
            html += '<div class="xcrm-timeline-content">';
            html += '<div class="xcrm-timeline-time">' + ev.date + ' ' + ev.time + '</div>';
            html += '<div class="xcrm-timeline-description">' + ev.description + '</div>';
            if (ev.product) html += '<div class="xcrm-timeline-meta">محصول: ' + ev.product + '</div>';
            if (ev.amount) html += '<div class="xcrm-timeline-meta" style="color:var(--xcrm-success);font-weight:600">' + fmtCurrency(ev.amount) + ' تومان</div>';
            html += '</div></div>';
        });
        $('#xcrm-acq-timeline').html(html);
    }

    function renderAttribution(attr) {
        if (!attr) return;
        var items = [
            { label: 'اولین لمس', value: attr.first_touch },
            { label: 'آخرین لمس', value: attr.last_touch },
            { label: 'مسیر تبدیل', value: attr.conversion_path },
            { label: 'زمان تبدیل', value: attr.days_to_convert + ' روز' },
            { label: 'تعداد نقاط تماس', value: attr.touchpoints }
        ];
        var html = '<div class="xcrm-attribution-grid">';
        items.forEach(function(item) {
            html += '<div class="xcrm-attribution-item">';
            html += '<div class="xcrm-attribution-label">' + item.label + '</div>';
            html += '<div class="xcrm-attribution-value">' + item.value + '</div></div>';
        });
        html += '</div>';
        $('#xcrm-acq-attribution').html(html);
    }

    function renderInsight(insight) {
        if (!insight) return;
        var html = '<div class="xcrm-insight xcrm-insight--success">';
        html += '<div class="xcrm-insight-header"><div class="xcrm-insight-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div>';
        html += '<div class="xcrm-insight-title">تحلیل مسیر</div></div>';
        html += '<div class="xcrm-insight-body">' + insight + '</div></div>';
        $('#xcrm-acq-insight').html(html);
    }

    function fmtCurrency(n) {
        if (n >= 1000000000) return (n / 1000000000).toFixed(1).replace(/\.0$/, '') + 'B';
        if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
        if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
        return n.toString();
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
