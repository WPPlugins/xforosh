/**
 * Sessions page (Task 14) — session KPI cards, duration histogram, the
 * day-range switch (7/30/90) and the trend line on the generic report
 * pipeline.
 *
 * Both reports run from the SAME filter state, sequentially, so every chart
 * on screen reflects one state:
 *   sessions_duration (probe-survived) → histogram + the content/empty state
 *   sessions_stats    (probe-demoted)  → KPI cards + the trend series
 * Duration runs FIRST: it is the report that can answer (probe: GET 200),
 * so the body lands on screen before the known-broken stats route reports
 * in. `sessions_stats` is NOT in report_map() (demoted, backend 500 —
 * docs/designs/probe-results.md), so the WP handler rejects it as
 * `unknown_report` (success=false) before any transport; per the BINDING
 * probe facts, every flavour of its failure degrades to a non-blocking
 * A.insight('warning', …) naming `analytics/sessions/stats/` instead of
 * A.showError — a hard error would hide #xcrm-content and the duration
 * histogram that loaded normally. The KPI grid falls back to the view's
 * muted note: no stat is ever invented (absent → '—', never 0).
 *
 * Transport params are whitelisted per report (XCRM_Analytics_API's
 * validate_params() fails closed on anything else): {range, days} travels
 * for both reports — `days` is the numeric window the sessions_* routes
 * read (pre-flight ruling: sessions_* reads `days`, not resolved dates —
 * exact schema key in report_map()), `range` is the shared state that keeps
 * resolve_range()'s start/end dates in step with it. Custom from/to dates
 * never travel: this page's switch is 7d|30d|90d.
 *
 * Defensive rendering throughout: an absent field renders as '—' or is
 * omitted from the chart — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;         // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];              // jobs for the CURRENT state; a newer state replaces them
    var generation = 0;          // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';         // report id in flight — scopes envelope capture to this job

    var statsData = null;        // KPI fields sessions_stats returned (this generation)
    var durationResolved = false; // sessions_duration reached a terminal state
    var durationHasBins = false;  // …and it carried chartable buckets
    var bodyError = false;       // a hard request/transport error owns the page state
    var trendFallback = [];      // series the DURATION payload carried (stats may replace it)
    var warningReport = '';      // report the visible warning insight belongs to

    // The view's muted KPI note, captured before any render replaces it —
    // restored whenever stats comes back empty or fails (never zeros).
    var KPI_NOTE = $('#xcrm-sessions-kpis').html() || '';

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (see reports.js Finding 2), so the raw envelope is always set by
     * the time .fail() executes. The report id is parsed out of the request
     * body so the duration failure can never classify itself with the stats
     * envelope (or vice versa).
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

    /** First non-empty value among keys (absent → null). */
    function firstOf(obj, keys) {
        for (var i = 0; i < keys.length; i++) {
            var v = obj[keys[i]];
            if (v !== null && v !== undefined && String(v) !== '') return v;
        }
        return null;
    }

    /* ── range state → numeric `days` transport param ───────────────────── */

    var DAYS_PRESETS = ['7d', '30d', '90d'];

    var HIST_EMPTY = 'داده‌ای برای توزیع مدت زمان نشست وجود ندارد';
    var TREND_EMPTY = 'داده‌ای برای روند نشست‌ها وجود ندارد';

    /**
     * Numeric `days` for a range preset — the exact schema key report_map()
     * pins for sessions_stats/sessions_duration (pre-flight ruling: `days`,
     * not resolved dates). Falls back to the 30d default; the backend caps
     * `days` at 365, so anything larger collapses to 30 as well.
     */
    function daysOfRange(range) {
        var n = parseInt(String(range || '').replace(/d$/, ''), 10);
        return (isFinite(n) && n >= 1 && n <= 365) ? n : 30;
    }

    /**
     * This page's switch is 7/30/90: a URL-borne 365d/custom range (or any
     * other enum the shared bar tolerated) collapses to the default so the
     * days select, the `range` state and the `days` param can never disagree.
     * Mutates the state object filters.init hands to onChange — the same
     * repair cohorts.js applies to period/cohort_type.
     */
    function normalizeRange(state) {
        if (DAYS_PRESETS.indexOf(String(state.range)) !== -1) return;
        state.range = '30d';
    }

    /** Only whitelisted keys travel: `range` (shared state — keeps
     *  resolve_range()'s dates in step) + `days` (what the views read).
     *  from/to never travel: custom ranges are unreachable on this page. */
    function buildParams(state) {
        return {
            range: String(state.range || '30d'),
            days: daysOfRange(state.range)
        };
    }

    /* ── KPI fields (sessions_stats): only what the backend returned ────── */

    var KPI_SKIP = {
        days: true, status: true, message: true, state: true, success: true,
        meta: true, metadata: true, request_id: true, report_id: true,
        endpoint: true, method: true, auth: true
    };

    // Persian labels are local to this page; an unknown field id falls back
    // to the id itself (escaped on the way out by A.kpi()).
    var KPI_LABELS = {
        sessions: 'نشست‌ها',
        total_sessions: 'تعداد نشست',
        session_count: 'تعداد نشست',
        unique_sessions: 'نشست‌های یکتا',
        new_sessions: 'نشست‌های جدید',
        returning_sessions: 'نشست‌های بازگشتی',
        users: 'بازدیدکنندگان',
        unique_users: 'بازدیدکنندگان یکتا',
        unique_visitors: 'بازدیدکنندگان یکتا',
        visitors: 'بازدیدکنندگان',
        new_users: 'کاربران جدید',
        avg_duration: 'میانگین مدت نشست',
        avg_session_duration: 'میانگین مدت نشست',
        average_duration: 'میانگین مدت نشست',
        mean_duration: 'میانگین مدت نشست',
        median_duration: 'میانه مدت نشست',
        total_duration: 'مجموع مدت نشست‌ها',
        bounce_rate: 'نرخ پرش',
        pages_per_session: 'میانگین صفحه در هر نشست',
        avg_pages: 'میانگین صفحه در هر نشست',
        page_views: 'بازدید صفحات'
    };

    function kpiLabel(key) {
        return Object.prototype.hasOwnProperty.call(KPI_LABELS, key)
            ? KPI_LABELS[key]
            : String(key); // unknown id → the (escaped-on-render) id fallback
    }

    /** Present-but-empty → '—' (muted, never 0); numbers thousand-separated;
     *  booleans/strings verbatim — A.kpi() HTML-escapes whatever comes out. */
    function kpiValue(v) {
        if (v === null || v === undefined || v === '') return '—';
        if (typeof v === 'boolean') return v ? 'بله' : 'خیر';
        var n = toNum(v);
        if (n !== null) return A.formatNumber(n);
        return String(v);
    }

    /** Scalar fields of the stats payload, in server order: only fields the
     *  backend actually returned become cards; nested payloads (buckets,
     *  series, metadata) are charted elsewhere, never turned into KPIs. */
    function kpiFields(data) {
        var out = [];
        if (!data || typeof data !== 'object') return out;
        Object.keys(data).forEach(function (key) {
            if (KPI_SKIP[key]) return;
            var v = data[key];
            if (v !== null && typeof v === 'object') return;
            out.push({ label: kpiLabel(key), value: kpiValue(v) });
        });
        return out;
    }

    /* ── chart data: duration buckets + trend series ────────────────────── */

    /** Duration buckets → [{bin, count}]. A real 0 renders as a zero-height
     *  bar; a missing/non-numeric count is dropped instead of coerced. */
    function binsOf(data) {
        var out = [];
        if (!data || !Array.isArray(data.buckets)) return out;
        data.buckets.forEach(function (b) {
            if (!b || typeof b !== 'object') return;
            var n = toNum(b.count);
            if (n === null) return; // absent → skipped, never a fabricated 0
            var label = firstOf(b, ['label', 'bin']);
            out.push({ bin: label === null ? '—' : String(label), count: n });
        });
        return out;
    }

    var SERIES_KEYS = ['series', 'trend', 'daily', 'timeline', 'trend_series', 'points'];
    var SERIES_Y_KEYS = ['y', 'value', 'count', 'sessions', 'total', 'visits', 'users'];
    var SERIES_LABEL_KEYS = ['label', 'date', 'day', 'period', 'start_date'];

    /** First payload key holding a trend array → a charts.line() series.
     *  Points with a non-numeric value are SKIPPED (absent → omitted, never
     *  0); x is the backend's numeric x when it has one, else the point
     *  index, with the backend's own label (usually the date) on the tick. */
    function seriesOf(data) {
        if (!data || typeof data !== 'object') return [];
        var arr = null;
        for (var i = 0; i < SERIES_KEYS.length; i++) {
            if (Array.isArray(data[SERIES_KEYS[i]])) {
                arr = data[SERIES_KEYS[i]];
                break;
            }
        }
        if (!arr) return [];
        var points = [];
        arr.forEach(function (item, idx) {
            if (!item || typeof item !== 'object') return;
            var y = toNum(firstOf(item, SERIES_Y_KEYS));
            if (y === null) return;
            var xi = toNum(item.x);
            var label = firstOf(item, SERIES_LABEL_KEYS);
            if (label === null && item.x !== null && item.x !== undefined
                && toNum(item.x) === null && String(item.x) !== '') {
                label = String(item.x); // raw date carried in `x`
            }
            points.push({
                x: xi !== null ? xi : idx,
                y: y,
                label: label === null ? null : String(label)
            });
        });
        return points.length ? [{ label: 'نشست‌ها', points: points }] : [];
    }

    /* ── load / drain: one job queue per state, latest state wins ───────── */

    function load(state) {
        generation++;
        statsData = null;
        durationResolved = false;
        durationHasBins = false;
        bodyError = false;
        trendFallback = [];

        normalizeRange(state);

        // One range control on this page: the days preset. The shared bar's
        // wider preset (365d/custom, incl. its date inputs) and the compare
        // toggle do not apply to the sessions reports — hidden, not removed:
        // filters.init keeps binding the shared range select (state
        // validation) and #xcrm-sessions-filter-bar is part of the contract.
        var $bar = $('#xcrm-sessions-controls');
        $('#xcrm-sessions-filter-range').closest('.xcrm-filter-item').addClass('xcrm-hidden');
        $('#xcrm-sessions-filter-compare').closest('.xcrm-filter-item').addClass('xcrm-hidden');
        $bar.find('[data-filter-custom]').addClass('xcrm-hidden');
        // Both range selects (the hidden shared one included) track the state.
        $bar.find('[data-filter="range"]').val(state.range || '30d');

        // A fresh generation owns the insight: the previous one's warning
        // must not linger over the new body (each report re-issues its own).
        clearWarning();

        // Duration first: it is the report that can answer, so the body is
        // on screen before the demoted stats route reports in.
        queue = [
            { id: 'sessions_duration', params: buildParams(state) },
            { id: 'sessions_stats', params: buildParams(state) }
        ];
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
     *
     * sessions_stats is the probe-demoted exception (BINDING ruling): its id
     * is NOT in report_map(), so the WP handler rejects it as
     * `unknown_report` (success=false) before any transport — or the
     * transport itself dies. EVERY flavour degrades to the warning insight
     * naming `analytics/sessions/stats/` and leaves the body alone:
     * A.showError would hide #xcrm-content and the duration histogram that
     * loaded normally. The KPI grid falls back to the view's muted note, so
     * a stale card never survives a failed stats load.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();

        if (reportId === 'sessions_stats') {
            statsData = null;
            $('#xcrm-sessions-kpis').html(KPI_NOTE);
            renderTrend(trendFallback); // keep the duration-era trend (usually "no data")
            showWarning(message, reportId);
            return;
        }

        if (lastEnvelope && lastEnvelope.success === false) {
            // Server rejected the REQUEST itself (nonce/capability/params) —
            // a hard error with retry, per spec.
            clearWarning();
            bodyError = true;
            clearBody();
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            // state=unavailable: non-blocking warning insight naming the
            // backend route; the body is wiped first so only the warning
            // (never a previous load's chart) remains on the page.
            showWarning(message, reportId);
            clearBody();
            A.showContent(); // body is clean now — only the warning remains
            return;
        }
        // No envelope (transport/parse failure) or an unexpected envelope
        // shape → hard error with retry, never the unavailable warning.
        clearWarning();
        bodyError = true;
        clearBody();
        A.showError(message);
    }

    /* ── warning insight (single slot, owned by the failing report) ─────── */

    function showWarning(message, reportId) {
        $('#xcrm-sessions-insight')
            .html(A.insight('warning', 'گزارش در دسترس نیست',
                message + ' — مسیر: ' + routeFor(reportId)))
            .removeClass('xcrm-hidden');
        warningReport = String(reportId || '');
    }

    /** Clear the insight — scoped when reportId is given: a success only
     *  retracts ITS OWN report's warning (the other route may still be
     *  down). Unscoped (each fresh load) clears the previous generation. */
    function clearWarning(reportId) {
        if (reportId && warningReport && warningReport !== String(reportId)) return;
        warningReport = '';
        $('#xcrm-sessions-insight').addClass('xcrm-hidden').empty();
    }

    /** Backend route of a report id (server-rendered data-route) — used by
     *  the unavailable warning insight to name the route. Unknown id → the
     *  escaped id itself (A.insight() escapes the whole body again; report
     *  ids are [a-z_]-safe, so the double pass is a no-op). */
    function routeFor(reportId) {
        var route = '';
        $('[data-report]').each(function () {
            if (String($(this).attr('data-report')) === String(reportId)) {
                route = String($(this).attr('data-route') || '');
                return false;
            }
        });
        return route || A.esc(String(reportId || ''));
    }

    /* ── rendering ──────────────────────────────────────────────────────── */

    function charts() {
        return (A.charts && typeof A.charts === 'object') ? A.charts : null;
    }

    /** Chart-kit number formatting (charts.js wraps it in faNum → Persian). */
    function faFmt(v) {
        var n = toNum(v);
        return n === null ? '—' : A.formatNumber(n);
    }

    function renderHistogram(bins) {
        var $el = $('#xcrm-sessions-histogram');
        if (charts() && typeof charts().histogram === 'function') {
            charts().histogram($el, bins, {
                emptyMessage: HIST_EMPTY,
                valueFormat: faFmt
            });
        } else {
            $el.empty();
        }
    }

    /** The trend is drawn only from a series the backend actually sent;
     *  without one the chart kit states the absence itself (never an empty
     *  white box, never a fabricated series). */
    function renderTrend(series) {
        var $el = $('#xcrm-sessions-trend');
        if (charts() && typeof charts().line === 'function') {
            charts().line($el, series || [], {
                emptyMessage: TREND_EMPTY,
                valueFormat: faFmt
            });
        } else {
            $el.empty();
        }
    }

    /** Wipe the body outputs (duration failure branches) so no stale chart
     *  stays visible under an error/unavailable state; the KPI grid falls
     *  back to the view's muted note. */
    function clearBody() {
        durationResolved = true;
        durationHasBins = false;
        statsData = null;
        renderHistogram([]);
        renderTrend(trendFallback);
        $('#xcrm-sessions-kpis').html(KPI_NOTE);
    }

    /** Content/empty decision from BOTH reports of this generation — each
     *  renderer re-applies it as its own half arrives. The hard-error state
     *  is left alone: A.showError() owns the page until retry. */
    function applyState() {
        if (bodyError) return;
        if (durationHasBins || (statsData && statsData.length)) A.showContent();
        else A.showEmpty();
    }

    function render(payload, reportId) {
        A.hideSkeletons();
        if (reportId === 'sessions_duration') renderDuration(payload);
        else renderStats(payload);
    }

    function renderDuration(payload) {
        var data = payload && typeof payload === 'object' ? payload : {};
        var bins = binsOf(data);
        var series = seriesOf(data);

        durationResolved = true;
        durationHasBins = bins.length > 0;
        trendFallback = series; // the stats half may replace it below

        renderHistogram(bins);
        renderTrend(series);
        applyState();
    }

    function renderStats(payload) {
        // The route answered: any stats warning is stale (a duration-route
        // warning, if any, stays — clearWarning() is scoped).
        clearWarning('sessions_stats');

        var data = payload && typeof payload === 'object' ? payload : {};
        statsData = kpiFields(data);
        renderKpis(statsData);

        var series = seriesOf(data);
        if (series.length) renderTrend(series); // stats owns the trend when it sends one

        if (durationResolved && !bodyError) applyState();
    }

    /** KPI cards for the fields sessions_stats actually returned; an empty
     *  result keeps the view's muted note in place (never fabricated cards,
     *  never a field guessed into existence). */
    function renderKpis(fields) {
        if (!fields || !fields.length) return;
        A.renderKPIs($('#xcrm-sessions-kpis'), fields);
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    // Range state (URL-synced; default range=30d); fires once on init — that
    // initial onChange is the page's first load — and on every change. The
    // wrapper holds the shared bar AND the days preset, so range/compare and
    // the days switch live in one state object.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-sessions-controls'),
        params: [],
        onChange: function (state) {
            load(state);
        }
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-sessions-retry', function () {
        load(filtersApi.getState());
    });
});
