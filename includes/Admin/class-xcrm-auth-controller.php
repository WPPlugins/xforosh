<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Wizard, login/OTP/2FA, API-key bootstrap, SDK status, daily key verify.
 * Extracted from the XCRM god class — all methods static (no instance state).
 */
class XCRM_Auth_Controller {

    public static function show_wizard_notice() {
        if (!self::show_wizard()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug check, not form processing.
        if (isset($_GET['page']) && $_GET['page'] === 'xcrm') {
            return;
        }

        $admin_url = admin_url('admin.php?page=xcrm');
        ?>
        <div class="notice notice-info is-dismissible">
            <p><strong>XForosh:</strong> برای شروع کار با افزونه، مراحل راه‌اندازی را تکمیل کنید.</p>
            <p><a href="<?php echo esc_url($admin_url); ?>" class="button button-primary">شروع راه‌اندازی</a></p>
        </div>
        <?php
    }

    public static function show_wizard() {
        $api_key = get_option('xcrm_api_key', '');
        return empty($api_key);
    }

    public static function render_wizard() {
        include XCRM_PLUGIN_DIR . 'admin/views/wizard/wizard.php';
    }

    public static function save_wizard() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $first_name = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
        $last_name = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized; wp_unslash() is the correct handling.
        $password = wp_unslash($_POST['password'] ?? '');
        $consent = isset($_POST['consent']) && $_POST['consent'] === '1';

        if (strlen($password) < 8) {
            wp_send_json_error([
                'message' => 'رمز عبور باید حداقل ۸ کاراکتر باشد'
            ]);
        }

        if (!$consent) {
            wp_send_json_error([
                'message' => 'برای ادامه باید با جمع‌آوری داده موافقت کنید'
            ]);
        }

        update_option('xcrm_data_consent', true);

        $response = xcrm_auth()->register_send_otp([
            'full_name' => $first_name . ' ' . $last_name,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'user_type' => 'CEO',
        ]);

        if (isset($response['success']) && $response['success']) {
            update_option('xcrm_register_token', $response['data']['token'] ?? '');
            update_option('xcrm_register_phone', $phone);
            update_option('xcrm_register_first_name', $first_name);
            update_option('xcrm_register_last_name', $last_name);
            update_option('xcrm_register_email', $email);

            wp_send_json_success([
                'message' => $response['message'] ?? 'کد تایید ارسال شد',
                'requires_otp' => true
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public static function verify_register_otp() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $token = get_option('xcrm_register_token', '');

        if (empty($token) || empty($code)) {
            wp_send_json_error([
                'message' => 'اطلاعات نامعتبر'
            ]);
        }

        $response = xcrm_auth()->register_confirm_otp([
            'token' => $token,
            'code' => $code,
        ]);

        if (isset($response['success']) && $response['success']) {
            $jwt = $response['data']['tokens']['access'] ?? '';
            $refresh = $response['data']['tokens']['refresh'] ?? '';

            update_option('xcrm_jwt_token', $jwt);
            update_option('xcrm_jwt_refresh', $refresh);

            self::fetch_and_save_api_key($jwt);

            $user_id = get_current_user_id();
            $first_name = get_option('xcrm_register_first_name', '');
            $last_name = get_option('xcrm_register_last_name', '');
            $email = get_option('xcrm_register_email', '');
            $phone = get_option('xcrm_register_phone', '');

            wp_update_user([
                'ID' => $user_id,
                'first_name' => $first_name,
                'last_name' => $last_name,
                'user_email' => $email,
            ]);

            update_user_meta($user_id, 'xcrm_phone', $phone);
            update_option('xcrm_wizard_completed', true);
            update_option('xcrm_admin_user', $user_id);

            delete_option('xcrm_register_token');
            delete_option('xcrm_register_phone');
            delete_option('xcrm_register_first_name');
            delete_option('xcrm_register_last_name');
            delete_option('xcrm_register_email');

            wp_send_json_success([
                'message' => 'ثبت‌نام با موفقیت انجام شد'
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public static function login() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords must not be sanitized; wp_unslash() is the correct handling.
        $password = wp_unslash($_POST['password'] ?? '');
        $consent = isset($_POST['consent']) && $_POST['consent'] === '1';

        if (empty($phone) || empty($password)) {
            wp_send_json_error([
                'message' => 'لطفاً تمام فیلدها را پر کنید'
            ]);
        }

        if (!$consent) {
            wp_send_json_error([
                'message' => 'برای ادامه باید با جمع‌آوری داده موافقت کنید'
            ]);
        }

        update_option('xcrm_data_consent', true);

        $response = xcrm_auth()->login([
            'phone' => $phone,
            'password' => $password,
        ]);

        if (isset($response['success']) && $response['success']) {
            $data = $response['data'] ?? [];

            if (!empty($data['requires_2fa'])) {
                update_option('xcrm_login_2fa_token', $data['otp_token'] ?? '');
                update_option('xcrm_login_2fa_type', $data['otp_type'] ?? 'PHONE');

                wp_send_json_success([
                    'requires_2fa' => true,
                    'otp_type' => $data['otp_type'] ?? 'PHONE',
                    'message' => 'کد تایید دو مرحله‌ای ارسال شد'
                ]);
            } else {
                $jwt = $data['tokens']['access'] ?? '';
                $refresh = $data['tokens']['refresh'] ?? '';

                update_option('xcrm_jwt_token', $jwt);
                update_option('xcrm_jwt_refresh', $refresh);

                self::fetch_and_save_api_key($jwt);

                $user_id = get_current_user_id();
                update_option('xcrm_wizard_completed', true);
                update_option('xcrm_admin_user', $user_id);

                wp_send_json_success([
                    'message' => 'ورود موفقیت‌آمیز بود'
                ]);
            }
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    public static function verify_login_2fa() {
        check_ajax_referer('xcrm_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
        $token = get_option('xcrm_login_2fa_token', '');

        if (empty($token) || empty($code)) {
            wp_send_json_error([
                'message' => 'اطلاعات نامعتبر'
            ]);
        }

        $response = xcrm_auth()->login_confirm_2fa([
            'token' => $token,
            'code' => $code,
        ]);

        if (isset($response['success']) && $response['success']) {
            $jwt = $response['data']['tokens']['access'] ?? '';
            $refresh = $response['data']['tokens']['refresh'] ?? '';

            update_option('xcrm_jwt_token', $jwt);
            update_option('xcrm_jwt_refresh', $refresh);

            self::fetch_and_save_api_key($jwt);

            $user_id = get_current_user_id();
            update_option('xcrm_wizard_completed', true);
            update_option('xcrm_admin_user', $user_id);

            delete_option('xcrm_login_2fa_token');
            delete_option('xcrm_login_2fa_type');

            wp_send_json_success([
                'message' => 'ورود موفقیت‌آمیز بود'
            ]);
        } else {
            $error_msg = XCRM_API::get_instance()->get_error_message($response);
            wp_send_json_error([
                'message' => $error_msg
            ]);
        }
    }

    private static function fetch_and_save_api_key($jwt) {
        $response = xcrm_auth()->create_api_key($jwt, [
            'api_key_type' => 'wordpress',
        ]);

        if (isset($response['success']) && $response['success'] && isset($response['data']['raw_key'])) {
            $api_key = $response['data']['raw_key'];

            update_option('xcrm_api_key', $api_key);
        }

        $jwt_data = self::decode_jwt($jwt);
        if ($jwt_data) {
            if (isset($jwt_data['company_id'])) {
                update_option('xcrm_company_id', $jwt_data['company_id']);
            }
            if (isset($jwt_data['company_pid'])) {
                update_option('xcrm_public_company_id', $jwt_data['company_pid']);
            }

            if (isset($jwt_data['company_id'])) {
                $site_url = home_url();
                xcrm_client()->update_company($jwt, $jwt_data['company_id'], [
                    'website' => $site_url,
                ]);
            }
        }

        // Authenticated now → resolve the canonical company category once.
        XCRM_Company_ProfileService::warm_after_auth();
    }

    public static function decode_jwt($jwt) {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return false;
        }

        $payload = base64_decode(strtr($parts[1], '-_', '+/'));
        return json_decode($payload, true);
    }

    public static function logout() {
        check_ajax_referer('xcrm_stats_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        self::do_logout();

        wp_send_json_success([
            'message' => 'با موفقیت از حساب خارج شدید'
        ]);
    }

    public static function install_sdk() {
        check_ajax_referer('xcrm_sdk_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if (self::is_sdk_script_present()) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_error([
                'message' => 'SDK قبلاً نصب شده است. برای به روز رسانی صفحه را بروزرسانی کنید'
            ]);
        }

        $sdk_path = XCRM_PLUGIN_DIR . 'assets/js/xcrm.min.js';

        if (file_exists($sdk_path)) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_success([
                'message' => 'SDK با موفقیت نصب شد'
            ]);
        } else {
            wp_send_json_error([
                'message' => 'فایل SDK یافت نشد'
            ]);
        }
    }

    private static function is_sdk_script_present() {
        $installed = get_option('xcrm_sdk_installed', false);
        if ($installed) {
            return true;
        }
        $sdk_path = XCRM_PLUGIN_DIR . 'assets/js/xcrm.min.js';
        return file_exists($sdk_path);
    }

    public static function recheck_sdk() {
        check_ajax_referer('xcrm_sdk_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'دسترسی غیرمجاز']);
        }

        if (self::is_sdk_script_present()) {
            update_option('xcrm_sdk_installed', true);
            wp_send_json_success([
                'message' => 'SDK در قالب شناسایی شد و وضعیت بروزرسانی شد'
            ]);
        } else {
            update_option('xcrm_sdk_installed', false);
            wp_send_json_error([
                'message' => 'SDK در قالب یافت نشد'
            ]);
        }
    }

    public static function verify_api_key_daily() {
        $api_key = get_option('xcrm_api_key', '');
        if (empty($api_key)) {
            return;
        }

        $last_check = get_transient('xcrm_api_key_last_check');
        if ($last_check !== false) {
            return;
        }

        $response = xcrm_auth()->verify_api_key();

        set_transient('xcrm_api_key_last_check', true, DAY_IN_SECONDS);

        if (isset($response['success']) && $response['success'] && isset($response['data']['valid'])) {
            if ($response['data']['valid'] === false) {
                self::do_logout();
            }
        } elseif (isset($response['http_code']) && $response['http_code'] === 401) {
            self::do_logout();
        }
    }

    public static function do_logout() {
        delete_option('xcrm_api_key');
        delete_option('xcrm_jwt_token');
        delete_option('xcrm_jwt_refresh');
        delete_option('xcrm_wizard_completed');
        delete_option('xcrm_admin_user');
        delete_option('xcrm_company_id');
        delete_option('xcrm_public_company_id');
        delete_option('xcrm_sync_user');
        delete_option('xcrm_use_fake_data');
        delete_option('xcrm_sdk_installed');
        delete_option('xcrm_sdk_version');
        delete_option('xcrm_sdk_link');
        XCRM_Cache::flush_group();
    }
}
