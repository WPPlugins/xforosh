<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Campaigns page (Task 18) — CRM campaign list, PROBE-GATED SHELL.
 *
 * Step 0 probe (docs/designs/probe-results.md): every campaigns route is
 * DEMOTED — campaigns/, campaigns/{id}/stats/ and campaigns/{id}/executions/
 * all returned 403 (api_key) / 401 (jwt) in every auth mode. Per the brief
 * this view therefore ships the PAGE SHELL ONLY:
 *
 *   - the shared availability-banner (state=integration_missing) naming the
 *     missing `campaigns` scope, rendered OUTSIDE #xcrm-content so it is
 *     visible immediately (A.showEmpty/showError only ever toggle the
 *     content block, so the gate must live above it);
 *   - inert structural markup below it — campaigns table shell (thead +
 *     EMPTY tbody) and the executions log container — with NO report/chart
 *     fetch of any kind;
 *   - admin/js/pages/campaigns.js binds ONLY the retry re-check
 *     (#xcrm-campaigns-retry) plus the skeleton settle; there is no
 *     reports.load / xcrm_run_report call anywhere in that script, and no
 *     xcrm_campaign_* write action (launch/pause) — this page is READ-ONLY
 *     by contract.
 *
 * The banner wrapper carries data-availability="integration_missing": it is
 * both the smoke-visible gate marker and the value campaigns.js re-reads on
 * retry (still missing → toast naming the scope; access restored
 * server-side → reload so the server re-renders the live page).
 *
 * When a future probe returns 2xx, flip this page to the normal pipeline
 * (filters.init → reports.load('campaigns' …) → defensive table + expand
 * row stats/executions) — the element ids below (#xcrm-campaigns-table,
 * #xcrm-campaign-executions) are the JS/smoke contract and stay stable.
 */

xcrm_partial('app-shell', [
    'page_title'       => 'کمپین‌ها',
    'page_description' => 'فهرست کمپین‌ها، آمار و لاگ اجراها',
    'active'           => 'xcrm-campaigns',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'کمپین‌ها'],
    ],
    'content'          => function () {
        xcrm_partial('cross-nav', ['current' => 'xcrm-campaigns']);
        ?>

        <!-- Availability gate — OUTSIDE #xcrm-content so it shows instantly.
             data-availability is re-read by campaigns.js on retry. -->
        <div id="xcrm-campaigns-availability" data-availability="integration_missing">
            <?php xcrm_partial('availability-banner', [
                'state'       => 'integration_missing',
                'title'       => 'دسترسی به این بخش وجود ندارد',
                'description' => 'دامنه دسترسی campaigns برای این حساب فعال نیست: مسیرهای campaigns/، campaigns/{id}/stats/ و campaigns/{id}/executions/ با پاسخ 403 رد می‌شوند. پس از فعال‌سازی این دامنه در سرور XCRM، «بررسی مجدد دسترسی» را بزنید.',
            ]); ?>
            <button type="button" id="xcrm-campaigns-retry" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm">
                بررسی مجدد دسترسی
            </button>
        </div>

        <!-- Filter scope: inert structural markup on the gated shell (no
             filters.init, no fetch). Kept OUTSIDE #xcrm-content so it never
             disappears with the hidden states. -->
        <?php xcrm_partial('filter-bar', ['id' => 'xcrm-campaigns', 'params' => []]); ?>

        <?php xcrm_partial('skeleton', ['table' => 4]); ?>

        <!-- Content: hidden initially; no fetch ever reveals it while the
             campaigns scope stays demoted (shell markup only, tbody empty). -->
        <div id="xcrm-content" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">فهرست کمپین‌ها</h2>
                        <p class="xcrm-data-section-description">ستون‌ها از فیلدهای موجود ساخته می‌شوند؛ فیلد غایب نمایش داده نمی‌شود. وضعیت هر کمپین با نشان از همان فیلد پاسخ نمایش داده می‌شود.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-wrapper">
                        <table id="xcrm-campaigns-table" class="xcrm-table">
                            <thead id="xcrm-campaigns-table-head">
                                <tr>
                                    <th scope="col">نام کمپین</th>
                                    <th scope="col">وضعیت</th>
                                    <th scope="col">زمان شروع</th>
                                    <th scope="col">آخرین اجرا</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-campaigns-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Executions log: expanded per campaign (campaigns/{id}/executions/).
                 Inert container — rows are appended only from fields the backend
                 actually returns, once the scope is reachable. -->
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">لاگ اجراها</h2>
                        <p class="xcrm-data-section-description">رویدادهای اجرای کمپین انتخاب‌شده؛ بخش‌های بدون داده نمایش داده نخواهند شد.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-campaign-executions"></div>
                </div>
            </div>
        </div>

        <!-- Empty state: only reachable if a fetch ever runs and returns no
             campaigns; inert while the page is gated. -->
        <div id="xcrm-empty-state" class="xcrm-hidden">
            <div class="xcrm-empty-state" role="status">
                <div class="xcrm-empty-state-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                </div>
                <h3 class="xcrm-empty-state-title">کمپینی وجود ندارد</h3>
                <p class="xcrm-empty-state-description">هنوز کمپینی ثبت نشده است؛ پس از فعال شدن دامنه دسترسی، فهرست کمپین‌ها در اینجا نمایش داده می‌شود.</p>
            </div>
        </div>

        <!-- Error state (retry re-runs the local re-check in campaigns.js) -->
        <?php xcrm_partial('error-state', ['retry_id' => 'xcrm-campaigns-retry-error']); ?>
        <?php
    },
]);
