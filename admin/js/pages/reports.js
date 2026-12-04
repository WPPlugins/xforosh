jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;
    var nonce = xcrmPage.statsNonce;
    var loading = false; // single in-flight request per screen (stats-revenue.js pattern)
    var pending = null;  // latest [reportId, state] queued while a request is in flight
    var lastCols = [];   // preview columns of the rendered rows
    var lastRows = [];   // raw row objects — the CSV export uses THESE rows
    var lastReport = ''; // report id the rendered rows belong to (CSV name)
    var $picker = $('#xcrm-report-picker');

    /**
     * Envelope capture: A.reports.load() flattens the response — it rejects
     * with a message string for BOTH a server-side request error
     * (wp_send_json_error: nonce/capability/params) and an unavailable
     * route (state=unavailable), so the fail handler alone cannot tell the
     * two apart. jQuery fires the global ajaxSuccess BEFORE the loader's
     * .then callbacks run (jquery.js done(): deferred.resolveWith schedules
     * .then through setTimeout, the global event triggers synchronously
     * right after), so the raw envelope is always set by the time .fail()
     * executes for the SAME call.
     */
    var lastEnvelope = null;
    $(document).ajaxSuccess(function (event, xhr, settings, data) {
        if (isReportCall(settings)) lastEnvelope = data;
    });

    function isReportCall(settings) {
        var data = settings && settings.data;
        if (typeof data === 'string') return data.indexOf('action=xcrm_run_report') !== -1;
        return !!(data && data.action === 'xcrm_run_report');
    }

    function currentReport() {
        return String($picker.val() || '');
    }

    /** Backend route of a report id (server-rendered data-route) — used by
     *  the unavailable warning insight to name the route. */
    function routeFor(reportId) {
        var route = '';
        $picker.find('option').each(function () {
            if (String($(this).val()) === String(reportId)) {
                route = String($(this).attr('data-route') || '');
                return false;
            }
        });
        return route || String(reportId || '');
    }

    /**
     * Only the keys XCRM_Analytics_API whitelists for EVERY report may be
     * sent ({range, from, to} — universal_params()): validate_params()
     * fails closed on anything else, and `compare` is page state, never a
     * transport param.
     */
    function rangeParams(state) {
        var params = {};
        if (!state) return params;
        if (state.range) params.range = String(state.range);
        if (state.from) params.from = String(state.from);
        if (state.to) params.to = String(state.to);
        return params;
    }

    function load(reportId, state) {
        if (!reportId) return;
        if (loading) {
            pending = [reportId, state]; // latest request wins after the current one
            return;
        }
        loading = true;
        lastEnvelope = null; // never classify a failure with a previous call's envelope
        A.reports.load(reportId, rangeParams(state))
            .done(function (payload) {
                render(payload, reportId);
            })
            .fail(function (message) {
                onFailure(message || 'خطا در دریافت گزارش', reportId);
            })
            .always(function () {
                loading = false;
                if (pending) {
                    var next = pending;
                    pending = null;
                    load(next[0], next[1]);
                }
            });
    }

    /**
     * Failure split — three distinguishable states, read exactly as the
     * captured envelope spells them (brief: Error → A.showError(message);
     * state=unavailable → A.insight('warning', …) naming the route):
     *
     *   success === false             → the server rejected the REQUEST
     *                                   (nonce/capability/params) → showError
     *                                   with retry;
     *   envelope + state=unavailable → the ROUTE is down → non-blocking
     *                                   warning insight naming the route;
     *   lastEnvelope === null         → jqXHR-level failure (network down,
     *                                   admin-ajax HTTP 500, JSON
     *                                   parsererror): the TRANSPORT died —
     *                                   the route may be perfectly fine, so
     *                                   it is a hard error with retry and
     *                                   never the "report unavailable"
     *                                   warning.
     *
     * Every failure resets the preview (resetPreview()): a stale report must
     * never stay visible or exportable under the next report's selection —
     * a CSV may not claim a report its rows do not belong to.
     */
    function onFailure(message, reportId) {
        A.hideSkeletons();
        if (lastEnvelope && lastEnvelope.success === false) {
            // Server rejected the REQUEST itself (nonce/capability/params) —
            // a hard error with retry, per spec.
            hideInsight();
            resetPreview();
            A.showError(message);
            return;
        }
        if (lastEnvelope && lastEnvelope.data && lastEnvelope.data.state === 'unavailable') {
            // state=unavailable: non-blocking warning insight naming the
            // backend route; the preview is wiped first so only the warning
            // (never a previous report's rows) remains on the page.
            $('#xcrm-reports-insight')
                .html(A.insight('warning', 'گزارش در دسترس نیست', message + ' — مسیر: ' + routeFor(reportId)))
                .removeClass('xcrm-hidden');
            resetPreview();
            A.showContent(); // leave the error/empty state — body is clean now
            return;
        }
        // No envelope (transport/parse failure) or an unexpected envelope
        // shape → hard error with retry, never the unavailable warning.
        hideInsight();
        resetPreview();
        A.showError(message);
    }

    /** Wipe the preview on any failed load: table head/body, the column
     *  set, the raw-row CSV buffer and the report id they belong to. */
    function resetPreview() {
        lastRows = [];
        lastCols = [];
        lastReport = '';
        $('#xcrm-reports-table-head, #xcrm-reports-table-body').empty();
        setExport(false);
    }

    function render(payload, reportId) {
        A.hideSkeletons();
        hideInsight();
        var rows = extractRows(payload);
        lastRows = rows;
        lastCols = unionColumns(rows);
        lastReport = rows.length ? String(reportId || '') : '';
        renderTable(lastCols, rows);
        if (!rows.length) {
            setExport(false);
            A.showEmpty();
            return;
        }
        setExport(true);
        A.showContent();
    }

    function isRow(value) {
        return !!value && typeof value === 'object' && !Array.isArray(value);
    }

    /**
     * Report payloads are heterogeneous: sometimes a bare array of row
     * objects (segments, saved lists), usually an object whose first
     * array-of-objects key holds the table (funnels.steps, cohorts.cohorts,
     * retention.periods, pipeline_*.buckets…). Nested scalars/metadata are
     * never turned into fake rows — no matching array means "no tabular
     * data" (empty state), never zeros.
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

    /** Column set = union of keys present in the first N rows (spec). */
    function unionColumns(rows) {
        var cols = [];
        var limit = Math.min(rows.length, 20);
        for (var i = 0; i < limit; i++) {
            Object.keys(rows[i]).forEach(function (key) {
                if (cols.indexOf(key) === -1) cols.push(key);
            });
        }
        return cols;
    }

    function isScalar(value) {
        return value === null || typeof value !== 'object';
    }

    function joinList(value) {
        if (!Array.isArray(value)) return '';
        var parts = value.filter(isScalar).map(function (item) {
            return item === null || item === undefined ? '' : String(item);
        }).filter(function (item) { return item !== ''; });
        return parts.join('، ');
    }

    /** Preview cell text: scalars as-is (numbers thousand-separated),
     *  flat scalar arrays joined, nested objects → '—' (never JSON-spam,
     *  never a fabricated 0). Everything HTML-escaped. */
    function displayValue(value) {
        if (value === null || value === undefined || value === '') return '—';
        if (typeof value === 'number') return A.esc(A.formatNumber(value));
        if (typeof value === 'object') {
            if (Array.isArray(value)) {
                var joined = joinList(value);
                return joined ? A.esc(joined) : '—';
            }
            return '—';
        }
        return A.esc(String(value));
    }

    function renderTable(cols, rows) {
        var head = '';
        if (cols.length) {
            head += '<tr>';
            cols.forEach(function (col) {
                head += '<th scope="col">' + A.esc(col) + '</th>';
            });
            head += '</tr>';
        }
        $('#xcrm-reports-table-head').html(head);

        var body = '';
        rows.forEach(function (row) {
            body += '<tr>';
            cols.forEach(function (col) {
                var value = row[col];
                var missing = value === null || value === undefined || value === '';
                body += '<td' + (typeof value === 'number' ? ' class="xcrm-table-cell-number"' : '') + '>';
                body += missing ? '—' : displayValue(value);
                body += '</td>';
            });
            body += '</tr>';
        });
        $('#xcrm-reports-table-body').html(body);
    }

    function csvValue(value) {
        if (value === null || value === undefined) return '';
        if (typeof value === 'object') return Array.isArray(value) ? joinList(value) : '';
        return value;
    }

    function hideInsight() {
        $('#xcrm-reports-insight').addClass('xcrm-hidden').empty();
    }

    function setExport(enabled) {
        $('#xcrm-reports-export').prop('disabled', !enabled);
    }

    /* ── Wiring ──────────────────────────────────────────────────── */

    // Range/compare state (URL-synced); fires once on init — that initial
    // onChange is the page's first load — and again on every range change.
    var filtersApi = A.filters.init({
        $bar: $('#xcrm-reports-filter-bar'),
        params: [],
        onChange: function (state) {
            load(currentReport(), state);
        }
    });

    $picker.on('change', function () {
        load(currentReport(), filtersApi.getState());
    });

    // Export = client-side CSV of the ALREADY-loaded preview rows; it never
    // triggers reports.load('export') (no second request, task-3 ruling).
    // The filename comes from lastReport — the id the rendered rows were
    // fetched for — never from the picker, so a CSV can never claim a
    // different report than its contents (mid-switch window included).
    $('#xcrm-reports-export').on('click', function () {
        if (!lastRows.length || !lastCols.length || !lastReport) return;
        var name = 'xcrm-' + lastReport + '-' + new Date().toISOString().slice(0, 10);
        var rows = lastRows.map(function (row) {
            return lastCols.map(function (col) { return csvValue(row[col]); });
        });
        A.exportCSV(name, lastCols.slice(), rows);
    });

    A.bindDemoToggle(nonce);
    A.bindRetry('#xcrm-reports-retry', function () {
        load(currentReport(), filtersApi.getState());
    });
});
