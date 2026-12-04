/**
 * Failed Events page — AJAX browser for the outbox failed store
 * (xcrm_failed_events_list / _inspect / _retry / _delete).
 *
 * Data flow: the view renders only the KPI strip + shells; this script
 * fills #xcrm-failed-tbody (paginated, 20/page), the event-name filter
 * options (collected from loaded rows — never a fabricated list), the
 * pagination shell and the inspect panel (payload fetched per row, admin
 * only). All server values are inserted with .text()/esc() — no HTML
 * string interpolation. Async actions use the shared .xcrm-btn
 * is-loading + disabled + aria-busy convention, cleared in .always().
 *
 * Defensive rule: every element is null-guarded — the page is inert when
 * the shell is absent.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = (window.xcrmPage && window.xcrmPage.statsNonce) || '';

    var $tbody = $('#xcrm-failed-tbody');
    if (!$tbody.length) {
        return; // inert when the page shell is absent
    }

    var $pagination = $('#xcrm-failed-pagination');
    var $empty      = $('#xcrm-failed-empty');
    var $count      = $('#xcrm-failed-count');
    var $eventSel   = $('#xcrm-failed-filter-event');
    var $retrySel   = $('#xcrm-failed-filter-retryable');
    var $inspect    = $('#xcrm-failed-inspect');
    var $banner     = $('#xcrm-failed-banner');

    var state = { page: 1, pages: 1, total: 0, names: {} };

    function esc(v) {
        return (A && A.esc) ? A.esc(String(v === null || v === undefined ? '' : v))
                            : String(v === null || v === undefined ? '' : v);
    }

    function toast(msg, ok) {
        if (A && typeof A.toast === 'function') {
            A.toast(msg, ok !== false);
        }
    }

    /** Shared async button convention: class + disabled + aria-busy. */
    function busy($btn, on) {
        if (!$btn || !$btn.length) return;
        $btn.prop('disabled', !!on)
            .toggleClass('is-loading', !!on)
            .attr('aria-busy', on ? 'true' : 'false');
    }

    function selectedIds() {
        var ids = [];
        $tbody.find('input[data-failed-id]:checked').each(function () {
            ids.push(parseInt($(this).attr('data-failed-id'), 10) || 0);
        });
        return ids.filter(function (id) { return id > 0; });
    }

    function statusBadge(status) {
        if (status === 'requeued') return ['در صف بازگردانی', 'info'];
        if (status === 'failed') return ['ناموفق', 'danger'];
        return [String(status || '—'), 'neutral'];
    }

    /* ---------------- rendering ---------------- */

    function renderRows(rows) {
        $tbody.empty();
        (rows || []).forEach(function (r) {
            var st = statusBadge(r.status);
            var $tr = $('<tr></tr>');

            var $chk = $('<input type="checkbox">').attr('data-failed-id', String(r.id))
                .attr('aria-label', 'انتخاب رویداد ' + String(r.id));
            $tr.append($('<td></td>').append($chk));
            $tr.append($('<td class="xcrm-table-cell-number"></td>').text(String(r.id)));
            $tr.append($('<td></td>').append(
                $('<span class="xcrm-badge xcrm-badge--neutral"></span>').text(String(r.event_name || '—'))
            ));
            $tr.append($('<td></td>').append(
                $('<span class="xcrm-badge xcrm-badge--' + esc(st[1]) + '"></span>').text(st[0])
            ));
            $tr.append($('<td></td>').append(
                (parseInt(r.retryable, 10) === 1)
                    ? $('<span class="xcrm-badge xcrm-badge--success"></span>').text('بله')
                    : $('<span class="xcrm-badge xcrm-badge--neutral"></span>').text('خیر')
            ));
            $tr.append($('<td class="xcrm-table-cell-number"></td>').text(String(r.attempts)));
            $tr.append($('<td class="xcrm-table-cell-number xcrm-ltr"></td>').text(String(r.last_http_code || '—')));
            $tr.append($('<td class="xcrm-table-cell-muted"></td>').text(String(r.last_error || '—')));
            $tr.append($('<td class="xcrm-table-cell-muted xcrm-ltr"></td>').text(String(r.failed_at || '—')));

            var $actions = $('<td></td>');
            var $inspectBtn = $('<button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm"></button>')
                .text('جزئیات').attr('data-failed-action', 'inspect').attr('data-failed-id', String(r.id));
            var $retryBtn = $('<button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm"></button>')
                .text('تلاش مجدد').attr('data-failed-action', 'retry').attr('data-failed-id', String(r.id));
            var $delBtn = $('<button type="button" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm"></button>')
                .text('حذف').attr('data-failed-action', 'delete').attr('data-failed-id', String(r.id));
            $actions.append($inspectBtn, ' ', $retryBtn, ' ', $delBtn);
            $tr.append($actions);

            $tbody.append($tr);
        });
    }

    function renderPagination() {
        if (!$pagination.length) return;
        $pagination.empty();
        if (state.pages <= 1) return;

        var $prev = $('<button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm"></button>')
            .text('قبلی').prop('disabled', state.page <= 1);
        var $next = $('<button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm"></button>')
            .text('بعدی').prop('disabled', state.page >= state.pages);
        var $label = $('<span class="xcrm-muted"></span>')
            .text('صفحه ' + state.page + ' از ' + state.pages);

        $prev.on('click', function () { if (state.page > 1) { state.page--; load(); } });
        $next.on('click', function () { if (state.page < state.pages) { state.page++; load(); } });
        $pagination.append($prev, $next, $label);
    }

    /** Fill the event-name select from LOADED rows only (no fabricated list). */
    function collectNames(rows) {
        if (!$eventSel.length) return;
        var keep = $eventSel.val() || '';
        (rows || []).forEach(function (r) {
            var n = String(r.event_name || '');
            if (n) state.names[n] = true;
        });
        var names = Object.keys(state.names).sort();
        $eventSel.empty().append($('<option></option>').attr('value', '').text('همه رویدادها'));
        names.forEach(function (n) {
            $eventSel.append($('<option></option>').attr('value', n).text(n));
        });
        if (keep && state.names[keep]) {
            $eventSel.val(keep);
        }
    }

    /* ---------------- data ---------------- */

    function load() {
        busy($('#xcrm-failed-refresh'), true);
        $.post(ajaxurl, {
            action: 'xcrm_failed_events_list',
            nonce: nonce,
            page: state.page,
            event_name: ($eventSel.length ? $eventSel.val() : '') || '',
            retryable: ($retrySel.length ? $retrySel.val() : '') || ''
        }).done(function (res) {
            if (!res || !res.success || !res.data) {
                toast('دریافت فهرست ناموفق بود', false);
                return;
            }
            var rows = res.data.rows || [];
            state.page = parseInt(res.data.page, 10) || 1;
            state.pages = parseInt(res.data.pages, 10) || 1;
            state.total = parseInt(res.data.total, 10) || 0;

            renderRows(rows);
            renderPagination();
            collectNames(rows);

            if ($count.length) {
                $count.text(state.total + ' مورد');
            }
            if ($empty.length) {
                $empty.toggleClass('xcrm-hidden', state.total > 0);
            }
        }).fail(function () {
            toast('درخواست ناموفق بود', false);
        }).always(function () {
            busy($('#xcrm-failed-refresh'), false);
        });
    }

    function inspectRow(id, $btn) {
        busy($btn, true);
        $.post(ajaxurl, {
            action: 'xcrm_failed_events_inspect',
            nonce: nonce,
            id: id
        }).done(function (res) {
            if (!res || !res.success || !res.data || !res.data.row) {
                toast('رویداد یافت نشد', false);
                return;
            }
            var row = res.data.row;
            var $meta = $('#xcrm-failed-inspect-meta');
            if ($meta.length) {
                $meta.empty();
                var facts = [
                    ['شناسه', String(row.id)],
                    ['رویداد', String(row.event_name || '—')],
                    ['luid', String(row.luid || '—')],
                    ['دلیل', String(row.reason || '—')],
                    ['کد HTTP', String(row.last_http_code || '—')],
                    ['چرخه‌های بازیابی', String(row.attempts)],
                    ['زمان خطا (UTC)', String(row.failed_at || '—')],
                    ['خطا', String(row.last_error || '—')]
                ];
                facts.forEach(function (f) {
                    var $k = $('<div class="xcrm-kpi"><div class="xcrm-kpi-label"></div>' +
                              '<div class="xcrm-kpi-value" style="font-size:13px"></div></div>');
                    $k.find('.xcrm-kpi-label').text(f[0]);
                    $k.find('.xcrm-kpi-value').text(f[1]);
                    $meta.append($k);
                });
            }
            var $payload = $('#xcrm-failed-inspect-payload');
            if ($payload.length) {
                var body = res.data.payload;
                $payload.text(typeof body === 'string' ? body : JSON.stringify(body, null, 2));
            }
            if ($inspect.length) {
                $inspect.removeClass('xcrm-hidden');
                var $close = $('#xcrm-failed-inspect-close');
                if ($close.length) $close.trigger('focus');
            }
        }).fail(function () {
            toast('درخواست ناموفق بود', false);
        }).always(function () {
            busy($btn, false);
        });
    }

    function retryIds(ids, $btn) {
        if (!ids.length) {
            toast('حداقل یک رویداد را انتخاب کنید', false);
            return;
        }
        busy($btn, true);
        $.post(ajaxurl, {
            action: 'xcrm_failed_events_retry',
            nonce: nonce,
            ids: ids
        }).done(function (res) {
            if (!res || !res.success) {
                toast((res && res.data && res.data.message) || 'تلاش مجدد ناموفق بود', false);
                return;
            }
            toast((res.data && res.data.message) || 'در صف قرار گرفت', true);
            load();
        }).fail(function () {
            toast('درخواست ناموفق بود', false);
        }).always(function () {
            busy($btn, false);
        });
    }

    function deleteIds(ids, $btn) {
        if (!ids.length) {
            toast('حداقل یک رویداد را انتخاب کنید', false);
            return;
        }
        if (!window.confirm('این موارد برای همیشه حذف شوند؟')) {
            return;
        }
        busy($btn, true);
        $.post(ajaxurl, {
            action: 'xcrm_failed_events_delete',
            nonce: nonce,
            ids: ids
        }).done(function (res) {
            if (!res || !res.success) {
                toast('حذف ناموفق بود', false);
                return;
            }
            toast((res.data && res.data.message) || 'حذف شد', true);
            load();
        }).fail(function () {
            toast('درخواست ناموفق بود', false);
        }).always(function () {
            busy($btn, false);
        });
    }

    /* ---------------- bindings (all null-guarded) ---------------- */

    var $refresh = $('#xcrm-failed-refresh');
    if ($refresh.length) $refresh.on('click', function () { load(); });

    var $search = $('#xcrm-failed-search');
    if ($search.length) $search.on('click', function () { state.page = 1; load(); });

    var $checkAll = $('#xcrm-failed-check-all');
    if ($checkAll.length) {
        $checkAll.on('change', function () {
            var on = $checkAll.prop('checked');
            $tbody.find('input[data-failed-id]').prop('checked', !!on);
        });
    }

    var $retrySelBtn = $('#xcrm-failed-retry-selected');
    if ($retrySelBtn.length) {
        $retrySelBtn.on('click', function () { retryIds(selectedIds(), $retrySelBtn); });
    }

    var $delSelBtn = $('#xcrm-failed-delete-selected');
    if ($delSelBtn.length) {
        $delSelBtn.on('click', function () { deleteIds(selectedIds(), $delSelBtn); });
    }

    // Delegated per-row actions (rows are re-rendered on every load).
    $tbody.on('click', 'button[data-failed-action]', function () {
        var $btn = $(this);
        var id = parseInt($btn.attr('data-failed-id'), 10) || 0;
        var act = $btn.attr('data-failed-action');
        if (!id) return;
        if (act === 'inspect') inspectRow(id, $btn);
        else if (act === 'retry') retryIds([id], $btn);
        else if (act === 'delete') deleteIds([id], $btn);
    });

    var $closeInspect = $('#xcrm-failed-inspect-close');
    if ($closeInspect.length) {
        $closeInspect.on('click', function () {
            if ($inspect.length) $inspect.addClass('xcrm-hidden');
        });
    }

    // First paint (banner stays as the view rendered it — config state is
    // only rewritten by delivery outcomes, not by this page's reads).
    load();
    void $banner;
});
