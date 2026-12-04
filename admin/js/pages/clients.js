jQuery(document).ready(function ($) {
    'use strict';

    var A = window.XCRMAdmin;

    // ── Task 16 (probe-gated shell) ─────────────────────────────────────────
    // EVERY clients route is demoted (docs/designs/probe-results.md:
    // clients/, clients/search/, clients/stats/, clients/{id}/ and
    // clients/{id}/timeline/ → 403 api_key / 401 jwt), so this page NEVER
    // fetches report data — there is deliberately no reports.load /
    // xcrm_run_report call anywhere in this file.
    //
    // Following the stats-abandoned integration-gate pattern, the loading
    // skeleton is dropped at boot (nothing will ever fill it) and
    // #xcrm-content stays hidden behind the server-rendered availability
    // banner (admin/views/crm/clients.php).

    function settleShell() {
        A.hideSkeletons(['#xcrm-skeleton-table']);
        $('#xcrm-content').addClass('xcrm-hidden');
    }

    /**
     * Retry = availability re-check ONLY (A.bindRetry on
     * #xcrm-clients-retry, the button under the banner). It re-reads the
     * server-rendered gate (#xcrm-clients-availability[data-availability]):
     * still `integration_missing` → toast naming the missing scope (banner
     * keeps showing the remedy); a future server render that reports access
     * → reload so the page is rebuilt from live state. No report request
     * either way.
     */
    function recheckAccess() {
        var gateEl = document.getElementById('xcrm-clients-availability');
        var state = gateEl ? gateEl.getAttribute('data-availability') : 'integration_missing';

        if (state !== 'integration_missing') {
            window.location.reload();
            return;
        }

        A.toast('info', 'دسترسی به مسیرهای clients/ هنوز برقرار نیست؛ دامنه clients را در سرور XCRM فعال کنید و دوباره بررسی کنید.');
    }

    settleShell();
    A.bindRetry('#xcrm-clients-retry', recheckAccess);
});
