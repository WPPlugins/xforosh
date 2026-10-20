<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_api_key = get_option('xcrm_api_key', '');
$xcrm_is_connected = !empty($xcrm_api_key);
$xcrm_company_id = get_option('xcrm_company_id', '');
$xcrm_public_company_id = get_option('xcrm_public_company_id', '');
$xcrm_sync_user = get_option('xcrm_sync_user', false);
$xcrm_sdk_installed = get_option('xcrm_sdk_installed', false);
$xcrm_woocommerce_active = class_exists('WooCommerce');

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
    'page_view'       => ['label' => 'مشاهده صفحه', 'icon' => '📄'],
    'product_view'    => ['label' => 'مشاهده محصول', 'icon' => '👁️'],
    'session_start'   => ['label' => 'شروع جلسه', 'icon' => '🟢'],
    'add_to_cart'     => ['label' => 'افزودن به سبد', 'icon' => '🛒'],
    'remove_from_cart' => ['label' => 'حذف از سبد', 'icon' => '🗑️'],
    'click'           => ['label' => 'کلیک', 'icon' => '🖱️'],
    'search'          => ['label' => 'جستجو', 'icon' => '🔍'],
    'form_submit'     => ['label' => 'ارسال فرم', 'icon' => '📝'],
    'download'        => ['label' => 'دانلود', 'icon' => '⬇️'],
    'share'           => ['label' => 'اشتراک‌گذاری', 'icon' => '📤'],
    'video_play'      => ['label' => 'پخش ویدیو', 'icon' => '▶️'],
    'error'           => ['label' => 'خطا', 'icon' => '⚠️'],
];
?>

<div class="xcrm-page">

    <div class="xcrm-page-header">
        <div class="xcrm-page-header-row">
            <div>
                <h1 class="xcrm-page-title">تنظیمات</h1>
                <p class="xcrm-page-subtitle">وضعیت اتصال، رویدادها و همگام‌سازی</p>
                <p class="xcrm-page-subtitle " style="font-size:12px;color:green " >افزونه به XForosh متصل می‌شود</p>
            </div>
        </div>
    </div>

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
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:var(--xcrm-space-4)">
                    <div style="display:flex;align-items:center;gap:var(--xcrm-space-3)">
                        <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-success);display:inline-block"></span>
                        <div>
                            <div style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-semibold);color:var(--xcrm-text)">Connected</div>
                            <div style="font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">
                                Company Private ID: <?php echo esc_html($xcrm_company_id); ?>
                                <?php if ($xcrm_public_company_id): ?>
                                    · Company Public ID: <?php echo esc_html($xcrm_public_company_id); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <button id="xcrm-logout" class="xcrm-btn xcrm-btn--sm" style="color:var(--xcrm-danger);border-color:var(--xcrm-danger-light)">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                        Disconnect
                    </button>
                </div>
            <?php else: ?>
                <div style="display:flex;align-items:center;gap:var(--xcrm-space-3)">
                    <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-text-placeholder);display:inline-block"></span>
                    <div>
                        <div style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-semibold);color:var(--xcrm-text)">Disconnected</div>
                        <div style="font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">افزونه به سرور XForosh متصل نیست. برای شروع از صفحه اصلی اقدام کنید.</div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div id="xcrm-settings-message" class="xcrm-hidden"></div>

    <!-- SDK Status -->
    <div class="xcrm-data-section">
        <div class="xcrm-data-section-header">
            <div>
                <h2 class="xcrm-data-section-title">وضعیت SDK</h2>
                <p class="xcrm-data-section-description">بررسی نصب بودن SDK در سایت</p>
            </div>
        </div>
        <div class="xcrm-data-section-body">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:var(--xcrm-space-3)">
                <div style="display:flex;align-items:center;gap:var(--xcrm-space-3)">
                    <?php if ($xcrm_sdk_installed): ?>
                        <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-success);display:inline-block"></span>
                        <span style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-medium)">نصب شده</span>
                    <?php else: ?>
                        <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-text-placeholder);display:inline-block"></span>
                        <span style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-medium)">نصب نشده</span>
                    <?php endif; ?>
                </div>
                <div style="display:flex;gap:var(--xcrm-space-2)">
                    <?php if (!$xcrm_sdk_installed): ?>
                        <button id="xcrm-install-sdk" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">نصب SDK</button>
                    <?php endif; ?>
                    <button id="xcrm-recheck-sdk" class="xcrm-btn xcrm-btn--secondary xcrm-btn--sm">بازبینی</button>
                </div>
            </div>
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
            <div style="display:flex;align-items:center;gap:var(--xcrm-space-3)">
                <?php if ($xcrm_woocommerce_active): ?>
                    <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-success);display:inline-block"></span>
                    <span style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-medium)">شناسایی شده</span>
                <?php else: ?>
                    <span style="width:10px;height:10px;border-radius:50%;background:var(--xcrm-text-placeholder);display:inline-block"></span>
                    <span style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-medium);color:var(--xcrm-text-muted)">نصب نیست</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Events Sent to Server -->
    <div class="xcrm-data-section">
        <div class="xcrm-data-section-header">
            <div>
                <h2 class="xcrm-data-section-title">رویدادهای ارسالی به سرور</h2>
                <p class="xcrm-data-section-description">افزونه و SDK چه رویدادهایی را به سرور XForosh ارسال می‌کنند</p>
            </div>
        </div>
        <div class="xcrm-data-section-body">

            <div style="margin-bottom:var(--xcrm-space-5)">
                <div style="font-size:var(--xcrm-text-sm);font-weight:var(--xcrm-weight-semibold);color:var(--xcrm-text);margin-bottom:var(--xcrm-space-3)">رویدادهای سرور (plugin)</div>
                <div style="display:flex;flex-wrap:wrap;gap:var(--xcrm-space-2)">
                    <?php foreach ($xcrm_events_server as $xcrm_name => $xcrm_info): ?>
                        <div style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:var(--xcrm-bg);border:1px solid var(--xcrm-border-light);border-radius:var(--xcrm-radius-full);font-size:var(--xcrm-text-sm)">
                            <span><?php echo esc_html($xcrm_info['icon']); ?></span>
                            <span style="font-weight:var(--xcrm-weight-medium)"><?php echo esc_html($xcrm_info['label']); ?></span>
                            <span style="font-size:var(--xcrm-text-xs);color:var(--xcrm-text-placeholder)"><?php echo esc_html($xcrm_name); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="margin-bottom:var(--xcrm-space-5)">
                <div style="font-size:var(--xcrm-text-sm);font-weight:var(--xcrm-weight-semibold);color:var(--xcrm-text);margin-bottom:var(--xcrm-space-3)">رویدادهای SDK (مرورگر کاربر)</div>
                <div style="display:flex;flex-wrap:wrap;gap:var(--xcrm-space-2)">
                    <?php foreach ($xcrm_events_sdk as $xcrm_name => $xcrm_info): ?>
                        <div style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;background:var(--xcrm-primary-bg);border:1px solid #E9D5FF;border-radius:var(--xcrm-radius-full);font-size:var(--xcrm-text-sm)">
                            <span><?php echo esc_html($xcrm_info['icon']); ?></span>
                            <span style="font-weight:var(--xcrm-weight-medium)"><?php echo esc_html($xcrm_info['label']); ?></span>
                            <span style="font-size:var(--xcrm-text-xs);color:var(--xcrm-text-placeholder)"><?php echo esc_html($xcrm_name); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="padding:var(--xcrm-space-4);background:var(--xcrm-success-bg);border:1px solid var(--xcrm-success-light);border-radius:var(--xcrm-radius-md);display:flex;align-items:center;gap:var(--xcrm-space-3)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--xcrm-success)" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <span style="font-size:var(--xcrm-text-sm);color:var(--xcrm-text-secondary)">هیچ اطلاعات حساسی مانند شماره کارت بانکی، رمز عبور یا اطلاعات پرداخت ارسال نمی‌شود.</span>
            </div>
        </div>
    </div>

    <!-- User Sync -->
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
                <div style="display:flex;align-items:center;gap:var(--xcrm-space-3);margin-bottom:var(--xcrm-space-5)">
                    <input type="checkbox" id="xcrm-sync-checkbox" name="xcrm_sync_user" value="1" <?php checked($xcrm_sync_user, 1); ?> style="width:18px;height:18px;accent-color:var(--xcrm-primary)">
                    <label for="xcrm-sync-checkbox" style="font-size:var(--xcrm-text-base);font-weight:var(--xcrm-weight-medium);margin:0;cursor:pointer">
                        فعال‌سازی همگام‌سازی خودکار کاربران
                    </label>
                </div>
                <p style="margin:0 0 var(--xcrm-space-5) 0;font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)">
                    کاربران جدید به صورت خودکار با سرور XForosh همگام می‌شوند.
                </p>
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
            <button id="xcrm-sync-users" class="xcrm-btn xcrm-btn--primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                شروع همگام‌سازی
            </button>
            <div id="xcrm-sync-progress" class="xcrm-hidden" style="margin-top:var(--xcrm-space-5)">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--xcrm-space-2)">
                    <span id="xcrm-sync-status" style="font-size:var(--xcrm-text-sm);color:var(--xcrm-text-muted)"></span>
                    <span id="xcrm-sync-percent" style="font-size:var(--xcrm-text-xs);color:var(--xcrm-primary);font-weight:600"></span>
                </div>
                <div class="xcrm-conversion-bar-track" style="height:8px">
                    <div id="xcrm-sync-bar" class="xcrm-conversion-bar-fill" style="width:0%"></div>
                </div>
            </div>
        </div>
    </div>

</div>
