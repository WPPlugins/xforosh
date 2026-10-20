<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_current_user = wp_get_current_user();
$xcrm_first_name = $xcrm_current_user->user_firstname ?: $xcrm_current_user->display_name;
$xcrm_last_name = $xcrm_current_user->user_lastname;
$xcrm_email = $xcrm_current_user->user_email;
?>

<div class="xcrm-wizard-overlay">
    <div class="xcrm-wizard-container">

        <!-- Header -->
        <div class="xcrm-wizard-header">
            <div class="xcrm-wizard-logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 20V10M12 20V4M6 20v-6"/>
                </svg>
            </div>
            <h1>راه‌اندازی XForosh</h1>
            <p>اطلاعات خود را تکمیل کنید تا شروع کنیم</p>
        </div>

        <!-- Step Indicators -->
        <div class="xcrm-wizard-steps-nav" id="xcrm-steps-nav">
            <div class="xcrm-step-dot active" data-dot="1">
                <div class="xcrm-step-dot-circle">۱</div>
                <div class="xcrm-step-dot-line"></div>
            </div>
            <div class="xcrm-step-dot" data-dot="2">
                <div class="xcrm-step-dot-circle">۲</div>
                <div class="xcrm-step-dot-line"></div>
            </div>
            <div class="xcrm-step-dot" data-dot="3">
                <div class="xcrm-step-dot-circle">۳</div>
                <div class="xcrm-step-dot-line"></div>
            </div>
            <div class="xcrm-step-dot" data-dot="4">
                <div class="xcrm-step-dot-circle">۴</div>
            </div>
        </div>

        <!-- Registration Form -->
        <form id="xcrm-wizard-form">

            <!-- Step 1: Name -->
            <div class="xcrm-wizard-step active" data-step="1">
                <h2>نام و نام خانوادگی</h2>
                <p class="xcrm-wizard-step-subtitle">نام خود را وارد کنید</p>
                <div class="xcrm-form-group">
                    <label for="first_name">نام</label>
                    <input type="text" id="first_name" name="first_name" value="<?php echo esc_attr($xcrm_first_name); ?>" placeholder="مثلاً علی" required>
                    <div class="xcrm-input-error">لطفاً نام را وارد کنید</div>
                </div>
                <div class="xcrm-form-group">
                    <label for="last_name">نام خانوادگی</label>
                    <input type="text" id="last_name" name="last_name" value="<?php echo esc_attr($xcrm_last_name); ?>" placeholder="مثلاً رضایی" required>
                    <div class="xcrm-input-error">لطفاً نام خانوادگی را وارد کنید</div>
                </div>
                <div class="xcrm-wizard-actions">
                    <a href="#" id="xcrm-show-login" class="xcrm-have-account-link">از قبل حساب دارید؟</a>
                    <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-next-step">مرحله بعد</button>
                </div>
            </div>

            <!-- Step 2: Contact -->
            <div class="xcrm-wizard-step" data-step="2">
                <h2>اطلاعات تماس</h2>
                <p class="xcrm-wizard-step-subtitle">ایمیل و شماره تماس خود را وارد کنید</p>
                <div class="xcrm-form-group">
                    <label for="email">ایمیل</label>
                    <input type="email" id="email" name="email" value="<?php echo esc_attr($xcrm_email); ?>" placeholder="email@example.com" required>
                    <div class="xcrm-input-error">لطفاً ایمیل معتبر وارد کنید</div>
                </div>
                <div class="xcrm-form-group">
                    <label for="phone">شماره تماس</label>
                    <input type="tel" id="phone" name="phone" placeholder="۰۹۱۲۱۲۳۴۵۶۷" required>
                    <div class="xcrm-input-error">لطفاً شماره تماس را وارد کنید</div>
                </div>
                <div class="xcrm-wizard-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-prev-step">مرحله قبل</button>
                    <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-next-step">مرحله بعد</button>
                </div>
            </div>

            <!-- Step 3: Password -->
            <div class="xcrm-wizard-step" data-step="3">
                <h2>رمز عبور</h2>
                <p class="xcrm-wizard-step-subtitle">یک رمز عبور قوی انتخاب کنید</p>
                <div class="xcrm-form-group">
                    <label for="password">رمز عبور</label>
                    <input type="password" id="password" name="password" placeholder="حداقل ۸ کاراکتر" required>
                    <div class="xcrm-input-error">رمز عبور باید حداقل ۸ کاراکتر باشد</div>
                </div>
                <div class="xcrm-form-group">
                    <label for="password_confirm">تکرار رمز عبور</label>
                    <input type="password" id="password_confirm" name="password_confirm" placeholder="رمز عبور را دوباره وارد کنید" required>
                    <div class="xcrm-input-error">رمز عبورها مطابقت ندارند</div>
                </div>
                <div class="xcrm-form-group" style="padding:var(--xcrm-space-4);background:var(--xcrm-primary-bg);border:1px solid #E9D5FF;border-radius:var(--xcrm-radius-md)">
                    <div style="display:flex;align-items:flex-start;gap:var(--xcrm-space-2)">
                        <input type="checkbox" id="xcrm-wizard-consent" style="width:18px;height:18px;accent-color:var(--xcrm-primary);margin-top:2px" required>
                        <label for="xcrm-wizard-consent" style="font-size:var(--xcrm-text-sm);font-weight:var(--xcrm-weight-medium);margin:0;cursor:pointer;line-height:1.6">
                            با جمع‌آوری و ارسال داده‌های رفتاری کاربران (مانند صفحات بازدید شده و سبد خرید) به سرور XForosh موافقم.
                            <a href="https://xcrmforosh.com/privacy-policy" target="_blank" style="color:var(--xcrm-primary)">سیاست حفظ حریم خصوصی</a>
                        </label>
                    </div>
                </div>
                <div class="xcrm-wizard-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-prev-step">مرحله قبل</button>
                    <button type="submit" class="xcrm-btn xcrm-btn--primary xcrm-submit-wizard">ارسال کد تایید</button>
                </div>
            </div>

            <!-- Step 4: OTP -->
            <div class="xcrm-wizard-step" data-step="4">
                <h2>تایید شماره تماس</h2>
                <p class="xcrm-otp-description">کد ۶ رقمی ارسال شده به شماره تماس خود را وارد کنید.</p>
                <div class="xcrm-form-group">
                    <label for="register_otp">کد تایید</label>
                    <input type="text" id="register_otp" name="otp_code" class="xcrm-otp-input" maxlength="6" placeholder="۱۲۳۴۵۶">
                    <div class="xcrm-input-error">کد تایید باید ۶ رقم باشد</div>
                </div>
                <div class="xcrm-wizard-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-resend-otp">ارسال مجدد کد</button>
                    <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-submit-otp">تایید و ثبت‌نام</button>
                </div>
            </div>

            <div class="xcrm-wizard-message" style="display:none;"></div>

            <!-- Progress Bar -->
            <div class="xcrm-wizard-progress-bar">
                <div class="xcrm-wizard-progress-track">
                    <div class="xcrm-wizard-progress-fill" id="xcrm-progress-fill" style="width: 25%"></div>
                </div>
            </div>
        </form>

        <!-- Login Form -->
        <form id="xcrm-login-form" style="display:none;">
            <div class="xcrm-login-header">
                <h2>ورود به حساب</h2>
                <p>شماره تماس و رمز عبور خود را وارد کنید</p>
            </div>

            <div class="xcrm-wizard-step active" data-step="login-1" style="display:block;padding:var(--xcrm-space-5) var(--xcrm-space-7)">
                <div class="xcrm-form-group">
                    <label for="login_phone">شماره تماس</label>
                    <input type="tel" id="login_phone" name="phone" placeholder="۰۹۱۲۱۲۳۴۵۶۷" required>
                </div>
                <div class="xcrm-form-group">
                    <label for="login_password">رمز عبور</label>
                    <input type="password" id="login_password" name="password" placeholder="رمز عبور" required>
                </div>
                <div class="xcrm-form-group" style="padding:var(--xcrm-space-4);background:var(--xcrm-primary-bg);border:1px solid #E9D5FF;border-radius:var(--xcrm-radius-md)">
                    <div style="display:flex;align-items:flex-start;gap:var(--xcrm-space-2)">
                        <input type="checkbox" id="xcrm-login-consent" style="width:18px;height:18px;accent-color:var(--xcrm-primary);margin-top:2px" required>
                        <label for="xcrm-login-consent" style="font-size:var(--xcrm-text-sm);font-weight:var(--xcrm-weight-medium);margin:0;cursor:pointer;line-height:1.6">
                            با جمع‌آوری و ارسال داده‌های رفتاری کاربران (مانند صفحات بازدید شده و سبد خرید) به سرور XForosh موافقم.
                            <a href="https://xcrmforosh.com/privacy-policy" target="_blank" style="color:var(--xcrm-primary)">سیاست حفظ حریم خصوصی</a>
                        </label>
                    </div>
                </div>
                <div class="xcrm-wizard-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-back-to-register">بازگشت</button>
                    <button type="submit" class="xcrm-btn xcrm-btn--primary xcrm-submit-login">ورود</button>
                </div>
            </div>

            <!-- 2FA -->
            <div class="xcrm-wizard-step" data-step="login-2" style="display:none;padding:var(--xcrm-space-5) var(--xcrm-space-7)">
                <h2>تایید دو مرحله‌ای</h2>
                <p class="xcrm-otp-description">کد ۶ رقمی ارسال شده را وارد کنید.</p>
                <div class="xcrm-form-group">
                    <label for="login_otp">کد تایید</label>
                    <input type="text" id="login_otp" name="otp_code" class="xcrm-otp-input" maxlength="6" placeholder="۱۲۳۴۵۶">
                </div>
                <div class="xcrm-wizard-actions">
                    <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-back-to-login">بازگشت</button>
                    <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-submit-login-otp">تایید</button>
                </div>
            </div>

            <div class="xcrm-wizard-message" style="display:none;"></div>
        </form>

        <!-- Loader -->
        <div id="xcrm-wizard-loader" style="display:none;">
            <div class="xcrm-loader-content">
                <div class="xcrm-spinner"></div>
                <p>در حال پردازش، ممکنه چند لحظه طول بکشد...</p>
            </div>
        </div>

    </div>
</div>
