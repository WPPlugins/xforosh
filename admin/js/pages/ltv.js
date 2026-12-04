/**
 * LTV & Retention page (Task 11) — page script for admin/views/analytics/ltv.php.
 *
 * Tabs drive the job queue:
 *   LTV tab       → `ltv` (PRIMARY: only it decides content/empty/error) +
 *                   `ltv_by_channel` (SECONDARY: aggregates table + route
 *                   note; may rescue an empty page, never overrides an
 *                   error state — the cohorts compare pattern);
 *   Retention tab → `retention` (primary for its tab).
 *
 * Envelope capture, three-way failure split, latest-wins queue and the
 * generation guard are the reviewed cohorts.js pattern: A.reports.load()
 * flattens the response, so the raw envelope is captured from the global
 * ajaxSuccess keyed by the in-flight report id (reportOf) — the fail
 * handler alone cannot tell a server rejection from an unavailable route.
 *
 * Backend shapes (v1/services/ltv_service.py, views/retention):
 *   ltv            → {cohorts:[{cohort,size,cumulative_revenue_by_offset,
 *                    ltv_by_offset}], periods:[…], avg_ltv_by_offset:[…],
 *                    metadata:{period,total_users,total_revenue}}
 *   ltv_by_channel → {channels:[{channel,users,purchases,total_revenue,
 *                    avg_ltv,revenue_share_pct}], metadata:{…}}
 *   retention      → {periods:[{period_label,period_index,cohort_size,
 *                    retained_users,retention_rate,cumulative_rate}],
 *                    overall_retention:{d1,d7,d30}, curve:[{x,y,label}]}
 *
 * Defensive rules: absent field → omitted / '—', never a fabricated 0;
 * visibility only via xcrm-hidden class removal (never .show()); controls,
 * insight and the tab switcher live OUTSIDE #xcrm-content so the
 * empty/error states never trap the user.
 */
(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;

    var loading = false;   // single in-flight request per screen
    var queue = [];        // jobs for the CURRENT state; a newer state replaces them
    var generation = 0;    // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';   // report id in flight — scopes envelope capture to this job
    var activeTab = 'ltv';
    var stateLocked = false;      // a primary failure owns the screen state
    var ltv = null;               // per-load settlement state for the LTV tab

    /* ── envelope capture (cohorts.js pattern) ─────────────────────────── */

    var lastEnvelope = null;
    $(document).ajaxSuccess(function (event, xhr, settings, data) {
        if (currentJob && reportOf(settings) === currentJob) lastEnvelope = data;
    });

    function reportOf(settings) {
        var data = settings && settings.data;
        if (data && typeof data === 'object') return String(data.report || '');
        if (typeof data !== 'string') return '';
        var m = data.match(/[?&]report=([^&]*)/);
        if (!m) return '';
        try {
            return decodeURIComponent(m[1].replace(/\+/g, ' '));
        } catch (e) {
            return '';
        }
    }

    /* ── value helpers: absent → null / '—', never a fabricated 0 ──────── */

    function toNum(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = typeof v === 'number' ? v : Number(v);
        return isFinite(n) ? n : null;
    }

    function textOrDash(v) {
        if (v === null || v === undefined || v === '') return '—';
        return A.esc(String(v));
    }

    function numCell(v) {
        var n = toNum(v);
        if (n === null) return '—';
        return A.esc(A.formatNumber(n));
    }

    function curCell(v) {
        var n = toNum(v);
        if (n === null) return '—';
        return A.esc(A.formatCurrency(n));
    }

    function pctCell(v) {
        var n = toNum(v);
        if (n === null) return '—';
        var pct = Math.abs(n) <= 1 ? n * 100 : n; // fraction vs percent heuristic (charts.js:76-81)
        return A.esc(A.toPersianNumber(String(Math.round(pct * 10) / 10)) + '٪');
    }

    function faNum(v) {
        var n = toNum(v);
        if (n === null) return null;
        return A.toPersianNumber(A.formatNumber(n));
    }

    /* ── params: whitelist to the map's schema + universal range ───────── */

    function rangeParams(state) {
        var out = {};
        if (state && state.range) out.range = state.range;
        if (state && state.from) out.from = state.from;
        if (state && state.to) out.to = state.to;
        return out;
    }

    function conversionEvent(state) {
        return (state && state.conversion_event) ? String(state.conversion_event) : 'purchase';
    }

    function retentionPeriod(state) {
        return (state && state.period) ? String(state.period) : 'day';
    }

    /* ── job queue (latest-wins + generation guard) ────────────────────── */

    function load(state) {
        generation++;
        stateLocked = false;
        ltv = { primaryDone: false, channelsDone: false, primaryData: false, channelsData: false };

        // Tab-scoped control visibility (class only — xcrm-hidden is !important).
        $('#xcrm-ltv-conversion-wrap').toggleClass('xcrm-hidden', activeTab !== 'ltv');
        $('#xcrm-ltv-retention-period-wrap').toggleClass('xcrm-hidden', activeTab !== 'retention');

        var jobs = [];
        if (activeTab === 'ltv') {
            var base = rangeParams(state);
            var ltvParams = $.extend({}, base, { conversion_event: conversionEvent(state) });
            jobs.push({ id: 'ltv', params: ltvParams });
            jobs.push({ id: 'ltv_by_channel', params: ltvParams });
        } else {
            jobs.push({
                id: 'retention',
                params: $.extend({}, rangeParams(state), { period: retentionPeriod(state) })
            });
        }

        queue = jobs;
        drain();
    }

    function drain() {
        if (loading) return;
        var job = queue.shift();
        if (!job) return;
        var gen = generation;
        loading = true;
        lastEnvelope = null; // never classify a failure with a previous call's envelope
        currentJob = job.id;
        A.reports.load(job.id, job.params)
            .done(function (payload) {
                if (gen === generation) render(payload, job.id);
            })
            .fail(function (message) {
                if (gen === generation) onFailure(message || 'خطا در دریافت گزارش', job.id);
            })
            .always(function () {
                loading = false;
                drain(); // a newer state queued while this ran
            });
    }

    /* ── failure handling ──────────────────────────────────────────────── */

    var SECONDARY = { ltv_by_channel: true };

    /**
     * Three-way split off the captured envelope (reviews pattern):
     *   success === false             → server rejected the REQUEST → showError;
     *   envelope + state=unavailable → ROUTE down → warning insight naming it;
     *   lastEnvelope === null         → transport/parse died → showError + retry.
     * Secondary (by-channel) failures are NON-BLOCKING: they only annotate
     * the channel note and never touch the primary's content state.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();

        if (SECONDARY[reportId]) {
            if (ltv) ltv.channelsDone = true;
            $('#xcrm-ltv-channel-note')
                .text('کانال‌ها در دسترس نیست — مسیر: ' + routeFor(reportId))
                .removeClass('xcrm-hidden');
            settleLtv();
            return;
        }

        // Primary failure owns the screen.
        stateLocked = true;
        if (lastEnvelope && lastEnvelope.success === false) {
            hideInsight();
            clearTab();
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            $('#xcrm-ltv-insight')
                .html(A.insight('warning', 'گزارش در دسترس نیست',
                    message + ' — مسیر: ' + routeFor(reportId)))
                .removeClass('xcrm-hidden');
            clearTab();
            A.showContent(); // body is clean — only the warning remains
            return;
        }
        hideInsight();
        clearTab();
        A.showError(message);
    }

    function hideInsight() {
        $('#xcrm-ltv-insight').addClass('xcrm-hidden').empty();
    }

    /** Backend route of a report id (server-rendered data-route). */
    function routeFor(reportId) {
        var route = '';
        $('[data-report]').each(function () {
            if (String($(this).attr('data-report')) === String(reportId)) {
                route = String($(this).attr('data-route') || '');
                return false;
            }
        });
        return route || String(reportId || '');
    }

    /* ── rendering ─────────────────────────────────────────────────────── */

    function charts() {
        return A.charts || null;
    }

    function isObj(v) {
        return v !== null && typeof v === 'object' && !Array.isArray(v);
    }

    function render(payload, reportId) {
        var data = isObj(payload) ? payload : {};
        if (reportId === 'ltv') {
            if (ltv) { ltv.primaryDone = true; ltv.primaryData = renderLtv(data); }
            settleLtv();
        } else if (reportId === 'ltv_by_channel') {
            if (ltv) { ltv.channelsDone = true; ltv.channelsData = renderChannels(data); }
            settleLtv();
        } else if (reportId === 'retention') {
            renderRetention(data);
        }
    }

    /** Both LTV-tab jobs settled → any data at all keeps content visible,
     *  none → the empty state. A primary failure locked the state already. */
    function settleLtv() {
        if (!ltv || stateLocked) return;
        if (!ltv.primaryDone || !ltv.channelsDone) return;
        A.hideSkeletons();
        if (ltv.primaryData || ltv.channelsData) {
            A.showContent();
        } else {
            A.showEmpty();
        }
    }

    function clearTab() {
        if (activeTab === 'ltv') clearLtv();
        else clearRetention();
    }

    function clearLtv() {
        $('#xcrm-ltv-chart').empty();
        $('#xcrm-ltv-summary').text('').addClass('xcrm-hidden');
        $('#xcrm-ltv-channel-note').text('').addClass('xcrm-hidden');
        $('#xcrm-ltv-table-section').addClass('xcrm-hidden');
        $('#xcrm-ltv-table-head').empty();
        $('#xcrm-ltv-table-body').empty();
        $('#xcrm-ltv-channels-section').addClass('xcrm-hidden');
        $('#xcrm-ltv-channels-head').empty();
        $('#xcrm-ltv-channels-body').empty();
    }

    function clearRetention() {
        $('#xcrm-retention-chart').empty();
        $('#xcrm-retention-summary').text('').addClass('xcrm-hidden');
        $('#xcrm-retention-table-section').addClass('xcrm-hidden');
        $('#xcrm-retention-table-head').empty();
        $('#xcrm-retention-table-body').empty();
    }

    /* ── LTV tab ───────────────────────────────────────────────────────── */

    /** Overall curve + up to 10 cohort curves → one multi-series chart.
     *  Returns true when anything chartable or tabular was present. */
    function renderLtv(data) {
        clearLtv();

        var meta = isObj(data.metadata) ? data.metadata : {};
        var summaryBits = [];
        var users = faNum(meta.total_users);
        if (users !== null) summaryBits.push('کاربران: ' + users);
        var revenue = toNum(meta.total_revenue);
        if (revenue !== null) summaryBits.push('درآمد: ' + A.esc(A.formatCurrency(revenue)));
        if (meta.period) summaryBits.push('دوره: ' + A.esc(String(meta.period)));
        if (summaryBits.length) {
            $('#xcrm-ltv-summary').text(summaryBits.join(' · ')).removeClass('xcrm-hidden');
        }

        var periods = Array.isArray(data.periods) ? data.periods : [];
        var cohorts = Array.isArray(data.cohorts) ? data.cohorts : [];
        var avg = Array.isArray(data.avg_ltv_by_offset) ? data.avg_ltv_by_offset : [];

        // Multi-series lines: the overall average first, then cohort curves.
        var series = [];
        var avgPoints = [];
        avg.forEach(function (v, i) {
            var n = toNum(v);
            if (n === null) return; // absent offset → skipped, never 0
            avgPoints.push({ x: i, y: n, label: periodLabel(periods, i) });
        });
        if (avgPoints.length) series.push({ label: 'میانگین LTV', points: avgPoints });

        cohorts.slice(0, 10).forEach(function (c, idx) {
            var vals = c && Array.isArray(c.ltv_by_offset) ? c.ltv_by_offset : [];
            var points = [];
            vals.forEach(function (v, i) {
                var n = toNum(v);
                if (n === null) return;
                points.push({ x: i, y: n, label: periodLabel(periods, i) });
            });
            if (points.length) series.push({ label: cohortLabel(c, idx), points: points });
        });

        if (series.length && charts() && typeof charts().line === 'function') {
            charts().line($('#xcrm-ltv-chart'), series, {
                emptyMessage: 'داده‌ای برای منحنی LTV وجود ندارد'
            });
        } else {
            $('#xcrm-ltv-chart').empty();
        }

        // Cohort rows: column set = cohort/size + one column per period.
        var rowsRendered = 0;
        if (cohorts.length) {
            var head = '<tr><th scope="col">کوهورت</th><th scope="col">اندازه</th>';
            var colCount = periods.length;
            if (!colCount) {
                cohorts.some(function (c) {
                    if (c && Array.isArray(c.ltv_by_offset)) {
                        colCount = c.ltv_by_offset.length;
                        return true;
                    }
                    return false;
                });
            }
            for (var i = 0; i < colCount; i++) head += '<th scope="col">' + periodLabel(periods, i) + '</th>';
            head += '</tr>';
            $('#xcrm-ltv-table-head').html(head);

            var body = '';
            cohorts.forEach(function (c) {
                if (!isObj(c)) return;
                var vals = Array.isArray(c.ltv_by_offset) ? c.ltv_by_offset : [];
                var row = '<tr><td>' + textOrDash(c.cohort) + '</td><td>' + numCell(c.size) + '</td>';
                for (var j = 0; j < colCount; j++) row += '<td>' + curCell(vals[j]) + '</td>';
                body += row + '</tr>';
                rowsRendered++;
            });
            $('#xcrm-ltv-table-body').html(body);
            if (rowsRendered) $('#xcrm-ltv-table-section').removeClass('xcrm-hidden');
        }

        return !!(series.length || rowsRendered);
    }

    /** By-channel AGGREGATES (not curves) → defensive table.
     *  Returns true when at least one channel row rendered. */
    function renderChannels(data) {
        var rows = Array.isArray(data.channels) ? data.channels.filter(isObj) : [];
        if (!rows.length) {
            $('#xcrm-ltv-channels-section').addClass('xcrm-hidden');
            $('#xcrm-ltv-channels-head').empty();
            $('#xcrm-ltv-channels-body').empty();
            return false;
        }

        // Union of keys present in the rows that came back.
        var KEYS = [
            ['channel', 'کانال', 'text'],
            ['users', 'کاربران', 'num'],
            ['purchases', 'خریدها', 'num'],
            ['total_revenue', 'درآمد', 'cur'],
            ['avg_ltv', 'میانگین LTV', 'cur'],
            ['revenue_share_pct', 'سهم درآمد', 'pct']
        ];
        var present = KEYS.filter(function (k) {
            return rows.some(function (r) { return r[k[0]] !== undefined && r[k[0]] !== null; });
        });
        if (!present.length) {
            $('#xcrm-ltv-channels-section').addClass('xcrm-hidden');
            return false;
        }

        var head = '<tr>';
        present.forEach(function (k) { head += '<th scope="col">' + k[1] + '</th>'; });
        head += '</tr>';
        $('#xcrm-ltv-channels-head').html(head);

        var body = '';
        rows.forEach(function (r) {
            body += '<tr>';
            present.forEach(function (k) {
                var v = r[k[0]];
                if (k[2] === 'num') body += '<td>' + numCell(v) + '</td>';
                else if (k[2] === 'cur') body += '<td>' + curCell(v) + '</td>';
                else if (k[2] === 'pct') body += '<td>' + pctCell(v) + '</td>';
                else body += '<td>' + textOrDash(v) + '</td>';
            });
            body += '</tr>';
        });
        $('#xcrm-ltv-channels-body').html(body);
        $('#xcrm-ltv-channels-section').removeClass('xcrm-hidden');
        $('#xcrm-ltv-channel-note')
            .text('کانال‌ها: ' + A.toPersianNumber(String(rows.length)))
            .removeClass('xcrm-hidden');
        return true;
    }

    /* ── Retention tab ─────────────────────────────────────────────────── */

    /** Returns true when a curve point or a table row rendered. */
    function renderRetention(data) {
        clearRetention();

        var meta = isObj(data.metadata) ? data.metadata : {};
        var overall = isObj(data.overall_retention) ? data.overall_retention : {};
        var bits = [];
        [['d1', 'D1'], ['d7', 'D7'], ['d30', 'D30']].forEach(function (pair) {
            var n = toNum(overall[pair[0]]);
            if (n === null) return; // absent bucket → omitted, never 0
            var pct = Math.abs(n) <= 1 ? n * 100 : n;
            bits.push(pair[1] + ': ' + A.toPersianNumber(String(Math.round(pct * 10) / 10)) + '٪');
        });
        if (meta.total_users !== undefined && meta.total_users !== null) {
            var tu = faNum(meta.total_users);
            if (tu !== null) bits.push('کاربران: ' + tu);
        }
        if (bits.length) {
            $('#xcrm-retention-summary').text(bits.join(' · ')).removeClass('xcrm-hidden');
        }

        // Curve → single-series line (only points the backend returned).
        var curve = Array.isArray(data.curve) ? data.curve : [];
        var points = [];
        curve.forEach(function (p, i) {
            if (!isObj(p)) return;
            var y = toNum(p.y);
            if (y === null) return;
            var x = toNum(p.x);
            points.push({
                x: x === null ? i : x,
                y: y,
                label: p.label ? String(p.label) : ('دوره ' + A.toPersianNumber(String(i + 1)))
            });
        });
        if (points.length && charts() && typeof charts().line === 'function') {
            charts().line($('#xcrm-retention-chart'), [{ label: 'نرخ ماندگاری', points: points }], {
                emptyMessage: 'داده‌ای برای منحنی ماندگاری وجود ندارد'
            });
        } else {
            $('#xcrm-retention-chart').empty();
        }

        // Period rows: union of keys present across rows.
        var rows = Array.isArray(data.periods) ? data.periods.filter(isObj) : [];
        var rowsRendered = 0;
        if (rows.length) {
            var COLS = [
                ['period_label', 'دوره', 'text'],
                ['cohort_size', 'اندازه کوهورت', 'num'],
                ['retained_users', 'بازگشته‌ها', 'num'],
                ['retention_rate', 'نرخ ماندگاری', 'pct'],
                ['cumulative_rate', 'نرخ تجمعی', 'pct']
            ];
            var present = COLS.filter(function (k) {
                return rows.some(function (r) { return r[k[0]] !== undefined && r[k[0]] !== null; });
            });
            if (present.length) {
                var head = '<tr>';
                present.forEach(function (k) { head += '<th scope="col">' + k[1] + '</th>'; });
                head += '</tr>';
                $('#xcrm-retention-table-head').html(head);

                var body = '';
                rows.forEach(function (r) {
                    body += '<tr>';
                    present.forEach(function (k) {
                        var v = r[k[0]];
                        if (k[2] === 'num') body += '<td>' + numCell(v) + '</td>';
                        else if (k[2] === 'pct') body += '<td>' + pctCell(v) + '</td>';
                        else body += '<td>' + textOrDash(v) + '</td>';
                    });
                    body += '</tr>';
                    rowsRendered++;
                });
                $('#xcrm-retention-table-body').html(body);
                $('#xcrm-retention-table-section').removeClass('xcrm-hidden');
            }
        }

        var hasData = !!(points.length || rowsRendered);
        A.hideSkeletons();
        if (hasData) A.showContent();
        else A.showEmpty();
        return hasData;
    }

    function periodLabel(periods, i) {
        var p = periods && periods[i];
        if (p !== null && p !== undefined && String(p) !== '') return A.esc(String(p));
        return 'دوره ' + A.toPersianNumber(String(i + 1));
    }

    function cohortLabel(c, idx) {
        var d = c && c.cohort;
        if (d !== null && d !== undefined && String(d) !== '') return A.esc(String(d));
        return 'کوهورت ' + A.toPersianNumber(String(idx + 1));
    }

    /* ── tab switcher ──────────────────────────────────────────────────── */

    function setTab(tab) {
        if (tab !== 'ltv' && tab !== 'retention') tab = 'ltv';
        if (tab === activeTab) return;
        activeTab = tab;

        $('[data-ltv-tab]').each(function () {
            var on = String($(this).attr('data-ltv-tab')) === tab;
            $(this)
                .attr('aria-selected', on ? 'true' : 'false')
                .toggleClass('xcrm-btn--primary', on)
                .toggleClass('xcrm-btn--ghost', !on);
        });
        $('#xcrm-ltv-panel-curves').toggleClass('xcrm-hidden', tab !== 'ltv');
        $('#xcrm-ltv-panel-retention').toggleClass('xcrm-hidden', tab !== 'retention');

        hideInsight();
        load(filtersApi.getState());
    }

    /* ── init ──────────────────────────────────────────────────────────── */

    $(function () {
        // Range + tab-scoped selects: one URL-synced state (the view hands
        // #xcrm-ltv-controls — shared bar AND these selects — as $bar).
        var filtersApi = A.filters.init({
            $bar: $('#xcrm-ltv-controls'),
            params: [
                {
                    key: 'conversion_event',
                    label: 'رویداد تبدیل',
                    type: 'select',
                    'default': 'purchase',
                    options: [
                        { value: 'purchase', label: 'خرید' },
                        { value: 'signup', label: 'ثبت‌نام' },
                        { value: 'login', label: 'ورود' },
                        { value: 'form_submit', label: 'ارسال فرم' }
                    ]
                },
                {
                    key: 'period',
                    label: 'دوره ماندگاری',
                    type: 'select',
                    'default': 'day',
                    options: [
                        { value: 'day', label: 'روزانه' },
                        { value: 'week', label: 'هفتگی' },
                        { value: 'month', label: 'ماهانه' }
                    ]
                }
            ],
            onChange: function (state) {
                load(state);
            }
        });

        $(document).on('click', '[data-ltv-tab]', function () {
            setTab(String($(this).attr('data-ltv-tab')));
        });

        A.bindDemoToggle(nonce);
        A.bindRetry('#xcrm-ltv-retry', function () {
            load(filtersApi.getState());
        });
    });
})(jQuery);
