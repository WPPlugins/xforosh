/**
 * RFM page (Task 12) — RFM segment matrix + the defensive segment table on
 * the generic report pipeline.
 *
 * One report per state:
 *   filters.init (range/compare; its built-in default is range=30d) →
 *   load(state) → reports.load('rfm') carrying ONLY whitelisted keys —
 *   {range, from, to} (universal_params) plus {recency_bins,
 *   frequency_bins, monetary_bins} read from the three page-owned range
 *   inputs (report_map() schema; validate_params() fails closed on
 *   anything else) → charts.rfmMatrix() grid + the segment table.
 *
 * Queue + generation guard (cohorts.js pattern): a newer state REPLACES
 * the queued job (latest wins) and bumps the generation, so a stale
 * response is dropped instead of painted over the current state;
 * `loading` keeps a single request in flight and the .always() drain
 * picks up whatever the newest state queued.
 *
 * Failure split is read off the PER-REQUEST envelope — A.reports.load()
 * flattens the response, so the fail handler alone cannot tell a rejected
 * request from a dead route. reportOf() scopes the global ajaxSuccess
 * capture to this page's report id, and the envelope is nulled before each
 * call so a previous response can never classify a new failure:
 *   success === false             → request rejected (nonce/cap/params) →
 *                                   A.showError with retry;
 *   envelope + state=unavailable → the ROUTE is down → non-blocking
 *                                   warning insight naming the real route;
 *   lastEnvelope === null         → transport/parser failure → hard error
 *                                   with retry, never the "unavailable"
 *                                   warning.
 * Every branch wipes this page's outputs first, so no stale chart stays
 * visible under a failed load.
 *
 * Defensive rendering throughout: an absent field renders '—', drops its
 * column or omits its summary line — never a fabricated 0 (toNum() maps
 * ''/null/garbage to null). Segment keys are read from candidate lists
 * because no client pins the backend's segment schema — the probe fixture
 * (tests/fixtures/reports/rfm.json) ships EMPTY segments and no bin
 * counts, so the columns appear only when the data does.
 *
 * Matrix clicks: charts.js binds clicks on CELLS only (row/column headers
 * are plain SVG text), so a click carries its row (R) and column (F) and
 * BOTH are applied to the table client-side — no second request. Clicking
 * the same cell again (or the clear button) removes the filter.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;   // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];        // job for the CURRENT state; a newer state replaces it
    var generation = 0;    // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';   // report id in flight — scopes envelope capture to this job
    var lastState = null;  // filter state of the newest load() (retry / bin correction)

    var BINS = ['recency', 'frequency', 'monetary'];
    var BIN_MIN = 3;
    var BIN_MAX = 10;
    var binsTouched = false; // first user change → backend→slider adoption stops
    var binCorrected = false;// at most ONE adopt-and-re-run, so a backend that
                             // echoes a fixed config can never loop the queue

    var lastSegments = [];   // rows of the last payload (clicks re-filter THESE)
    var lastCols = [];       // columns present in lastSegments (fixed per payload)
    var cellFilter = { r: null, f: null }; // client-side table filter from matrix clicks

    /**
     * Envelope capture (cohorts.js reportOf pattern): jQuery fires the
     * global ajaxSuccess BEFORE the loader's .then callbacks run, so the
     * raw envelope is always set by the time .fail() executes. The report
     * id is parsed out of the request body so only this page's call can
     * classify its own failure.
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
        if (typeof v === 'boolean') return null;
        var n = typeof v === 'number' ? v : Number(v);
        return isFinite(n) ? n : null;
    }

    /**
     * First non-empty SCALAR under any candidate key. The backend's segment
     * schema is not pinned client-side, so each concept (label, size,
     * value, R/F/M dimension…) reads whichever key actually arrived;
     * arrays and objects (the `distribution` histograms above all) are
     * never treated as data cells.
     */
    function scalar(scope, keys) {
        if (!scope || typeof scope !== 'object') return null;
        for (var i = 0; i < keys.length; i++) {
            var v = scope[keys[i]];
            if (v === null || v === undefined || v === '') continue;
            if (typeof v === 'object' || typeof v === 'boolean') continue;
            return v;
        }
        return null;
    }

    function numOf(scope, keys) {
        return toNum(scalar(scope, keys));
    }

    function textOf(scope, keys) {
        var v = scalar(scope, keys);
        return v === null ? '' : String(v);
    }

    function numCell(v) {
        var n = toNum(v);
        return n === null ? '—' : A.esc(A.formatNumber(n));
    }

    /* ── segment field candidates (only keys the backend sent are read) ── */

    var R_KEYS = ['r', 'recency_score', 'recency'];
    var F_KEYS = ['f', 'frequency_score', 'frequency'];
    var M_KEYS = ['m', 'monetary_score', 'monetary'];
    // size/value/avg-recency candidates → the three table columns (plus label)
    var SIZE_KEYS = ['client_count', 'clients_count', 'count', 'clients', 'size',
        'total_clients', 'users', 'customer_count'];
    var VALUE_KEYS = ['value', 'total_value', 'revenue', 'total_revenue',
        'monetary_value', 'amount', 'total_amount', 'gmv'];
    var RECENCY_KEYS = ['avg_recency_days', 'avg_recency', 'recency_days'];
    var NAME_KEYS = ['segment', 'segment_name', 'name', 'label', 'title'];
    var ID_KEYS = ['segment_id', 'id', 'key', 'code', 'slug'];

    function isRow(value) {
        return !!value && typeof value === 'object' && !Array.isArray(value);
    }

    /* ── bin controls (page-owned range inputs, 3–10) ───────────────────── */

    function $bin(key) {
        return $('[data-rfm-bin="' + key + '"]');
    }

    function clampBin(v) {
        var n = toNum(v);
        if (n === null) return null;
        n = Math.round(n);
        return Math.min(BIN_MAX, Math.max(BIN_MIN, n));
    }

    function binValue(key) {
        return clampBin($bin(key).val());
    }

    function setBin(key, value) {
        var n = clampBin(value);
        if (n === null) return;
        $bin(key).val(n);
        $('#xcrm-rfm-bin-' + key + '-out').text(A.toPersianNumber(String(n)));
    }

    /**
     * Bin count from the payload — flat (`recency_bins` on data/metadata/
     * summary) or nested (`bins.recency`); only a whole number inside 3–10
     * counts, so the `distribution` histograms (arrays) and any stray
     * float can never move a control. The fixture and the map carry none
     * (all three params are optional with no `default`), so the controls
     * normally keep their own starting position — this never invents a
     * value.
     */
    function responseBin(data, key) {
        if (!data || typeof data !== 'object') return null;
        var scopes = [
            { scope: data, keys: [key + '_bins'] },
            { scope: data.metadata, keys: [key + '_bins'] },
            { scope: data.summary, keys: [key + '_bins'] },
            { scope: data.bins, keys: [key + '_bins', key] },
            { scope: data.metadata && data.metadata.bins, keys: [key + '_bins', key] }
        ];
        for (var i = 0; i < scopes.length; i++) {
            var raw = toNum(scalar(scopes[i].scope, scopes[i].keys));
            if (raw === null) continue;
            var n = Math.round(raw);
            if (n !== raw || n < BIN_MIN || n > BIN_MAX) continue;
            return n;
        }
        return null;
    }

    /**
     * Response → slider defaults, adopted ONLY before the first user touch
     * and only when they differ from what this request ASKED for. A
     * difference means our starting guess was wrong → adopt and re-run so
     * the chart on screen matches the sliders now visible; `binCorrected`
     * allows that exactly once, so a backend echoing a fixed config can
     * never ping-pong the queue. Returns true when a re-run is needed.
     */
    function adoptBins(data, sent) {
        if (binsTouched || binCorrected) return false;
        var adopted = false;
        BINS.forEach(function (key) {
            var v = responseBin(data, key);
            if (v === null) return;                       // absent → keep the control
            var asked = sent ? toNum(sent[key + '_bins']) : null;
            if (asked === v) return;                      // already what we asked for
            setBin(key, v);
            adopted = true;
        });
        if (adopted) binCorrected = true;
        return adopted;
    }

    /* ── request params (whitelisted per report) ────────────────────────── */

    /** Only the keys XCRM_Analytics_API accepts for EVERY report —
     *  universal_params() = {range, from, to}. */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    /** The rfm schema keys this page owns: the three bin counts (ints,
     *  clamped to the slider range); nothing else ever travels. */
    function buildJob(state) {
        var params = rangeParams(state);
        BINS.forEach(function (key) {
            var v = binValue(key);
            if (v !== null) params[key + '_bins'] = v;
        });
        return { id: 'rfm', params: params };
    }

    /* ── load / drain: one job queue per state, latest state wins ───────── */

    function load(state) {
        generation++;
        lastState = state || lastState;
        queue = [buildJob(state)]; // the newest state replaces any queued job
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
                if (gen === generation) render(payload, job);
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
     * envelope (identical shape to reports.js / cohorts.js):
     *   success === false             → server rejected the REQUEST →
     *                                   showError with retry;
     *   envelope + state=unavailable → ROUTE down → non-blocking warning
     *                                   insight naming the route;
     *   lastEnvelope === null         → transport/parse failure → hard
     *                                   error, never the warning.
     * The page's outputs are wiped first so no stale chart stays visible
     * under a failed load.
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
            $('#xcrm-rfm-insight')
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
        $('#xcrm-rfm-insight').addClass('xcrm-hidden').empty();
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

    /** Wipe every output (and its cached rows/columns/filter) and leave the
     *  chart kit's own "no data" message — an empty white box under a
     *  warning would read as a bug. */
    function clearOutputs() {
        lastSegments = [];
        lastCols = [];
        cellFilter = { r: null, f: null };
        $('#xcrm-rfm-table-head, #xcrm-rfm-table-body').empty();
        $('#xcrm-rfm-table-note').addClass('xcrm-hidden').empty();
        $('#xcrm-rfm-filter-clear').addClass('xcrm-hidden');
        $('#xcrm-rfm-summary').empty();
        var c = charts();
        if (c && typeof c.rfmMatrix === 'function') {
            c.rfmMatrix($('#xcrm-rfm-matrix'), null, {
                emptyMessage: 'داده‌ای برای نقشه RFM وجود ندارد'
            });
        } else {
            $('#xcrm-rfm-matrix').empty();
        }
    }

    function render(payload, job) {
        // Backend bin counts correct our starting guess exactly once (see
        // adoptBins) — the re-run keeps the skeletons until it lands.
        if (adoptBins(payload, job && job.params)) {
            load(lastState);
            return;
        }

        A.hideSkeletons();
        hideInsight();

        var data = payload && typeof payload === 'object' ? payload : {};
        var segments = (Array.isArray(data.segments) ? data.segments : []).filter(isRow);
        lastSegments = segments;
        cellFilter = { r: null, f: null }; // a new payload invalidates the old cell pick

        renderSummary(data);
        if (!segments.length) {
            clearOutputs();
            A.showEmpty();
            return;
        }

        lastCols = columnsFor(segments);
        renderMatrix(segments);
        renderTable();
        A.showContent();
    }

    /** Summary line from `summary` ONLY — every stat is skipped when the
     *  field is absent (never rendered as 0). */
    function renderSummary(data) {
        var summary = (data && data.summary && typeof data.summary === 'object')
            ? data.summary : {};
        var stats = [
            ['تعداد مشتریان', summary.total_clients],
            ['میانگین تازگی خرید (روز)', summary.avg_recency_days],
            ['میانگین دفعات خرید', summary.avg_frequency],
            ['میانگین مبلغ خرید', summary.avg_monetary],
            ['میانگین امتیاز RFM', summary.avg_rfm_score]
        ];
        var parts = [];
        stats.forEach(function (pair) {
            var n = toNum(pair[1]);
            if (n === null) return; // absent → omitted from the line
            parts.push(pair[0] + ': ' + A.formatNumber(n));
        });
        $('#xcrm-rfm-summary').text(parts.join(' · '));
    }

    /* ── matrix ─────────────────────────────────────────────────────────── */

    /** Cells straight from the segment rows: R/F are required to plot (the
     *  kit sorts/aggregates them numerically), while M/count/value are set
     *  ONLY when the row actually carried them — a dimension-only cell is
     *  drawn by the kit as its own '—' dash, not as a number this page
     *  invented. */
    function matrixCells(segments) {
        var cells = [];
        segments.forEach(function (s) {
            var r = numOf(s, R_KEYS);
            var f = numOf(s, F_KEYS);
            if (r === null || f === null) return; // no dimensions → table only
            var cell = { r: r, f: f };
            var m = numOf(s, M_KEYS);
            var count = numOf(s, SIZE_KEYS);
            var value = numOf(s, VALUE_KEYS);
            if (m !== null) cell.m = m;
            if (count !== null) cell.count = count;
            if (value !== null) cell.value = value;
            cells.push(cell);
        });
        return cells;
    }

    function renderMatrix(segments) {
        var $el = $('#xcrm-rfm-matrix');
        if (!charts() || typeof charts().rfmMatrix !== 'function') return;
        charts().rfmMatrix($el, { cells: matrixCells(segments) }, {
            emptyMessage: 'داده‌ای برای نقشه RFM وجود ندارد',
            onPointClick: onCellClick
            // valueFormat omitted on purpose: the kit's default is
            // formatNumber + Persian digits, which is what this page shows
        });
    }

    /** Matrix cell click → client-side table filter (row R AND column F);
     *  the same cell again clears it. Non-numeric dims never match (they
     *  were never plotted either), so a stray payload cannot fake a filter. */
    function onCellClick(point) {
        var r = point ? toNum(point.r) : null;
        var f = point ? toNum(point.f) : null;
        if (r === null || f === null) return;
        if (cellFilter.r === r && cellFilter.f === f) {
            cellFilter = { r: null, f: null };
        } else {
            cellFilter = { r: r, f: f };
        }
        renderTable();
    }

    /* ── segment table ──────────────────────────────────────────────────── */

    /** Columns = the three briefed metrics, each present ONLY when at least
     *  one row actually carried that field (a column of dashes is noise). */
    function columnsFor(segments) {
        var cols = [{ key: 'name', label: 'بخش' }];
        var probes = [
            { key: 'size', label: 'اندازه', keys: SIZE_KEYS },
            { key: 'value', label: 'ارزش', keys: VALUE_KEYS },
            { key: 'recency', label: 'میانگین تازگی (روز)', keys: RECENCY_KEYS }
        ];
        probes.forEach(function (col) {
            var present = segments.some(function (s) {
                return numOf(s, col.keys) !== null;
            });
            if (present) cols.push(col);
        });
        return cols;
    }

    /** Segment label: the name the backend sent, else the ESCAPED id as
     *  fallback (never a guessed translation), else '—'. */
    function labelOf(segment) {
        var name = textOf(segment, NAME_KEYS);
        if (name) return A.esc(name);
        var id = textOf(segment, ID_KEYS);
        return id ? A.esc(id) : '—';
    }

    function cellText(segment, key) {
        if (key === 'name') return labelOf(segment);
        if (key === 'size') return numCell(numOf(segment, SIZE_KEYS));
        if (key === 'value') return numCell(numOf(segment, VALUE_KEYS));
        if (key === 'recency') return numCell(numOf(segment, RECENCY_KEYS));
        return '—';
    }

    function filteredSegments() {
        if (cellFilter.r === null || cellFilter.f === null) return lastSegments;
        return lastSegments.filter(function (s) {
            return numOf(s, R_KEYS) === cellFilter.r && numOf(s, F_KEYS) === cellFilter.f;
        });
    }

    function renderTable() {
        var rows = filteredSegments();

        var head = '<tr>';
        lastCols.forEach(function (col) {
            head += '<th scope="col">' + A.esc(col.label) + '</th>';
        });
        head += '</tr>';
        $('#xcrm-rfm-table-head').html(head);

        var body = '';
        rows.forEach(function (segment) {
            body += '<tr>';
            lastCols.forEach(function (col) {
                body += '<td' + (col.key === 'name' ? '' : ' class="xcrm-table-cell-number"') + '>' +
                    cellText(segment, col.key) +
                    '</td>';
            });
            body += '</tr>';
        });
        $('#xcrm-rfm-table-body').html(body);

        renderFilterNote(rows);
    }

    /** Active matrix filter, spelled out beside the table (R and F are not
     *  columns of their own) + how many sections survived it. */
    function renderFilterNote(rows) {
        var $note = $('#xcrm-rfm-table-note');
        var $clear = $('#xcrm-rfm-filter-clear');
        if (cellFilter.r === null || cellFilter.f === null) {
            $note.addClass('xcrm-hidden').empty();
            $clear.addClass('xcrm-hidden');
            return;
        }
        var pick = 'R' + A.toPersianNumber(String(cellFilter.r)) +
            ' · F' + A.toPersianNumber(String(cellFilter.f));
        var text = 'فیلتر سلول: ' + pick + ' — ' +
            A.toPersianNumber(String(rows.length)) + ' بخش';
        if (!rows.length) text += ' (ریزشی یافت نشد)';
        $note.text(text).removeClass('xcrm-hidden');
        $clear.removeClass('xcrm-hidden');
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    // Range/compare state (URL-synced; default range=30d); fires once on
    // init — that initial onChange is the page's first load — and on every
    // change. The bin sliders are NOT filter-bar state (they are report
    // params), so they live outside this wrapper's binding.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-rfm-controls'),
        params: [],
        onChange: function (state) {
            load(state);
        }
    });

    BINS.forEach(function (key) {
        var $input = $bin(key);
        var $out = $('#xcrm-rfm-bin-' + key + '-out');
        // `input` = live readout only; ONE report per committed `change`
        // (dragging must not fire a request per pixel).
        $input.on('input', function () {
            var n = toNum($input.val());
            if (n !== null) $out.text(A.toPersianNumber(String(Math.round(n))));
        });
        $input.on('change', function () {
            binsTouched = true; // the response may no longer move this control
            setBin(key, $input.val());
            load(filtersApi.getState());
        });
    });

    $('#xcrm-rfm-filter-clear').on('click', function () {
        cellFilter = { r: null, f: null };
        renderTable();
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-rfm-retry', function () {
        load(filtersApi.getState());
    });
});
