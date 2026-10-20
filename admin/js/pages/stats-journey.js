jQuery(document).ready(function($) {
    var searchTimeout;
    var nonce = xcrmPage.statsNonce;
    var $input = $('#xcrm-contact-search');
    var $results = $('#xcrm-search-results');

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
        var contactId = $(this).data('id');
        var contactName = $(this).find('.xcrm-dropdown-item-name').text();
        $results.addClass('xcrm-hidden').empty();
        $input.val(contactName);
        loadJourney(contactId, contactName);
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.xcrm-search-input-wrapper').length) {
            $results.addClass('xcrm-hidden');
        }
    });

    function loadJourney(contactId, contactName) {
        $('#xcrm-journey-empty').addClass('xcrm-hidden');
        $('#xcrm-journey-container').removeClass('xcrm-hidden');
        $('#xcrm-journey-title').text('سفر ' + contactName);

        var $timeline = $('#xcrm-journey-timeline');
        $timeline.html('<div style="padding:var(--xcrm-space-6);text-align:center;color:var(--xcrm-text-muted);font-size:var(--xcrm-text-sm)">در حال بارگذاری...</div>');

        $.get(ajaxurl, { action: 'xcrm_get_journey', nonce: nonce, contact_id: contactId }, function(response) {
            if (response.success && response.data.events && response.data.events.length > 0) {
                var html = '';
                response.data.events.forEach(function(event, idx) {
                    var isLast = idx === response.data.events.length - 1;
                    html += '<div class="xcrm-timeline-event">';
                    if (!isLast) html += '<div class="xcrm-timeline-line"></div>';
                    html += '<div class="xcrm-timeline-dot xcrm-timeline-dot--' + event.type + '">' + getIcon(event.type) + '</div>';
                    html += '<div class="xcrm-timeline-content">';
                    html += '<div class="xcrm-timeline-time">' + event.date + '</div>';
                    html += '<div class="xcrm-timeline-description">' + event.description + '</div>';
                    html += '</div></div>';
                });
                $timeline.html(html);
            } else {
                $timeline.html('<div class="xcrm-empty-state"><div class="xcrm-empty-state-title" style="font-size:var(--xcrm-text-md)">سفری ثبت نشده</div></div>');
            }
        }).fail(function() {
            $timeline.html('<div class="xcrm-empty-state"><div class="xcrm-empty-state-title" style="font-size:var(--xcrm-text-md)">خطا در دریافت اطلاعات</div></div>');
        });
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

    // Demo toggle
    $('#xcrm-fake-data-toggle').on('change', function() {
        $.post(ajaxurl, { action: 'xcrm_toggle_demo_mode', nonce: nonce }, function(response) {
            if (response.success) {
                location.reload();
            }
        });
    });
});
