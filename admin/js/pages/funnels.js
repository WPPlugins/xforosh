/**
 * Funnels page (Task 9) — conversion waterfall, step drop-off, timing and
 * period compare on the generic report pipeline.
 *
 * Report selection is a page toggle rather than two parallel requests:
 *   compare OFF → reports.load('funnels')        (steps/window_days schema)
 *   compare ON  → reports.load('funnels_compare') — its `current` body IS
 *                 the same funnel payload, so `data.current` feeds the
 *                 waterfall: identical data, one request, and both charts on
 *                 screen are guaranteed to come from a single response.
 *
 * Transport params are whitelisted per report (XCRM_Analytics_API's
 * validate_params() fails closed on anything else): only {range, from, to}
 * travel top-level for every report, plus each report's own schema keys.
 * `window_days` is part of the `funnels` schema and of the nested funnel
 * payload report_map() documents for the compare route
 * ("a full funnel payload (steps/window_days/filters inside)").
 *
 * Defensive rendering throughout: an absent field renders as '—' or is
 * omitted from the chart — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;  // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];       // jobs for the CURRENT state; a newer state replaces them
    var generation = 0;   // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';  // report id in flight — scopes envelope capture to this job
    var savedLoading = false;
    var $editor = $('#xcrm-funnel-steps-editor');

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (see reports.js Finding 2), so the raw envelope is always set by
     * the time .fail() executes. The report id is parsed out of the request
     * body so the one-shot `funnels_saved` call can never be mistaken for the
     * main job's envelope (they overlap on first paint).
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

    function fmtSec(v) {
        var n = toNum(v);
        if (n === null) return '—';
        if (n < 90) return A.toPersianNumber(String(Math.round(n))) + ' ثانیه';
        if (n < 5400) return A.toPersianNumber(String(Math.round((n / 60) * 10) / 10)) + ' دقیقه';
        return A.toPersianNumber(String(Math.round((n / 3600) * 10) / 10)) + ' ساعت';
    }

    /* ── request params (whitelisted per report) ────────────────────────── */

    /** Only the keys XCRM_Analytics_API accepts for EVERY report —
     *  universal_params() = {range, from, to}; `compare` is page state. */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    function windowDays(state) {
        var n = state ? parseInt(state.window_days, 10) : NaN;
        return isFinite(n) && n > 0 ? n : null;
    }

    /* ── date math (mirrors XCRM_Analytics_API::resolve_range()) ────────── */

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

    /** The CURRENT window the WP layer derives for `funnels`: custom from/to,
     *  else the preset's last-N-days ending today. */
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

    /** The immediately-preceding window of the same length (compare route). */
    function previousPeriod(period) {
        var span = daysBetween(period.start, period.end);
        if (span < 1) return null;
        var end = shiftIso(period.start, -1);
        var start = shiftIso(end, -(span - 1));
        return start && end ? { start: start, end: end } : null;
    }

    function buildJob(state, steps) {
        var params = rangeParams(state);
        var wd = windowDays(state);

        if (state.compare) {
            var period = currentPeriod(state);
            var prev = previousPeriod(period);
            var current = { steps: steps };
            var previous = { steps: steps };
            if (wd !== null) {
                current.window_days = wd;
                previous.window_days = wd;
            }
            if (period.start && period.end) {
                current.start_date = period.start;
                current.end_date = period.end;
            }
            if (prev) {
                previous.start_date = prev.start;
                previous.end_date = prev.end;
            }
            params.current = current;
            params.previous = previous;
            return { id: 'funnels_compare', params: params };
        }

        params.steps = steps;
        if (wd !== null) params.window_days = wd;
        return { id: 'funnels', params: params };
    }

    /* ── step editor ────────────────────────────────────────────────────── */

    /** Valid steps only: rows with an empty event_name never reach the
     *  backend, and `order` is renumbered over the surviving steps. */
    function collectSteps() {
        var steps = [];
        $editor.find('[data-step-row]').each(function () {
            var $row = $(this);
            var event = String($row.find('[data-step-field="event_name"]').val() || '').trim();
            if (!event) return;
            var label = String($row.find('[data-step-field="label"]').val() || '').trim();
            var step = { event_name: event, order: 0 };
            if (label) step.label = label;
            steps.push(step);
        });
        steps.forEach(function (s, i) { s.order = i + 1; });
        return steps;
    }

    function rowHtml(event, label) {
        return '<tr data-step-row>' +
            '<td data-step-index></td>' +
            '<td><input type="text" class="xcrm-input" data-step-field="event_name" value="' +
                A.esc(event || '') + '" placeholder="event_name" aria-label="نام رویداد گام"></td>' +
            '<td><input type="text" class="xcrm-input" data-step-field="label" value="' +
                A.esc(label || '') + '" placeholder="برچسب (اختیاری)" aria-label="برچسب گام"></td>' +
            '<td><div class="xf-flex xf-gap-2">' +
                '<button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" data-step-up aria-label="جابجایی گام به بالا">↑</button>' +
                '<button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" data-step-down aria-label="جابجایی گام به پایین">↓</button>' +
                '<button type="button" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm" data-step-remove aria-label="حذف گام">✕</button>' +
                '</div></td></tr>';
    }

    var ADD_ROW_HTML = '<tr data-step-add-row><td colspan="4">' +
        '<button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" data-step-add>افزودن گام</button>' +
        '</td></tr>';

    function renumber() {
        $editor.find('[data-step-row]').each(function (i) {
            $(this).find('[data-step-index]').text(A.toPersianNumber(String(i + 1)));
        });
    }

    function applySteps(steps) {
        var html = '';
        steps.forEach(function (s) { html += rowHtml(s.event_name, s.label); });
        $editor.html(html + ADD_ROW_HTML);
        renumber();
    }

    /* ── load / drain: one job per state, latest state wins ─────────────── */

    function load(state) {
        generation++;
        $('#xcrm-funnel-compare-section').addClass('xcrm-hidden');
        if (!state.compare) {
            $('#xcrm-funnel-compare-chart').empty();
            $('#xcrm-funnel-compare-summary').empty();
        }

        var steps = collectSteps();
        if (!steps.length) {
            queue = [];
            clearOutputs();
            A.hideSkeletons();
            A.showEmpty();
            return;
        }
        queue = [buildJob(state, steps)];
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
     * Every branch wipes the outputs first so no stale funnel stays visible
     * or exportable under a failed load.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();
        if (lastEnvelope && lastEnvelope.success === false) {
            hideInsight();
            clearOutputs();
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            $('#xcrm-funnels-insight')
                .html(A.insight('warning', 'گزارش در دسترس نیست',
                    message + ' — مسیر: ' + routeFor(reportId)))
                .removeClass('xcrm-hidden');
            clearOutputs();
            A.showContent(); // body is clean now — only the warning remains
            return;
        }
        hideInsight();
        clearOutputs();
        A.showError(message);
    }

    function hideInsight() {
        $('#xcrm-funnels-insight').addClass('xcrm-hidden').empty();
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

    /** Wipe every output and leave the chart kit's own "no data" message —
     *  an empty white box under the warning insight would read as a bug. */
    function clearOutputs() {
        $('#xcrm-funnel-table-head, #xcrm-funnel-table-body').empty();
        $('#xcrm-funnel-summary').empty();
        $('#xcrm-funnel-timing-section').addClass('xcrm-hidden');
        $('#xcrm-funnel-timing-stats').empty();
        ['#xcrm-funnel-chart', '#xcrm-funnel-timing-chart'].forEach(function (sel) {
            var $el = $(sel);
            if (charts() && typeof charts().funnel === 'function') charts().funnel($el, []);
            else $el.empty();
        });
    }

    function render(payload, reportId) {
        A.hideSkeletons();
        hideInsight();

        var data = payload;
        if (reportId === 'funnels_compare') {
            renderCompare(payload);
            data = (payload && payload.current && typeof payload.current === 'object')
                ? payload.current : null;
        }

        // Null entries are dropped once, here: every downstream consumer
        // (summary count, chart, table) then sees the same real step list.
        var steps = (data && Array.isArray(data.steps)) ? data.steps.filter(Boolean) : [];
        renderSummary(data, steps);

        if (!steps.length) {
            clearOutputs();
            A.showEmpty();
            return;
        }
        renderChart(steps);
        renderTable(steps);
        renderTiming(data);
        A.showContent();
    }

    function renderSummary(data, steps) {
        var parts = [];
        var conv = toNum(data && data.overall_conversion);
        if (conv !== null) parts.push('نرخ تبدیل کل: ' + faPct(conv));
        if (steps.length) parts.push('تعداد گام‌ها: ' + A.toPersianNumber(String(steps.length)));
        $('#xcrm-funnel-summary').text(parts.join(' · '));
    }

    function renderChart(steps) {
        var $el = $('#xcrm-funnel-chart');
        if (!charts() || typeof charts().funnel !== 'function') return;
        charts().funnel($el, steps, { emptyMessage: 'داده‌ای برای رسم قیف وجود ندارد' });
        highlightDropoffs($el, steps);
    }

    /**
     * Red drop-off for a step that lost more than half its users (brief:
     * red when dropoff_rate > 50%). charts.funnel() owns the bars and
     * colours them by series index, so the highlight is applied after it
     * renders: rects are appended in step order, and the pass aborts
     * unless the bar count matches the (null-filtered) step list — if the
     * renderer ever changed, showing no highlight beats mis-colouring a
     * step the data does not actually flag. Absent dropoff_rate is skipped,
     * never treated as 0.
     */
    function highlightDropoffs($el, steps) {
        var compact = [];
        steps.forEach(function (s) { if (s) compact.push(s); });
        var bars = $el.find('.xcrm-chart-funnel-bar');
        if (!bars.length || bars.length !== compact.length) return;
        bars.each(function (i) {
            var rate = toNum(compact[i].dropoff_rate);
            if (rate === null) return;
            var pctv = Math.abs(rate) <= 1 ? rate * 100 : rate; // mirrors charts.js pct()
            if (pctv > 50) {
                this.style.fill = 'var(--xcrm-error)';
                this.style.fillOpacity = '0.9';
            }
        });
    }

    var TABLE_COLS = [
        { label: '#' }, { label: 'رویداد' }, { label: 'برچسب' },
        { label: 'تعداد' }, { label: 'نرخ گام' }, { label: 'ریزش' }, { label: 'تجمعی' }
    ];

    function renderTable(steps) {
        var head = '<tr>';
        TABLE_COLS.forEach(function (c) { head += '<th scope="col">' + A.esc(c.label) + '</th>'; });
        head += '</tr>';
        $('#xcrm-funnel-table-head').html(head);

        var body = '';
        steps.forEach(function (row, i) {
            if (!row) return;
            var st = (row.step && typeof row.step === 'object') ? row.step : {};
            var cells = [
                A.toPersianNumber(String(i + 1)),
                textOrDash(st.event_name),
                textOrDash(st.label),
                numCell(row.count),
                pctCell(row.rate),
                pctCell(row.dropoff_rate),
                pctCell(row.cumulative_rate)
            ];
            body += '<tr>';
            cells.forEach(function (cell, ci) {
                body += '<td' + (ci >= 3 ? ' class="xcrm-table-cell-number"' : '') + '>' + cell + '</td>';
            });
            body += '</tr>';
        });
        $('#xcrm-funnel-table-body').html(body);
    }

    /** First finite number found under `key` in time_to_convert or at the
     *  payload root — the probe only ever returned time_to_convert:null, so
     *  both placements are checked rather than assumed. */
    function pickNum(data, key) {
        if (!data || typeof data !== 'object') return null;
        var t = data.time_to_convert;
        if (t && typeof t === 'object' && !Array.isArray(t)) {
            var nested = toNum(t[key]);
            if (nested !== null) return nested;
        }
        return toNum(data[key]);
    }

    function extractBins(data) {
        if (!data || typeof data !== 'object') return [];
        var sources = [data.time_to_convert, data];
        var raw = null;
        for (var i = 0; i < sources.length && !raw; i++) {
            var s = sources[i];
            if (!s || typeof s !== 'object') continue;
            if (Array.isArray(s.histogram)) raw = s.histogram;
            else if (Array.isArray(s.bins)) raw = s.bins;
        }
        if (!raw) return [];
        var out = [];
        raw.forEach(function (b) {
            if (!b || typeof b !== 'object') return;
            var bin = (b.bin !== undefined && b.bin !== null) ? b.bin
                : ((b.label !== undefined && b.label !== null) ? b.label : '');
            var count = toNum(b.count !== undefined ? b.count : b.value);
            if (count === null) return; // absent → skipped, never a fabricated 0
            out.push({ bin: bin, count: count });
        });
        return out;
    }

    /** Timing block only when median_sec/p90_sec are actually present. */
    function renderTiming(data) {
        var $section = $('#xcrm-funnel-timing-section');
        var median = pickNum(data, 'median_sec');
        var p90 = pickNum(data, 'p90_sec');
        if (median === null && p90 === null) {
            $section.addClass('xcrm-hidden');
            return;
        }

        var bits = [];
        if (median !== null) bits.push('میانه: ' + fmtSec(median));
        if (p90 !== null) bits.push('۹۰ درصد: ' + fmtSec(p90));
        $('#xcrm-funnel-timing-stats').text(bits.join(' · '));
        $section.removeClass('xcrm-hidden');

        var bins = extractBins(data);
        var $chart = $('#xcrm-funnel-timing-chart');
        if (!bins.length || !charts() || typeof charts().histogram !== 'function') {
            // No bins to plot: keep the median/p90 line, drop the empty chart.
            $chart.addClass('xcrm-hidden').empty();
            return;
        }
        $chart.removeClass('xcrm-hidden');
        charts().histogram($chart, bins, { emptyMessage: 'داده‌ای برای توزیع زمان وجود ندارد' });
    }

    /** Per-step cumulative-conversion curve; points whose value is absent
     *  are omitted rather than plotted at 0. */
    function curveOf(steps, label) {
        var points = [];
        (steps || []).forEach(function (s, i) {
            if (!s) return;
            var v = toNum(s.cumulative_rate);
            if (v === null) return;
            var st = (s.step && typeof s.step === 'object') ? s.step : {};
            points.push({
                x: i,
                y: v,
                label: st.label || st.event_name || ('گام ' + (i + 1))
            });
        });
        return { label: label, points: points };
    }

    function deltaOf(current, previous) {
        var out = [];
        var n = Math.max(current.length, previous.length);
        for (var i = 0; i < n; i++) {
            var a = current[i] ? toNum(current[i].cumulative_rate) : null;
            var b = previous[i] ? toNum(previous[i].cumulative_rate) : null;
            out.push(a !== null && b !== null ? a - b : null); // nulls are skipped
        }
        return out;
    }

    function renderCompare(payload) {
        var $el = $('#xcrm-funnel-compare-chart');
        var current = (payload && payload.current && Array.isArray(payload.current.steps))
            ? payload.current.steps : [];
        var previous = (payload && payload.previous && Array.isArray(payload.previous.steps))
            ? payload.previous.steps : [];

        var change = toNum(payload && payload.change_percent);
        $('#xcrm-funnel-compare-summary').text(
            change === null ? '' : 'تغییر نرخ تبدیل: ' + (change > 0 ? '+' : '') + faPct(change)
        );

        if (charts() && typeof charts().compareCurves === 'function') {
            charts().compareCurves($el, {
                a: curveOf(current, 'دوره جاری'),
                b: curveOf(previous, 'دوره قبل'),
                delta: deltaOf(current, previous)
            }, {
                emptyMessage: 'داده‌ای برای مقایسه دو دوره وجود ندارد',
                valueFormat: faPct
            });
        }
        $('#xcrm-funnel-compare-section').removeClass('xcrm-hidden');
    }

    /* ── saved funnels (one-shot list; failures never block the page) ───── */

    function loadSaved() {
        if (savedLoading) return;
        savedLoading = true;
        A.reports.load('funnels_saved', {})
            .done(function (payload) { fillSaved(payload); })
            .fail(function (message) { showSavedHint(message); })
            .always(function () { savedLoading = false; });
    }

    /** The saved list is a nice-to-have: a failure leaves the placeholder in
     *  place with a muted hint under it instead of taking over the page's
     *  empty/error state (the funnel itself loaded independently). */
    function showSavedHint(message) {
        $('#xcrm-saved-funnel-hint')
            .text((message || 'بارگذاری قیف‌های ذخیره‌شده ممکن نشد') +
                ' — مسیر: ' + routeFor('funnels_saved'))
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
                A.esc(name || 'قیف ذخیره‌شده') + '</option>');
            usable.push(item);
        });
        if (!usable.length) return; // nothing to offer — keep the placeholder
        $('#xcrm-saved-funnel')
            .html('<option value="">یک قیف ذخیره‌شده را انتخاب کنید</option>' + options.join(''))
            .data('saved', usable);
    }

    /** Saved-funnel steps: accepts the shapes a stored definition may use;
     *  rows without an event name are dropped instead of guessed. */
    function stepsOfSaved(item) {
        var raw = null;
        if (Array.isArray(item.steps)) raw = item.steps;
        else if (item.definition && Array.isArray(item.definition.steps)) raw = item.definition.steps;
        else if (Array.isArray(item.events)) raw = item.events;
        if (!raw) return [];
        var out = [];
        raw.forEach(function (s) {
            var event = '';
            var label = '';
            if (typeof s === 'string') {
                event = s;
            } else if (s && typeof s === 'object') {
                event = String(s.event_name || s.event || '');
                label = String(s.label || s.title || '');
            }
            event = event.trim();
            if (!event) return;
            out.push({ event_name: event, label: label.trim() });
        });
        return out;
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    renumber();
    loadSaved();

    // Range/compare/window_days state (URL-synced); fires once on init —
    // that initial onChange is the page's first load — and on every change.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-funnels-filter-bar'),
        params: [
            {
                key: 'window_days',
                label: 'پنجره تبدیل (روز)',
                type: 'select',
                'default': '30',
                options: [
                    { value: '7', label: '۷ روز' },
                    { value: '14', label: '۱۴ روز' },
                    { value: '30', label: '۳۰ روز' },
                    { value: '90', label: '۹۰ روز' }
                ]
            }
        ],
        onChange: function (state) {
            load(state);
        }
    });

    // Delegated: rows are rebuilt by applySteps(), so the tbody is the only
    // stable binding point.
    $(document).on('click', '[data-step-add]', function () {
        $editor.find('[data-step-add-row]').before(rowHtml('', ''));
        renumber(); // an empty row changes no valid step → no request yet
        $editor.find('[data-step-row]').last()
            .find('[data-step-field="event_name"]').trigger('focus');
    });

    $(document).on('click', '[data-step-remove]', function () {
        $(this).closest('[data-step-row]').remove();
        renumber();
        load(filtersApi.getState());
    });

    $(document).on('click', '[data-step-up]', function () {
        var $row = $(this).closest('[data-step-row]');
        var $prev = $row.prev('[data-step-row]');
        if (!$prev.length) return;
        $row.insertBefore($prev);
        renumber();
        load(filtersApi.getState());
    });

    $(document).on('click', '[data-step-down]', function () {
        var $row = $(this).closest('[data-step-row]');
        var $next = $row.next('[data-step-row]');
        if (!$next.length) return;
        $row.insertAfter($next);
        renumber();
        load(filtersApi.getState());
    });

    // `change` (blur/commit), not `input`: a half-typed event name must not
    // fire a request that can only return an empty funnel.
    $editor.on('change', '[data-step-field]', function () {
        load(filtersApi.getState());
    });

    $(document).on('change', '#xcrm-saved-funnel', function () {
        var index = parseInt($(this).val(), 10);
        var items = $(this).data('saved') || [];
        var item = isFinite(index) ? items[index] : null;
        if (!item) return; // placeholder selected — nothing to load
        var steps = stepsOfSaved(item);
        if (!steps.length) {
            showSavedHint('این قیف ذخیره‌شده گام قابل بارگذاری ندارد');
            return;
        }
        $('#xcrm-saved-funnel-hint').addClass('xcrm-hidden').empty();
        applySteps(steps);
        load(filtersApi.getState());
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-funnels-retry', function () {
        load(filtersApi.getState());
    });
});
