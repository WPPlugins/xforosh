<?php
if (!defined('WPINC')) {
    die;
}

/**
 * سلامت سیستم — کارت‌های صف (wp_xcrm_queue) + event_properties به‌صورت JSON کشویی.
 */

$jobs  = XCRM_Queue::list_jobs(100);
$depth = XCRM_Queue::depth();

$status_fa = [
    'pending'    => ['در انتظار', 'primary'],
    'processing' => ['در حال اجرا', 'info'],
    'done'       => ['انجام‌شده', 'success'],
    'dead'       => ['ناموفق', 'danger'],
];

xcrm_partial('app-shell', [
    'page_title'       => 'سلامت سیستم',
    'page_description' => 'ردیف‌های صف پس‌زمینه، وضعیت و خصوصیات رویداد',
    'active'           => 'xcrm-health',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'سلامت سیستم'],
    ],
    'page_actions'     => function () {
        ?>
        <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" onclick="location.reload()">
            بروزرسانی
        </button>
        <?php
    },
    'content'          => function () use ($jobs, $depth, $status_fa) {
        ?>

        <div class="xcrm-kpi-grid">
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">در انتظار</div>
                <div class="xcrm-kpi-value"><?php echo (int) $depth['pending']; ?></div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">در حال اجرا</div>
                <div class="xcrm-kpi-value"><?php echo (int) $depth['processing']; ?></div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">انجام‌شده</div>
                <div class="xcrm-kpi-value"><?php echo (int) $depth['done']; ?></div>
            </div>
            <div class="xcrm-kpi">
                <div class="xcrm-kpi-label">ناموفق</div>
                <div class="xcrm-kpi-value"><?php echo (int) $depth['dead']; ?></div>
            </div>
        </div>

        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">صف کارها</h2>
                    <p class="xcrm-data-section-description">
                        ۱۰۰ ردیف اخیر  جدول<code class="xcrm-ltr">wp_xcrm_queue</code> 
                    </p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <?php if (empty($jobs)): ?>
                    <p class="xcrm-muted">ردیفی در صف وجود ندارد.</p>
                <?php else: ?>
                    <div class="xcrm-job-list">
                        <?php foreach ($jobs as $job):
                            $badge = $status_fa[$job['status']] ?? [$job['status'], 'neutral'];
                            $props = !empty($job['event_properties']) ? $job['event_properties'] : null;
                            $is_dead = $job['status'] === 'dead';
                            ?>
                            <article class="xcrm-job-card<?php echo $is_dead ? ' xcrm-job-card--dead' : ''; ?>">
                                <div class="xcrm-job-card__head">
                                    <span class="xcrm-job-card__id">#<?php echo (int) $job['id']; ?></span>
                                    <span class="xcrm-badge xcrm-badge--neutral"><?php echo esc_html($job['job_type']); ?></span>
                                    <span class="xcrm-badge xcrm-badge--<?php echo esc_attr($badge[1]); ?>">
                                        <?php echo esc_html($badge[0]); ?>
                                    </span>
                                    <span class="xcrm-job-card__name">
                                        <?php echo esc_html($job['event_name'] !== '' ? $job['event_name'] : '—'); ?>
                                    </span>
                                </div>

                                <div class="xcrm-job-card__meta">
                                    <span>تلاش‌ها: <strong><?php echo (int) $job['attempts']; ?></strong></span>
                                    <span>به‌روزرسانی: <strong class="xcrm-ltr"><?php echo esc_html($job['updated_at']); ?></strong></span>
                                </div>

                                <?php if ($job['last_error'] !== ''): ?>
                                    <div class="xcrm-job-card__error">
                                        خطا: <?php echo esc_html($job['last_error']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($props !== null || $job['job_type'] === 'event'): ?>
                                    <div class="xcrm-job-props" data-job-props>
                                        <button type="button" class="xcrm-job-props__toggle" aria-expanded="false">
                                            خصوصیات رویداد (event_properties)
                                        </button>
                                        <div class="xcrm-job-props__panel">
                                            <?php if ($props === null || empty($props)): ?>
                                                <pre class="xcrm-json">{}</pre>
                                            <?php else:
                                                echo '<pre class="xcrm-json">' . esc_html(
                                                    wp_json_encode($props, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                                ) . '</pre>';
                                            endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <script>
        (function () {
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('.xcrm-job-props__toggle');
                if (!btn) return;
                var root = btn.closest('[data-job-props]');
                if (!root) return;
                var open = root.classList.toggle('is-open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        })();
        </script>

        <?php
    },
]);
