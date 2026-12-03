jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var searchTimeout;
    var nonce = xcrmPage.statsNonce;
    var $input = $('#xcrm-contact-search');
    var $results = $('#xcrm-search-results');
    var $wrapper = $input.closest('.xcrm-search-input-wrapper');
    var lastQuery = '';
    var lastContact = null; // {id, name} for retry
    var searchInFlight = false;
    var journeyInFlight = false;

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
        if (searchInFlight) return; // no duplicate concurrent searches
        searchInFlight = true;
        lastQuery = query;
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
        // Build with textContent — contact data is server-provided.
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
        var contactId = $(this).data('id');
        var contactName = $(this).find('.xcrm-dropdown-item-name').text();
        lastContact = { id: contactId, name: contactName };
        $results.addClass('xcrm-hidden').empty();
        $input.val(contactName);
        loadJourney(contactId, contactName);
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.xcrm-search-input-wrapper').length) {
            $results.addClass('xcrm-hidden');
        }
    });

    function loadJourney(contactId, contactName) {
        if (journeyInFlight) return;
        journeyInFlight = true;
        $('#xcrm-journey-empty').addClass('xcrm-hidden');
        $('#xcrm-journey-error').addClass('xcrm-hidden');
        $('#xcrm-journey-container').removeClass('xcrm-hidden');
        $('#xcrm-journey-title').text('سفر ' + contactName);

        var $timeline = $('#xcrm-journey-timeline');
        $timeline.empty().append(
            $('<div class="xcrm-muted" style="padding:24px;text-align:center;font-size:13px"></div>').text('در حال بارگذاری...')
        );

        $.get(ajaxurl, { action: 'xcrm_get_journey', nonce: nonce, contact_id: contactId })
            .done(function (response) {
                if (response.success && response.data.events && response.data.events.length > 0) {
                    renderTimeline(response.data.events);
                } else {
                    renderInlineEmpty('سفری ثبت نشده');
                }
            })
            .fail(function () {
                $('#xcrm-journey-container').addClass('xcrm-hidden');
                $('#xcrm-journey-error').removeClass('xcrm-hidden');
            })
            .always(function () {
                journeyInFlight = false;
            });
    }

    function renderTimeline(events) {
        var $timeline = $('#xcrm-journey-timeline');
        $timeline.empty();
        events.forEach(function (event, idx) {
            var isLast = idx === events.length - 1;
            var $ev = $('<div class="xcrm-timeline-event"></div>');
            if (!isLast) $ev.append('<div class="xcrm-timeline-line"></div>');
            var $dot = $('<div class="xcrm-timeline-dot"></div>');
            $dot.addClass('xcrm-timeline-dot--' + sanitizeType(event.type));
            $dot.html(getIcon(event.type));
            $ev.append($dot);
            var $content = $('<div class="xcrm-timeline-content"></div>');
            $('<div class="xcrm-timeline-time"></div>').text(event.date || '').appendTo($content);
            $('<div class="xcrm-timeline-description"></div>').text(event.description || '').appendTo($content);
            $ev.append($content);
            $timeline.append($ev);
        });
    }

    function sanitizeType(type) {
        var allowed = ['visit', 'view', 'cart', 'purchase', 'exit', 'return', 'entry'];
        return allowed.indexOf(type) >= 0 ? type : 'visit';
    }

    function renderInlineEmpty(text) {
        var $box = $('<div class="xcrm-empty-state"></div>');
        $('<div class="xcrm-empty-state-title" style="font-size:15px"></div>').text(text).appendTo($box);
        $('#xcrm-journey-timeline').empty().append($box);
    }

    function getIcon(type) {
        var icons = {
            'visit': '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="5 3 19 12 5 21 5 3"/></svg>',
            'view': '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
            'cart': '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
            'purchase': '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>'
        };
        return icons[type] || '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="1"/></svg>';
    }

    // Retry re-runs the last journey request — no page reload.
    $('#xcrm-journey-retry').on('click', function () {
        if (lastContact) {
            loadJourney(lastContact.id, lastContact.name);
        } else if (lastQuery.length >= 2) {
            setLoading(true);
            doSearch(lastQuery);
        }
    });

    A.bindDemoToggle(nonce);
});
