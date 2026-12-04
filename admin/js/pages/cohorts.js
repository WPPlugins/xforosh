/**
 * Cohorts page (Task 10) — retention heatmap, per-cohort curve overlay and
 * A/B cohort compare on the generic report pipeline.
 *
 * Report selection follows the compare toggle:
 *   compare OFF → reports.load('cohorts')  (period/cohort_type/event_name)
 *   compare ON  → reports.load('cohorts') + reports.load('cohorts_compare')
 *                 queued from the SAME filter state — the queue runs them
 *                 sequentially, so both charts on screen reflect one state.
 * The compare request carries its OWN cohort definitions (the two date
 * pickers) and never replaces the heatmap request.
 *
 * Transport params are whitelisted per report (XCRM_Analytics_API's
 * validate_params() fails closed on anything else): only {range, from, to}
 * travel top-level for every report, plus each report's own schema keys —
 * {period, cohort_type, event_name} for `cohorts`, {cohort_a, cohort_b,
 * period_type} (nested definitions) for `cohorts_compare`.
 *
 * A custom cohort with no event name never reaches the wire: the backend
 * cannot answer it, so the hint beside the input explains the empty state
 * instead of a guaranteed server error. Same for incomplete/inverted
 * picker ranges on the compare route.
 *
 * Defensive rendering throughout: an absent field renders as '—' or is
 * omitted from the chart — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;   // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];        // jobs for the CURRENT state; a newer state replaces them
    var generation = 0;    // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';   // report id in flight — scopes envelope capture to this job
    var savedLoading = false;
    var comparePrefilled = false; // empty pickers seeded once with current/previous window

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (see reports.js Finding 2), so the raw envelope is always set by
     * the time .fail() executes. The report id is parsed out of the request
     * body so the one-shot `cohorts_saved` call can never be mistaken for
     * the main job's envelope (they overlap on first paint), and a compare
     * failure never classifies itself with the cohorts envelope.
     */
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

    /* ── value helpers: absent → null, never a fabricated 0 ─────────────── */

    function toNum(v) {
        if (v === null || v === undefined || v === '') return null;
        var n = typeof v === 'number' ? v : Number(v);
        return isFinite(n) ? n : null;
    }

    /** Persian percent: ≤1 is a fraction (0.42 → ۴۲٪), larger is already a
     *  percentage (85 → ۸۵٪) — the same rule charts.js applies. */
    function faPct(v) {
        var n = toNum(v);
        if (n === null) return '';
        if (Math.abs(n) <= 1) n = n * 100;
        return A.toPersianNumber(String(Math.round(n))) + '٪';
    }

    /**
     * Heatmap formatter: charts.js shares ONE valueFormat between the cell
     * value and the cohort-size tooltip line, so it must serve both.
     * Retention cells are fractions (the 0→1 colour scale) → Persian
     * percent; anything larger is a user count → grouped number. (A cohort
     * of size 0/1 therefore reads as a percent — a degenerate-cohort edge
     * the shared formatter cannot disambiguate.)
     */
    function heatFmt(v) {
        var n = toNum(v);
        if (n === null) return '—';
        if (Math.abs(n) <= 1) return faPct(n);
        return A.formatNumber(n);
    }

    function textOrDash(v) {
        if (v === null || v === undefined || v === '') return '—';
        return A.esc(String(v));
    }

    function numCell(v) {
        var n = toNum(v);
        return n === null ? '—' : A.esc(A.formatNumber(n));
    }

    function pctCell(v) {
        var n = toNum(v);
        return n === null ? '—' : A.esc(faPct(n));
    }

    /* ── date math (mirrors XCRM_Analytics_API::resolve_range()) ────────── */

    var ISO_RE = /^\d{4}-\d{2}-\d{2}$/;

    function isoOf(y, m, d) {
        return y + '-' + (m < 10 ? '0' : '') + m + '-' + (d < 10 ? '0' : '') + d;
    }

    function parseIso(iso) {
        var p = String(iso || '').split('-');
        if (p.length !== 3) return null;
        var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
        return isNaN(d.getTime()) ? null : d;
    }

    function shiftIso(iso, days) {
        var d = parseIso(iso);
        if (!d) return '';
        d.setDate(d.getDate() + days);
        return isoOf(d.getFullYear(), d.getMonth() + 1, d.getDate());
    }

    /** Inclusive day span of [start, end]; 0 when either date is unusable. */
    function daysBetween(start, end) {
        var a = parseIso(start);
        var b = parseIso(end);
        if (!a || !b) return 0;
        return Math.round((b - a) / 86400000) + 1;
    }

    /** The CURRENT window the WP layer derives: custom from/to, else the
     *  preset's last-N-days ending today (same rule as resolve_range()). */
    function currentPeriod(state) {
        if (state && state.range === 'custom' && state.from && state.to) {
            return { start: String(state.from), end: String(state.to) };
        }
        var days = parseInt(String((state && state.range) || '30d').replace(/d$/, ''), 10);
        if (!isFinite(days) || days < 1) days = 30;
        var now = new Date();
        var end = isoOf(now.getFullYear(), now.getMonth() + 1, now.getDate());
        return { start: shiftIso(end, -(days - 1)), end: end };
    }

    /** The immediately-preceding window of the same length (compare seed). */
    function previousPeriod(period) {
        var span = daysBetween(period.start, period.end);
        if (span < 1) return null;
        var end = shiftIso(period.start, -1);
        var start = shiftIso(end, -(span - 1));
        return start && end ? { start: start, end: end } : null;
    }

    /* ── page filter enums (URL values fall back to the schema defaults) ── */

    var PERIODS = ['day', 'week', 'month'];
    var COHORT_TYPES = ['registration', 'first_event', 'custom'];
    var PERIOD_LABELS = { day: 'روزانه', week: 'هفتگی', month: 'ماهانه' };
    var COHORT_TYPE_LABELS = {
        registration: 'بر اساس ثبت‌نام',
        first_event: 'اولین رویداد',
        custom: 'سفارشی'
    };

    function periodOf(state) {
        var p = state ? String(state.period || '') : '';
        return PERIODS.indexOf(p) !== -1 ? p : 'month';
    }

    function cohortTypeOf(state) {
        var t = state ? String(state.cohort_type || '') : '';
        return COHORT_TYPES.indexOf(t) !== -1 ? t : 'first_event';
    }

    /* ── request params (whitelisted per report) ────────────────────────── */

    /** Only the keys XCRM_Analytics_API accepts for EVERY report —
     *  universal_params() = {range, from, to}; page keys are added per job. */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    function eventName() {
        return String($('#xcrm-cohort-event').val() || '').trim();
    }

    /** Picker window; a value that is not a real ISO date counts as absent. */
    function pickerDates(which) {
        var $p = $('[data-cohort-picker="' + which + '"]');
        var from = String($p.find('[data-cohort-field="from"]').val() || '').trim();
        var to = String($p.find('[data-cohort-field="to"]').val() || '').trim();
        return {
            from: ISO_RE.test(from) ? from : '',
            to: ISO_RE.test(to) ? to : ''
        };
    }

    /** Nested cohort definition for `cohorts_compare`; only present keys
     *  travel (the WP layer type-checks arrays but never invents dates). */
    function pickerDef(which) {
        var d = pickerDates(which);
        var def = {};
        if (d.from) def.start_date = d.from;
        if (d.to) def.end_date = d.to;
        var $p = $('[data-cohort-picker="' + which + '"]');
        var ev = String($p.find('[data-cohort-field="event_name"]').val() || '').trim();
        if (ev) def.event_name = ev;
        return def;
    }

    /** '' when both pickers carry a usable from/to (and none is inverted),
     *  else the Persian hint that keeps a doomed compare request off the
     *  wire instead of earning a server-side invalid_params error. */
    function compareIssue() {
        var a = pickerDates('a');
        var b = pickerDates('b');
        if (a.from && a.to && a.from > a.to) {
            return 'بازه کوهورت الف: تاریخ شروع باید قبل از تاریخ پایان باشد';
        }
        if (b.from && b.to && b.from > b.to) {
            return 'بازه کوهورت ب: تاریخ شروع باید قبل از تاریخ پایان باشد';
        }
        if (!(a.from && a.to && b.from && b.to)) {
            return 'برای مقایسه، بازه تاریخ هر دو کوهورت (الف و ب) را تعیین کنید';
        }
        return '';
    }

    function buildCohortJob(state) {
        var params = rangeParams(state);
        params.period = periodOf(state);
        params.cohort_type = cohortTypeOf(state);
        if (params.cohort_type === 'custom') {
            var ev = eventName();
            if (ev) params.event_name = ev; // sent only when it can matter
        }
        return { id: 'cohorts', params: params };
    }

    function buildCompareJob(state) {
        var params = rangeParams(state);
        params.cohort_a = pickerDef('a');
        params.cohort_b = pickerDef('b');
        params.period_type = periodOf(state);
        return { id: 'cohorts_compare', params: params };
    }

    /* ── controls: event field reveal + one-shot picker seed ────────────── */

    function setPicker(which, range) {
        var $p = $('[data-cohort-picker="' + which + '"]');
        $p.find('[data-cohort-field="from"]').val(range && range.start ? range.start : '');
        $p.find('[data-cohort-field="to"]').val(range && range.end ? range.end : '');
    }

    /** Seed empty pickers with the current/previous window (compare-toggle
     *  semantics of the funnels page) exactly once — user input is never
     *  overwritten afterwards, and a URL-borne garbage enum is repaired on
     *  the state AND the select so both stay in step. */
    function maybePrefillPickers(state) {
        if (!state || !state.compare || comparePrefilled) return;
        var a = pickerDates('a');
        var b = pickerDates('b');
        if (a.from || a.to || b.from || b.to) {
            comparePrefilled = true; // someone already set a window — leave it
            return;
        }
        var current = currentPeriod(state);
        var prev = previousPeriod(current);
        setPicker('a', current);
        if (prev) setPicker('b', prev);
        comparePrefilled = true;
    }

    function syncEventType(state) {
        if (!state) return;
        state.period = periodOf(state);
        state.cohort_type = cohortTypeOf(state);
        $('#xcrm-cohort-period').val(state.period);
        $('#xcrm-cohort-type').val(state.cohort_type);

        var custom = state.cohort_type === 'custom';
        $('#xcrm-cohort-event-wrap').toggleClass('xcrm-hidden', !custom);
        var needEvent = custom && !eventName();
        $('#xcrm-cohort-event-hint')
            .text(needEvent ? 'برای نوع کوهورت سفارشی، نام رویداد را وارد کنید' : '')
            .toggleClass('xcrm-hidden', !needEvent);
    }

    /* ── load / drain: one job queue per state, latest state wins ───────── */

    function load(state) {
        generation++;
        syncEventType(state);
        maybePrefillPickers(state);

        if (state.compare) {
            $('#xcrm-cohort-compare-panel').removeClass('xcrm-hidden');
        } else {
            $('#xcrm-cohort-compare-panel').addClass('xcrm-hidden');
            clearCompare();
        }

        // Custom cohort without an event name: nothing the backend could
        // answer — the hint by the input explains the empty state instead
        // of a guaranteed invalid_params error. The compare job has its own
        // cohort definitions and still runs.
        var skipCohorts = state.cohort_type === 'custom' && !eventName();

        var jobs = [];
        if (!skipCohorts) jobs.push(buildCohortJob(state));
        if (state.compare) {
            var issue = compareIssue();
            if (issue) {
                clearCompare();
                $('#xcrm-cohort-compare-summary').text(issue);
            } else {
                jobs.push(buildCompareJob(state));
            }
        }

        if (skipCohorts) {
            clearOutputs();
            A.hideSkeletons();
            A.showEmpty();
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

    /**
     * Failure split — the brief's three branches, read off the captured
     * envelope (identical to reports.js after its review round):
     *   success === false             → server rejected the REQUEST
     *                                   (nonce/capability/params) → showError;
     *   envelope + state=unavailable → the ROUTE is down → non-blocking
     *                                   warning insight naming the route;
     *   lastEnvelope === null         → jqXHR-level failure (network down,
     *                                   HTTP 500, parsererror): the TRANSPORT
     *                                   died → hard error with retry, never
     *                                   the "unavailable" warning.
     * The failed report's OWN outputs are wiped first (a compare failure
     * leaves the heatmap alone; a cohorts failure wipes the content) so no
     * stale chart stays visible or exportable under a failed load.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();
        var isCompare = reportId === 'cohorts_compare';

        if (lastEnvelope && lastEnvelope.success === false) {
            hideInsight();
            if (isCompare) clearCompare(); else clearOutputs();
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            $('#xcrm-cohorts-insight')
                .html(A.insight('warning', 'گزارش در دسترس نیست',
                    message + ' — مسیر: ' + routeFor(reportId)))
                .removeClass('xcrm-hidden');
            if (isCompare) {
                clearCompare();
                // The heatmap's own outcome (content/empty/error) is already
                // on screen from the cohorts job — leave that state alone.
            } else {
                clearOutputs();
                A.showContent(); // body is clean now — only the warning remains
            }
            return;
        }
        hideInsight();
        if (isCompare) clearCompare(); else clearOutputs();
        A.showError(message);
    }

    function hideInsight() {
        $('#xcrm-cohorts-insight').addClass('xcrm-hidden').empty();
    }

    /** Backend route of a report id (server-rendered data-route) — used by
     *  the unavailable warning insight to name the route. */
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

    /* ── rendering ──────────────────────────────────────────────────────── */

    function charts() {
        return (A.charts && typeof A.charts === 'object') ? A.charts : null;
    }

    /** Wipe every heatmap/table output and leave the chart kit's own "no
     *  data" message — an empty white box under the warning insight would
     *  read as a bug. */
    function clearOutputs() {
        $('#xcrm-cohort-table-head, #xcrm-cohort-table-body').empty();
        $('#xcrm-cohort-table-note').addClass('xcrm-hidden').empty();
        $('#xcrm-cohort-summary').empty();
        var c = charts();
        if (c && typeof c.heatmap === 'function') {
            c.heatmap($('#xcrm-cohort-heatmap'), null, {
                emptyMessage: 'داده‌ای برای نقشه حرارتی وجود ندارد'
            });
        } else {
            $('#xcrm-cohort-heatmap').empty();
        }
        if (c && typeof c.line === 'function') {
            c.line($('#xcrm-cohort-retention-chart'), [], {
                emptyMessage: 'داده‌ای برای منحنی ماندگاری وجود ندارد'
            });
        } else {
            $('#xcrm-cohort-retention-chart').empty();
        }
    }

    function clearCompare() {
        $('#xcrm-cohort-compare-summary').empty();
        var c = charts();
        if (c && typeof c.compareCurves === 'function') {
            c.compareCurves($('#xcrm-cohort-compare-chart'), null, {
                emptyMessage: 'داده‌ای برای مقایسه دو کوهورت وجود ندارد'
            });
        } else {
            $('#xcrm-cohort-compare-chart').empty();
        }
    }

    function render(payload, reportId) {
        A.hideSkeletons();

        if (reportId === 'cohorts_compare') {
            renderCompare(payload); // panel lives outside #xcrm-content
            return;
        }

        hideInsight();
        var data = payload && typeof payload === 'object' ? payload : {};
        var periods = Array.isArray(data.periods) ? data.periods : [];
        var raw = Array.isArray(data.cohorts) ? data.cohorts : [];
        // Null entries are dropped once, here: every downstream consumer
        // (summary count, heatmap, curve overlay, table) sees the same list.
        var cohorts = raw.filter(Boolean);

        if (!cohorts.length) {
            clearOutputs();
            A.showEmpty();
            return;
        }
        renderSummary(data, cohorts);
        renderHeatmap(periods, cohorts);
        renderCurves(periods, cohorts);
        renderTable(periods, cohorts, raw.length - cohorts.length);
        A.showContent();
    }

    /** Summary from metadata only when the backend actually sent it; the
     *  cohort count falls back to the rendered list (real data, not a guess). */
    function renderSummary(data, cohorts) {
        var meta = (data && data.metadata && typeof data.metadata === 'object')
            ? data.metadata : {};
        var parts = [];

        var total = toNum(meta.total_cohorts);
        parts.push('تعداد کوهورت‌ها: ' +
            A.toPersianNumber(String(Math.round(total === null ? cohorts.length : total))));

        var periodCount = toNum(meta.total_periods);
        if (periodCount !== null) {
            parts.push('تعداد دوره‌ها: ' + A.toPersianNumber(String(Math.round(periodCount))));
        }
        var pt = PERIOD_LABELS[String(meta.period_type || '')];
        if (pt) parts.push('دوره: ' + pt);
        var ct = COHORT_TYPE_LABELS[String(meta.cohort_type || '')];
        if (ct) parts.push('نوع کوهورت: ' + ct);

        $('#xcrm-cohort-summary').text(parts.join(' · '));
    }

    function renderHeatmap(periods, cohorts) {
        var $el = $('#xcrm-cohort-heatmap');
        if (!charts() || typeof charts().heatmap !== 'function') return;
        charts().heatmap($el, { periods: periods, cohorts: cohorts }, {
            emptyMessage: 'داده‌ای برای نقشه حرارتی وجود ندارد',
            valueFormat: heatFmt // cell % and the size tooltip line share it
        });
    }

    /** Retention overlay: one line per cohort, newest 10 (the section copy
     *  promises «حداکثر ۱۰ کوهورت»); null period cells are omitted from the
     *  series rather than plotted at 0. */
    function renderCurves(periods, cohorts) {
        var $el = $('#xcrm-cohort-retention-chart');
        if (!charts() || typeof charts().line !== 'function') return;
        charts().line($el, seriesOf(periods, cohorts), {
            emptyMessage: 'داده‌ای برای منحنی ماندگاری وجود ندارد',
            valueFormat: faPct
        });
    }

    function periodLabel(periods, i) {
        var p = periods && periods[i];
        if (p !== null && p !== undefined && String(p) !== '') return String(p);
        return 'دوره ' + A.toPersianNumber(String(i + 1));
    }

    function cohortLabel(c, idx) {
        var d = c && c.cohort_date;
        if (d !== null && d !== undefined && String(d) !== '') return String(d);
        return 'کوهورت ' + A.toPersianNumber(String(idx + 1));
    }

    function seriesOf(periods, cohorts) {
        var out = [];
        cohorts.slice(0, 10).forEach(function (c, idx) {
            var points = [];
            var cells = Array.isArray(c.periods) ? c.periods : [];
            cells.forEach(function (v, i) {
                var n = toNum(v);
                if (n === null) return; // absent → skipped, never a fabricated 0
                points.push({ x: i, y: n, label: periodLabel(periods, i) });
            });
            if (!points.length) return;
            out.push({ label: cohortLabel(c, idx), points: points });
        });
        return out;
    }

    /** Defensive table: one column per period the backend returned, cells
     *  for absent values render '—', and rows the payload mangled are
     *  counted in the note instead of silently vanishing. */
    function renderTable(periods, cohorts, ignored) {
        var head = '<tr><th scope="col">کوهورت</th><th scope="col">اندازه</th>';
        periods.forEach(function (p, i) {
            head += '<th scope="col">' +
                A.esc((p === null || p === undefined || String(p) === '')
                    ? 'دوره ' + A.toPersianNumber(String(i + 1))
                    : String(p)) +
                '</th>';
        });
        head += '</tr>';
        $('#xcrm-cohort-table-head').html(head);

        var body = '';
        cohorts.forEach(function (c) {
            var row = Array.isArray(c.periods) ? c.periods : [];
            var cells = [textOrDash(c.cohort_date), numCell(c.cohort_size)];
            periods.forEach(function (p, i) {
                cells.push(pctCell(row[i]));
            });
            body += '<tr>';
            cells.forEach(function (cell, ci) {
                body += '<td' + (ci >= 1 ? ' class="xcrm-table-cell-number"' : '') +
                    '>' + cell + '</td>';
            });
            body += '</tr>';
        });
        $('#xcrm-cohort-table-body').html(body);

        var $note = $('#xcrm-cohort-table-note');
        if (ignored > 0) {
            $note.text(A.toPersianNumber(String(ignored)) +
                    ' ردیف نامعتبر از پاسخ نادیده گرفته شد')
                .removeClass('xcrm-hidden');
        } else {
            $note.addClass('xcrm-hidden').empty();
        }
    }

    function curveOf(side, label) {
        var points = [];
        var curve = (side && typeof side === 'object' && Array.isArray(side.curve))
            ? side.curve : [];
        curve.forEach(function (p, i) {
            if (!p || typeof p !== 'object') return;
            var y = toNum(p.y);
            if (y === null) return; // absent → skipped, never a fabricated 0
            points.push({
                x: (p.x === null || p.x === undefined) ? i : p.x,
                y: y,
                label: (p.label !== null && p.label !== undefined && String(p.label) !== '')
                    ? String(p.label)
                    : null
            });
        });
        return { label: label, points: points };
    }

    /** A/B compare: curves straight from the payload's `curve` arrays, the
     *  delta strip from `delta`, the summary from metadata/sizes only when
     *  the backend actually sent them. */
    function renderCompare(payload) {
        var data = payload && typeof payload === 'object' ? payload : {};
        var $el = $('#xcrm-cohort-compare-chart');

        var meta = (data.metadata && typeof data.metadata === 'object')
            ? data.metadata : {};
        var parts = [];
        var overlap = toNum(meta.overlap_users);
        if (overlap !== null) parts.push('کاربران مشترک: ' + A.formatNumber(overlap));
        var sa = (data.a && typeof data.a === 'object') ? toNum(data.a.cohort_size) : null;
        if (sa !== null) parts.push('اندازه کوهورت الف: ' + A.formatNumber(sa));
        var sb = (data.b && typeof data.b === 'object') ? toNum(data.b.cohort_size) : null;
        if (sb !== null) parts.push('اندازه کوهورت ب: ' + A.formatNumber(sb));
        $('#xcrm-cohort-compare-summary').text(parts.join(' · '));

        if (charts() && typeof charts().compareCurves === 'function') {
            charts().compareCurves($el, {
                a: curveOf(data.a, 'کوهورت الف'),
                b: curveOf(data.b, 'کوهورت ب'),
                delta: Array.isArray(data.delta) ? data.delta : []
            }, {
                emptyMessage: 'داده‌ای برای مقایسه دو کوهورت وجود ندارد',
                valueFormat: faPct
            });
        }
    }

    /* ── saved cohorts (one-shot list; failures never block the page) ───── */

    function loadSaved() {
        if (savedLoading) return;
        savedLoading = true;
        A.reports.load('cohorts_saved', {})
            .done(function (payload) { fillSaved(payload); })
            .fail(function (message) { showSavedHint(message); })
            .always(function () { savedLoading = false; });
    }

    /** The saved list is a nice-to-have: a failure leaves the placeholder in
     *  place with a muted hint under it instead of taking over the page's
     *  empty/error state (the heatmap itself loads independently). */
    function showSavedHint(message) {
        $('#xcrm-saved-cohort-hint')
            .text((message || 'بارگذاری کوهورت‌های ذخیره‌شده ممکن نشد') +
                ' — مسیر: ' + routeFor('cohorts_saved'))
            .removeClass('xcrm-hidden');
    }

    function firstText(list) {
        for (var i = 0; i < list.length; i++) {
            var v = list[i];
            if (v !== null && v !== undefined && String(v).trim() !== '') return String(v).trim();
        }
        return '';
    }

    function fillSaved(payload) {
        var items = Array.isArray(payload) ? payload : [];
        var options = [];
        var usable = [];
        items.forEach(function (item) {
            if (!item || typeof item !== 'object') return;
            var name = firstText([item.name, item.title, item.label, item.id]);
            options.push('<option value="' + A.esc(String(usable.length)) + '">' +
                A.esc(name || 'کوهورت ذخیره‌شده') + '</option>');
            usable.push(item);
        });
        if (!usable.length) return; // nothing to offer — keep the placeholder
        $('#xcrm-saved-cohort')
            .html('<option value="">یک کوهورت ذخیره‌شده را انتخاب کنید</option>' + options.join(''))
            .data('saved', usable);
    }

    function pickField(obj, keys) {
        for (var i = 0; i < keys.length; i++) {
            var v = obj[keys[i]];
            if (v !== null && v !== undefined && String(v).trim() !== '') {
                return String(v).trim();
            }
        }
        return '';
    }

    /** Saved-cohort definition: accepts the shapes a stored record may use
     *  (flat, or under `definition`/`params`) and real ISO dates only —
     *  anything else leaves the pickers untouched instead of guessing. */
    function savedDefinition(item) {
        var out = { start: '', end: '', event: '' };
        var scopes = [];
        if (item && typeof item === 'object') {
            scopes.push(item);
            if (item.definition && typeof item.definition === 'object') {
                scopes.push(item.definition);
            }
            if (item.params && typeof item.params === 'object') scopes.push(item.params);
        }
        scopes.forEach(function (s) {
            if (!s || typeof s !== 'object') return;
            if (!out.start) {
                var st = pickField(s, ['start_date', 'from', 'start']);
                if (ISO_RE.test(st)) out.start = st;
            }
            if (!out.end) {
                var en = pickField(s, ['end_date', 'to', 'end']);
                if (ISO_RE.test(en)) out.end = en;
            }
            if (!out.event) out.event = pickField(s, ['event_name', 'event']);
        });
        return out;
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    loadSaved();

    // Range/compare/period/cohort_type state (URL-synced); fires once on
    // init — that initial onChange is the page's first load — and on every
    // change. The view-owned period/cohort-type selects live inside the
    // wrapper too, so one state object drives all four controls.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-cohort-controls'),
        params: [
            {
                key: 'period',
                label: 'دوره کوهورت',
                type: 'select',
                'default': 'month',
                options: [
                    { value: 'day', label: 'روزانه' },
                    { value: 'week', label: 'هفتگی' },
                    { value: 'month', label: 'ماهانه' }
                ]
            },
            {
                key: 'cohort_type',
                label: 'نوع کوهورت',
                type: 'select',
                'default': 'first_event',
                options: [
                    { value: 'registration', label: 'بر اساس ثبت‌نام' },
                    { value: 'first_event', label: 'اولین رویداد' },
                    { value: 'custom', label: 'سفارشی' }
                ]
            }
        ],
        onChange: function (state) {
            load(state);
        }
    });

    // `change` (blur/commit), not `input`: a half-typed event name must not
    // fire a request that can only return an empty cohort set.
    $('#xcrm-cohort-event').on('change', function () {
        load(filtersApi.getState());
    });

    // Picker edits re-run the whole state (the queue re-issues the
    // unchanged cohorts report from cache and the new compare definition).
    $('[data-cohort-picker] [data-cohort-field]').on('change', function () {
        load(filtersApi.getState());
    });

    // Saved cohort → seeds picker A's window (and event); B stays the user's.
    $(document).on('change', '#xcrm-saved-cohort', function () {
        var index = parseInt($(this).val(), 10);
        var items = $(this).data('saved') || [];
        var item = isFinite(index) ? items[index] : null;
        if (!item) return; // placeholder selected — nothing to load
        var def = savedDefinition(item);
        if (!def.start || !def.end) {
            showSavedHint('این کوهورت ذخیره‌شده بازه تاریخ قابل بارگذاری ندارد');
            return;
        }
        $('#xcrm-saved-cohort-hint').addClass('xcrm-hidden').empty();
        setPicker('a', { start: def.start, end: def.end });
        if (def.event) $('#xcrm-cohort-a-event').val(def.event);
        load(filtersApi.getState());
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-cohorts-retry', function () {
        load(filtersApi.getState());
    });
});
