<?php
if (!defined('WPINC')) {
    die;
}

$counters = XCRM_Perf::get_counters();
$samples  = XCRM_Perf::get_samples();
$breaker  = XCRM_Perf::breaker_status();
$depth    = XCRM_Queue::depth();
$dead     = XCRM_Queue::recent_dead(10);
// Event outbox snapshot (counts/lock/metrics — no credentials, no payloads).
$outbox   = XCRM_Event_Queue_Worker::diagnostics_snapshot();

$req_total = (int) ($counters['requests'] ?? 0);
$ms_sum    = (int) ($counters['_ms_sum'] ?? 0);
$ms_count  = (int) ($counters['_ms_count'] ?? 0);
$avg_ms    = $ms_count > 0 ? round($ms_sum / $ms_count) : 0;
$max_ms    = (int) ($counters['max_ms'] ?? 0);
$hits      = (int) ($counters['cache_hit'] ?? 0);
$misses    = (int) ($counters['cache_miss'] ?? 0);
$hit_rate  = ($hits + $misses) > 0 ? round($hits / ($hits + $misses) * 100) : null;

// ── Page-JS payloads (admin/js/pages/diagnostics.js) ──────────────────────
// JSON printed through esc_attr into data-* attributes; JS renders the
// visualizations from them. Metric fields only — XCRM_Perf samples carry no
// PII, API keys or payloads (class contract) and this projection keeps it
// that way even if the transient ever grows extra keys.
$series_payload = [];   // breaker timeline: [{t, status}, …]
$log_payload    = [];   // request log:      [{t, cat, status, ms, src}, …]
$slow_agg       = [];
foreach ($samples as $s) {
    $t      = (int) ($s['t'] ?? 0);
    $cat    = (string) ($s['cat'] ?? '');
    $status = (string) ($s['status'] ?? '');
    $ms     = (int) ($s['ms'] ?? 0);
    $src    = (string) ($s['src'] ?? '');

    $series_payload[] = ['t' => $t, 'status' => $status];
    $log_payload[]    = ['t' => $t, 'cat' => $cat, 'status' => $status, 'ms' => $ms, 'src' => $src];

    if ($cat === '') {
        continue;
    }
    if (!isset($slow_agg[$cat])) {
        $slow_agg[$cat] = ['sum' => 0, 'n' => 0];
    }
    $slow_agg[$cat]['sum'] += $ms;
    $slow_agg[$cat]['n']++;
}

// Slowest endpoint categories by average duration — top 5, samples only.
$slowest_payload = [];
foreach ($slow_agg as $cat => $agg) {
    if ($agg['n'] > 0) {
        $slowest_payload[] = ['label' => $cat, 'value' => (int) round($agg['sum'] / $agg['n'])];
    }
}
usort($slowest_payload, function ($a, $b) {
    return $b['value'] <=> $a['value'];
});
$slowest_payload = array_slice($slowest_payload, 0, 5);

$cache_payload = [
    'hit'   => $hits,
    'miss'  => $misses,
    'stale' => (int) ($counters['cache_stale'] ?? 0),
];

xcrm_partial('app-shell', [
    'page_title'       => 'سلامت سیستم',
    'page_description' => 'متریک‌های عملکرد، وضعیت اتصال به XCRM و صف پس‌زمینه — بدون داده حساس',
    'active'           => 'xcrm-health',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'سلامت سیستم'],
    ],
    'page_actions'     => function () {
        ?>
        <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-retry-dead">
            بازگردانی موارد مرده
        </button>
        <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-btn--sm" id="xcrm-reset-metrics">
            پاک‌سازی متریک‌ها
        </button>
        <?php
    },
    'content'          => function () use ($counters, $breaker, $depth, $dead, $outbox, $req_total, $avg_ms, $max_ms, $hit_rate, $hits, $misses, $series_payload, $log_payload, $slowest_payload, $cache_payload) {
        ?>

        <!-- Circuit breaker + queue overview -->
        <div class="xcrm-kpi-grid">
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">وضعیت مدار (Circuit Breaker)</div>
                <div class="xcrm-kpi-value" style="font-size:16px">
                    <?php if ($breaker['state'] === 'open'): ?>
                        <span class="xcrm-badge xcrm-badge--danger">باز (قطع موقت ارسال)</span>
                    <?php elseif ($breaker['state'] === 'half_open'): ?>
                        <span class="xcrm-badge xcrm-badge--warning">نیمه‌باز</span>
                    <?php else: ?>
                        <span class="xcrm-badge xcrm-badge--success">بسته (عادی)</span>
                    <?php endif; ?>
                </div>
                <div class="xcrm-kpi-context">
                    خطاها: <?php echo (int) $breaker['fails']; ?>
                    <?php if (!empty($breaker['open_for'])): ?>
                        · تا <?php echo (int) ceil($breaker['open_for'] / 60); ?> دقیقه دیگر باز می‌ماند
                    <?php endif; ?>
                </div>
            </div>

            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">صف پس‌زمینه</div>
                <div class="xcrm-kpi-value" style="font-size:16px">
                    <span class="xcrm-badge xcrm-badge--primary"><?php echo (int) $depth['pending']; ?> در انتظار</span>
                    <?php if ($depth['processing'] > 0): ?>
                        <span class="xcrm-badge xcrm-badge--info"><?php echo (int) $depth['processing']; ?> در حال اجرا</span>
                    <?php endif; ?>
                </div>
                <div class="xcrm-kpi-context">
                    انجام‌شده: <?php echo (int) $depth['done']; ?> · مرده: <?php echo (int) $depth['dead']; ?>
                </div>
            </div>

            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">درخواست‌های خروجی</div>
                <div class="xcrm-kpi-value"><?php echo (int) $req_total; ?></div>
                <div class="xcrm-kpi-context">
                    میانگین: <?php echo (int) $avg_ms; ?>ms · حداکثر: <?php echo (int) $max_ms; ?>ms
                </div>
            </div>

            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">نرخ موفقیت کش</div>
                <div class="xcrm-kpi-value">
                    <?php echo $hit_rate === null ? '—' : (int) $hit_rate . '%'; ?>
                </div>
                <div class="xcrm-kpi-context">.hits: <?php echo (int) $hits; ?> · miss: <?php echo (int) $misses; ?></div>
            </div>
        </div>

        <!-- Event outbox (durable batched delivery) — snapshot rendered here,
             the event browser below is AJAX-driven (paginated, never the
             full history in PHP memory) by admin/js/pages/diagnostics.js -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">صف رویدادها (Event Outbox)</h2>
                    <p class="xcrm-data-section-description">تحویل دسته‌ای پایدار رویدادهای سمت سرور — بازه زمانی رویدادها به وقت UTC است</p>
                </div>
                <div class="xcrm-widget-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-outbox-recover">
                        آزادسازی قفل کهنه
                    </button>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div id="xcrm-outbox-panel" data-xcrm-outbox="<?php echo esc_attr(wp_json_encode($outbox)); ?>">
                    <div class="xcrm-kpi-grid">
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">در انتظار ارسال</div>
                            <div class="xcrm-kpi-value"><?php echo (int) $outbox['counts']['pending']; ?></div>
                            <div class="xcrm-kpi-context">
                                تلاش مجدد: <?php echo (int) $outbox['counts']['retrying']; ?>
                                · در حال اجرا: <?php echo (int) $outbox['counts']['processing']; ?>
                            </div>
                        </div>
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">تحویل‌شده</div>
                            <div class="xcrm-kpi-value"><?php echo (int) $outbox['counts']['delivered']; ?></div>
                            <div class="xcrm-kpi-context">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm-failed-events')); ?>">
                                    رویدادهای ناموفق: <?php echo (int) XCRM_Event_Outbox::failed_counts()['failed']; ?>
                                </a>
                            </div>
                        </div>
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">قدیمی‌ترین رویداد در صف</div>
                            <div class="xcrm-kpi-value">
                                <?php
                                if ($outbox['oldest_pending'] === null) {
                                    echo '—';
                                } elseif ($outbox['oldest_pending'] < 3600) {
                                    echo (int) ceil($outbox['oldest_pending'] / 60) . ' دقیقه';
                                } elseif ($outbox['oldest_pending'] < 86400) {
                                    echo (int) ceil($outbox['oldest_pending'] / 3600) . ' ساعت';
                                } else {
                                    echo (int) ceil($outbox['oldest_pending'] / 86400) . ' روز';
                                }
                                ?>
                            </div>
                            <div class="xcrm-kpi-context">
                                <?php if (!empty($outbox['auth_paused_until']) && $outbox['auth_paused_until'] > time()): ?>
                                    <span class="xcrm-badge xcrm-badge--warning">ارسال متوقف (خطای احراز هویت)</span>
                                <?php else: ?>
                                    قفل کارگر:
                                    <?php if (!empty($outbox['lock']['held'])): ?>
                                        <span class="xcrm-badge xcrm-badge--info">فعال</span>
                                    <?php else: ?>
                                        <span class="xcrm-badge xcrm-badge--success">آزاد</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">درخواست‌های دسته‌ای</div>
                            <div class="xcrm-kpi-value"><?php echo (int) ($outbox['metrics']['total_requests'] ?? 0); ?></div>
                            <div class="xcrm-kpi-context">
                                میانگین حجم دسته:
                                <?php echo isset($outbox['metrics']['avg_batch_size'])
                                    ? esc_html(number_format((float) $outbox['metrics']['avg_batch_size'], 1)) : '—'; ?>
                                · تلاش مجدد: <?php echo (int) ($outbox['metrics']['total_retries'] ?? 0); ?>
                            </div>
                        </div>
                    </div>

                    <!-- AJAX event browser: filters + pagination + inspect + retry -->
                    <div class="xf-flex xf-flex-wrap xf-gap-3 xf-items-center xf-mb-3" style="margin-top:16px">
                        <select id="xcrm-outbox-status" class="xcrm-filter-select" aria-label="فیلتر وضعیت">
                            <option value="">همه وضعیت‌ها</option>
                            <option value="pending">در انتظار</option>
                            <option value="retrying">تلاش مجدد</option>
                            <option value="processing">در حال اجرا</option>
                            <option value="delivered">تحویل‌شده</option>
                        </select>
                        <input type="search" id="xcrm-outbox-event-name" class="xcrm-input"
                               placeholder="نام رویداد (مثلا purchase)" aria-label="نام رویداد"
                               style="flex:0 1 200px">
                        <input type="search" id="xcrm-outbox-luid" class="xcrm-input"
                               placeholder="luid مشتری" aria-label="luid مشتری"
                               style="flex:0 1 180px">
                        <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm" id="xcrm-outbox-search">
                            جستجو
                        </button>
                        <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-outbox-retry-selected">
                            تلاش مجدد انتخاب‌شده‌ها
                        </button>
                        <span class="xcrm-muted" id="xcrm-outbox-count"></span>
                    </div>
                    <div id="xcrm-events-outbox"></div>
                </div>
            </div>
        </div>

        <!-- Performance visualizations — rendered by admin/js/pages/diagnostics.js
             from the data-* payloads embedded below (absent → muted, never 0) -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">نماهای عملکرد</h2>
                    <p class="xcrm-data-section-description">عمق صف، روند مدار، نرخ کش و کندترین نقاط خروجی — از آخرین پاک‌سازی</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-widget-grid">

                    <section class="xcrm-widget">
                        <div class="xcrm-widget-header">
                            <div class="xcrm-widget-heading">
                                <span class="xcrm-widget-title">صف پس‌زمینه</span>
                                <span class="xcrm-widget-desc">تعداد شغل‌ها به تفکیک وضعیت</span>
                            </div>
                        </div>
                        <div class="xcrm-widget-body">
                            <div id="xcrm-queue-viz" data-xcrm-depth="<?php echo esc_attr(wp_json_encode($depth)); ?>"></div>
                        </div>
                    </section>

                    <section class="xcrm-widget">
                        <div class="xcrm-widget-header">
                            <div class="xcrm-widget-heading">
                                <span class="xcrm-widget-title">روند مدار (Circuit Breaker)</span>
                                <span class="xcrm-widget-desc">وضعیت هر درخواست در نمونه‌های اخیر</span>
                            </div>
                        </div>
                        <div class="xcrm-widget-body">
                            <div id="xcrm-breaker-timeline" data-xcrm-series="<?php echo esc_attr(wp_json_encode($series_payload)); ?>"></div>
                            <p class="xcrm-muted" id="xcrm-breaker-timeline-caption" style="margin-top:8px"></p>
                        </div>
                    </section>

                    <section class="xcrm-widget">
                        <div class="xcrm-widget-header">
                            <div class="xcrm-widget-heading">
                                <span class="xcrm-widget-title">نرخ موفقیت کش</span>
                                <span class="xcrm-widget-desc">موفق، ناموفق و قدیمی/پشتیبان</span>
                            </div>
                        </div>
                        <div class="xcrm-widget-body">
                            <div id="xcrm-cache-donut" data-xcrm-cache="<?php echo esc_attr(wp_json_encode($cache_payload)); ?>"></div>
                        </div>
                    </section>

                    <section class="xcrm-widget">
                        <div class="xcrm-widget-header">
                            <div class="xcrm-widget-heading">
                                <span class="xcrm-widget-title">کندترین نقاط خروجی</span>
                                <span class="xcrm-widget-desc">میانگین مدت بر حسب میلی‌ثانیه — ۵ دسته نخست</span>
                            </div>
                        </div>
                        <div class="xcrm-widget-body">
                            <div id="xcrm-slowest-endpoints" data-xcrm-slowest="<?php echo esc_attr(wp_json_encode($slowest_payload)); ?>"></div>
                        </div>
                    </section>

                </div>
            </div>
        </div>

        <!-- Counters -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">شمارنده‌ها</h2>
                    <p class="xcrm-data-section-description">از آخرین پاک‌سازی — بدون اطلاعات حساس</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-table-wrapper">
                    <table class="xcrm-table">
                        <thead>
                            <tr><th scope="col">شاخص</th><th scope="col">مقدار</th></tr>
                        </thead>
                        <tbody>
                        <?php
                        $labels = [
                            'requests'              => 'کل درخواست‌های خروجی',
                            'requests_auth'         => 'احراز هویت',
                            'requests_stats'        => 'آمار داشبورد',
                            'requests_groups'       => 'فرایندهای فروش',
                            'requests_events'       => 'ارسال رویداد',
                            'requests_clients'      => 'ثبت مشتری',
                            'errors'                => 'خطاهای ارتباطی',
                            'breaker_opens'         => 'باز شدن مدار',
                            'breaker_recoveries'    => 'بازیابی مدار',
                            'cache_hit'             => 'کش (موفق)',
                            'cache_miss'            => 'کش (ناموفق)',
                            'cache_stale'           => 'کش (قدیمی/پشتیبان)',
                            'queue_pushed'          => 'شغل‌های ورودی',
                            'queue_done'            => 'شغل‌های موفق',
                            'queue_failed'          => 'تلاش مجدد',
                            'queue_dead'            => 'مرده (dead-letter)',
                            'queue_dropped'         => 'ریخته‌شده (سقف صف)',
                            'queue_retry'           => 'زمان‌بندی مجدد',
                            'queue_retried_dead'    => 'بازگردانی دستی',
                            'event_outbox_inserted' => 'رویداد ثبت‌شده (outbox)',
                            'event_outbox_shed'     => 'رویداد ریخته‌شده (سقف outbox)',
                            'event_outbox_rejected_no_identity' => 'ردشده (بدون هویت)',
                            'event_outbox_manual_retry' => 'بازگردانی دستی outbox',
                            'event_outbox_purged'   => 'حذف‌شده (انصراف حریم خصوصی)',
                            'events_dropped_no_luid'=> 'رویداد بدون LUID',
                            'identity_fresh'        => 'هویت (از کش)',
                            'max_ms'                => 'حداکثر مدت (ms)',
                        ];
                        foreach ($labels as $key => $label):
                            $value = $counters[$key] ?? 0;
                            if ((int) $value === 0 && $key !== 'requests' && $key !== 'max_ms') {
                                continue;
                            }
                            ?>
                            <tr>
                                <td class="xcrm-table-cell-primary"><?php echo esc_html($label); ?></td>
                                <td class="xcrm-table-cell-number"><?php echo esc_html((string) $value); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Recent requests — client-side explorer (filter + CSV export over the
             same samples payload; only metric fields, no sensitive data) -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">آخرین درخواست‌های خروجی</h2>
                    <p class="xcrm-data-section-description">حداکثر ۳۰ مورد اخیر — فقط دسته، وضعیت و مدت؛ جستجو و خروجی CSV در همین صفحه</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xf-flex xf-flex-wrap xf-gap-3 xf-items-center xf-mb-3">
                    <input type="search"
                           id="xcrm-request-log-filter"
                           class="xcrm-input"
                           placeholder="جستجو در زمان، دسته، وضعیت، مدت یا منبع…"
                           aria-label="جستجو در گزارش درخواست‌ها"
                           style="flex:1 1 240px; max-width:360px">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" id="xcrm-request-log-export">
                        خروجی CSV
                    </button>
                    <span class="xcrm-muted" id="xcrm-request-log-count"></span>
                </div>
                <div id="xcrm-request-log"
                     data-xcrm-samples="<?php echo esc_attr(wp_json_encode($log_payload)); ?>"></div>
            </div>
        </div>

        <!-- Dead letters -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">موارد مرده (Dead-letter)</h2>
                    <p class="xcrm-data-section-description">شغل‌هایی که بودجه تلاش‌شان تمام شده — با «بازگردانی موارد مرده» قابل بازیابی</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <?php if (empty($dead)): ?>
                    <p class="xcrm-muted">مورد مرده‌ای وجود ندارد ✓</p>
                <?php else: ?>
                    <div class="xcrm-table-wrapper">
                        <table class="xcrm-table">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">نوع</th>
                                    <th scope="col">تلاش‌ها</th>
                                    <th scope="col">خطا</th>
                                    <th scope="col">آخرین بروزرسانی</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dead as $job): ?>
                                <tr>
                                    <td class="xcrm-table-cell-number"><?php echo (int) $job['id']; ?></td>
                                    <td><span class="xcrm-badge xcrm-badge--neutral"><?php echo esc_html($job['job_type']); ?></span></td>
                                    <td class="xcrm-table-cell-number"><?php echo (int) $job['attempts']; ?></td>
                                    <td class="xcrm-table-cell-muted"><?php echo esc_html($job['last_error']); ?></td>
                                    <td class="xcrm-table-cell-muted"><?php echo esc_html($job['updated_at']); ?> UTC</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="xcrm-banner xcrm-banner--info">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <span>
                صف شغل‌ها هر ۵ دقیقه و صف رویدادها (outbox) هر ۱ دقیقه توسط WP-Cron تخلیه می‌شوند.
                برای سایت‌های کم‌ترافیک، یک cron سیستمی واقعی توصیه می‌شود:
                <code class="xcrm-ltr">* * * * * wp xcrm events-run --quiet</code>
                هر یک دقیقه.
            </span>
        </div>

        <?php
    },
]);
