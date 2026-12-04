<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Failed Events (رویدادهای ناموفق) — admin view for the outbox failed store.
 *
 * Server renders only the KPI strip + shells; the table, filters, pagination
 * and inspect modal are AJAX-driven by admin/js/pages/failed-events.js
 * (xcrm_failed_events_list/inspect/retry/delete). Payloads never render
 * server-side — inspect fetches one row on demand (admin-only, nonce +
 * manage_options). LIGHT-ONLY, RTL, zero new CSS (existing token system).
 */

$fcounts        = XCRM_Event_Outbox::failed_counts();
$config_error   = get_option(XCRM_Event_Queue_Worker::CONFIG_ERROR_OPTION, null);
$has_cfg_error  = is_array($config_error) && !empty($config_error['code']);

xcrm_partial('app-shell', [
    'page_title'       => 'رویدادهای ناموفق',
    'page_description' => 'رویدادهایی که تحویل‌شان ناموفق بود — بازیابی شبانه ساعت ۰۳:۰۰ یا تلاش دستی',
    'active'           => 'xcrm-failed-events',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'رویدادهای ناموفق'],
    ],
    'content'          => function () use ($fcounts, $config_error, $has_cfg_error) {
        ?>

        <!-- Config-error banner (400/401/403/404 stop + alert) — hidden when
             no config-error option is stored; JS also refreshes it. -->
        <div id="xcrm-failed-banner"
             class="xcrm-banner xcrm-banner--error<?php echo $has_cfg_error ? '' : ' xcrm-hidden'; ?>"
             role="alert">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span>
                <?php if ($has_cfg_error): ?>
                    ارسال رویدادها متوقف شد (کد <?php echo (int) $config_error['code']; ?>):
                    <span class="xcrm-ltr"><?php echo esc_html((string) ($config_error['message'] ?? '')); ?></span>
                    — پس از رفع مشکل، ارسال به‌صورت خودکار از سر گرفته می‌شود.
                <?php endif; ?>
            </span>
        </div>

        <!-- KPI strip (server-rendered from failed_counts — no payloads) -->
        <div class="xcrm-kpi-grid" id="xcrm-failed-kpis">
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">کل رویدادهای ناموفق</div>
                <div class="xcrm-kpi-value"><?php echo (int) $fcounts['failed']; ?></div>
                <div class="xcrm-kpi-context">در صف بازیابی شبانه</div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">قابل بازیابی</div>
                <div class="xcrm-kpi-value"><?php echo (int) $fcounts['retryable']; ?></div>
                <div class="xcrm-kpi-context">خطاهای موقت (محدوده شبکه/سرویس)</div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">سقف بازیابی رسیده</div>
                <div class="xcrm-kpi-value"><?php echo (int) $fcounts['exhausted']; ?></div>
                <div class="xcrm-kpi-context">نیازمند بررسی دستی</div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">قدیمی‌ترین مورد</div>
                <div class="xcrm-kpi-value">
                    <?php
                    if ($fcounts['oldest_failed_age'] === null) {
                        echo '—';
                    } elseif ($fcounts['oldest_failed_age'] < 3600) {
                        echo (int) ceil($fcounts['oldest_failed_age'] / 60) . ' دقیقه';
                    } elseif ($fcounts['oldest_failed_age'] < 86400) {
                        echo (int) ceil($fcounts['oldest_failed_age'] / 3600) . ' ساعت';
                    } else {
                        echo (int) ceil($fcounts['oldest_failed_age'] / 86400) . ' روز';
                    }
                    ?>
                </div>
                <div class="xcrm-kpi-context">از زمان ثبت نخستین خطا (UTC)</div>
            </div>
        </div>

        <!-- Failed event browser — AJAX-driven (paginated) -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">فهرست رویدادهای ناموفق</h2>
                    <p class="xcrm-data-section-description">
                        بازیابی خودکار هر شب ساعت ۰۳:۰۰ به وقت سایت — تلاش مجدد دستی بلافاصله اجرا می‌شود
                    </p>
                </div>
                <div class="xcrm-widget-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-failed-refresh">
                        به‌روزرسانی
                    </button>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <!-- Filters: event-name select (options filled by JS from rows) + retryable select -->
                <div class="xf-flex xf-flex-wrap xf-gap-3 xf-items-center xf-mb-3" id="xcrm-failed-filters">
                    <select id="xcrm-failed-filter-event" class="xcrm-filter-select" aria-label="فیلتر نام رویداد">
                        <option value="">همه رویدادها</option>
                    </select>
                    <select id="xcrm-failed-filter-retryable" class="xcrm-filter-select" aria-label="فیلتر قابل بازیابی">
                        <option value="">همه موارد</option>
                        <option value="1">قابل بازیابی</option>
                        <option value="0">غیرقابل بازیابی</option>
                    </select>
                    <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm" id="xcrm-failed-search">
                        جستجو
                    </button>
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-failed-retry-selected">
                        تلاش مجدد انتخاب‌شده‌ها
                    </button>
                    <button type="button" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm" id="xcrm-failed-delete-selected">
                        حذف انتخاب‌شده‌ها
                    </button>
                    <span class="xcrm-muted" id="xcrm-failed-count"></span>
                </div>

                <div class="xcrm-table-wrapper">
                    <table class="xcrm-table" id="xcrm-failed-table">
                        <thead>
                            <tr>
                                <th scope="col"><input type="checkbox" id="xcrm-failed-check-all" aria-label="انتخاب همه"></th>
                                <th scope="col">#</th>
                                <th scope="col">رویداد</th>
                                <th scope="col">دلیل</th>
                                <th scope="col">قابل بازیابی</th>
                                <th scope="col">چرخه‌های بازیابی</th>
                                <th scope="col">کد HTTP</th>
                                <th scope="col">خطا</th>
                                <th scope="col">زمان خطا (UTC)</th>
                                <th scope="col">عملیات</th>
                            </tr>
                        </thead>
                        <tbody id="xcrm-failed-tbody"></tbody>
                    </table>
                </div>

                <p class="xcrm-muted xcrm-hidden" id="xcrm-failed-empty">مورد ناموفقی وجود ندارد ✓</p>

                <div id="xcrm-failed-pagination" class="xf-flex xf-flex-wrap xf-gap-2 xf-items-center"></div>
            </div>
        </div>

        <!-- Inspect panel (payload fetched on demand, never server-rendered) -->
        <div class="xcrm-hidden" id="xcrm-failed-inspect" role="region"
             aria-labelledby="xcrm-failed-inspect-title">
            <div class="xcrm-data-section">
                <div class="xcrm-data-section-header">
                    <div>
                        <h2 class="xcrm-data-section-title" id="xcrm-failed-inspect-title">جزئیات رویداد ناموفق</h2>
                        <p class="xcrm-data-section-description">بار کامل رویداد (payload) و آخرین خطای ثبت‌شده</p>
                    </div>
                    <div class="xcrm-widget-actions">
                        <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" id="xcrm-failed-inspect-close">
                            بستن
                        </button>
                    </div>
                </div>
                <div class="xcrm-data-section-body">
                    <div id="xcrm-failed-inspect-meta" class="xcrm-kpi-grid"></div>
                    <pre class="xcrm-ltr" id="xcrm-failed-inspect-payload"
                         style="white-space:pre-wrap;word-break:break-all;max-height:340px;overflow:auto"></pre>
                </div>
            </div>
        </div>

        <?php
    },
]);
