<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_api_key           = get_option('xcrm_api_key', '');
$xcrm_is_connected      = !empty($xcrm_api_key);
$xcrm_company_id        = get_option('xcrm_company_id', '');
$xcrm_public_company_id = get_option('xcrm_public_company_id', '');
$xcrm_sync_user         = get_option('xcrm_sync_user', false);
$xcrm_sdk_installed     = get_option('xcrm_sdk_installed', false);
$xcrm_woocommerce_active = class_exists('WooCommerce');
$xcrm_is_demo           = (bool) get_option('xcrm_use_fake_data', false);

$xcrm_events_server = [
    'purchase'             => ['label' => 'خرید نهایی', 'icon' => '💰'],
    'order_paid'           => ['label' => 'پرداخت سفارش', 'icon' => '✅'],
    'order_status_changed' => ['label' => 'تغییر وضعیت سفارش', 'icon' => '🔄'],
    'order_cancelled'      => ['label' => 'لغو سفارش', 'icon' => '❌'],
    'order_refunded'       => ['label' => 'بازپرداخت سفارش', 'icon' => '↩️'],
    'add_to_cart_server'   => ['label' => 'افزودن به سبد (سرور)', 'icon' => '🛒'],
    'begin_checkout'       => ['label' => 'شروع پرداخت', 'icon' => '💳'],
    'checkout'             => ['label' => 'فرایند پرداخت', 'icon' => '📦'],
    'checkout_processed'   => ['label' => 'پردازش پرداخت', 'icon' => '⚙️'],
    'coupon_applied'       => ['label' => 'اعمال کوپن', 'icon' => '🎟️'],
    'coupon_removed'       => ['label' => 'حذف کوپن', 'icon' => '🗑️'],
    'login'                => ['label' => 'ورود کاربر', 'icon' => '🔑'],
    'signup'               => ['label' => 'ثبت‌نام کاربر', 'icon' => '👤'],
];

$xcrm_events_sdk = [
    'page_view'        => ['label' => 'مشاهده صفحه', 'icon' => '📄'],
    'product_view'     => ['label' => 'مشاهده محصول', 'icon' => '👁️'],
    'session_start'    => ['label' => 'شروع جلسه', 'icon' => '🟢'],
    'add_to_cart'      => ['label' => 'افزودن به سبد', 'icon' => '🛒'],
    'remove_from_cart' => ['label' => 'حذف از سبد', 'icon' => '🗑️'],
    'click'            => ['label' => 'کلیک', 'icon' => '🖱️'],
    'search'           => ['label' => 'جستجو', 'icon' => '🔍'],
    'form_submit'      => ['label' => 'ارسال فرم', 'icon' => '📝'],
    'download'         => ['label' => 'دانلود', 'icon' => '⬇️'],
    'share'            => ['label' => 'اشتراک‌گذاری', 'icon' => '📤'],
    'video_play'       => ['label' => 'پخش ویدیو', 'icon' => '▶️'],
    'error'            => ['label' => 'خطا', 'icon' => '⚠️'],
];

xcrm_partial('app-shell', [
    'page_title'       => 'تنظیمات',
    'page_description' => 'وضعیت اتصال، رویدادها و همگام‌سازی',
    'active'           => 'xcrm-settings',
    'breadcrumbs'      => [
        ['label' => 'XForosh', 'url' => admin_url('admin.php?page=xcrm')],
        ['label' => 'تنظیمات'],
    ],
    'content'          => function () use (
        $xcrm_is_connected,
        $xcrm_company_id,
        $xcrm_public_company_id,
        $xcrm_sync_user,
        $xcrm_sdk_installed,
        $xcrm_woocommerce_active,
        $xcrm_is_demo,
        $xcrm_events_server,
        $xcrm_events_sdk
    ) {
        ?>

        <!-- Connection Status -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">وضعیت اتصال</h2>
                    <p class="xcrm-data-section-description">اتصال افزونه به سرور XForosh</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <?php if ($xcrm_is_connected): ?>
                    <div class="xcrm-status-row">
                        <div class="xcrm-status-main">
                            <span class="xcrm-status-dot xcrm-status-dot--on" aria-hidden="true"></span>
                            <div>
                                <div class="xcrm-status-label">متصل است</div>
                                <div class="xcrm-status-meta">
                                    Company Private ID: <?php echo esc_html($xcrm_company_id); ?>
                                    <?php if ($xcrm_public_company_id): ?>
                                        · Company Public ID: <?php echo esc_html($xcrm_public_company_id); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <button type="button" id="xcrm-logout" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            قطع اتصال
                        </button>
                    </div>
                <?php else: ?>
                    <div class="xcrm-status-main">
                        <span class="xcrm-status-dot xcrm-status-dot--off" aria-hidden="true"></span>
                        <div>
                            <div class="xcrm-status-label">قطع اتصال</div>
                            <p class="xcrm-form-hint">افزونه به سرور XForosh متصل نیست. برای شروع از صفحه اصلی اقدام کنید.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="xcrm-settings-message" class="xcrm-hidden xcrm-message-slot"></div>

        <!-- Company profile & business category -->
        <div class="xcrm-data-section" id="xcrm-company-profile">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">پروفایل شرکت</h2>
                    <p class="xcrm-data-section-description">دسته‌بندی کسب‌وکار منبع تحلیل‌های صنعتی شماست (از سرور خوانده می‌شود)</p>
                </div>
                <button type="button" id="xcrm-change-category" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm" style="display:none">
                    تغییر دسته‌بندی
                </button>
            </div>
            <div class="xcrm-data-section-body">
                <div id="xcrm-company-profile-loading" class="xcrm-muted">در حال دریافت اطلاعات شرکت...</div>

                <div id="xcrm-company-profile-view" class="xcrm-hidden">
                    <div class="xcrm-kpi-grid" style="grid-template-columns:repeat(auto-fill,minmax(240px,1fr));margin-bottom:0">
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">نام شرکت</div>
                            <div class="xcrm-kpi-value" style="font-size:16px" id="xcrm-company-name">—</div>
                        </div>
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">دسته‌بندی کسب‌وکار</div>
                            <div class="xcrm-kpi-value" style="font-size:16px" id="xcrm-company-category">—</div>
                            <div class="xcrm-kpi-context" id="xcrm-company-category-desc"></div>
                        </div>
                        <div class="xcrm-kpi">
                            <div class="xcrm-kpi-label">شناسه شرکت</div>
                            <div class="xcrm-kpi-value xcrm-ltr" style="font-size:14px" id="xcrm-company-id"><?php echo esc_html($xcrm_company_id !== '' ? $xcrm_company_id : '—'); ?></div>
                            <div class="xcrm-kpi-context">Company Private ID</div>
                        </div>
                    </div>
                    <div id="xcrm-category-state-note" class="xcrm-hidden" style="margin-top:14px"></div>
                </div>

                <!-- Change flow (hidden until requested) -->
                <div id="xcrm-category-change" class="xcrm-hidden" style="margin-top:8px;padding-top:16px;border-top:1px solid var(--xcrm-border)">
                    <p class="xcrm-form-hint" style="margin-bottom:12px">
                        دسته‌بندی جدید را انتخاب کنید. تغییر دسته‌بندی داده‌های تاریخی را حذف نمی‌کند؛
                        ترتیب بخش‌های داشبورد و اصطلاحات ممکن است متناسب با حوزه جدید تغییر کند.
                    </p>
                    <?php xcrm_partial('category-picker', ['context' => 'settings']); ?>
                    <div id="xcrm-settings-cat-error" class="xcrm-hidden" style="margin-top:12px"></div>
                    <div class="xf-flex xf-gap-2" style="margin-top:16px">
                        <button type="button" id="xcrm-save-category" class="xcrm-btn xcrm-btn--primary" disabled>ذخیره دسته‌بندی جدید</button>
                        <button type="button" id="xcrm-cancel-category" class="xcrm-btn xcrm-btn--ghost">انصراف</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- SDK Status -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">وضعیت SDK</h2>
                    <p class="xcrm-data-section-description">بررسی نصب بودن SDK در سایت</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-status-row">
                    <div class="xcrm-status-main">
                        <span class="xcrm-status-dot <?php echo $xcrm_sdk_installed ? 'xcrm-status-dot--on' : 'xcrm-status-dot--off'; ?>" aria-hidden="true"></span>
                        <span class="xcrm-status-label"><?php echo $xcrm_sdk_installed ? 'نصب شده' : 'نصب نشده'; ?></span>
                    </div>
                    <div class="xf-flex xf-gap-2">
                        <?php if (!$xcrm_sdk_installed): ?>
                            <button type="button" id="xcrm-install-sdk" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">نصب SDK</button>
                        <?php endif; ?>
                        <button type="button" id="xcrm-recheck-sdk" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm">بازبینی</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Demo mode (presentation only; mirrors the dashboard toggle) -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">حالت نمایش</h2>
                    <p class="xcrm-data-section-description">داده واقعی یا نمونه برای آشنایی با امکانات</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <?php xcrm_partial('demo-toggle', ['is_demo' => $xcrm_is_demo]); ?>
                <div style="margin-bottom:0"></div>
            </div>
        </div>

        <!-- WooCommerce -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">WooCommerce</h2>
                    <p class="xcrm-data-section-description">وضعیت اتصال به WooCommerce</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div class="xcrm-status-main">
                    <span class="xcrm-status-dot <?php echo $xcrm_woocommerce_active ? 'xcrm-status-dot--on' : 'xcrm-status-dot--off'; ?>" aria-hidden="true"></span>
                    <span class="xcrm-status-label"><?php echo $xcrm_woocommerce_active ? 'شناسایی شده' : 'نصب نیست'; ?></span>
                </div>
            </div>
        </div>

        <!-- Events catalog -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">رویدادهای ارسالی به سرور</h2>
                    <p class="xcrm-data-section-description">افزونه و SDK چه رویدادهایی را به سرور XForosh ارسال می‌کنند</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <div style="margin-bottom:20px">
                    <div class="xcrm-attribution-label" style="margin-bottom:10px">رویدادهای سرور (plugin)</div>
                    <div class="xcrm-chip-row">
                        <?php foreach ($xcrm_events_server as $xcrm_name => $xcrm_info): ?>
                            <span class="xcrm-chip">
                                <span aria-hidden="true"><?php echo esc_html($xcrm_info['icon']); ?></span>
                                <span style="font-weight:600"><?php echo esc_html($xcrm_info['label']); ?></span>
                                <span class="xcrm-chip-name"><?php echo esc_html($xcrm_name); ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div style="margin-bottom:20px">
                    <div class="xcrm-attribution-label" style="margin-bottom:10px">رویدادهای SDK (مرورگر کاربر)</div>
                    <div class="xcrm-chip-row">
                        <?php foreach ($xcrm_events_sdk as $xcrm_name => $xcrm_info): ?>
                            <span class="xcrm-chip xcrm-chip--accent">
                                <span aria-hidden="true"><?php echo esc_html($xcrm_info['icon']); ?></span>
                                <span style="font-weight:600"><?php echo esc_html($xcrm_info['label']); ?></span>
                                <span class="xcrm-chip-name"><?php echo esc_html($xcrm_name); ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="xcrm-banner xcrm-banner--success" style="margin-bottom:0">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span>هیچ اطلاعات حساسی مانند شماره کارت بانکی، رمز عبور یا اطلاعات پرداخت ارسال نمی‌شود.</span>
                </div>
            </div>
        </div>

        <!-- User Sync (auto) -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">همگام‌سازی کاربران</h2>
                    <p class="xcrm-data-section-description">همگام‌سازی خودکار کاربران وردپرس با XForosh</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <form method="post" action="options.php">
                    <?php settings_fields('xcrm_settings'); ?>
                    <div class="xcrm-form-group">
                        <div class="xf-flex xf-items-center xf-gap-3">
                            <input type="hidden" name="xcrm_sync_user" value="0">
                            <input type="checkbox" id="xcrm-sync-checkbox" name="xcrm_sync_user" value="1"
                                   <?php checked($xcrm_sync_user, 1); ?> style="width:18px;height:18px;accent-color:var(--xcrm-primary)">
                            <label for="xcrm-sync-checkbox" style="margin:0;cursor:pointer">فعال‌سازی همگام‌سازی خودکار کاربران</label>
                        </div>
                        <p class="xcrm-form-hint">کاربران جدید به صورت خودکار با سرور XForosh همگام می‌شوند.</p>
                    </div>
                    <button type="submit" class="xcrm-btn xcrm-btn--primary">ذخیره تنظیمات</button>
                </form>
            </div>
        </div>

        <!-- Manual Sync -->
        <div class="xcrm-data-section">
            <div class="xcrm-data-section-header">
                <div>
                    <h2 class="xcrm-data-section-title">همگام‌سازی دستی</h2>
                    <p class="xcrm-data-section-description">ارسال کاربران همگام‌نشده به سرور</p>
                </div>
            </div>
            <div class="xcrm-data-section-body">
                <button type="button" id="xcrm-sync-users" class="xcrm-btn xcrm-btn--primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                    شروع همگام‌سازی
                </button>
                <div id="xcrm-sync-progress" class="xcrm-hidden" style="margin-top:20px">
                    <div class="xcrm-progress-head">
                        <span id="xcrm-sync-status" class="xcrm-progress-status"></span>
                        <span id="xcrm-sync-percent" class="xcrm-progress-percent"></span>
                    </div>
                    <div class="xcrm-conversion-bar-track" style="height:8px">
                        <div id="xcrm-sync-bar" class="xcrm-conversion-bar-fill" style="width:0%"></div>
                    </div>
                </div>
            </div>
        </div>

        <?php
    },
]);
