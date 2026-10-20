jQuery(document).ready(function($) {
    var currentStep = 1;
    var totalSteps = 4;
    var currentForm = 'register';

    function toPersianNum(num) {
        var p = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
        return num.toString().replace(/\d/g, function(d) { return p[d]; });
    }

    function showLoader() {
        $('#xcrm-wizard-form').hide();
        $('#xcrm-login-form').hide();
        $('#xcrm-wizard-loader').show();
    }

    function hideLoader() {
        $('#xcrm-wizard-loader').hide();
        if (currentForm === 'login') {
            $('#xcrm-login-form').show();
        } else {
            $('#xcrm-wizard-form').show();
        }
    }

    function showRegisterForm() {
        currentForm = 'register';
        $('#xcrm-login-form').hide();
        $('#xcrm-wizard-form').show();
        $('#xcrm-steps-nav').show();
    }

    function showLoginForm() {
        currentForm = 'login';
        $('#xcrm-wizard-form').hide();
        $('#xcrm-steps-nav').hide();
        $('#xcrm-login-form').show();
        $('#xcrm-login-form .xcrm-wizard-step').hide();
        $('#xcrm-login-form .xcrm-wizard-step[data-step="login-1"]').show();
    }

    function showStep(step) {
        $('#xcrm-wizard-form .xcrm-wizard-step').removeClass('active').hide();
        $('#xcrm-wizard-form .xcrm-wizard-step[data-step="' + step + '"]').addClass('active').show();

        // Update step dots
        $('.xcrm-step-dot').each(function() {
            var dotStep = parseInt($(this).data('dot'));
            $(this).removeClass('active completed');
            if (dotStep === step) {
                $(this).addClass('active');
            } else if (dotStep < step) {
                $(this).addClass('completed');
                $(this).find('.xcrm-step-dot-circle').html('<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>');
            } else {
                $(this).find('.xcrm-step-dot-circle').text(toPersianNum(dotStep));
            }
        });

        // Update progress bar
        var percent = (step / totalSteps) * 100;
        $('#xcrm-progress-fill').css('width', percent + '%');
    }

    function showLoginStep(step) {
        $('#xcrm-login-form .xcrm-wizard-step').removeClass('active').hide();
        $('#xcrm-login-form .xcrm-wizard-step[data-step="' + step + '"]').addClass('active').show();
    }

    function validateStep(step) {
        var isValid = true;
        var $step = $('#xcrm-wizard-form .xcrm-wizard-step[data-step="' + step + '"]');

        $step.find('.xcrm-form-group').removeClass('has-error');

        $step.find('input[required]').each(function() {
            if (!$(this).val().trim()) {
                isValid = false;
                $(this).closest('.xcrm-form-group').addClass('has-error');
            }
        });

        if (step === 3) {
            var password = $('#password').val();
            var confirm = $('#password_confirm').val();

            if (password.length < 8) {
                isValid = false;
                $('#password').closest('.xcrm-form-group').addClass('has-error');
            }

            if (password !== confirm) {
                isValid = false;
                $('#password_confirm').closest('.xcrm-form-group').addClass('has-error');
            }

            if (!$('#xcrm-wizard-consent').is(':checked')) {
                isValid = false;
                $('#xcrm-wizard-consent').closest('.xcrm-form-group').addClass('has-error');
            }
        }

        return isValid;
    }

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
                    response[key].forEach(function(msg) {
                        errors.push(msg);
                    });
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

    // Navigation
    $('.xcrm-next-step').on('click', function() {
        if (validateStep(currentStep)) {
            currentStep++;
            showStep(currentStep);
        }
    });

    $('.xcrm-prev-step').on('click', function() {
        currentStep--;
        showStep(currentStep);
    });

    $('#xcrm-show-login').on('click', function(e) {
        e.preventDefault();
        showLoginForm();
    });

    $('.xcrm-back-to-register').on('click', function() {
        showRegisterForm();
    });

    $('.xcrm-back-to-login').on('click', function() {
        showLoginStep('login-1');
        hideMessages();
    });

    // Register submit
    $('#xcrm-wizard-form').on('submit', function(e) {
        e.preventDefault();

        if (!validateStep(currentStep)) {
            return;
        }

        showLoader();
        hideMessages();

        var formData = {
            action: 'xcrm_save_wizard',
            nonce: xcrm_wizard.nonce,
            first_name: $('#first_name').val(),
            last_name: $('#last_name').val(),
            email: $('#email').val(),
            phone: $('#phone').val(),
            password: $('#password').val(),
            consent: $('#xcrm-wizard-consent').is(':checked') ? '1' : '0'
        };

        $.post(ajaxurl, formData, function(response) {
            hideLoader();
            if (response.success && response.data.requires_otp) {
                showStep(4);
                showMessage('کد تایید به شماره تماس شما ارسال شد', 'success', 'register');
            } else {
                showMessage(response.data.message || 'خطا در ارسال کد', 'error', 'register');
                showStep(3);
            }
        }).fail(function(xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'register');
            showStep(3);
        });
    });

    // Verify OTP
    $('.xcrm-submit-otp').on('click', function() {
        var code = $('#register_otp').val().trim();

        if (!code || code.length !== 6) {
            showMessage('کد تایید باید ۶ رقم باشد', 'error', 'register');
            return;
        }

        showLoader();
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_verify_register_otp',
            nonce: xcrm_wizard.nonce,
            code: code
        }, function(response) {
            hideLoader();
            if (response.success) {
                showMessage('ثبت‌نام با موفقیت انجام شد', 'success', 'register');
                setTimeout(function() {
                    location.reload();
                }, 1500);
            } else {
                showMessage(response.data.message || 'خطا در تایید کد', 'error', 'register');
            }
        }).fail(function(xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'register');
        });
    });

    // Resend OTP
    $('.xcrm-resend-otp').on('click', function() {
        $('#xcrm-wizard-form').trigger('submit');
    });

    // Login submit
    $('#xcrm-login-form').on('submit', function(e) {
        e.preventDefault();

        var phone = $('#login_phone').val().trim();
        var password = $('#login_password').val().trim();

        if (!phone || !password) {
            showMessage('لطفاً تمام فیلدها را پر کنید', 'error', 'login');
            return;
        }

        if (!$('#xcrm-login-consent').is(':checked')) {
            showMessage('برای ادامه باید با جمع‌آوری داده موافقت کنید', 'error', 'login');
            return;
        }

        showLoader();
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_login',
            nonce: xcrm_wizard.nonce,
            phone: phone,
            password: password,
            consent: '1'
        }, function(response) {
            hideLoader();
            if (response.success) {
                if (response.data.requires_2fa) {
                    showLoginStep('login-2');
                    showMessage('کد تایید دو مرحله‌ای ارسال شد', 'success', 'login');
                } else {
                    showMessage('ورود موفقیت‌آمیز بود', 'success', 'login');
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                }
            } else {
                showMessage(response.data.message || 'خطا در ورود', 'error', 'login');
            }
        }).fail(function(xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'login');
        });
    });

    // Verify 2FA
    $('.xcrm-submit-login-otp').on('click', function() {
        var code = $('#login_otp').val().trim();

        if (!code || code.length !== 6) {
            showMessage('کد تایید باید ۶ رقم باشد', 'error', 'login');
            return;
        }

        showLoader();
        hideMessages();

        $.post(ajaxurl, {
            action: 'xcrm_verify_login_2fa',
            nonce: xcrm_wizard.nonce,
            code: code
        }, function(response) {
            hideLoader();
            if (response.success) {
                showMessage('ورود موفقیت‌آمیز بود', 'success', 'login');
                setTimeout(function() {
                    location.reload();
                }, 1500);
            } else {
                showMessage(response.data.message || 'خطا در تایید کد', 'error', 'login');
            }
        }).fail(function(xhr) {
            hideLoader();
            showMessage(getErrorMessage(xhr), 'error', 'login');
        });
    });

    // Clear error on focus
    $('input').on('focus', function() {
        $(this).closest('.xcrm-form-group').removeClass('has-error');
    });
});
