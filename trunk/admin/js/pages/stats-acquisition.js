jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var searchTimeout;
    var nonce = xcrmPage.statsNonce;
    var $input = $('#xcrm-acq-search');
    var $results = $('#xcrm-acq-search-results');
    var $wrapper = $input.closest('.xcrm-search-input-wrapper');
    var lastCustomerId = null;
    var searchInFlight = false;
    var acqInFlight = false;
    var $errorDesc = $('#xcrm-error-state .xcrm-error-state-description');
    var defaultErrorText = $errorDesc.length ? String($errorDesc.text() || '').trim() : '';

    function setLoading(on) {
        $input.toggleClass('is-loading', on);
        $wrapper.toggleClass('is-loading', on);
        $input.attr('aria-expanded', on ? 'true' : 'false');
    }

    $input.on('input', function () {
        var query = $(this).val().trim();
        clearTimeout(searchTimeout);
        if (query.length < 2) {
            $results.addClass('xcrm-hidden').empty();
            setLoading(false);
            return;
        }
        setLoading(true);
        searchTimeout = setTimeout(function () {
            doSearch(query);
        }, 400);
    });

    $input.on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(searchTimeout);
            var query = $(this).val().trim();
            if (query.length >= 2) {
                setLoading(true);
                doSearch(query);
            }
        }
    });

    function doSearch(query) {
        if (searchInFlight) return;
        searchInFlight = true;
        $.get(ajaxurl, { action: 'xcrm_search_contacts', nonce: nonce, q: query })
            .done(function (response) {
                if (response.success && response.data.contacts && response.data.contacts.length > 0) {
                    renderResults(response.data.contacts);
                } else {
                    showDropdownMessage('نتیجه‌ای یافت نشد');
                }
            })
            .fail(function () {
                showDropdownMessage('خطا در جستجو');
            })
            .always(function () {
                searchInFlight = false;
                setLoading(false);
            });
    }

    function renderResults(contacts) {
        $results.empty();
        contacts.forEach(function (c) {
            var $item = $('<div class="xcrm-dropdown-item" role="option" tabindex="0"></div>');
            $item.attr('data-id', c.id);
            $('<div class="xcrm-dropdown-item-name"></div>').text(c.name || '').appendTo($item);
            $('<div class="xcrm-dropdown-item-meta"></div>').text(c.phone || '').appendTo($item);
            $results.append($item);
        });
        $results.removeClass('xcrm-hidden');
        $input.attr('aria-expanded', 'true');
    }

    function showDropdownMessage(text) {
        var $msg = $('<div class="xcrm-search-input-no-results"></div>').text(text);
        $results.empty().append($msg).removeClass('xcrm-hidden');
    }

    $(document).on('click', '.xcrm-dropdown-item[data-id]', function () {
        var customerId = $(this).data('id');
        $results.addClass('xcrm-hidden').empty();
        $input.val($(this).find('.xcrm-dropdown-item-name').text());
        loadAcquisition(customerId);
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.xcrm-search-input-wrapper').length) {
            $results.addClass('xcrm-hidden');
        }
    });

    function loadAcquisition(customerId) {
        if (acqInFlight) return;
        acqInFlight = true;
        lastCustomerId = customerId;
        $('#xcrm-acq-empty').addClass('xcrm-hidden');
        $('#xcrm-acq-container').addClass('xcrm-hidden');
        $('#xcrm-error-state').addClass('xcrm-hidden');

        $.get(ajaxurl, { action: 'xcrm_get_customer_acquisition', nonce: nonce, customer_id: customerId })
            .done(function (response) {
                if (response.success && response.data) {
                    var d = response.data;
                    renderHeader(d.customer, d.first_source, d.first_product);
                    renderTimeline(d.timeline);
                    renderAttribution(d.attribution);
                    renderInsight(d.insight);
                    $('#xcrm-acq-container').removeClass('xcrm-hidden');
                } else {
                    showErrorState((response.data && response.data.message) || null);
                }
            })
            .fail(function () {
                // Failed requests now surface a real error state (was: blank page).
                showErrorState();
            })
            .always(function () {
                acqInFlight = false;
            });
    }

    function showErrorState(message) {
        // Reset to the view's default copy when the server sent no message —
        // otherwise a stale, earlier message would outlive the new failure.
        if ($errorDesc.length) {
            $errorDesc.text(message || defaultErrorText);
        }
        $('#xcrm-error-state').removeClass('xcrm-hidden');
    }

    function renderHeader(customer, source, product) {
        if (!customer) return;
        var $header = $('#xcrm-acq-header');
        var $card = $('<div class="xcrm-card"><div class="xcrm-card-body"></div></div>');
        var $body = $card.find('.xcrm-card-body');

        $('<h2 style="margin:0 0 6px;font-size:19px;font-weight:700"></h2>')
            .text('Customer #' + customer.id + ' — ' + (customer.name || ''))
            .appendTo($body);

        var $meta = $('<p class="xcrm-muted" style="font-size:13px;margin-bottom:16px"></p>');
        var metaParts = [];
        if (customer.email) metaParts.push(customer.email);
        if (customer.phone) metaParts.push(customer.phone);
        $meta.text(metaParts.join(' · ')).appendTo($body);

        var $badges = $('<div class="xf-flex xf-flex-wrap" style="gap:16px"></div>');
        $badges.append(
            $('<div></div>')
                .append($('<span class="xcrm-attribution-label" style="display:block;margin-bottom:4px"></span>').text('اولین ورود'))
                .append($('<span class="xcrm-badge xcrm-badge--primary"></span>').text(source || '—'))
        );
        $badges.append(
            $('<div></div>')
                .append($('<span class="xcrm-attribution-label" style="display:block;margin-bottom:4px"></span>').text('اولین محصول'))
                .append($('<span class="xcrm-badge xcrm-badge--success"></span>').text(product || '—'))
        );
        $body.append($badges);

        $header.empty().append($card);
    }

    function renderTimeline(timeline) {
        var $timeline = $('#xcrm-acq-timeline');
        $timeline.empty();
        if (!timeline || timeline.length === 0) return;

        var dotClass = { entry: 'visit', view: 'view', cart: 'cart', exit: 'exit', return: 'return', purchase: 'purchase' };

        timeline.forEach(function (ev, idx) {
            var isLast = idx === timeline.length - 1;
            var $ev = $('<div class="xcrm-timeline-event"></div>');
            if (!isLast) $ev.append('<div class="xcrm-timeline-line"></div>');

            var $dot = $('<div class="xcrm-timeline-dot"></div>');
            $dot.addClass('xcrm-timeline-dot--' + (dotClass[ev.type] || 'visit'));
            if (ev.icon) $dot.html(ev.icon); // icon comes from server (trusted static SVG set)
            $ev.append($dot);

            var $content = $('<div class="xcrm-timeline-content"></div>');
            $('<div class="xcrm-timeline-time"></div>').text((ev.date || '') + ' ' + (ev.time || '')).appendTo($content);
            $('<div class="xcrm-timeline-description"></div>').text(ev.description || '').appendTo($content);
            if (ev.product) {
                $('<div class="xcrm-timeline-meta"></div>').text('محصول: ' + ev.product).appendTo($content);
            }
            if (ev.amount) {
                $('<div class="xcrm-timeline-meta" style="color:var(--xcrm-success);font-weight:700"></div>')
                    .text(A.formatCurrency(ev.amount) + ' تومان')
                    .appendTo($content);
            }
            $ev.append($content);
            $timeline.append($ev);
        });
    }

    function renderAttribution(attr) {
        if (!attr) return;
        // Absent fields render as '—' — never "undefined …" (no fabricated values).
        function val(v) {
            return (v === null || v === undefined || v === '') ? '—' : String(v);
        }
        var items = [
            { label: 'اولین لمس', value: val(attr.first_touch) },
            { label: 'آخرین لمس', value: val(attr.last_touch) },
            { label: 'مسیر تبدیل', value: val(attr.conversion_path) },
            { label: 'زمان تبدیل', value: attr.days_to_convert === null || attr.days_to_convert === undefined ? '—' : attr.days_to_convert + ' روز' },
            { label: 'تعداد نقاط تماس', value: val(attr.touchpoints) }
        ];
        var $grid = $('<div class="xcrm-attribution-grid"></div>');
        items.forEach(function (item) {
            var $cell = $('<div class="xcrm-attribution-item"></div>');
            $('<div class="xcrm-attribution-label"></div>').text(item.label).appendTo($cell);
            $('<div class="xcrm-attribution-value"></div>').text(String(item.value)).appendTo($cell);
            $grid.append($cell);
        });
        $('#xcrm-acq-attribution').empty().append($grid);
    }

    function renderInsight(insight) {
        if (!insight) return;
        $('#xcrm-acq-insight').html(A.insight('success', 'تحلیل مسیر', insight));
    }

    // Retry re-runs the failed acquisition request — no page reload.
    $('#xcrm-acq-retry').on('click', function () {
        if (lastCustomerId) {
            loadAcquisition(lastCustomerId);
        }
    });

    A.bindDemoToggle(nonce);
});
