<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_current_user = wp_get_current_user();
$xcrm_first_name    = $xcrm_current_user->user_firstname ?: $xcrm_current_user->display_name;
$xcrm_last_name     = $xcrm_current_user->user_lastname;
$xcrm_email         = $xcrm_current_user->user_email;

xcrm_partial('app-shell', [
    'show_chrome' => false,
    'content'     => function () use ($xcrm_first_name, $xcrm_last_name, $xcrm_email) {
        $xcrm_otp_digits = ['اول', 'دوم', 'سوم', 'چهارم', 'پنجم', 'ششم'];
        ?>

        <div class="xcrm-wizard-overlay" role="dialog" aria-modal="true" aria-labelledby="xcrm-wizard-title">
            <div class="xcrm-wizard-container">

                <!-- Header -->
                <div class="xcrm-wizard-header">
                    <div class="xcrm-wizard-logo" aria-hidden="true">
                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                    </div>
                    <h1 id="xcrm-wizard-title">راه‌اندازی XForosh</h1>
                    <p>اطلاعات خود را تکمیل کنید تا شروع کنیم</p>
                </div>

                <!-- Step Indicators -->
                <div class="xcrm-wizard-steps-nav" id="xcrm-steps-nav" role="list" aria-label="مراحل راه‌اندازی">
                    <div class="xcrm-step-dot active" data-dot="1" role="listitem" aria-label="گام ۱ — در حال حاضر">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۱</div>
                        <div class="xcrm-step-dot-line" aria-hidden="true"></div>
                    </div>
                    <div class="xcrm-step-dot" data-dot="2" role="listitem" aria-label="گام ۲">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۲</div>
                        <div class="xcrm-step-dot-line" aria-hidden="true"></div>
                    </div>
                    <div class="xcrm-step-dot" data-dot="3" role="listitem" aria-label="گام ۳">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۳</div>
                        <div class="xcrm-step-dot-line" aria-hidden="true"></div>
                    </div>
                    <div class="xcrm-step-dot" data-dot="4" role="listitem" aria-label="گام ۴">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۴</div>
                        <div class="xcrm-step-dot-line" aria-hidden="true"></div>
                    </div>
                    <div class="xcrm-step-dot" data-dot="5" role="listitem" aria-label="گام ۵">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۵</div>
                        <div class="xcrm-step-dot-line" aria-hidden="true"></div>
                    </div>
                    <div class="xcrm-step-dot" data-dot="6" role="listitem" aria-label="گام ۶">
                        <div class="xcrm-step-dot-circle" aria-hidden="true">۶</div>
                    </div>
                </div>
                <p class="xcrm-step-counter" id="xcrm-step-counter">گام ۱ از ۶</p>

                <!-- Registration Form -->
                <form id="xcrm-wizard-form" novalidate>

                    <!-- Step 1: Name -->
                    <div class="xcrm-wizard-step active" data-step="1">
                        <h2 tabindex="-1">نام و نام خانوادگی</h2>
                        <p class="xcrm-wizard-step-subtitle">نام خود را وارد کنید</p>
                        <div class="xcrm-form-group">
                            <label for="first_name">نام <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <input type="text" id="first_name" name="first_name" class="xcrm-input"
                                   value="<?php echo esc_attr($xcrm_first_name); ?>" placeholder="مثلاً علی"
                                   autocomplete="given-name" required>
                            <div class="xcrm-input-error" id="first_name-error" role="alert">لطفاً نام را وارد کنید</div>
                        </div>
                        <div class="xcrm-form-group">
                            <label for="last_name">نام خانوادگی <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <input type="text" id="last_name" name="last_name" class="xcrm-input"
                                   value="<?php echo esc_attr($xcrm_last_name); ?>" placeholder="مثلاً رضایی"
                                   autocomplete="family-name" required>
                            <div class="xcrm-input-error" id="last_name-error" role="alert">لطفاً نام خانوادگی را وارد کنید</div>
                        </div>
                        <div class="xcrm-wizard-actions xcrm-wizard-actions--single">
                            <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-next-step">مرحله بعد</button>
                        </div>
                    </div>

                    <!-- Step 2: Contact -->
                    <div class="xcrm-wizard-step" data-step="2">
                        <h2 tabindex="-1">اطلاعات تماس</h2>
                        <p class="xcrm-wizard-step-subtitle">ایمیل و شماره تماس خود را وارد کنید</p>
                        <div class="xcrm-form-group">
                            <label for="email">ایمیل <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <input type="email" id="email" name="email" class="xcrm-input xcrm-ltr"
                                   value="<?php echo esc_attr($xcrm_email); ?>" placeholder="email@example.com"
                                   autocomplete="email" inputmode="email" required
                                   aria-describedby="email-hint">
                            <p class="xcrm-form-hint" id="email-hint">برای اطلاع‌رسانی و بازیابی حساب استفاده می‌شود</p>
                            <div class="xcrm-input-error" id="email-error" role="alert">لطفاً ایمیل معتبر وارد کنید</div>
                        </div>
                        <div class="xcrm-form-group">
                            <label for="phone">شماره تماس <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <input type="tel" id="phone" name="phone" class="xcrm-input xcrm-ltr"
                                   placeholder="09121234567" autocomplete="tel" inputmode="tel" required
                                   aria-describedby="phone-hint">
                            <p class="xcrm-form-hint" id="phone-hint">کد تایید به همین شماره ارسال می‌شود</p>
                            <div class="xcrm-input-error" id="phone-error" role="alert">لطفاً شماره تماس را وارد کنید</div>
                        </div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-prev-step">مرحله قبل</button>
                            <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-next-step">مرحله بعد</button>
                        </div>
                    </div>

                    <!-- Step 3: Password -->
                    <div class="xcrm-wizard-step" data-step="3">
                        <h2 tabindex="-1">رمز عبور</h2>
                        <p class="xcrm-wizard-step-subtitle">یک رمز عبور قوی انتخاب کنید</p>
                        <div class="xcrm-form-group">
                            <label for="password">رمز عبور <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <div class="xcrm-input-wrap">
                                <input type="password" id="password" name="password" class="xcrm-input"
                                       placeholder="حداقل ۸ کاراکتر" autocomplete="new-password" required>
                                <button type="button" class="xcrm-pw-toggle" data-pw-toggle="password"
                                        aria-label="نمایش رمز عبور" aria-pressed="false">
                                    <svg class="xcrm-pw-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="xcrm-pw-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                            <div class="xcrm-input-error" id="password-error" role="alert">رمز عبور باید حداقل ۸ کاراکتر باشد</div>
                            <ul class="xcrm-pw-rules">
                                <li class="xcrm-pw-rule" data-rule="length">حداقل ۸ کاراکتر باشد</li>
                                <li class="xcrm-pw-rule" data-rule="match">رمز عبور و تکرار آن یکسان باشند</li>
                            </ul>
                        </div>
                        <div class="xcrm-form-group">
                            <label for="password_confirm">تکرار رمز عبور <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <div class="xcrm-input-wrap">
                                <input type="password" id="password_confirm" name="password_confirm" class="xcrm-input"
                                       placeholder="رمز عبور را دوباره وارد کنید" autocomplete="new-password" required>
                                <button type="button" class="xcrm-pw-toggle" data-pw-toggle="password_confirm"
                                        aria-label="نمایش رمز عبور" aria-pressed="false">
                                    <svg class="xcrm-pw-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="xcrm-pw-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                            <div class="xcrm-input-error" id="password_confirm-error" role="alert">رمز عبورها مطابقت ندارند</div>
                        </div>
                        <div class="xcrm-form-group">
                            <div class="xcrm-consent-box">
                                <input type="checkbox" id="xcrm-wizard-consent" required>
                                <label for="xcrm-wizard-consent">
                                    با جمع‌آوری و ارسال داده‌های رفتاری کاربران (مانند صفحات بازدید شده و سبد خرید) به سرور XForosh موافقم.
                                    <a href="https://xcrmforosh.com/privacy-policy" target="_blank" rel="noopener noreferrer">سیاست حفظ حریم خصوصی</a>
                                </label>
                            </div>
                            <div class="xcrm-input-error" id="xcrm-wizard-consent-error" role="alert">برای ادامه باید با جمع‌آوری داده موافقت کنید</div>
                        </div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-prev-step">مرحله قبل</button>
                            <button type="submit" class="xcrm-btn xcrm-btn--primary xcrm-submit-wizard">ارسال کد تایید</button>
                        </div>
                    </div>

                    <!-- Step 4: OTP -->
                    <div class="xcrm-wizard-step" data-step="4">
                        <h2 tabindex="-1">تایید شماره تماس</h2>
                        <p class="xcrm-otp-description" id="reg-otp-desc">کد ۶ رقمی ارسال‌شده به شماره تماس خود را وارد کنید.</p>
                        <div class="xcrm-form-group xcrm-otp-group" id="register-otp-group">
                            <span class="xcrm-otp-label" id="register-otp-label">کد تایید <span class="xcrm-required" aria-hidden="true">*</span></span>
                            <div class="xcrm-otp-boxes" role="group" aria-labelledby="register-otp-label">
                                <?php for ($xcrm_otp_i = 1; $xcrm_otp_i <= 6; $xcrm_otp_i++) : ?>
                                    <input type="text" class="xcrm-otp-box" id="reg-otp-<?php echo (int) $xcrm_otp_i; ?>"
                                           inputmode="numeric" maxlength="1"
                                           autocomplete="<?php echo 1 === $xcrm_otp_i ? 'one-time-code' : 'off'; ?>"
                                           aria-label="رقم <?php echo esc_html($xcrm_otp_digits[$xcrm_otp_i - 1]); ?>">
                                <?php endfor; ?>
                            </div>
                            <div class="xcrm-input-error" id="register-otp-error" role="alert">کد تایید باید ۶ رقم باشد</div>
                        </div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-prev-step">مرحله قبل</button>
                            <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-resend-otp">
                                <span class="xcrm-resend-label">ارسال مجدد کد</span>
                            </button>
                            <button type="button" class="xcrm-btn xcrm-btn--primary xcrm-submit-otp">تایید و ثبت‌نام</button>
                        </div>
                    </div>

                    <!-- Step 5: Company category (post-authentication) -->
                    <div class="xcrm-wizard-step" data-step="5">
                        <h2 tabindex="-1">نوع فعالیت کسب‌وکار</h2>
                        <p class="xcrm-wizard-step-subtitle">
                            حساب شما ساخته شد. دسته‌بندی کسب‌وکار خود را انتخاب کنید تا داشبورد متناسب با حوزه کاری شما چیده شود.
                        </p>
                        <?php xcrm_partial('category-picker', ['context' => 'wizard']); ?>
                        <div id="xcrm-cat-save-error" class="xcrm-hidden" role="alert"></div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" id="xcrm-skip-category" class="xcrm-btn xcrm-btn--ghost">بعداً از تنظیمات</button>
                            <button type="button" id="xcrm-cat-continue" class="xcrm-btn xcrm-btn--primary" disabled>ادامه</button>
                        </div>
                    </div>

                    <!-- Step 6: Connected / completed -->
                    <div class="xcrm-wizard-step" data-step="6">
                        <div class="xcrm-wizard-success">
                            <div class="xcrm-wizard-success-check" aria-hidden="true">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <h2 tabindex="-1">اتصال کامل شد 🎉</h2>
                            <p class="xcrm-wizard-step-subtitle">
                                حساب XForosh شما متصل شد و دسته‌بندی کسب‌وکار ثبت گردید.
                            </p>
                            <p class="xcrm-form-hint" id="xcrm-wizard-category-summary"></p>
                            <div class="xcrm-wizard-actions xcrm-wizard-actions--center">
                                <button type="button" id="xcrm-wizard-finish" class="xcrm-btn xcrm-btn--primary">
                                    ورود به داشبورد
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="xcrm-wizard-message" role="alert"></div>

                    <!-- Persistent switch: register ↔ login (steps 1–4 only) -->
                    <div class="xcrm-auth-switch" id="xcrm-auth-switch-register">
                        <span>از قبل حساب دارید؟</span>
                        <button type="button" class="xcrm-btn xcrm-btn--link" id="xcrm-show-login">ورود به حساب</button>
                    </div>

                    <!-- Progress Bar -->
                    <div class="xcrm-wizard-progress-bar">
                        <div class="xcrm-wizard-progress-track" role="progressbar" aria-label="پیشرفت راه‌اندازی" aria-valuenow="17" aria-valuemin="0" aria-valuemax="100">
                            <div class="xcrm-wizard-progress-fill" id="xcrm-progress-fill" style="width:17%"></div>
                        </div>
                    </div>
                </form>

                <!-- Login Form -->
                <form id="xcrm-login-form" style="display:none;" novalidate>
                    <div class="xcrm-login-header">
                        <h2 id="xcrm-login-title" tabindex="-1">ورود به حساب</h2>
                        <p>شماره تماس و رمز عبور خود را وارد کنید</p>
                    </div>

                    <div class="xcrm-wizard-step active" data-step="login-1">
                        <div class="xcrm-form-group">
                            <label for="login_phone">شماره تماس <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <input type="tel" id="login_phone" name="phone" class="xcrm-input xcrm-ltr"
                                   placeholder="09121234567" autocomplete="tel" inputmode="tel" required
                                   aria-describedby="login_phone-hint">
                            <p class="xcrm-form-hint" id="login_phone-hint">شماره‌ای که با آن ثبت‌نام کرده‌اید</p>
                            <div class="xcrm-input-error" id="login_phone-error" role="alert">شماره تماس را وارد کنید</div>
                        </div>
                        <div class="xcrm-form-group">
                            <label for="login_password">رمز عبور <span class="xcrm-required" aria-hidden="true">*</span></label>
                            <div class="xcrm-input-wrap">
                                <input type="password" id="login_password" name="password" class="xcrm-input"
                                       placeholder="رمز عبور" autocomplete="current-password" required>
                                <button type="button" class="xcrm-pw-toggle" data-pw-toggle="login_password"
                                        aria-label="نمایش رمز عبور" aria-pressed="false">
                                    <svg class="xcrm-pw-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="xcrm-pw-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                            <div class="xcrm-input-error" id="login_password-error" role="alert">رمز عبور را وارد کنید</div>
                        </div>
                        <div class="xcrm-form-group">
                            <div class="xcrm-consent-box">
                                <input type="checkbox" id="xcrm-login-consent" required>
                                <label for="xcrm-login-consent">
                                    با جمع‌آوری و ارسال داده‌های رفتاری کاربران (مانند صفحات بازدید شده و سبد خرید) به سرور XForosh موافقم.
                                    <a href="https://xcrmforosh.com/privacy-policy" target="_blank" rel="noopener noreferrer">سیاست حفظ حریم خصوصی</a>
                                </label>
                            </div>
                            <div class="xcrm-input-error" id="xcrm-login-consent-error" role="alert">برای ادامه باید با جمع‌آوری داده موافقت کنید</div>
                        </div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" class="xcrm-btn xcrm-btn--outline xcrm-back-to-register">حساب ندارید؟ ثبت‌نام کنید</button>
                            <button type="submit" class="xcrm-btn xcrm-btn--primary xcrm-submit-login">ورود</button>
                        </div>
                    </div>

                    <!-- 2FA -->
                    <div class="xcrm-wizard-step" data-step="login-2" style="display:none;">
                        <h2 tabindex="-1">تایید دو مرحله‌ای</h2>
                        <p class="xcrm-otp-description" id="login-otp-desc">کد ۶ رقمی ارسال‌شده را وارد کنید.</p>
                        <div class="xcrm-form-group xcrm-otp-group" id="login-otp-group">
                            <span class="xcrm-otp-label" id="login-otp-label">کد تایید <span class="xcrm-required" aria-hidden="true">*</span></span>
                            <div class="xcrm-otp-boxes" role="group" aria-labelledby="login-otp-label">
                                <?php for ($xcrm_otp_j = 1; $xcrm_otp_j <= 6; $xcrm_otp_j++) : ?>
                                    <input type="text" class="xcrm-otp-box" id="log-otp-<?php echo (int) $xcrm_otp_j; ?>"
                                           inputmode="numeric" maxlength="1"
                                           autocomplete="<?php echo 1 === $xcrm_otp_j ? 'one-time-code' : 'off'; ?>"
                                           aria-label="رقم <?php echo esc_html($xcrm_otp_digits[$xcrm_otp_j - 1]); ?>">
                                <?php endfor; ?>
                            </div>
                            <div class="xcrm-input-error" id="login-otp-error" role="alert">کد تایید باید ۶ رقم باشد</div>
                        </div>
                        <div class="xcrm-wizard-actions">
                            <button type="button" class="xcrm-btn xcrm-btn--secondary xcrm-back-to-login">بازگشت</button>
                            <button type="button" class="xcrm-btn xcrm-btn--ghost xcrm-resend-login-2fa">
                                <span class="xcrm-resend-label">ارسال مجدد کد</span>
                            </button>
                            <button type="submit" class="xcrm-btn xcrm-btn--primary xcrm-submit-login-otp">تایید</button>
                        </div>
                    </div>

                    <div class="xcrm-wizard-message" role="alert"></div>
                </form>

            </div>
        </div>

        <?php
    },
]);
