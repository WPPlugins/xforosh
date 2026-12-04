/**
 * Path Analysis page (Task 13) — transition diagram + node-table fallback
 * on the generic report pipeline.
 *
 * Report selection is fixed: reports.load('paths') (POST per report_map()).
 * Transport params are whitelisted per report (XCRM_Analytics_API's
 * validate_params() fails closed on anything else): only {range, from, to}
 * travel top-level for every report, plus the `paths` schema keys —
 * {path_type, start_event?, end_event?, max_steps, min_occurrences}.
 * Empty start/end never reach the wire; the numeric controls are clamped
 * to their declared bounds (2–10 / 1–100) before serialization.
 *
 * Graph extraction is DEFENSIVE — the payload's `paths` entry shape is not
 * pinned by any fixture (the probe only ever returned []), so a row may be:
 *   - a bare sequence (array, or a string split on →/->),
 *   - an object carrying its sequence under path/steps/sequence/events/…,
 *   - a transition object ({source,target} | {from,to}; ISO dates rejected),
 *   - or nothing interpretable → counted and skipped, NEVER guessed at.
 * When `paths` yields nothing, a direct {nodes, links} graph is accepted
 * (the design doc's "path/transition graph" shape). Per-row weight is the
 * row's own count (count/users/occurrences/value/…) when present, else 1 —
 * the row itself is one observation, not a fabricated 0. Node counts start
 * null (unknown) and only become numbers a row actually contributed to:
 * absent → '—', never 0.
 *
 * Three-way failure split off the per-request captured envelope (cohorts
 * reportOf pattern): success:false → A.showError; envelope +
 * state=unavailable → A.insight('warning', …, routeFor('paths')); null
 * envelope (transport/parse) → A.showError, never the unavailable warning.
 * Queue is latest-wins with a generation guard; `loading` blocks duplicate
 * in-flight requests (stats-revenue.js pattern).
 *
 * Persian labels for path_type live in the VIEW (local map over the
 * report_map enum, unknown id → escaped id fallback); this script reads the
 * rendered options as the single source of allowed values.
 *
 * Defensive rendering throughout: an absent field renders as '—' or is
 * omitted — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;   // single in-flight request per screen (stats-revenue.js pattern)
    var queue = [];        // job for the CURRENT state; a newer state replaces it
    var generation = 0;    // bumped per load(): stale responses are dropped, never rendered
    var currentJob = 'paths'; // report id in flight — scopes envelope capture

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (see reports.js Finding 2), so the raw envelope is always set by
     * the time .fail() executes. This page runs a single report, but the
     * report id is still parsed out of the request body so an unrelated
     * xcrm_run_report call can never be mistaken for ours.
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

    function firstText(list) {
        for (var i = 0; i < list.length; i++) {
            var v = list[i];
            if (v !== null && v !== undefined && String(v).trim() !== '') return String(v).trim();
        }
        return '';
    }

    function firstVal(obj, keys) {
        for (var i = 0; i < keys.length; i++) {
            var v = obj[keys[i]];
            if (v !== null && v !== undefined && String(v).trim() !== '') return v;
        }
        return null;
    }

    /* ── page controls (five marked in the view, addressed here by id) ──── */

    /* Schema default comes from the VIEW (report_map() enum) — one source
     * of truth; the JS fallback only fires if the select is missing. */
    var DEFAULT_TYPE = String($('#xcrm-path-type').attr('data-default') || 'event');

    /** Allowed values = the options the view rendered from report_map()'s
     *  enum; a URL-borne garbage value is repaired, never sent. */
    function pathTypeOf(state) {
        var allowed = [];
        $('#xcrm-path-type').find('option').each(function () {
            allowed.push(String($(this).val()));
        });
        var v = state ? String(state.path_type || '') : '';
        if (allowed.indexOf(v) !== -1) return v;
        if (allowed.indexOf(DEFAULT_TYPE) !== -1) return DEFAULT_TYPE;
        return allowed.length ? allowed[0] : '';
    }

    function syncPathType(state) {
        if (!state) return;
        state.path_type = pathTypeOf(state);
        $('#xcrm-path-type').val(state.path_type);
    }

    function textVal(sel) {
        var v = $(sel).val();
        return v === null || v === undefined ? '' : String(v).trim();
    }

    /** Integer control: parse → default → clamp to [min, max], and write the
     *  repaired value back so the visible control never disagrees with the
     *  request that was sent. */
    function intControl(sel, min, max, def) {
        var $el = $(sel);
        if (!$el.length) return def;
        var n = parseInt(String($el.val() === null || $el.val() === undefined ? '' : $el.val()), 10);
        if (!isFinite(n)) n = def;
        if (n < min) n = min;
        if (n > max) n = max;
        if (String($el.val()) !== String(n)) $el.val(String(n));
        return n;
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

    function buildJob(state) {
        var params = rangeParams(state);
        var pathType = pathTypeOf(state);
        if (pathType) params.path_type = pathType;
        var start = textVal('#xcrm-path-start');
        if (start) params.start_event = start; // sent only when it can matter
        var end = textVal('#xcrm-path-end');
        if (end) params.end_event = end;
        params.max_steps = intControl('#xcrm-path-max-steps', 2, 10, 5);
        params.min_occurrences = intControl('#xcrm-path-min-occurrences', 1, 100, 1);
        return { id: 'paths', params: params };
    }

    /* ── load / drain: one job per state, latest state wins ─────────────── */

    function load(state) {
        generation++;
        syncPathType(state);
        queue = [buildJob(state)];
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
                if (gen === generation) render(payload);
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
     * envelope (identical to cohorts.js after its review round):
     *   success === false             → server rejected the REQUEST
     *                                   (nonce/capability/params) → showError;
     *   envelope + state=unavailable → the ROUTE is down → non-blocking
     *                                   warning insight naming the route;
     *   lastEnvelope === null         → jqXHR-level failure (network down,
     *                                   HTTP 500, parsererror): the TRANSPORT
     *                                   died → hard error with retry, never
     *                                   the "unavailable" warning.
     * Outputs are wiped first so no stale diagram/table stays visible under
     * a failed load.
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
            $('#xcrm-paths-insight')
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
        $('#xcrm-paths-insight').addClass('xcrm-hidden').empty();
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

    /* ── graph extraction (defensive; see header) ───────────────────────── */

    var ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;
    var SEQ_KEYS = ['path', 'steps', 'sequence', 'events', 'nodes', 'items'];
    var WEIGHT_KEYS = ['user_count', 'count', 'users', 'occurrences', 'value', 'total', 'unique_users'];

    /** A step: string/number as-is; object → id from its identifying keys,
     *  label preferring display keys, falling back to the id itself. */
    function stepInfo(raw) {
        if (typeof raw === 'string') {
            var s = raw.trim();
            return s ? { id: s, label: s } : null;
        }
        if (typeof raw === 'number' && isFinite(raw)) {
            return { id: String(raw), label: String(raw) };
        }
        if (raw && typeof raw === 'object') {
            var id = firstText([raw.id, raw.event, raw.event_name, raw.key,
                raw.name, raw.step, raw.page, raw.url, raw.label]);
            if (!id) return null;
            var label = firstText([raw.label, raw.title, raw.name, raw.event]) || id;
            return { id: id, label: label };
        }
        return null;
    }

    /** Row weight: the backend's own count when present, else null. */
    function weightOf(row) {
        if (!row || typeof row !== 'object') return null;
        for (var i = 0; i < WEIGHT_KEYS.length; i++) {
            var n = toNum(row[WEIGHT_KEYS[i]]);
            if (n !== null) return n < 0 ? 0 : n;
        }
        return null;
    }

    function splitSeq(s) {
        return String(s).split(/\s*(?:→|->)\s*/);
    }

    function sequenceOf(row) {
        if (Array.isArray(row)) return row;
        if (typeof row === 'string') return splitSeq(row);
        if (!row || typeof row !== 'object') return null;
        for (var i = 0; i < SEQ_KEYS.length; i++) {
            var v = row[SEQ_KEYS[i]];
            if (Array.isArray(v)) return v;
            if (typeof v === 'string' && v.trim() !== '') return splitSeq(v);
        }
        return null;
    }

    /** {source,target} | {from,to} transition; ISO dates are range keys,
     *  never node ids here. */
    function transitionOf(row) {
        if (!row || typeof row !== 'object' || Array.isArray(row)) return null;
        var s = firstVal(row, ['source', 'from']);
        var t = firstVal(row, ['target', 'to']);
        if (s === null || t === null) return null;
        if (ISO_DATE.test(String(s)) || ISO_DATE.test(String(t))) return null;
        return { s: s, t: t };
    }

    /** Normalize a full sequence; a single unparseable step would force a
     *  fabricated transition, so the whole row is dropped instead. */
    function normalizeSeq(seq) {
        var steps = [];
        for (var i = 0; i < seq.length; i++) {
            var s = stepInfo(seq[i]);
            if (!s) return null;
            steps.push(s);
        }
        return steps.length ? steps : null;
    }

    /**
     * Payload → {nodes, links, total, linkTotal, rows, ignored}.
     *  - node.count: null (unknown) until a row contributes → table shows '—'
     *  - link.value: Σ row weights containing that transition; self-loops
     *    dropped (the renderer drops them too — keeps linkTotal honest)
     *  - rows: productive rows (summary fallback count)
     *  - ignored: rows we could not interpret (surfaced in the summary)
     */
    function buildGraph(data) {
        var nodeById = {};
        var nodeOrder = [];
        var linkByKey = {};
        var linkOrder = [];
        var total = 0;
        var rows = 0;
        var ignored = 0;

        function nodeOf(id, label) {
            var n = nodeById[id];
            if (!n) {
                n = { id: id, label: label || id, count: null };
                nodeById[id] = n;
                nodeOrder.push(n);
            } else if (n.label === n.id && label && label !== id) {
                n.label = label; // upgrade a bare-id label once a real one shows up
            }
            return n;
        }

        function bump(n, w) {
            n.count = (n.count === null ? 0 : n.count) + w;
        }

        function addLink(a, b, w) {
            if (a === b) return; // self-transition: renderer drops it — keep linkTotal honest
            var key = a + '\u0000' + b;
            var l = linkByKey[key];
            if (!l) {
                l = { source: a, target: b, value: 0 };
                linkByKey[key] = l;
                linkOrder.push(l);
            }
            l.value += w;
        }

        function ingestTransition(s, t, w) {
            var na = nodeOf(s.id, s.label);
            var nb = nodeOf(t.id, t.label);
            bump(na, w);
            if (nb !== na) bump(nb, w);
            addLink(s.id, t.id, w);
        }

        var raw = (data && Array.isArray(data.paths)) ? data.paths : [];

        raw.forEach(function (row) {
            if (row === null || row === undefined) { ignored++; return; }
            var w = weightOf(row);
            if (w === null) w = 1; // no count on the row → the row itself is one observation

            var seq = sequenceOf(row);
            if (seq) {
                var steps = normalizeSeq(seq);
                if (!steps) { ignored++; return; }
                var seen = {};
                steps.forEach(function (s) {
                    var n = nodeOf(s.id, s.label);
                    if (!seen[s.id]) { seen[s.id] = 1; bump(n, w); } // once per row → share ≤ 100%
                });
                for (var i = 1; i < steps.length; i++) addLink(steps[i - 1].id, steps[i].id, w);
                total += w;
                rows++;
                return;
            }

            var ends = transitionOf(row);
            if (ends) {
                var s2 = stepInfo(ends.s);
                var t2 = stepInfo(ends.t);
                if (!s2 || !t2) { ignored++; return; }
                ingestTransition(s2, t2, w);
                total += w;
                rows++;
                return;
            }

            ignored++; // uninterpretable row — skipped, never guessed at
        });

        // Direct {nodes, links} graph when `paths` yielded nothing (the
        // design doc's "path/transition graph" shape). Links first — their
        // ingestion derives endpoint counts — then backend-stated node
        // counts only fill gaps (never double-count a node).
        if (!rows && data && typeof data === 'object') {
            if (Array.isArray(data.links)) {
                data.links.forEach(function (rawLink) {
                    if (!rawLink || typeof rawLink !== 'object') { ignored++; return; }
                    var ends = transitionOf(rawLink);
                    if (!ends) { ignored++; return; }
                    var s = stepInfo(ends.s);
                    var t = stepInfo(ends.t);
                    if (!s || !t) { ignored++; return; }
                    var w = weightOf(rawLink);
                    if (w === null) w = 1;
                    ingestTransition(s, t, w);
                    total += w;
                    rows++;
                });
            }
            if (Array.isArray(data.nodes)) {
                data.nodes.forEach(function (rawNode) {
                    var s = stepInfo(rawNode);
                    if (!s) return;
                    var n = nodeOf(s.id, s.label);
                    var w = weightOf(rawNode);
                    if (w !== null && n.count === null) n.count = w; // backend-stated count
                });
            }
        }

        var linkTotal = 0;
        linkOrder.forEach(function (l) { linkTotal += l.value; });

        return {
            nodes: nodeOrder,
            links: linkOrder,
            total: total,
            linkTotal: linkTotal,
            rows: rows,
            ignored: ignored
        };
    }

    /* ── rendering ──────────────────────────────────────────────────────── */

    function charts() {
        return (A.charts && typeof A.charts === 'object') ? A.charts : null;
    }

    var DIAGRAM_EMPTY = 'داده‌ای برای رسم نمودار گذارها وجود ندارد';

    /** Wipe every output and leave the chart kit's own "no data" message —
     *  an empty white box under the warning insight would read as a bug.
     *  Section visibility is restored to the default (diagram shown). */
    function clearOutputs() {
        $('#xcrm-paths-summary').empty();
        $('#xcrm-paths-table-head, #xcrm-paths-table-body').empty();
        $('#xcrm-paths-table-section').addClass('xcrm-hidden');
        $('#xcrm-paths-diagram-section').removeClass('xcrm-hidden');
        var c = charts();
        if (c && typeof c.pathDiagram === 'function') {
            c.pathDiagram($('#xcrm-paths-diagram'), null, { emptyMessage: DIAGRAM_EMPTY });
        } else {
            $('#xcrm-paths-diagram').empty();
        }
    }

    function render(payload) {
        A.hideSkeletons();
        hideInsight();

        var data = payload && typeof payload === 'object' ? payload : {};
        var graph = buildGraph(data);

        if (!graph.nodes.length) {
            clearOutputs();
            A.showEmpty();
            return;
        }

        renderSummary(data, graph);

        var hasRenderer = charts() && typeof charts().pathDiagram === 'function';
        if (graph.links.length && hasRenderer) {
            $('#xcrm-paths-table-section').addClass('xcrm-hidden');
            $('#xcrm-paths-table-head, #xcrm-paths-table-body').empty();
            $('#xcrm-paths-diagram-section').removeClass('xcrm-hidden');
            renderDiagram(graph);
        } else {
            // Graph has no transitions to draw (or no renderer): the node
            // table takes over — the brief's fallback.
            $('#xcrm-paths-diagram-section').addClass('xcrm-hidden');
            $('#xcrm-paths-diagram').empty();
            renderNodeTable(graph);
            $('#xcrm-paths-table-section').removeClass('xcrm-hidden');
        }

        A.showContent();
    }

    /** Summary from metadata only when the backend actually sent it; the
     *  path count falls back to the parsed row count (real data, not a
     *  guess), and uninterpretable rows are disclosed, never hidden. */
    function renderSummary(data, graph) {
        var meta = (data && data.metadata && typeof data.metadata === 'object')
            ? data.metadata : {};
        var parts = [];

        var totalPaths = toNum(meta.total_paths);
        if (totalPaths === null && graph.rows > 0) totalPaths = graph.rows;
        if (totalPaths !== null) {
            parts.push('تعداد مسیرها: ' +
                A.toPersianNumber(A.formatNumber(Math.round(totalPaths))));
        }

        var users = toNum(meta.unique_users);
        if (users === null) users = toNum(data.total_users);
        if (users !== null) {
            parts.push('کاربران: ' + A.toPersianNumber(A.formatNumber(Math.round(users))));
        }

        var avg = toNum(meta.avg_steps);
        if (avg === null) avg = toNum(data.avg_path_length);
        if (avg !== null) {
            parts.push('میانگین گام‌ها: ' +
                A.toPersianNumber(String(Math.round(avg * 10) / 10)));
        }

        var typeLabel = String($('#xcrm-path-type option:selected').text() || '').trim();
        if (typeLabel) parts.push('نوع مسیر: ' + typeLabel);

        if (graph.ignored > 0) {
            parts.push(A.toPersianNumber(String(graph.ignored)) +
                ' ردیف از پاسخ قابل تفسیر نبود و نادیده گرفته شد');
        }

        $('#xcrm-paths-summary').text(parts.join(' · '));
    }

    /** Link width ∝ value (charts.js), hover = count + share of the total
     *  transition weight — both link values and node out-sums are subsets of
     *  linkTotal, so the share never exceeds ۱۰۰٪. */
    function renderDiagram(graph) {
        var $el = $('#xcrm-paths-diagram');
        var c = charts();
        if (!c || typeof c.pathDiagram !== 'function') { $el.empty(); return; }
        var total = graph.linkTotal;
        c.pathDiagram($el, { nodes: graph.nodes, links: graph.links }, {
            emptyMessage: DIAGRAM_EMPTY,
            valueFormat: function (v) {
                var n = toNum(v);
                if (n === null) return '—';
                var out = A.formatNumber(n);
                if (total > 0) out += ' · ' + faPct(Math.min(n / total, 1));
                return out;
            }
        });
    }

    /** Fallback table: nodes with occurrences + share; unknown counts and
     *  shares render '—', never a fabricated 0. Rows the payload mangled are
     *  disclosed in the summary instead of silently vanishing. */
    function renderNodeTable(graph) {
        var head = '<tr><th scope="col">#</th><th scope="col">گره</th>' +
            '<th scope="col">تعداد</th><th scope="col">سهم</th></tr>';
        $('#xcrm-paths-table-head').html(head);

        // Share denominator: productive-row weight; for a nodes-only payload
        // (no rows) fall back to the sum of the backend-stated counts.
        var denom = graph.total;
        if (!(denom > 0)) {
            graph.nodes.forEach(function (n) {
                if (n.count !== null) denom += n.count;
            });
        }

        var sorted = graph.nodes.slice().sort(function (a, b) {
            return (b.count || 0) - (a.count || 0);
        });

        var body = '';
        sorted.forEach(function (n, i) {
            var share = (denom > 0 && n.count !== null)
                ? Math.min(n.count / denom, 1) : null;
            body += '<tr>' +
                '<td>' + A.toPersianNumber(String(i + 1)) + '</td>' +
                '<td>' + textOrDash(n.label || n.id) + '</td>' +
                '<td class="xcrm-table-cell-number">' + numCell(n.count) + '</td>' +
                '<td class="xcrm-table-cell-number">' + pctCell(share) + '</td>' +
                '</tr>';
        });
        $('#xcrm-paths-table-body').html(body);
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    // Range/compare/path_type state (URL-synced); fires once on init — that
    // initial onChange is the page's first load — and on every change. The
    // wrapper holds the shared bar AND the five page controls, so one state
    // object drives everything (cohorts pattern). The four plain inputs are
    // not bound by filters.init (it only binds selects/toggles) — bound below.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-path-controls'),
        params: [
            {
                key: 'path_type',
                type: 'select',
                'default': DEFAULT_TYPE
            }
        ],
        onChange: function (state) {
            load(state);
        }
    });

    // `change` (blur/commit), not `input`: a half-typed event name must not
    // fire a request that can only return an empty graph.
    $('#xcrm-path-start, #xcrm-path-end, #xcrm-path-max-steps, #xcrm-path-min-occurrences')
        .on('change', function () {
            load(filtersApi.getState());
        });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-paths-retry', function () {
        load(filtersApi.getState());
    });
});
