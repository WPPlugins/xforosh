/**
 * Pipelines page (Task 17) — CRM pipeline health for ONE selected pipeline.
 *
 * Flow: filters.init (range + pipeline, URL `range` defaults to 30d) →
 * pipeline LIST job → selector populated (URL `pipeline` honoured when it
 * names a pipeline that exists, otherwise the FIRST list item) → the four
 * per-pipeline reports, EVERY one carrying the required `pipeline_id`
 * (+ range):
 *   pipeline_distribution → stage distribution hbar + entrants KPIs
 *   pipeline_funnel       → conversion funnel
 *   pipeline_conversion   → stage-to-stage transitions + overall rate
 *   pipeline_removed      → removed-contact table
 * plus a non-blocking `pipeline_stages` stage strip.
 *
 * Transport params are whitelisted per report (XCRM_Analytics_API's
 * validate_params() fails closed on anything else): only {range, from, to}
 * travel top-level for every report, plus `pipeline_id` — REQUIRED (int) by
 * every pipeline_* schema, so a report is never issued without one (the
 * list job is the only job allowed to run before a selection exists).
 *
 * `pipelines` / `pipeline_stages` are CRM reads that are not whitelisted in
 * report_map() yet: the view renders a server-side `data-mapped` flag per
 * carrier, and the list/stage requests go through A.reports.load() when
 * mapped or the plugin's dedicated `xcrm_get_pipelines` /
 * `xcrm_get_pipeline_stages` actions (same backend route) when not — a
 * request that can only fail is never put on the wire.
 *
 * `pipeline_contacts` is demoted (probe 403) and unmapped: it is NEVER
 * requested; the view's section renders the availability warning naming its
 * route instead (showContactsWarning).
 *
 * Queue: the latest state wins, one in-flight request at a time, and a
 * generation guard drops responses from a superseded state. Failure split
 * reads the captured envelope (three branches, reports.js/cohorts.js).
 *
 * Defensive rendering throughout: an absent field renders as '—', is
 * omitted from the chart, or drops its KPI — never a fabricated 0.
 */
jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false;   // single in-flight request (stats-revenue.js pattern)
    var queue = [];        // jobs for the CURRENT state; a newer state replaces them
    var generation = 0;    // bumped per load(): stale responses are dropped, never rendered
    var currentJob = '';   // report id in flight — scopes envelope capture to this job
    var listLoaded = false;
    var lastPipeline = ''; // selection the on-screen outputs belong to
    var kpiStore = {};     // report id → {key: number} — only fields actually sent
    var meta = {};         // summary fields merged from whichever report sent them

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable route
     * (state=unavailable), so the fail handler alone cannot tell them apart.
     * jQuery fires the global ajaxSuccess BEFORE the loader's .then callbacks
     * run (see reports.js Finding 2), so the raw envelope is always set by
     * the time .fail() executes. The report id is parsed out of the request
     * body so a stages/list call can never classify itself with a report's
     * envelope (and vice versa).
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

    /* ── value helpers: absent → null/'—', never a fabricated 0 ─────────── */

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

    function idOf(item) {
        if (!item || typeof item !== 'object') return '';
        return firstText([item.id, item.pipeline_id, item.pk]);
    }

    /** Display name of a list item/stage/bucket; an item the backend gave no
     *  name falls back to its (escaped at emit) id — never a blank label. */
    function labelOrId(item) {
        if (!item || typeof item !== 'object') return '—';
        var name = firstText([item.label, item.name, item.title, item.stage_name, item.pipeline_name]);
        if (name) return name;
        return idOf(item) || '—';
    }

    function edgeLabel(row, labelKey, idKey) {
        if (!row || typeof row !== 'object') return '—';
        var name = firstText([row[labelKey]]);
        if (name) return name;
        var id = firstText([row[idKey]]);
        return id || '—';
    }

    /* ── request params (whitelisted per report) ────────────────────────── */

    /** Only the keys XCRM_Analytics_API accepts for EVERY report —
     *  universal_params() = {range, from, to}; pipeline_id is added per job. */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    function pipelineIdOf(state) {
        if (!state || state.pipeline === null || state.pipeline === undefined) return '';
        return String(state.pipeline).trim();
    }

    /** pipeline_id travels on EVERY pipeline_* report — validate_params()
     *  marks it required (int) and fails closed without it. */
    function reportParams(state, pipelineId) {
        var params = rangeParams(state);
        params.pipeline_id = pipelineId;
        return params;
    }

    /* ── list + stage transport (mapped id → report loader, else the
     *  plugin's dedicated actions for the very same backend route) ─────── */

    function listOf(payload) {
        if (Array.isArray(payload)) return payload.filter(Boolean);
        if (payload && typeof payload === 'object') {
            var keys = ['results', 'items', 'pipelines', 'data'];
            for (var i = 0; i < keys.length; i++) {
                if (Array.isArray(payload[keys[i]])) return payload[keys[i]].filter(Boolean);
            }
        }
        return [];
    }

    /** Server-rendered data-mapped flag: 1 → the id IS whitelisted in
     *  report_map() and A.reports.load() is the transport; 0 → dedicated
     *  action (both resolve to the route named in data-route). */
    function isMapped(reportId) {
        var mapped = '';
        $('[data-report]').each(function () {
            if (String($(this).attr('data-report')) === String(reportId)) {
                mapped = String($(this).attr('data-mapped') || '');
                return false;
            }
        });
        return mapped === '1';
    }

    /** Dedicated WP action → same {success, data|message} contract. */
    function dedicatedGet(action, data, failMessage) {
        var payload = $.extend({ action: action, nonce: nonce }, data || {});
        return $.get(ajaxurl, payload).then(function (response) {
            if (response && response.success) return response.data;
            return $.Deferred().reject(
                (response && response.data && response.data.message) || failMessage
            ).promise();
        }, function () {
            return $.Deferred().reject('ارتباط با سرور برقرار نشد').promise();
        });
    }

    function listRequest(state) {
        if (isMapped('pipelines')) return A.reports.load('pipelines', rangeParams(state));
        return dedicatedGet('xcrm_get_pipelines', {}, 'خطا در دریافت فرایندهای فروش');
    }

    function stagesRequest(pipelineId) {
        if (isMapped('pipeline_stages')) {
            return A.reports.load('pipeline_stages', { pipeline_id: pipelineId });
        }
        return dedicatedGet(
            'xcrm_get_pipeline_stages',
            { pipeline_id: pipelineId },
            'خطا در دریافت مراحل فرایند فروش'
        );
    }

    /* ── selector ───────────────────────────────────────────────────────── */

    function fillSelect(items, state) {
        var ids = [];
        var html = '';
        items.forEach(function (item) {
            var id = idOf(item);
            if (!id || ids.indexOf(id) !== -1) return;
            ids.push(id);
            html += '<option value="' + A.esc(id) + '">' + A.esc(labelOrId(item)) + '</option>';
        });

        var $sel = $('#xcrm-pipeline-select');
        if (!ids.length) {
            $sel.html('<option value="">فرایند فروشی در حساب شما ثبت نشده است</option>');
            if (state) state.pipeline = '';
            return;
        }

        // URL selection wins when it still names a real pipeline; anything
        // else (empty, unknown id) falls back to the FIRST list item.
        var wanted = state ? String(state.pipeline || '').trim() : '';
        var picked = wanted && ids.indexOf(wanted) !== -1 ? wanted : ids[0];
        $sel.html(html);
        $sel.val(picked);
        if (state) state.pipeline = picked;
        // NB: the URL is written on the next filters push (range/pipeline
        // change); filters exposes no public writeUrl, and duplicating its
        // query merge here would risk clobbering foreign params.
    }

    /** Keep the select in step with the state without ever blanking it: a
     *  value with no matching option (list not loaded yet) is left alone. */
    function syncSelect(state) {
        var $sel = $('#xcrm-pipeline-select');
        var id = pipelineIdOf(state);
        if (!id) {
            $sel.val('');
            return;
        }
        var found = false;
        $sel.find('option').each(function () {
            if (String($(this).val() || '') === id) {
                found = true;
                return false;
            }
        });
        if (found) $sel.val(id);
    }

    /* ── load / drain: one job queue per state, latest state wins ───────── */

    function load(state) {
        generation++;
        hideInsight();

        var pid = pipelineIdOf(state);
        syncSelect(state);

        // A different pipeline invalidates everything on screen (KPIs,
        // summary, charts are per-pipeline) before the new jobs land.
        if (pid !== lastPipeline) {
            lastPipeline = pid;
            kpiStore = {};
            meta = {};
            renderKpis();
            $('#xcrm-pipeline-summary').empty();
        }

        if (!listLoaded) {
            queue = [{ kind: 'list', id: 'pipelines', state: state }];
            drain();
            return;
        }

        // No selection yet → nothing the backend could answer: the required
        // pipeline_id would be missing, so no report goes on the wire.
        if (!pid) {
            queue = [];
            clearOutputs();
            A.hideSkeletons();
            A.showEmpty();
            return;
        }

        queue = [
            { kind: 'report', id: 'pipeline_distribution', params: reportParams(state, pid) },
            { kind: 'report', id: 'pipeline_funnel', params: reportParams(state, pid) },
            { kind: 'report', id: 'pipeline_conversion', params: reportParams(state, pid) },
            { kind: 'report', id: 'pipeline_removed', params: reportParams(state, pid) },
            // Non-blocking enrichment: a stages failure is a muted hint, never
            // the page's error state.
            { kind: 'stages', id: 'pipeline_stages', params: { pipeline_id: pid } }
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

        requestFor(job)
            .done(function (payload) {
                if (gen !== generation) return; // a newer state owns the screen now
                if (job.kind === 'list') onList(payload, job);
                else if (job.kind === 'stages') renderStages(payload);
                else render(payload, job.id);
            })
            .fail(function (message) {
                if (gen !== generation) return;
                if (job.kind === 'stages') showStagesHint(message || 'مراحل بارگذاری نشد');
                else onFailure(message || 'خطا در دریافت گزارش', job.id);
            })
            .always(function () {
                loading = false;
                drain(); // a newer state queued while this ran
            });
    }

    function requestFor(job) {
        if (job.kind === 'list') return listRequest(job.state);
        if (job.kind === 'stages') return stagesRequest(job.params.pipeline_id);
        return A.reports.load(job.id, job.params);
    }

    /** List landed → fill the selector (repairing the state to a real id)
     *  and only then issue the per-pipeline reports. */
    function onList(payload, job) {
        listLoaded = true;
        fillSelect(listOf(payload), job.state);
        load(job.state); // now builds the report jobs for the selected id
    }

    /**
     * Failure split — the brief's three branches, read off the captured
     * envelope (identical to reports.js/cohorts.js):
     *   success === false             → server rejected the REQUEST
     *                                   (nonce/capability/params) → showError;
     *   envelope + state=unavailable → the ROUTE is down → non-blocking
     *                                   warning insight naming the route;
     *   lastEnvelope === null         → jqXHR-level failure (network down,
     *                                   HTTP 500, parsererror): the TRANSPORT
     *                                   died → hard error with retry, never
     *                                   the "unavailable" warning.
     * The failed report's OWN outputs are wiped first so no stale chart or
     * KPI stays visible under a failed load.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();
        if (lastEnvelope && lastEnvelope.success === false) {
            hideInsight();
            clearReport(reportId);
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            setInsight(message + ' — مسیر: ' + routeFor(reportId));
            clearReport(reportId);
            A.showContent(); // body is clean now — only the warning remains
            return;
        }
        hideInsight();
        clearReport(reportId);
        A.showError(message);
    }

    function hideInsight() {
        $('#xcrm-pipelines-insight').addClass('xcrm-hidden').empty();
    }

    function setInsight(message) {
        $('#xcrm-pipelines-insight')
            .html(A.insight('warning', 'گزارش در دسترس نیست', message))
            .removeClass('xcrm-hidden');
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

    /* ── demoted report: never requested, warning only ──────────────────── */

    /** `pipeline_contacts` probed 403 (api_key AND demo) and is not mapped —
     *  a request could only fail, so the section explains the missing scope
     *  and names the route instead (cohorts' "never send a doomed request"
     *  rule). Nothing is ever faked for it. */
    function showContactsWarning() {
        $('#xcrm-pipeline-contacts-warning').html(
            A.insight(
                'warning',
                'گزارش در دسترس نیست',
                'دامنه دسترسی لازم برای خواندن مخاطبان فرایند فروش وجود ندارد — مسیر: ' +
                    routeFor('pipeline_contacts')
            )
        );
    }

    /* ── rendering ──────────────────────────────────────────────────────── */

    function charts() {
        return (A.charts && typeof A.charts === 'object') ? A.charts : null;
    }

    /** KPI plan: each slot takes the FIRST source that actually sent the
     *  field — a report that never answered contributes nothing (never 0). */
    var KPI_PLAN = [
        { label: 'ورودی‌ها', sources: [['pipeline_distribution', 'entrants']] },
        { label: 'در حال پردازش', sources: [['pipeline_distribution', 'inProcess']] },
        { label: 'حذف‌شده', sources: [['pipeline_distribution', 'removed']] },
        { label: 'نرخ تبدیل نهایی', percent: true,
          sources: [['pipeline_conversion', 'conversion'], ['pipeline_funnel', 'conversion']] }
    ];

    function renderKpis() {
        var list = [];
        KPI_PLAN.forEach(function (plan) {
            for (var i = 0; i < plan.sources.length; i++) {
                var source = plan.sources[i];
                var store = kpiStore[source[0]];
                var value = store ? store[source[1]] : null;
                if (value === null || value === undefined) continue;
                list.push({
                    label: plan.label,
                    value: plan.percent ? faPct(value) : A.formatNumber(value)
                });
                break;
            }
        });
        A.renderKPIs($('#xcrm-pipeline-kpis'), list);
    }

    /** Summary from metadata only when the backend actually sent it. */
    function mergeMeta(data) {
        if (!data || typeof data !== 'object') return;
        var pid = toNum(data.pipeline_id);
        if (pid !== null && String(pid) !== String(meta.pipelineId)) {
            meta = { pipelineId: String(pid) };
        }
        ['pipeline_name', 'start_date', 'end_date'].forEach(function (key) {
            var v = data[key];
            if (v !== null && v !== undefined && String(v).trim() !== '') meta[key] = String(v);
        });
        renderSummary();
    }

    function renderSummary() {
        var parts = [];
        if (meta.pipeline_name) parts.push('فرایند فروش: ' + meta.pipeline_name);
        if (meta.start_date || meta.end_date) {
            parts.push('بازه: ' + (meta.start_date || '—') + ' تا ' + (meta.end_date || '—'));
        }
        $('#xcrm-pipeline-summary').text(parts.join(' · '));
    }

    function render(payload, reportId) {
        A.hideSkeletons();
        var data = payload && typeof payload === 'object' ? payload : {};

        if (reportId === 'pipeline_distribution') renderDistribution(data);
        else if (reportId === 'pipeline_funnel') renderFunnel(data);
        else if (reportId === 'pipeline_conversion') renderConversion(data);
        else if (reportId === 'pipeline_removed') renderRemoved(data);

        A.showContent();
    }

    function renderDistribution(data) {
        mergeMeta(data);

        var store = {};
        var entrants = toNum(data.total_entrants);
        if (entrants !== null) store.entrants = entrants;
        var inProcess = toNum(data.in_process);
        if (inProcess !== null) store.inProcess = inProcess;
        var removed = toNum(data.removed);
        if (removed !== null) store.removed = removed;
        kpiStore['pipeline_distribution'] = store;
        renderKpis();

        var rows = [];
        var buckets = Array.isArray(data.buckets) ? data.buckets : [];
        buckets.filter(Boolean).forEach(function (bucket) {
            var value = toNum(bucket.count);
            if (value === null) return; // absent → row skipped, never a fabricated 0
            rows.push({ label: labelOrId(bucket), value: value });
        });

        var $el = $('#xcrm-pipeline-distribution');
        if (charts() && typeof charts().hbar === 'function') {
            charts().hbar($el, rows, { emptyMessage: 'داده‌ای برای توزیع مراحل وجود ندارد' });
        } else {
            $el.empty();
        }
    }

    function renderFunnel(data) {
        mergeMeta(data);

        var store = {};
        var conv = toNum(data.overall_conversion);
        if (conv !== null) store.conversion = conv;
        kpiStore['pipeline_funnel'] = store;
        renderKpis();

        var steps = [];
        var raw = Array.isArray(data.steps) ? data.steps : [];
        raw.filter(Boolean).forEach(function (step) {
            var count = toNum(step.count);
            if (count === null) return; // absent → step skipped, never a fabricated 0
            steps.push({
                label: labelOrId(step),
                count: count,
                rate: step.rate,
                dropoff_rate: step.dropoff_rate,
                cumulative_rate: step.cumulative_rate
            });
        });

        var $el = $('#xcrm-pipeline-conversion');
        if (charts() && typeof charts().funnel === 'function') {
            charts().funnel($el, steps, { emptyMessage: 'داده‌ای برای رسم قیف تبدیل وجود ندارد' });
        } else {
            $el.empty();
        }
    }

    /** Transitions table + the preferred overall-conversion KPI. */
    function renderConversion(data) {
        mergeMeta(data);

        var store = {};
        var conv = toNum(data.overall_conversion);
        if (conv !== null) store.conversion = conv;
        kpiStore['pipeline_conversion'] = store;
        renderKpis();

        var rows = Array.isArray(data.transitions) ? data.transitions.filter(Boolean) : [];
        var $wrap = $('#xcrm-pipeline-transitions');
        if (!rows.length) {
            $('#xcrm-pipeline-transitions-head, #xcrm-pipeline-transitions-body').empty();
            $wrap.addClass('xcrm-hidden');
            return;
        }

        $('#xcrm-pipeline-transitions-head').html(
            '<tr><th scope="col">از مرحله</th><th scope="col">به مرحله</th>' +
            '<th scope="col">تعداد</th><th scope="col">نرخ تبدیل</th><th scope="col">ریزش</th></tr>'
        );

        var body = '';
        rows.forEach(function (row) {
            body += '<tr>' +
                '<td>' + A.esc(edgeLabel(row, 'from_label', 'from_stage_id')) + '</td>' +
                '<td>' + A.esc(edgeLabel(row, 'to_label', 'to_stage_id')) + '</td>' +
                '<td class="xcrm-table-cell-number">' + numCell(row.count) + '</td>' +
                '<td class="xcrm-table-cell-number">' + pctCell(row.rate) + '</td>' +
                '<td class="xcrm-table-cell-number">' + pctCell(row.dropoff) + '</td>' +
                '</tr>';
        });
        $('#xcrm-pipeline-transitions-body').html(body);
        $wrap.removeClass('xcrm-hidden');
    }

    function renderRemoved(data) {
        mergeMeta(data);

        var rows = [];
        var buckets = Array.isArray(data.buckets) ? data.buckets : [];
        buckets.filter(Boolean).forEach(function (bucket) {
            var count = toNum(bucket.count);
            if (count === null) return; // absent → row skipped, never a fabricated 0
            rows.push({ label: labelOrId(bucket), count: count, percent: toNum(bucket.percent) });
        });

        var $note = $('#xcrm-pipeline-removed-note');
        if (!rows.length) {
            $('#xcrm-pipeline-removed-head, #xcrm-pipeline-removed-body').empty();
            $note.text('داده‌ای برای مخاطبان حذف‌شده در این بازه برنگشته است')
                .removeClass('xcrm-hidden');
            return;
        }
        $note.addClass('xcrm-hidden').empty();

        $('#xcrm-pipeline-removed-head').html(
            '<tr><th scope="col">مرحله</th><th scope="col">تعداد</th><th scope="col">سهم</th></tr>'
        );

        var body = '';
        rows.forEach(function (row) {
            body += '<tr>' +
                '<td>' + A.esc(row.label) + '</td>' +
                '<td class="xcrm-table-cell-number">' + numCell(row.count) + '</td>' +
                '<td class="xcrm-table-cell-number">' + pctCell(row.percent) + '</td>' +
                '</tr>';
        });
        $('#xcrm-pipeline-removed-body').html(body);
    }

    /* ── stage strip (non-blocking) ─────────────────────────────────────── */

    function renderStages(payload) {
        var items = listOf(payload);
        var $wrap = $('#xcrm-pipeline-stages');
        var $hint = $('#xcrm-pipeline-stages-hint');
        if (!items.length) {
            $wrap.empty();
            $hint.text('مرحله‌ای برای این فرایند فروش برنگشته است').removeClass('xcrm-hidden');
            return;
        }
        $hint.addClass('xcrm-hidden').empty();
        var html = '';
        items.forEach(function (item) {
            html += A.badge('neutral', labelOrId(item));
        });
        $wrap.html(html);
    }

    function showStagesHint(message) {
        $('#xcrm-pipeline-stages').empty();
        $('#xcrm-pipeline-stages-hint')
            .text(message + ' — مسیر: ' + routeFor('pipeline_stages'))
            .removeClass('xcrm-hidden');
    }

    /* ── clearing (a failed report must never leave stale output) ───────── */

    function clearChart(selector, renderer) {
        var $el = $(selector);
        var c = charts();
        if (c && typeof c[renderer] === 'function') c[renderer]($el, []);
        else $el.empty();
    }

    function clearStages() {
        $('#xcrm-pipeline-stages').empty();
        $('#xcrm-pipeline-stages-hint').addClass('xcrm-hidden').empty();
    }

    function clearOutputs() {
        kpiStore = {};
        renderKpis();
        $('#xcrm-pipeline-summary').empty();
        clearChart('#xcrm-pipeline-distribution', 'hbar');
        clearChart('#xcrm-pipeline-conversion', 'funnel');
        $('#xcrm-pipeline-transitions-head, #xcrm-pipeline-transitions-body').empty();
        $('#xcrm-pipeline-transitions').addClass('xcrm-hidden');
        $('#xcrm-pipeline-removed-head, #xcrm-pipeline-removed-body').empty();
        $('#xcrm-pipeline-removed-note').addClass('xcrm-hidden').empty();
        clearStages();
    }

    /** Wipe only the failed report's own output (a stages/removed failure
     *  leaves the charts that DID load alone). */
    function clearReport(reportId) {
        if (reportId === 'pipelines') {
            clearOutputs();
            $('#xcrm-pipeline-select')
                .html('<option value="">فرایند فروش بارگذاری نشد</option>');
            return;
        }

        delete kpiStore[reportId];
        renderKpis();

        if (reportId === 'pipeline_distribution') {
            clearChart('#xcrm-pipeline-distribution', 'hbar');
        } else if (reportId === 'pipeline_funnel') {
            clearChart('#xcrm-pipeline-conversion', 'funnel');
        } else if (reportId === 'pipeline_conversion') {
            $('#xcrm-pipeline-transitions-head, #xcrm-pipeline-transitions-body').empty();
            $('#xcrm-pipeline-transitions').addClass('xcrm-hidden');
        } else if (reportId === 'pipeline_removed') {
            $('#xcrm-pipeline-removed-head, #xcrm-pipeline-removed-body').empty();
            $('#xcrm-pipeline-removed-note').addClass('xcrm-hidden').empty();
        }
    }

    /* ── wiring ─────────────────────────────────────────────────────────── */

    showContactsWarning();

    // Range + pipeline state (URL-synced; `range` defaults to 30d, `pipeline`
    // carries the selected id). Fires once on init — that initial onChange is
    // the page's first load (the list job) — and on every change. The
    // pipeline select lives inside the wrapper too, so one state object
    // drives range and selection.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-pipelines-controls'),
        params: [
            {
                key: 'pipeline',
                label: 'فرایند فروش',
                type: 'select',
                'default': '',
                options: []
            }
        ],
        onChange: function (state) {
            load(state);
        }
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-pipelines-retry', function () {
        load(filtersApi.getState());
    });
});
