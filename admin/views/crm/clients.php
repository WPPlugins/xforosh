<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Clients page (Task 16) — CRM directory: search + table + detail drawer.
 *
 * PROBE-GATED SHELL (task-16 Step 0): every clients route in
 * docs/designs/probe-results.md is DEMOTED — clients/, clients/search/,
 * clients/stats/, clients/{id}/ and clients/{id}/timeline/ all returned
 * 403 (api_key) / 401 (jwt) in every auth mode. Per the brief this view
 * therefore ships the PAGE SHELL ONLY:
 *
 *   - the shared availability-banner (state=integration_missing) naming
 *     the missing `clients` scope, rendered OUTSIDE #xcrm-content so it is
 *     visible immediately (A.showEmpty/showError only ever toggle the
 *     content block, so the gate must live above/beside it);
 *   - inert structural markup below it — search box, table shell (thead +
 *     EMPTY tbody), hidden detail drawer — with NO report/chart fetch;
 *   - admin/js/pages/clients.js binds ONLY the retry re-check
 *     (#xcrm-clients-retry) plus the skeleton settle; there is no
 *     reports.load / xcrm_run_report call anywhere in that script.
 *
 * The banner wrapper carries data-availability="integration_missing": it is
 * both the smoke-visible gate marker and the value clients.js re-reads on
 * retry (still missing → toast; access restored server-side → reload so the
 * server re-renders the live page).
 *
 * When a future probe returns 2xx, flip this page to the normal pipeline
 * (filters.init → reports.load('clients' …) → defensive table + drawer) —
 * the element ids below (#xcrm-clients-table, #xcrm-clients-search,
 * #xcrm-client-drawer) are the JS contract and stay stable.
 */

xcrm_partial('app-shell', [
    'page_title'       => 'مشتریان',
    'page_description' => 'دایرکتوری مشتریان با جست‌وجو و جزئیات',
    'active'           => 'xcrm-clients',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'مشتریان'],
    ],
    'content'          => function () {
        xcrm_partial('cross-nav', ['current' => 'xcrm-clients']);
        ?>

        <!-- Availability gate — OUTSIDE #xcrm-content so it shows instantly.
             data-availability is re-read by clients.js on retry. -->
        <div id="xcrm-clients-availability" data-availability="integration_missing">
            <?php xcrm_partial('availability-banner', [
                'state'       => 'integration_missing',
                'title'       => 'دسترسی به این بخش وجود ندارد',
                'description' => 'دامنه دسترسی clients برای این حساب فعال نیست: مسیرهای clients/، clients/search/، clients/stats/ و clients/{id}/ (به‌همراه clients/{id}/timeline/) با پاسخ 403 رد می‌شوند. پس از فعال‌سازی این دامنه در سرور XCRM، «بررسی مجدد دسترسی» را بزنید.',
            ]); ?>
            <button type="button" id="xcrm-clients-retry" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm">
                بررسی مجدد دسترسی
            </button>
        </div>

        <?php xcrm_partial('filter-bar', ['id' => 'xcrm-clients', 'params' => []]); ?>

        <?php xcrm_partial('skeleton', ['table' => 5]); ?>

        <!-- Content: hidden initially; no fetch ever reveals it while the
             clients scope stays demoted (shell markup only, tbody empty). -->
        <div id="xcrm-content" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">فهرست مشتریان</h2>
                        <p class="xcrm-data-section-description">جست‌وجو در دایرکتوری مشتریان؛ نتایج پس از فعال‌شدن دامنه دسترسی clients نمایش داده می‌شوند.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div class="xcrm-table-toolbar">
                        <label class="xcrm-filter-label" for="xcrm-clients-search">جست‌وجو</label>
                        <input type="search" id="xcrm-clients-search" class="xcrm-input"
                               placeholder="نام، ایمیل یا شماره تماس..."
                               autocomplete="off" aria-label="جست‌وجوی مشتری">
                    </div>
                    <div class="xcrm-table-wrapper">
                        <table id="xcrm-clients-table" class="xcrm-table">
                            <thead id="xcrm-clients-table-head">
                                <tr>
                                    <th scope="col">نام</th>
                                    <th scope="col">شماره تماس</th>
                                    <th scope="col">آخرین بازدید</th>
                                </tr>
                            </thead>
                            <tbody id="xcrm-clients-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detail drawer — its own xcrm-hidden (independent of the content
             block); rows would populate it once clients/{id}/ is reachable. -->
        <div id="xcrm-client-drawer" class="xcrm-hidden">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title">جزئیات مشتری</h2>
                        <p class="xcrm-data-section-description">با انتخاب یک سطر از فهرست، اطلاعات تماس و تایم‌لاین مشتری اینجا نمایش داده می‌شود؛ بخش‌های بدون داده نمایش داده نخواهند شد.</p>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <!-- Contacts (phones/emails) — filled only from present fields -->
                    <div id="xcrm-client-drawer-contact"></div>
                    <!-- Timeline — filled only when clients/{id}/timeline/ returns rows -->
                    <div id="xcrm-client-drawer-timeline" class="xcrm-timeline"></div>
                </div>
            </div>
        </div>
        <?php
    },
]);
