/**
 * Segments page (Task 15) — segment list → per-segment detail drill-down.
 *
 * Report selection follows the view:
 *   list state → reports.load('segments')                 (range params)
 *   card click → reports.load('segment_analytics',
 *                             {segment_id})               (detail KPIs)
 *   back link  → detail hidden, list restored (no request)
 * A filter change always returns to the list: an open detail belongs to the
 * previous state.
 *
 * Transport params stay inside each report's schema (validate_params()
 * fails closed on anything else): only {range, from, to} travel for
 * `segments`, and the detail carries its own {segment_id}.
 *
 * `segment_analytics` is demoted (probe: 404 id unresolved → the id is NOT
 * in report_map()), so the click lands on the unavailable-ROUTE branch: the
 * detail panel shows the warning insight naming the backend route and no
 * KPI card is invented.
 *
 * Defensive rendering throughout: an absent field renders as '—' or is
 * omitted — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;    // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];         // jobs for the CURRENT view/state; a newer state replaces them
    var generation = 0;     // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';    // report id in flight — scopes envelope capture to this job
    var openSegment = null; // {id, label} of the open detail (retry scope)

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (reports.js Finding 2), so the raw envelope is always set by the
     * time .fail() executes. The report id is parsed out of the request
     * body so a list failure can never classify itself with the detail's
     * envelope (they can overlap when one state replaces another).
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

    /* ── value helpers: absent → '—', never a fabricated 0 ─────────────── */

    function isAbsent(v) {
        return v === null || v === undefined || v === '';
    }

    function toNum(v) {
        if (isAbsent(v)) return null;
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

    var RATE_RE = /rate|percent|ratio|share/i;

    /** Value text for a KPI/card: numbers thousand-separated, rate-like keys
     *  as a Persian percent, absent → '—', nested payloads → '—'. Returned
     *  RAW — A.kpi() escapes it, card HTML escapes it at the build site. */
    function statRaw(key, value) {
        if (isAbsent(value)) return '—';
        if (typeof value === 'boolean') return value ? 'بله' : 'خیر';
        var n = toNum(value);
        if (n !== null) return RATE_RE.test(String(key)) ? faPct(n) : A.formatNumber(n);
        if (typeof value === 'object') return '—';
        return String(value);
    }

    /** First non-empty scalar of `keys` in `obj`, else ''. */
    function firstOf(obj, keys) {
        for (var i = 0; i < keys.length; i++) {
            var v = obj[keys[i]];
            if (!isAbsent(v) && typeof v !== 'object') return String(v);
        }
        return '';
    }

    /** Persian label from a LOCAL map; an unknown id falls back to its raw
     *  key/id, escaped wherever it is written into HTML (reports.php rule). */
    function labelFor(map, key) {
        return map[key] || String(key);
    }

    /* ── labels: local to this page (report_map() carries none) ────────── */

    var LIST_STAT_LABELS = {
        size: 'اندازه',
        count: 'تعداد',
        total: 'کل',
        users: 'کاربران',
        contacts: 'مخاطبان',
        members: 'اعضا',
        conversion_rate: 'نرخ تبدیل',
        revenue: 'درآمد'
    };

    var DETAIL_KPI_LABELS = {
        size: 'اندازه بخش',
        count: 'تعداد',
        total: 'کل',
        users: 'کاربران',
        total_users: 'کاربران',
        contacts: 'مخاطبان',
        members: 'اعضا',
        conversion_rate: 'نرخ تبدیل',
        revenue: 'درآمد',
        avg_order_value: 'میانگین ارزش سفارش',
        aov: 'میانگین ارزش سفارش',
        ltv: 'ارزش عمر مشتری',
        orders: 'تعداد سفارش',
        sessions: 'نشست‌ها',
        events: 'رویدادها',
        share: 'سهم',
        percent: 'درصد',
        recency: 'تازگی',
        frequency: 'تکرار خرید',
        monetary: 'ارزش خرید',
        created_at: 'تاریخ ایجاد',
        updated_at: 'تاریخ بروزرسانی'
    };

    /** Identity/description fields are context, not metrics: they refine the
     *  panel header (title/subtitle) instead of becoming KPI cards — every
     *  other scalar the backend returned still gets its card. */
    var IDENTITY_KEYS = {
        id: 1, segment_id: 1, uuid: 1, slug: 1,
        name: 1, title: 1, label: 1, segment_name: 1,
        description: 1, rule: 1, definition: 1,
        status: 1, type: 1
    };

    /* ── request params (whitelisted per report) ────────────────────────── */

    /** Only the keys XCRM_Analytics_API accepts for EVERY report —
     *  universal_params() = {range, from, to}; the detail adds its own key. */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    function buildListJob(state) {
        return { id: 'segments', params: rangeParams(state) };
    }

    function buildDetailJob(segmentId) {
        return { id: 'segment_analytics', params: { segment_id: String(segmentId) } };
    }

    /* ── load / drain: one job queue per state, latest state wins ───────── */

    /** Newest view/state wins: it replaces any queued jobs and invalidates
     *  the in-flight one through the generation guard. */
    function enqueue(jobs) {
        generation++;
        queue = jobs;
        drain();
    }

    function drain() {
        if (loading) return; // loading guard — never two requests at once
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

    function loadList(state) {
        closeDetail();        // an open detail belongs to the previous state
        hideInsights();
        clearList();          // stale cards must not be clickable under a new state
        $('#xcrm-segments-list-loading').removeClass('xcrm-hidden');
        enqueue([buildListJob(state)]);
    }

    function openDetail(segmentId, label) {
        var id = String(segmentId || '').trim();
        if (!id) return; // nothing identifiable to ask for — never a fabricated id
        // Duplicate click while THIS segment is already loading.
        if (openSegment && openSegment.id === id &&
            loading && currentJob === 'segment_analytics') {
            return;
        }
        openSegment = { id: id, label: String(label || '') };

        hideInsights();
        clearDetailKpis();
        $('#xcrm-segments-detail-title').text(openSegment.label || ('#' + id));
        $('#xcrm-segments-detail-subtitle').text('شناسه بخش: ' + id);
        $('#xcrm-segments-detail-loading').removeClass('xcrm-hidden');
        $('#xcrm-segments-list').addClass('xcrm-hidden');
        $('#xcrm-segments-detail').removeClass('xcrm-hidden');
        enqueue([buildDetailJob(id)]);
    }

    function closeDetail() {
        generation++; // drop any in-flight detail response — it must not render
        openSegment = null;
        $('#xcrm-segments-detail-loading').addClass('xcrm-hidden');
        clearDetailKpis();
        $('#xcrm-segments-detail-title').text('جزئیات بخش');
        $('#xcrm-segments-detail-subtitle').empty();
        $('#xcrm-segments-detail').addClass('xcrm-hidden');
        $('#xcrm-segments-list').removeClass('xcrm-hidden');
    }

    /**
     * Failure split — the brief's three branches, read off the captured
     * envelope (identical to reports.js after its review round):
     *
     *   success === false             → server rejected the REQUEST
     *                                   (nonce/capability/params) → showError;
     *   envelope + state=unavailable → the ROUTE is down → non-blocking
     *                                   warning insight naming the route;
     *   lastEnvelope === null         → jqXHR-level failure (network down,
     *                                   admin-ajax HTTP 500, parsererror):
     *                                   the TRANSPORT died → hard error with
     *                                   retry, never the "unavailable" warning.
     *
     * The route-level branch is settled FIRST because it has a second
     * envelope shape: `unknown_report` — the id is absent from
     * report_map() (XCRM_Analytics_API::prepare(), analytics.php:292-294,
     * delivered by xcrm.php:280-284 as wp_send_json_error) and therefore
     * arrives as success:false. That shape describes the ROUTE, not the
     * request: `segment_analytics` is demoted (probe 404 id unresolved,
     * tests/fixtures/reports/_demoted.json), so a retry can never succeed
     * and the warning names the route instead of a dead-end hard error.
     *
     * The failed report's OWN outputs are wiped first (a detail failure
     * leaves the list alone; a list failure wipes the cards) so no stale
     * value stays visible under a failed load.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();
        var isDetail = reportId === 'segment_analytics';
        var env = lastEnvelope;

        if (env && env.data &&
            (env.data.state === 'unavailable' || env.data.code === 'unknown_report')) {
            if (isDetail) {
                stopDetailLoading();
                clearDetailKpis();
                showDetailInsight(message);
            } else {
                stopListLoading();
                clearList();
                showListInsight(message);
            }
            A.showContent(); // body is clean now — only the warning remains
            return;
        }

        if (env && env.success === false) {
            // Server rejected the REQUEST itself → hard error with retry.
            wipeFailedView(isDetail);
            A.showError(message);
            return;
        }

        // No envelope (transport/parse failure) or an unexpected envelope
        // shape → hard error with retry, never the unavailable warning.
        wipeFailedView(isDetail);
        A.showError(message);
    }

    /** Wipe the failed view's own outputs before the error state shows. */
    function wipeFailedView(isDetail) {
        hideInsights();
        if (isDetail) {
            stopDetailLoading();
            clearDetailKpis();
        } else {
            stopListLoading();
            clearList();
        }
    }

    function hideInsights() {
        $('#xcrm-segments-insight, #xcrm-segments-detail-insight')
            .addClass('xcrm-hidden').empty();
    }

    function showListInsight(message) {
        $('#xcrm-segments-insight')
            .html(A.insight('warning', 'گزارش در دسترس نیست',
                message + ' — مسیر: ' + routeFor('segments')))
            .removeClass('xcrm-hidden');
    }

    function showDetailInsight(message) {
        $('#xcrm-segments-detail-insight')
            .html(A.insight('warning', 'جزئیات بخش در دسترس نیست',
                message + ' — مسیر: ' + routeFor('segment_analytics')))
            .removeClass('xcrm-hidden');
    }

    /** Backend route of a report id (server-rendered data-route) — used by
     *  the unavailable warning insight to name the route; unknown id → the
     *  (escaped by A.insight) raw id. */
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

    function stopListLoading() {
        $('#xcrm-segments-list-loading').addClass('xcrm-hidden');
    }

    function stopDetailLoading() {
        $('#xcrm-segments-detail-loading').addClass('xcrm-hidden');
    }

    function clearList() {
        $('#xcrm-segments-cards').empty();
    }

    function clearDetailKpis() {
        $('#xcrm-segments-detail-kpis').empty();
        $('#xcrm-segments-detail-note').addClass('xcrm-hidden').empty();
    }

    function render(payload, reportId) {
        A.hideSkeletons();
        if (reportId === 'segment_analytics') {
            renderDetail(payload);
            return;
        }

        stopListLoading();
        hideInsights();
        var rows = extractRows(payload);
        if (!rows.length) {
            clearList();
            A.showEmpty();
            return;
        }
        renderCards(rows);
        A.showContent();
    }

    function isRow(value) {
        return !!value && typeof value === 'object' && !Array.isArray(value);
    }

    /**
     * Report payloads are heterogeneous: sometimes a bare array of row
     * objects (the `segments` list), usually an object whose first
     * array-of-objects key holds the table. Nested scalars/metadata are
     * never turned into fake rows — no matching array means "no list"
     * (empty state), never zeros.
     */
    function extractRows(payload) {
        if (Array.isArray(payload)) return payload.filter(isRow);
        if (payload && typeof payload === 'object') {
            var keys = Object.keys(payload);
            for (var i = 0; i < keys.length; i++) {
                var value = payload[keys[i]];
                if (Array.isArray(value)) {
                    var rows = value.filter(isRow);
                    if (rows.length) return rows;
                }
            }
        }
        return [];
    }

    /** Card description: up to two of the known stat fields the backend
     *  actually returned; none present → '—' (never a fabricated 0). */
    function cardStats(row) {
        var parts = [];
        Object.keys(LIST_STAT_LABELS).forEach(function (key) {
            if (parts.length >= 2) return;
            if (!Object.prototype.hasOwnProperty.call(row, key)) return;
            parts.push(A.esc(labelFor(LIST_STAT_LABELS, key)) + ': ' +
                A.esc(statRaw(key, row[key])));
        });
        return parts.length ? parts.join(' · ') : '—';
    }

    /** Segment cards: a card without an identifier renders muted and is not
     *  clickable — there is nothing to ask the detail route for. */
    function renderCards(rows) {
        var html = '';
        rows.forEach(function (row) {
            var id = firstOf(row, ['segment_id', 'id', 'uuid', 'slug']);
            var name = firstOf(row, ['name', 'title', 'label', 'segment_name']);
            // Unknown name → the (escaped) id fallback; neither → '—'.
            var title = name || (id ? '#' + id : '—');
            var stats = cardStats(row);

            if (id) {
                html += '<a class="xcrm-stats-card" href="#"' +
                    ' data-segment-id="' + A.esc(id) + '"' +
                    ' data-segment-label="' + A.esc(title) + '">';
            } else {
                html += '<div class="xcrm-stats-card xcrm-stats-card--muted">';
            }
            html += '<div class="xcrm-stats-card-icon xcrm-icon-tint--primary" aria-hidden="true">' +
                '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
                '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>' +
                '<path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>' +
                '<div class="xcrm-stats-card-content">' +
                '<h3 class="xcrm-stats-card-title">' + A.esc(title) + '</h3>' +
                '<p class="xcrm-stats-card-description">' + stats + '</p>' +
                '</div>' + (id ? '</a>' : '</div>');
        });
        $('#xcrm-segments-cards').html(html);
    }

    /** Detail KPIs from the response fields ONLY: identity fields refine the
     *  header, nested payloads are never flattened into numbers, a returned
     *  but empty measure shows '—', and a response with no measure at all
     *  shows the note instead of invented cards. */
    function renderDetail(payload) {
        stopDetailLoading();
        hideInsights();

        var data = (payload && typeof payload === 'object' && !Array.isArray(payload))
            ? payload : {};

        var respName = firstOf(data, ['name', 'title', 'label', 'segment_name']);
        if (respName) $('#xcrm-segments-detail-title').text(respName);

        // Subtitle: identity fields the backend actually returned, plus the
        // click-time id from the LIST — real data only, never invented.
        var subtitle = [];
        var respDesc = firstOf(data, ['description', 'rule', 'definition']);
        if (respDesc) subtitle.push(respDesc);
        var respStatus = firstOf(data, ['status', 'type']);
        if (respStatus) subtitle.push('وضعیت: ' + respStatus);
        if (openSegment && openSegment.id) subtitle.push('شناسه بخش: ' + openSegment.id);
        $('#xcrm-segments-detail-subtitle').text(subtitle.join(' · '));

        var kpis = [];
        Object.keys(data).forEach(function (key) {
            if (IDENTITY_KEYS[key]) return; // context, shown in the header
            var value = data[key];
            if (!isAbsent(value) && typeof value === 'object') return; // nested → not a KPI
            if (isAbsent(value)) {
                if (DETAIL_KPI_LABELS[key]) {
                    kpis.push({ label: DETAIL_KPI_LABELS[key], value: '—' });
                }
                return;
            }
            kpis.push({ label: labelFor(DETAIL_KPI_LABELS, key), value: statRaw(key, value) });
        });

        if (kpis.length) {
            A.renderKPIs($('#xcrm-segments-detail-kpis'), kpis);
            $('#xcrm-segments-detail-note').addClass('xcrm-hidden').empty();
        } else {
            $('#xcrm-segments-detail-kpis').empty();
            $('#xcrm-segments-detail-note')
                .text('شاخصی در پاسخ این بخش نبود؛ فقط فیلدهای برگشتی نمایش داده می‌شوند.')
                .removeClass('xcrm-hidden');
        }
        A.showContent();
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    // Range/compare state (URL-synced, default range=30d); fires once on
    // init — that initial onChange is the page's first load — and on every
    // change. A change always returns to the list view.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-segments-filter-bar'),
        params: [],
        onChange: function (state) {
            loadList(state);
        }
    });

    // Card → detail (delegated: cards are re-rendered per load).
    $(document).on('click', '#xcrm-segments-cards a[data-segment-id]', function (e) {
        e.preventDefault();
        var id = String($(this).attr('data-segment-id') || '').trim();
        if (!id) return;
        openDetail(id, String($(this).attr('data-segment-label') || ''));
    });

    // Back link → list (class toggles only, never .show()).
    $('#xcrm-segments-back').on('click', function (e) {
        e.preventDefault();
        closeDetail();
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-segments-retry', function () {
        if (openSegment) openDetail(openSegment.id, openSegment.label);
        else loadList(filtersApi.getState());
    });
});
