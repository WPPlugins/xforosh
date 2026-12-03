jQuery(document).ready(function ($) {
    'use strict';

    var currentStep = 1;
    var totalSteps = 6;
    var currentForm = 'register';
    var resendTimer = null;
    var loginResendTimer = null;
    var categoryPicker = null;   // step-5 shared picker instance
    var categorySelection = null;
    var $loadingBtn = null;      // button currently in .is-loading state

    // Validation copy. Where the server enforces a rule, the text mirrors the
    // handler's message exactly (xcrm.php save_wizard / login).
    var MSG_REQUIRED = {
        first_name: 'لطفاً نام را وارد کنید',
        last_name: 'لطفاً نام خانوادگی را وارد کنید',
        email: 'لطفاً ایمیل را وارد کنید',
        phone: 'لطفاً شماره تماس را وارد کنید',
        password: 'رمز عبور را وارد کنید',
        password_confirm: 'تکرار رمز عبور را وارد کنید',
        login_phone: 'شماره تماس را وارد کنید',
        login_password: 'رمز عبور را وارد کنید'
    };
    var MSG_EMAIL_INVALID = 'لطفاً ایمیل معتبر وارد کنید';
    var MSG_PHONE_INVALID = 'شماره تماس معتبر وارد کنید (مثال: 09121234567)';
    var MSG_PASSWORD_SHORT = 'رمز عبور باید حداقل ۸ کاراکتر باشد'; // server rule (save_wizard)
    var MSG_PASSWORD_MISMATCH = 'رمز عبورها مطابقت ندارند';
    var MSG_CONSENT = 'برای ادامه باید با جمع‌آوری داده موافقت کنید';  // server message
    var MSG_OTP_LENGTH = 'کد تایید باید ۶ رقم باشد';

    /* ── Helpers ─────────────────────────────────────────────────────── */

    function toPersianNum(num) {
        var p = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return num.toString().replace(/\d/g, function (d) { return p[d]; });
    }

    /** Persian / Arabic-Indic digits → Latin (users type ۰۹۱۲ often). */
    function toLatinDigits(str) {
        var fa = '۰۱۲۳۴۵۶۷۸۹';
        var ar = '٠١٢٣٤٥٦٧٨٩';
        return String(str == null ? '' : str)
            .replace(/[۰-۹]/g, function (d) { return fa.indexOf(d); })
            .replace(/[٠-٩]/g, function (d) { return ar.indexOf(d); });
    }

    function normalizePhone(value) {
        return toLatinDigits(value).replace(/[^\d+]/g, '');
    }

    /** 09123456789 → 0912***89 (only digits/asterisks ever leave this). */
    function maskPhone(value) {
        var p = normalizePhone(value);
        if (p.length >= 7) {
            return p.slice(0, 4) + '***' + p.slice(-2);
        }
        return p;
    }

    function isBusy() {
        return $('.xcrm-wizard-container').hasClass('is-busy');
    }

    /* Loading convention (shared button system): .is-loading + aria-busy +
     * disabled on the triggering button; the container gets .is-busy so no
     * other action can fire mid-request. */
    function showLoader($btn) {
        $('.xcrm-wizard-container').addClass('is-busy');
        if ($btn && $btn.length && !$btn.hasClass('is-loading')) {
            $loadingBtn = $btn;
            $loadingBtn.addClass('is-loading').prop('disabled', true).attr('aria-busy', 'true');
        }
    }

    function hideLoader() {
        $('.xcrm-wizard-container').removeClass('is-busy');
        if ($loadingBtn) {
            $loadingBtn.removeClass('is-loading').prop('disabled', false).removeAttr('aria-busy');
            $loadingBtn = null;
        }
    }

    /* ── Field-level validation ───────────────────────────────────────── */

    function setFieldError($input, msg) {
        var id = $input.attr('id');
        if (!id) {
            return;
        }
        var errId = id + '-error';
        var $group = $input.closest('.xcrm-form-group');
        $group.addClass('has-error');
        var $err = $group.find('.xcrm-input-error').first();
        if ($err.length) {
            $err.text(msg);
        }
        $input.attr('aria-invalid', 'true');
        var desc = ($input.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (desc.indexOf(errId) === -1) {
            desc.push(errId);
            $input.attr('aria-describedby', desc.join(' '));
        }
    }

    function clearFieldError($input) {
        var id = $input.attr('id');
        if (!id) {
            return;
        }
        var errId = id + '-error';
        $input.closest('.xcrm-form-group').removeClass('has-error');
        $input.removeAttr('aria-invalid');
        var desc = ($input.attr('aria-describedby') || '').split(/\s+/)
            .filter(function (d) { return Boolean(d) && d !== errId; });
        if (desc.length) {
            $input.attr('aria-describedby', desc.join(' '));
        } else {
            $input.removeAttr('aria-describedby');
        }
    }

    /**
     * Validate a single input against the rules the server actually enforces
     * (password ≥ 8, consent) plus format hints for email/phone. Returns true
     * when valid and keeps the inline error state in sync.
     */
    function validateField($input) {
        if (!$input.length) {
            return true;
        }
        var id = $input.attr('id') || '';

        if ($input.is(':checkbox')) {
            if (!$input.is(':checked')) {
                setFieldError($input, MSG_CONSENT);
                return false;
            }
            clearFieldError($input);
            return true;
        }

        var val = ($input.val() || '').trim();
        var required = $input.attr('required') !== undefined;

        if (required && !val) {
            setFieldError($input, MSG_REQUIRED[id] || 'این فیلد الزامی است');
            return false;
        }

        if (val && (id === 'email')) {
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
                setFieldError($input, MSG_EMAIL_INVALID);
                return false;
            }
        }

        if (val && (id === 'phone' || id === 'login_phone')) {
            if (!/^\+?\d{10,15}$/.test(normalizePhone(val))) {
                setFieldError($input, MSG_PHONE_INVALID);
                return false;
            }
        }

        if (val && id === 'password' && val.length < 8) {
            setFieldError($input, MSG_PASSWORD_SHORT);
            return false;
        }

        if (val && id === 'password_confirm') {
            var pw = $('#password').val() || '';
            if (pw && val !== pw) {
                setFieldError($input, MSG_PASSWORD_MISMATCH);
                return false;
            }
        }

        clearFieldError($input);
        return true;
    }

    function validateStep(step) {
        var isValid = true;
        var $step = $('#xcrm-wizard-form .xcrm-wizard-step[data-step="' + step + '"]');
        $step.find('input[required]').each(function () {
            if (!validateField($(this))) {
                isValid = false;
            }
        });
        if (step === 3) {
            updatePwRules();
        }
        return isValid;
    }

    function validateLoginFields() {
        var ok = true;
        if (!validateField($('#login_phone'))) {
            ok = false;
        }
        if (!validateField($('#login_password'))) {
            ok = false;
        }
        if (!validateField($('#xcrm-login-consent'))) {
            ok = false;
        }
        return ok;
    }

    function focusFirstError($scope) {
        var $target = ($scope || $('#xcrm-wizard-form, #xcrm-login-form'))
            .find('.has-error input').first();
        if ($target.length) {
            $target.focus();
        }
    }

    /* ── Password requirements (live) ─────────────────────────────────── */

    function setRuleState(name, ok, touched) {
        $('.xcrm-pw-rule[data-rule="' + name + '"]')
            .toggleClass('is-ok', ok)
            .toggleClass('is-bad', !ok && touched);
    }

    function updatePwRules() {
        var pw = $('#password').val() || '';
        var confirm = $('#password_confirm').val() || '';
        setRuleState('length', pw.length >= 8, pw.length > 0);
        setRuleState('match', pw.length > 0 && confirm.length > 0 && pw === confirm, confirm.length > 0);
    }

    /* ── Password visibility toggles ──────────────────────────────────── */

    $('.xcrm-pw-toggle').on('click', function () {
        var targetId = $(this).attr('data-pw-toggle');
        var $input = $('#' + targetId);
        if (!$input.length) {
            return;
        }
        var showing = $input.attr('type') === 'text';
        $input.attr('type', showing ? 'password' : 'text');
        $(this).attr('aria-pressed', showing ? 'false' : 'true');
        $(this).attr('aria-label', showing ? 'نمایش رمز عبور' : 'پنهان کردن رمز عبور');
        $(this).find('.xcrm-pw-eye').prop('hidden', !showing);
        $(this).find('.xcrm-pw-eye-off').prop('hidden', showing);
        $input.focus();
    });

    /* ── Messages ─────────────────────────────────────────────────────── */

    function showMessage(message, type, form) {
        var $form = form === 'login' ? $('#xcrm-login-form') : $('#xcrm-wizard-form');
        $form.find('.xcrm-wizard-message')
            .removeClass('error success')
            .addClass(type)
            .text(message)
            .show();
    }

    function hideMessages() {
        $('.xcrm-wizard-message').hide();
    }

    function getErrorMessage(xhr) {
        if (xhr.status === 429) {
            return 'درخواست‌های زیادی ارسال شده. لطفاً چند دقیقه صبر کنید.';
        }
        if (xhr.status === 0) {
            return 'خطا در ارتباط با سرور';
        }
        try {
            var response = JSON.parse(xhr.responseText);
            if (response.data && response.data.message) {
                return response.data.message;
            }
            if (response.message) {
                return response.message;
            }
            var errors = [];
            for (var key in response) {
                if (Array.isArray(response[key])) {
                    response[key].forEach(function (msg) { errors.push(msg); });
                }
            }
            if (errors.length > 0) {
                return errors.join(' | ');
            }
            return 'خطا رخ داد';
        } catch (e) {
            return 'خطا رخ داد (کد: ' + xhr.status + ')';
        }
    }

    /* ── Six-box OTP input ────────────────────────────────────────────── */
    /* The backend accepts a single code string — the six digits are joined
     * into `code` right before submit, so the contract is unchanged. */

    function initOtpGroup(groupSel, verifyFn) {
        var $group = $(groupSel);
        var $boxes = $group.find('.xcrm-otp-box');
        var pasted = false; // once the user pasted/autofilled, never auto-submit

        function refreshFilled() {
            $boxes.each(function () {
                $(this).toggleClass('is-filled', Boolean($(this).val()));
            });
        }

        function clearError() {
            $group.removeClass('has-error');
            $boxes.removeAttr('aria-invalid');
            $group.find('.xcrm-otp-boxes').removeAttr('aria-describedby');
        }

        function setError(msg) {
            var $err = $group.find('.xcrm-input-error').first();
            $group.addClass('has-error');
            if ($err.length) {
                $err.text(msg);
            }
            $boxes.attr('aria-invalid', 'true');
            if ($err.length) {
                $group.find('.xcrm-otp-boxes').attr('aria-describedby', $err.attr('id'));
            }
        }

        function value() {
            var v = '';
            $boxes.each(function () { v += ($(this).val() || ''); });
            return v;
        }

        function reset() {
            pasted = false;
            $boxes.val('');
            clearError();
            refreshFilled();
        }

        function focusBox(i) {
            var $b = $boxes.eq(i);
            if ($b.length) {
                $b.focus();
            }
        }

        function focusFix() {
            var $target = $boxes.filter(function () { return !$(this).val(); }).first();
            if (!$target.length) {
                $target = $boxes.first();
            }
            $target.focus().select();
        }

        $boxes.on('input', function () {
            var idx = $boxes.index(this);
            var digits = toLatinDigits($(this).val()).replace(/\D/g, '');

            if (digits.length > 1) {
                // Autofill-style multi-digit fill: distribute, never auto-submit
                // (same rule as paste — the user confirms with the button).
                pasted = true;
                clearError();
                for (var i = 0; i < $boxes.length; i++) {
                    $boxes.eq(i).val(i < digits.length ? digits[i] : '');
                }
                refreshFilled();
                focusBox(Math.min(digits.length, $boxes.length) - 1);
                return;
            }

            $(this).val(digits);
            refreshFilled();

            if (!digits) {
                // A digit was removed → back to manual-entry mode.
                pasted = false;
                clearError();
                return;
            }

            clearError();

            if (idx < $boxes.length - 1) {
                focusBox(idx + 1);
                return;
            }

            // Auto-submit ONLY when the 6th digit was typed manually.
            if (!pasted && value().length === $boxes.length) {
                verifyFn();
            }
        });

        $boxes.on('keydown', function (e) {
            var idx = $boxes.index(this);

            if (e.key === 'Backspace') {
                if (!$(this).val()) {
                    e.preventDefault();
                    if (idx > 0) {
                        pasted = false;
                        $boxes.eq(idx - 1).val('').focus();
                        refreshFilled();
                        clearError();
                    }
                }
                return;
            }
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                focusBox(Math.max(idx - 1, 0));
                return;
            }
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                focusBox(Math.min(idx + 1, $boxes.length - 1));
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                verifyFn();
            }
        });

        $boxes.on('paste', function (e) {
            e.preventDefault();
            var clip = (e.originalEvent && e.originalEvent.clipboardData) || window.clipboardData;
            var text = clip ? (clip.getData('text') || '') : '';
            var digits = toLatinDigits(text).replace(/\D/g, '');
            if (!digits) {
                return;
            }
            pasted = true;
            clearError();
            for (var i = 0; i < $boxes.length; i++) {
                $boxes.eq(i).val(i < digits.length ? digits[i] : '');
            }
            refreshFilled();
            focusBox(Math.min(digits.length, $boxes.length) - 1);
            // No auto-submit after paste — the verify button is required.
        });

        return {
            value: value,
            reset: reset,
            setError: setError,
            clearError: clearError,
            focusFix: focusFix
        };
    }

    /* ── Step navigation ──────────────────────────────────────────────── */

    function showStep(step) {
        var $step = $('#xcrm-wizard-form .xcrm-wizard-step[data-step="' + step + '"]');
        $('#xcrm-wizard-form .xcrm-wizard-step').removeClass('active').hide();
        $step.addClass('active').show();

        $('.xcrm-step-dot').each(function () {
            var dotStep = parseInt($(this).data('dot'), 10);
            $(this).removeClass('active completed');
            if (dotStep === step) {
                $(this).addClass('active').attr('aria-current', 'step');
                $(this).find('.xcrm-step-dot-circle').text(toPersianNum(dotStep));
                $(this).attr('aria-label', 'گام ' + toPersianNum(dotStep) + ' — در حال حاضر');
            } else if (dotStep < step) {
                $(this).addClass('completed').removeAttr('aria-current');
                $(this).find('.xcrm-step-dot-circle').html('<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>');
                $(this).attr('aria-label', 'گام ' + toPersianNum(dotStep) + ' — تکمیل شده');
            } else {
                $(this).removeAttr('aria-current');
                $(this).find('.xcrm-step-dot-circle').text(toPersianNum(dotStep));
                $(this).attr('aria-label', 'گام ' + toPersianNum(dotStep));
            }
        });

        var percent = (step / totalSteps) * 100;
        $('#xcrm-progress-fill').css('width', percent + '%');
        $('.xcrm-wizard-progress-track').attr('aria-valuenow', Math.round(percent));
        $('#xcrm-step-counter').text('گام ' + toPersianNum(step) + ' از ' + toPersianNum(totalSteps));
        $('#xcrm-auth-switch-register').toggle(step < 5);

        if (step === 3) {
            updatePwRules();
        }
        if (step === 4) {
            otpRegister.reset();
            startResendCountdown(60);
        }

        var $h = $step.find('h2').first();
        if ($h.length) {
            $h.focus();
        }
    }

    function showLoginStep(step) {
        $('#xcrm-login-form .xcrm-wizard-step').removeClass('active').hide();
        var $step = $('#xcrm-login-form .xcrm-wizard-step[data-step="' + step + '"]');
        $step.addClass('active').show();

        if (step === 'login-2') {
            otpLogin.reset();
            startLoginResendCountdown(60);
            var $h = $step.find('h2').first();
            if ($h.length) {
                $h.focus();
            }
        }
    }

    function showRegisterForm() {
        currentForm = 'register';
        hideMessages();
        $('#xcrm-login-form').hide();
        $('#xcrm-wizard-form').show();
        $('#xcrm-steps-nav').show();
        $('#xcrm-step-counter').show();
        var $h = $('#xcrm-wizard-form .xcrm-wizard-step[data-step="' + currentStep + '"] h2').first();
        if ($h.length) {
            $h.focus();
        }
    }

    function showLoginForm() {
        currentForm = 'login';
        hideMessages();
        $('#xcrm-wizard-form').hide();
        $('#xcrm-steps-nav').hide();
        $('#xcrm-step-counter').hide();
        $('#xcrm-login-form').show();
        showLoginStep('login-1');
        $('#xcrm-login-title').focus();
    }

    function goNext() {
        if (isBusy()) {
            return;
        }
        if (!validateStep(currentStep)) {
            focusFirstError($('#xcrm-wizard-form'));
            return;
        }
        hideMessages();
        currentStep++;
        showStep(currentStep);
    }

    function goPrev() {
        if (isBusy()) {
            return;
        }
        hideMessages();
        currentStep = Math.max(currentStep - 1, 1);
        showStep(currentStep);
    }

    /* ── Resend countdowns ────────────────────────────────────────────── */
    /* The backend has no dedicated resend endpoint: register resend re-invokes
     * xcrm_save_wizard (register_send_otp → new code) and 2FA resend re-invokes
     * xcrm_login (fresh otp_token). The countdown is a client-side guard
     * against hammering the rate-limited endpoints (429). */

    function startResendCountdown(seconds) {
        var $btn = $('.xcrm-resend-otp');
        var $label = $btn.find('.xcrm-resend-label');
        if (!$btn.length) {
            return;
        }

        clearInterval(resendTimer);
        var remaining = seconds;
        $btn.prop('disabled', true).addClass('is-counting');
        $label.text('ارسال مجدد کد (' + toPersianNum(remaining) + ')');

        resendTimer = setInterval(function () {
            remaining--;
            if (remaining <= 0) {
                clearInterval(resendTimer);
                $btn.prop('disabled', false).removeClass('is-counting');
                $label.text('ارسال مجدد کد');
                return;
            }
            $label.text('ارسال مجدد کد (' + toPersianNum(remaining) + ')');
        }, 1000);
    }

    function startLoginResendCountdown(seconds) {
        var $btn = $('.xcrm-resend-login-2fa');
        var $label = $btn.find('.xcrm-resend-label');
        if (!$btn.length) {
            return;
        }

        clearInterval(loginResendTimer);
        var remaining = seconds;
        $btn.prop('disabled', true).addClass('is-counting');
        $label.text('ارسال مجدد کد (' + toPersianNum(remaining) + ')');

        loginResendTimer = setInterval(function () {
            remaining--;
            if (remaining <= 0) {
                clearInterval(loginResendTimer);
                $btn.prop('disabled', false).removeClass('is-counting');
                $label.text('ارسال مجدد کد');
                return;
            }
            $label.text('ارسال مجدد کد (' + toPersianNum(remaining) + ')');
        }, 1000);
    }

    /* ── Register requests ────────────────────────────────────────────── */

    function buildRegisterData() {
        return {
            action: 'xcrm_save_wizard',
            nonce: xcrm_wizard.nonce,
            first_name: $('#first_name').val(),
            last_name: $('#last_name').val(),
            email: $('#email').val(),
            phone: normalizePhone($('#phone').val()),
            password: $('#password').val(),
            consent: $('#xcrm-wizard-consent').is(':checked') ? '1' : '0'
        };
    }

    function setRegisterOtpDestination() {
        var masked = maskPhone($('#phone').val());
        var $desc = $('#reg-otp-desc');
        if (!masked) {
            $desc.text('کد ۶ رقمی ارسال‌شده به شماره تماس خود را وارد کنید.');
            return;
        }
        $desc.empty().append(
            document.createTextNode('کد ۶ رقمی ارسال‌شده به شماره '),
            $('<span class="xcrm-ltr"></span>').text(masked),
            document.createTextNode(' را وارد کنید.')
        );
    }

    function submitRegistration() {
        showLoader($('.xcrm-submit-wizard'));
        hideMessages();

        $.post(ajaxurl, buildRegisterData(), function (response) {
            hideLoader();
            if (response.success && response.data.requires_otp) {
                currentStep = 4;
                showStep(4);
                setRegisterOtpDestination();
                showMessage('کد تایید به شماره تماس شما ارسال شد', 'success', 'register');
            } else {
                showMessage(response.data.message || 'خطا در ارسال کد', 'error', 'register');
                currentStep = 3;
                showStep(3);
            }
        }).fail(function (xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'register');
            currentStep = 3;
            showStep(3);
        });
    }

    /** Real resend: re-invokes xcrm_save_wizard → backend sends a fresh OTP. */
    function resendRegisterOtp() {
        var $btn = $('.xcrm-resend-otp');
        if (!$btn.length || $btn.prop('disabled') || isBusy()) {
            return;
        }
        showLoader($btn);
        hideMessages();

        $.post(ajaxurl, buildRegisterData(), function (response) {
            hideLoader();
            if (response.success && response.data.requires_otp) {
                showMessage('کد تایید جدید به شماره تماس شما ارسال شد', 'success', 'register');
                startResendCountdown(60);
            } else {
                showMessage(response.data.message || 'خطا در ارسال کد', 'error', 'register');
            }
        }).fail(function (xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'register');
            if (xhr.status === 429) {
                startResendCountdown(60);
            }
        });
    }

    function doVerifyRegisterOtp() {
        if (isBusy()) {
            return;
        }
        var code = otpRegister.value();

        if (code.length !== 6) {
            otpRegister.setError(MSG_OTP_LENGTH);
            otpRegister.focusFix();
            return;
        }

        showLoader($('.xcrm-submit-otp'));
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_verify_register_otp',
            nonce: xcrm_wizard.nonce,
            code: code
        }, function (response) {
            hideLoader();
            if (response.success) {
                otpRegister.clearError();
                showMessage(response.data.message || 'ثبت‌نام با موفقیت انجام شد', 'success', 'register');
                // Authenticated now (JWT stored) → category selection step.
                setTimeout(function () {
                    hideMessages();
                    currentStep = 5;
                    showStep(5);
                    initCategoryStep();
                }, 600);
            } else {
                var msg = response.data.message || 'خطا در تایید کد';
                otpRegister.setError(msg);
                otpRegister.focusFix();
            }
        }).fail(function (xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'register');
            otpRegister.focusFix();
        });
    }

    // ── Step 5: company category (shared picker, server catalog) ──
    function initCategoryStep() {
        if (categoryPicker) {
            categoryPicker.reload();
            return;
        }
        categoryPicker = window.XCRMAdmin.initCategoryPicker({
            nonce: xcrm_wizard.nonce,
            onSelect: function (sel) {
                categorySelection = sel;
                $('#xcrm-cat-continue').prop('disabled', !sel);
            }
        });
    }

    /** Render a picker-step error through the shared insight renderer. */
    function showCatError(message) {
        var $err = $('#xcrm-cat-save-error');
        $err.html(window.XCRMAdmin.insight('danger', null, message)).removeClass('xcrm-hidden');
    }

    function hideCatError() {
        $('#xcrm-cat-save-error').addClass('xcrm-hidden').empty();
    }

    /* ── Login requests ───────────────────────────────────────────────── */

    function doLogin($btn) {
        if (isBusy()) {
            return;
        }
        if (!validateLoginFields()) {
            focusFirstError($('#xcrm-login-form'));
            return;
        }

        showLoader($btn);
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_login',
            nonce: xcrm_wizard.nonce,
            phone: normalizePhone($('#login_phone').val()),
            password: $('#login_password').val(), // never trimmed: must match register
            consent: $('#xcrm-login-consent').is(':checked') ? '1' : '0'
        }, function (response) {
            hideLoader();
            if (response.success) {
                if (response.data.requires_2fa) {
                    if (response.data.otp_type === 'EMAIL') {
                        $('#login-otp-desc').text('کد ۶ رقمی ارسال‌شده به ایمیل شما را وارد کنید.');
                    } else {
                        $('#login-otp-desc').text('کد ۶ رقمی ارسال‌شده به شماره تماس شما را وارد کنید.');
                    }
                    showLoginStep('login-2');
                    showMessage(response.data.message || 'کد تایید دو مرحله‌ای ارسال شد', 'success', 'login');
                } else {
                    showMessage(response.data.message || 'ورود موفقیت‌آمیز بود', 'success', 'login');
                    setTimeout(function () { location.reload(); }, 1500);
                }
            } else {
                showMessage(response.data.message || 'خطا در ورود', 'error', 'login');
            }
        }).fail(function (xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'login');
            if (xhr.status === 429) {
                startLoginResendCountdown(60);
            }
        });
    }

    function doVerifyLogin2fa() {
        if (isBusy()) {
            return;
        }
        var code = otpLogin.value();

        if (code.length !== 6) {
            otpLogin.setError(MSG_OTP_LENGTH);
            otpLogin.focusFix();
            return;
        }

        showLoader($('.xcrm-submit-login-otp'));
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_verify_login_2fa',
            nonce: xcrm_wizard.nonce,
            code: code
        }, function (response) {
            hideLoader();
            if (response.success) {
                otpLogin.clearError();
                showMessage(response.data.message || 'ورود موفقیت‌آمیز بود', 'success', 'login');
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                var msg = response.data.message || 'خطا در تایید کد';
                otpLogin.setError(msg);
                otpLogin.focusFix();
            }
        }).fail(function (xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'login');
            otpLogin.focusFix();
        });
    }

    /** Real resend: re-invokes xcrm_login → backend issues a fresh 2FA code. */
    function resendLogin2fa() {
        var $btn = $('.xcrm-resend-login-2fa');
        if (!$btn.length || $btn.prop('disabled') || isBusy()) {
            return;
        }
        doLogin($btn);
    }

    /* ── Navigation bindings ──────────────────────────────────────────── */

    $('.xcrm-next-step').on('click', goNext);
    $('.xcrm-prev-step').on('click', goPrev);

    $('#xcrm-show-login').on('click', function (e) {
        e.preventDefault();
        showLoginForm();
    });

    $('.xcrm-back-to-register').on('click', function () {
        showRegisterForm();
    });

    $('.xcrm-back-to-login').on('click', function () {
        showLoginStep('login-1');
        hideMessages();
    });

    // Enter on steps 1–2 advances instead of firing an implicit submit.
    $('#xcrm-wizard-form').on(
        'keydown',
        '.xcrm-wizard-step[data-step="1"] input, .xcrm-wizard-step[data-step="2"] input',
        function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                goNext();
            }
        }
    );

    /* ── Form submits ─────────────────────────────────────────────────── */

    // Register form: step 3 submits registration; step 4 verifies the OTP;
    // steps 5–6 (category picker search) must never re-submit registration.
    $('#xcrm-wizard-form').on('submit', function (e) {
        e.preventDefault();
        if (isBusy() || currentStep >= 5) {
            return;
        }
        if (currentStep === 1 || currentStep === 2) {
            goNext();
            return;
        }
        if (currentStep === 4) {
            doVerifyRegisterOtp();
            return;
        }
        if (!validateStep(3)) {
            focusFirstError($('#xcrm-wizard-form'));
            return;
        }
        submitRegistration();
    });

    // Login form: login-1 submits credentials, login-2 verifies the 2FA code.
    $('#xcrm-login-form').on('submit', function (e) {
        e.preventDefault();
        if (isBusy()) {
            return;
        }
        var twoFaVisible = $('#xcrm-login-form .xcrm-wizard-step[data-step="login-2"]').is(':visible');
        if (twoFaVisible) {
            doVerifyLogin2fa();
        } else {
            doLogin($('.xcrm-submit-login'));
        }
    });

    $('.xcrm-submit-otp').on('click', doVerifyRegisterOtp);
    $('.xcrm-resend-otp').on('click', resendRegisterOtp);
    $('.xcrm-resend-login-2fa').on('click', resendLogin2fa);

    $('#xcrm-cat-continue').on('click', function () {
        if (!categorySelection) {
            showCatError('لطفاً ابتدا دسته‌بندی و زیردسته را انتخاب کنید');
            return;
        }
        if (isBusy()) {
            return;
        }
        var $btn = $(this);
        showLoader($btn);
        hideCatError();

        window.XCRMAdmin.saveCompanyCategory(categorySelection.subId, xcrm_wizard.nonce)
            .done(function (res) {
                hideLoader();
                if (res && res.success) {
                    $('#xcrm-wizard-category-summary').text(
                        'دسته‌بندی: ' + categorySelection.subName + ' — ' + categorySelection.mainName
                    );
                    currentStep = 6;
                    showStep(6);
                } else {
                    showCatError((res && res.data && res.data.message) || 'خطا در ذخیره دسته‌بندی');
                }
            })
            .fail(function () {
                hideLoader();
                showCatError('خطا در ارتباط با سرور');
            });
    });

    // Skip → dashboard shows the completion banner instead.
    $('#xcrm-skip-category').on('click', function () {
        location.reload();
    });

    $('#xcrm-wizard-finish').on('click', function () {
        location.reload();
    });

    /* ── Live re-validation ───────────────────────────────────────────── */

    $('#xcrm-wizard-form, #xcrm-login-form').on('input', 'input', function () {
        var $input = $(this);

        if (this.id === 'password' || this.id === 'password_confirm') {
            updatePwRules();
            var $pw = $('#password');
            var $confirm = $('#password_confirm');
            if ($pw.closest('.xcrm-form-group').hasClass('has-error')) {
                validateField($pw);
            }
            if ($confirm.closest('.xcrm-form-group').hasClass('has-error')) {
                validateField($confirm);
            }
            return;
        }

        if ($input.closest('.xcrm-form-group').hasClass('has-error')) {
            validateField($input);
        }
    });

    /* ── OTP groups ───────────────────────────────────────────────────── */

    var otpRegister = initOtpGroup('#register-otp-group', doVerifyRegisterOtp);
    var otpLogin = initOtpGroup('#login-otp-group', doVerifyLogin2fa);
});
