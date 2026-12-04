/**
 * Diagnostics page (Task 20) — health visualizations + the two legacy AJAX
 * handlers moved verbatim out of the view's inline <script>.
 *
 * Data flow: diagnostics.php embeds metrics in data-* attributes (JSON via
 * wp_json_encode, printed with esc_attr); this script only reads them — no
 * remote HTTP and no AJAX beyond the pre-existing retry/reset actions.
 *
 * Payloads consumed:
 *   #xcrm-queue-viz          data-xcrm-depth   {pending,processing,done,dead}
 *   #xcrm-breaker-timeline   data-xcrm-series  [{t,status}, …]
 *   #xcrm-cache-donut        data-xcrm-cache   {hit,miss,stale}
 *   #xcrm-slowest-endpoints  data-xcrm-slowest [{label,value(avg ms)}, …]
 *   #xcrm-request-log        data-xcrm-samples [{t,cat,status,ms,src}, …]
 *
 * Defensive rule: an absent/malformed payload renders a muted "no data"
 * state — never a fabricated 0. Only the metric fields XCRM_Perf already
 * records reach the DOM (no PII, API keys or payloads).
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    // Same nonce the view used to print inline: wp_create_nonce('xcrm_stats_nonce'),
    // localized for every page script by xcrm.php.
    var nonce = (window.xcrmPage && window.xcrmPage.statsNonce) || '';

    /* ---------------- shared helpers ---------------- */

    function charts() {
        return (A && A.charts && typeof A.charts === 'object') ? A.charts : null;
    }

    /** data-* JSON → parsed value; absent/invalid → null (never a default). */
    function readJson(el, attr) {
        if (!el) return null;
        var raw = el.getAttribute(attr);
        if (!raw) return null;
        try {
            return JSON.parse(raw);
        } catch (e) {
            return null;
        }
    }

    /** Non-negative finite number → Number; anything else → null. */
    function toNum(v) {
        var n = Number(v);
        return (isFinite(n) && n >= 0) ? n : null;
    }

    function muted($el, message) {
        $el.empty().append($('<p class="xcrm-muted"></p>').text(message || 'داده‌ای ارائه نشده'));
    }

    /** H:M:S UTC — mirrors the view's old gmdate('H:i:s') . ' UTC'. */
    function timeLabel(t) {
        var n = toNum(t);
        if (n === null) return '—';
        var d = new Date(n * 1000);
        if (isNaN(d.getTime())) return '—';
        return d.toISOString().slice(11, 19) + ' UTC';
    }

    function statusVariant(status) {
        if (status === 'ok') return 'success';
        if (status === 'circuit_open') return 'danger';
        if (!status) return 'neutral';
        return 'warning';
    }

    /* Status → timeline severity: 0 ok, 1 degraded, 2 breaker open.
     * A missing/unknown status is omitted rather than guessed. */
    function severity(status) {
        if (typeof status !== 'string' || status === '') return null;
        if (status === 'ok') return 0;
        if (status === 'circuit_open') return 2;
        return 1;
    }

    /* ---------------- queue visualizer ---------------- */

    function renderQueueViz() {
        var el = document.getElementById('xcrm-queue-viz');
        if (!el) return;
        var $el = $(el);
        var depth = readJson(el, 'data-xcrm-depth');
        if (!depth || typeof depth !== 'object') {
            muted($el, 'داده‌ای ارائه نشده');
            return;
        }
        var rows = [
            { label: 'در انتظار', value: toNum(depth.pending) },
            { label: 'در حال اجرا', value: toNum(depth.processing) },
            { label: 'انجام‌شده', value: toNum(depth.done) },
            { label: 'مرده', value: toNum(depth.dead) }
        ].filter(function (r) {
            return r.value !== null;
        });
        if (!rows.length) {
            muted($el, 'داده‌ای ارائه نشده');
            return;
        }
        var total = rows.reduce(function (sum, r) { return sum + r.value; }, 0);
        if (total === 0) {
            muted($el, 'هیچ شغلی در صف نیست');
            return;
        }
        var c = charts();
        if (!c || typeof c.hbar !== 'function') return;
        c.hbar($el, rows, { emptyMessage: 'هیچ شغلی در صف نیست' });
    }

    /* ---------------- breaker timeline (status series) ---------------- */

    function renderBreakerTimeline() {
        var el = document.getElementById('xcrm-breaker-timeline');
        if (!el) return;
        var $el = $(el);
        var series = readJson(el, 'data-xcrm-series');
        if (!Array.isArray(series)) {
            muted($el, 'هنوز نمونه‌ای ثبت نشده است.');
            return;
        }
        var values = [];
        series.forEach(function (point) {
            var s = severity(point && point.status);
            if (s !== null) values.push(s);
        });
        if (!values.length) {
            muted($el, 'هنوز نمونه‌ای ثبت نشده است.');
            return;
        }
        var c = charts();
        if (!c || typeof c.sparkline !== 'function') return;
        c.sparkline($el, values, {
            height: 64,
            emptyMessage: 'هنوز نمونه‌ای ثبت نشده است.',
            valueFormat: function (v) {
                return v === 2 ? 'باز شدن مدار' : (v === 1 ? 'خطا' : 'موفق');
            }
        });
        var $cap = $('#xcrm-breaker-timeline-caption');
        if ($cap.length) {
            $cap.text('آخرین ' + A.toPersianNumber(values.length) +
                ' نمونه — ۰ موفق · ۱ خطا · ۲ باز شدن مدار');
        }
    }

    /* ---------------- cache hit-rate donut ---------------- */

    function renderCacheDonut() {
        var el = document.getElementById('xcrm-cache-donut');
        if (!el) return;
        var $el = $(el);
        var cache = readJson(el, 'data-xcrm-cache');
        if (!cache || typeof cache !== 'object') {
            muted($el, 'داده‌ای ثبت نشده است.');
            return;
        }
        var hit = toNum(cache.hit);
        var miss = toNum(cache.miss);
        var stale = toNum(cache.stale);
        var slices = [];
        if (hit) slices.push({ label: 'موفق', value: hit });
        if (miss) slices.push({ label: 'ناموفق', value: miss });
        if (stale) slices.push({ label: 'قدیمی/پشتیبان', value: stale });
        if (!slices.length) {
            muted($el, 'داده‌ای ثبت نشده است.');
            return;
        }
        var c = charts();
        if (!c || typeof c.donut !== 'function') return;
        c.donut($el, slices, {
            height: 220,
            emptyMessage: 'داده‌ای ثبت نشده است.'
        });
    }

    /* ---------------- slowest endpoints (hbar) ---------------- */

    function renderSlowestEndpoints() {
        var el = document.getElementById('xcrm-slowest-endpoints');
        if (!el) return;
        var $el = $(el);
        var slow = readJson(el, 'data-xcrm-slowest');
        if (!Array.isArray(slow)) {
            muted($el, 'هنوز نمونه‌ای ثبت نشده است.');
            return;
        }
        var rows = [];
        slow.forEach(function (item) {
            if (!item) return;
            var value = toNum(item.value);
            if (value === null || !item.label) return;
            rows.push({ label: String(item.label), value: value });
        });
        if (!rows.length) {
            muted($el, 'هنوز نمونه‌ای ثبت نشده است.');
            return;
        }
        var c = charts();
        if (!c || typeof c.hbar !== 'function') return;
        c.hbar($el, rows, {
            emptyMessage: 'هنوز نمونه‌ای ثبت نشده است.',
            valueFormat: function (v) { return A.formatNumber(v) + 'ms'; }
        });
    }

    /* ---------------- request-log explorer ---------------- */

    var logRows = [];      // normalized samples, newest first (metric fields only)
    var visibleRows = [];  // after the text filter — what the table/CSV shows

    function normalizeSamples(raw) {
        if (!Array.isArray(raw)) return [];
        var out = [];
        raw.forEach(function (row) {
            if (!row || typeof row !== 'object') return;
            out.push({
                t: toNum(row.t),
                cat: row.cat === null || row.cat === undefined ? '' : String(row.cat),
                status: row.status === null || row.status === undefined ? '' : String(row.status),
                ms: toNum(row.ms),
                src: row.src === null || row.src === undefined ? '' : String(row.src)
            });
        });
        return out;
    }

    function logRowHtml(s) {
        var ms = s.ms === null ? '—' : A.formatNumber(s.ms) + 'ms';
        return '<tr>' +
            '<td class="xcrm-table-cell-muted">' + A.esc(timeLabel(s.t)) + '</td>' +
            '<td><span class="xcrm-badge xcrm-badge--neutral">' + A.esc(s.cat || '—') + '</span></td>' +
            '<td><span class="xcrm-badge xcrm-badge--' + statusVariant(s.status) + '">' +
            A.esc(s.status || '—') + '</span></td>' +
            '<td class="xcrm-table-cell-number">' + A.esc(ms) + '</td>' +
            '<td class="xcrm-table-cell-muted">' + A.esc(s.src || '—') + '</td>' +
            '</tr>';
    }

    function renderLog() {
        var $el = $('#xcrm-request-log');
        if (!$el.length) return;
        var q = String($('#xcrm-request-log-filter').val() || '').trim().toLowerCase();

        visibleRows = logRows.filter(function (s) {
            if (!q) return true;
            var hay = [timeLabel(s.t), s.cat, s.status, s.src, s.ms === null ? '' : String(s.ms)]
                .join(' ')
                .toLowerCase();
            return hay.indexOf(q) !== -1;
        });

        var $count = $('#xcrm-request-log-count');
        if ($count.length) {
            $count.text(A.toPersianNumber(A.formatNumber(visibleRows.length)) +
                ' از ' + A.toPersianNumber(A.formatNumber(logRows.length)) + ' مورد');
        }
        $('#xcrm-request-log-export').prop('disabled', !visibleRows.length);

        if (!logRows.length) {
            muted($el, 'هنوز درخواستی ثبت نشده است.');
            return;
        }
        if (!visibleRows.length) {
            muted($el, 'موردی مطابق جستجو یافت نشد.');
            return;
        }

        var html = '<div class="xcrm-table-wrapper"><table class="xcrm-table"><thead><tr>' +
            '<th scope="col">زمان</th>' +
            '<th scope="col">دسته</th>' +
            '<th scope="col">وضعیت</th>' +
            '<th scope="col">مدت</th>' +
            '<th scope="col">منبع</th>' +
            '</tr></thead><tbody>';
        visibleRows.forEach(function (s) { html += logRowHtml(s); });
        html += '</tbody></table></div>';
        $el.html(html);
    }

    function initRequestLog() {
        var el = document.getElementById('xcrm-request-log');
        if (!el) return;
        logRows = normalizeSamples(readJson(el, 'data-xcrm-samples'));
        logRows.reverse();  // newest first — mirrors the old array_reverse render
        renderLog();

        $('#xcrm-request-log-filter').on('input', renderLog);

        // Export = client-side CSV of the rows currently visible (task-3
        // ruling: already-rendered values only, no extra request).
        $('#xcrm-request-log-export').on('click', function () {
            if (!visibleRows.length) return;
            var headers = ['زمان', 'دسته', 'وضعیت', 'مدت', 'منبع'];
            var rows = visibleRows.map(function (s) {
                return [timeLabel(s.t), s.cat, s.status, s.ms === null ? '' : s.ms + 'ms', s.src];
            });
            A.exportCSV('xcrm-request-log-' + new Date().toISOString().slice(0, 10), headers, rows);
        });
    }

    /* ---------------- legacy handlers (verbatim from the old inline script) -- */

    $('#xcrm-retry-dead').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(ajaxurl, { action: 'xcrm_queue_retry_dead', nonce: nonce }, function (res) {
            if (window.XCRMAdmin) {
                XCRMAdmin.toast(res.success ? 'success' : 'error', res.data && res.data.message);
            }
            if (res.success) {
                setTimeout(function () { location.reload(); }, 800);
            } else {
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            $btn.prop('disabled', false);
            if (window.XCRMAdmin) {
                XCRMAdmin.toast('error', 'خطا در ارتباط با سرور');
            }
        });
    });
    $('#xcrm-reset-metrics').on('click', function () {
        if (!confirm('متریک‌های عملکرد پاک شوند؟')) return;
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(ajaxurl, { action: 'xcrm_health_reset_metrics', nonce: nonce }, function (res) {
            if (res.success) {
                setTimeout(function () { location.reload(); }, 600);
            } else {
                $btn.prop('disabled', false);
                if (window.XCRMAdmin) {
                    XCRMAdmin.toast('error', res.data && res.data.message);
                }
            }
        }).fail(function () {
            $btn.prop('disabled', false);
        });
    });

    /* ---------------- event outbox browser (AJAX, paginated) ---------------- */

    var outboxState = { page: 1, status: '', event_name: '', luid: '' };

    function outboxStatusBadge(status) {
        var map = {
            pending:   ['در انتظار', 'primary'],
            retrying:  ['تلاش مجدد', 'warning'],
            processing:['در حال اجرا', 'info'],
            delivered: ['تحویل‌شده', 'success']
            // dead-letter rows are parked into the failed store instead
            // (xcrm-failed-events); only pre-rename legacy rows keep the raw
            // status and fall through to the neutral badge below.
        };
        var entry = map[status] || [status || '—', 'neutral'];
        return '<span class="xcrm-badge xcrm-badge--' + entry[1] + '">' + A.esc(entry[0]) + '</span>';
    }

    function renderOutboxRows(res) {
        var $box = $('#xcrm-events-outbox');
        if (!res.success) {
            muted($box, 'خطا در دریافت فهرست رویدادها');
            return;
        }
        var data = res.data || {};
        var rows = data.rows || [];
        $('#xcrm-outbox-count').text(
            rows.length ? ('صفحه ' + A.toPersianNumber(String(data.page)) + ' از ' + A.toPersianNumber(String(data.pages)) +
                ' · کل: ' + A.toPersianNumber(String(data.total))) : ''
        );
        if (!rows.length) {
            $box.html('<p class="xcrm-muted">رویدادی مطابق فیلتر یافت نشد.</p>');
            return;
        }

        var html = '<div class="xcrm-table-wrapper"><table class="xcrm-table"><thead><tr>' +
            '<th scope="col">انتخاب</th>' +
            '<th scope="col">#</th><th scope="col">رویداد</th><th scope="col">وضعیت</th>' +
            '<th scope="col">تلاش</th><th scope="col">زمان رویداد (UTC)</th>' +
            '<th scope="col">HTTP</th><th scope="col">خطا</th><th scope="col"></th>' +
            '</tr></thead><tbody>';

        rows.forEach(function (row) {
            html += '<tr data-outbox-id="' + (parseInt(row.id, 10) || 0) + '">' +
                '<td><input type="checkbox" class="xcrm-outbox-check" value="' + (parseInt(row.id, 10) || 0) + '" aria-label="انتخاب رویداد"></td>' +
                '<td class="xcrm-table-cell-number">' + A.esc(String(row.id)) + '</td>' +
                '<td class="xcrm-table-cell-primary">' + A.esc(String(row.event_name)) + '</td>' +
                '<td>' + outboxStatusBadge(row.status) + '</td>' +
                '<td class="xcrm-table-cell-number">' + A.esc(String(row.attempts)) + '</td>' +
                '<td class="xcrm-table-cell-muted">' + A.esc(String(row.event_time || '')) + '</td>' +
                '<td class="xcrm-table-cell-number">' + (row.last_http_code ? A.esc(String(row.last_http_code)) : '—') + '</td>' +
                '<td class="xcrm-table-cell-muted">' + A.esc(String(row.last_error || '').slice(0, 80)) + '</td>' +
                '<td><button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm xcrm-outbox-inspect">جزئیات</button></td>' +
                '</tr>' +
                '<tr class="xcrm-outbox-detail xcrm-hidden"><td colspan="9"></td></tr>';
        });
        html += '</tbody></table></div>';

        // Pagination
        if ((data.pages || 0) > 1) {
            html += '<div class="xf-flex xf-gap-3 xf-items-center" style="margin-top:12px">' +
                '<button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-outbox-prev"' +
                    (data.page <= 1 ? ' disabled' : '') + '>قبلی</button>' +
                '<button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-outbox-next"' +
                    (data.page >= data.pages ? ' disabled' : '') + '>بعدی</button>' +
                '</div>';
        }
        $box.html(html);
    }

    function loadOutbox() {
        var $box = $('#xcrm-events-outbox');
        $box.html('<p class="xcrm-muted">در حال بارگذاری…</p>');
        $.post(ajaxurl, {
            action:     'xcrm_events_queue_list',
            nonce:      nonce,
            status:     outboxState.status,
            event_name: outboxState.event_name,
            luid:       outboxState.luid,
            page:       outboxState.page
        }, renderOutboxRows).fail(function () {
            muted($box, 'خطا در ارتباط با سرور');
        });
    }

    function initOutboxBrowser() {
        if (!$('#xcrm-events-outbox').length) return;

        $('#xcrm-outbox-search').on('click', function () {
            outboxState.status = $('#xcrm-outbox-status').val() || '';
            outboxState.event_name = $('#xcrm-outbox-event-name').val() || '';
            outboxState.luid = $('#xcrm-outbox-luid').val() || '';
            outboxState.page = 1;
            loadOutbox();
        });
        $('#xcrm-outbox-status').on('change', function () {
            $('#xcrm-outbox-search').trigger('click');
        });

        // Delegated: pagination, inspect, retry-selected, recover.
        $('#xcrm-events-outbox').on('click', '#xcrm-outbox-prev', function () {
            outboxState.page = Math.max(1, outboxState.page - 1); loadOutbox();
        }).on('click', '#xcrm-outbox-next', function () {
            outboxState.page = outboxState.page + 1; loadOutbox();
        }).on('click', '.xcrm-outbox-inspect', function () {
            var $btn = $(this);
            var id = parseInt($btn.closest('tr').attr('data-outbox-id'), 10) || 0;
            var $detail = $btn.closest('tr').next('.xcrm-outbox-detail');
            if (!$detail.hasClass('xcrm-hidden')) { $detail.addClass('xcrm-hidden'); return; }
            $btn.prop('disabled', true);
            $.post(ajaxurl, { action: 'xcrm_events_queue_inspect', nonce: nonce, id: id }, function (res) {
                $btn.prop('disabled', false);
                if (!res.success) {
                    if (window.XCRMAdmin) XCRMAdmin.toast('error', res.data && res.data.message);
                    return;
                }
                var row = res.data.row || {};
                var payload = res.data.payload || {};
                var html = '<div class="xcrm-muted" style="margin-bottom:8px">' +
                    'event_time: <span class="xcrm-ltr">' + A.esc(String(row.event_time || '')) + '</span> UTC' +
                    ' · luid: <span class="xcrm-ltr">' + A.esc(String(row.luid || '—')) + '</span>' +
                    ' · client_pid: <span class="xcrm-ltr">' + A.esc(String(row.client_pid || '—')) + '</span>' +
                    ' · created: <span class="xcrm-ltr">' + A.esc(String(row.created_at || '')) + '</span>' +
                    (row.sent_at ? ' · sent: <span class="xcrm-ltr">' + A.esc(String(row.sent_at)) + '</span>' : '') +
                    '</div>';
                if (row.last_error) {
                    html += '<div class="xcrm-table-cell-muted" style="margin-bottom:8px">خطا: ' +
                        A.esc(String(row.last_error)) + '</div>';
                }
                var $pre = $('<pre class="xcrm-ltr" style="white-space:pre-wrap;word-break:break-all;max-height:320px;overflow:auto"></pre>');
                $pre.text(JSON.stringify(payload, null, 2)); // text() — never HTML-injected
                $detail.children('td').empty().append(html).append($pre);
                $detail.removeClass('xcrm-hidden');
            }).fail(function () { $btn.prop('disabled', false); });
        });

        $('#xcrm-outbox-retry-selected').on('click', function () {
            var ids = $('.xcrm-outbox-check:checked').map(function () { return parseInt($(this).val(), 10) || 0; }).get();
            if (!ids.length) {
                if (window.XCRMAdmin) XCRMAdmin.toast('error', 'ابتدا رویدادی را انتخاب کنید');
                return;
            }
            $.post(ajaxurl, { action: 'xcrm_events_queue_retry', nonce: nonce, ids: ids }, function (res) {
                if (res.success) {
                    if (window.XCRMAdmin) XCRMAdmin.toast('success', res.data && res.data.message);
                    loadOutbox();
                } else if (window.XCRMAdmin) {
                    XCRMAdmin.toast('error', res.data && res.data.message);
                }
            });
        });

        $('#xcrm-outbox-recover').on('click', function () {
            $.post(ajaxurl, { action: 'xcrm_events_queue_recover', nonce: nonce }, function (res) {
                if (res.success) {
                    if (window.XCRMAdmin) XCRMAdmin.toast('success', res.data && res.data.message);
                    loadOutbox();
                } else if (window.XCRMAdmin) {
                    XCRMAdmin.toast('error', res.data && res.data.message);
                }
            });
        });

        loadOutbox(); // first page on boot
    }

    /* ---------------- boot ---------------- */

    renderQueueViz();
    renderBreakerTimeline();
    renderCacheDonut();
    renderSlowestEndpoints();
    initRequestLog();
    initOutboxBrowser();
});
