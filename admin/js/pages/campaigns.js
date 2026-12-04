jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;

    // ── Task 18 (probe-gated shell) ─────────────────────────────────────────
    // EVERY campaigns route is demoted (docs/designs/probe-results.md:
    // campaigns/, campaigns/{id}/stats/ and campaigns/{id}/executions/ →
    // 403 api_key / 401 jwt), so this page NEVER fetches report data — no
    // report-loader call of any kind exists in this file, and no campaign
    // write action (launch/pause/delete) either: the page is READ-ONLY by
    // contract.
    //
    // Following the stats-abandoned integration-gate pattern, the loading
    // skeleton is dropped at boot (nothing will ever fill it) and
    // #xcrm-content stays hidden behind the server-rendered availability
    // banner (admin/views/crm/campaigns.php).

    function settleShell() {
        A.hideSkeletons(['#xcrm-skeleton-table']);
        $('#xcrm-content').addClass('xcrm-hidden');
    }

    /**
     * Retry = availability re-check ONLY (A.bindRetry on
     * #xcrm-campaigns-retry, the button under the banner, and on the
     * error-state retry). It re-reads the server-rendered gate
     * (#xcrm-campaigns-availability[data-availability]): still
     * `integration_missing` → toast naming the missing `campaigns` scope
     * (the banner keeps showing the remedy); a future server render that
     * reports access → reload so the page is rebuilt from live state.
     * No report request either way.
     */
    function recheckAccess() {
        var gateEl = document.getElementById('xcrm-campaigns-availability');
        var state = gateEl ? gateEl.getAttribute('data-availability') : 'integration_missing';

        if (state !== 'integration_missing') {
            window.location.reload();
            return;
        }

        A.toast('info', 'دسترسی به مسیرهای campaigns/ هنوز برقرار نیست؛ دامنه campaigns را در سرور XCRM فعال کنید و دوباره بررسی کنید.');
    }

    settleShell();
    A.bindRetry('#xcrm-campaigns-retry, #xcrm-campaigns-retry-error', recheckAccess);
});
