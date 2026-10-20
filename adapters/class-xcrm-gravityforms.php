<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_GravityForms {

    public function __construct() {
        add_filter('gform_form_settings_menu', [$this, 'add_settings_tabs']);
        add_action('gform_form_settings_page_xcrm-mapping', [$this, 'render_mapping_page']);
        add_action('gform_after_submission', [$this, 'handle_submission_safe'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function enqueue_assets($hook = '') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only subview slug for asset loading, not form processing.
        if (!isset($_GET['subview']) || sanitize_key(wp_unslash($_GET['subview'])) !== 'xcrm-mapping') {
            return;
        }

        wp_enqueue_style(
            'xcrm-gf-mapping',
            XCRM_PLUGIN_URL . 'admin/css/gf-mapping.css',
            [],
            XCRM_VERSION
        );

        wp_enqueue_script(
            'xcrm-gf-mapping',
            XCRM_PLUGIN_URL . 'admin/js/gf-mapping.js',
            ['jquery'],
            XCRM_VERSION,
            true
        );

        wp_localize_script('xcrm-gf-mapping', 'xcrmGfMapping', [
            'nonce' => wp_create_nonce('xcrm_stats_nonce'),
        ]);
    }

    /**
     * Safe wrapper — never break form submission on XCRM errors
     */
    public function handle_submission_safe($entry, $form) {
        try {
            $this->handle_submission($entry, $form);
        } catch (\Throwable $e) {
            if (defined('XCRM_DEBUG') && XCRM_DEBUG) {
                error_log('[XCRM] Gravity Forms submission error: ' . $e->getMessage());
            }
            // Silent fail — form submission continues normally
        }
    }

    /**
     * اضافه کردن تب XCRM به تنظیمات فرم Gravity Forms
     */
    public function add_settings_tabs($setting_tabs) {
        $setting_tabs['10000010'] = [
            'name' => 'xcrm-mapping',
            'label' => 'اتصال به XForosh',
            'query' => ['nid' => null],
            'capabilities' => ['gravityforms_edit_forms'],
        ];

        return $setting_tabs;
    }

    /**
     * صفحه مپینگ فیلدها
     */
    public function render_mapping_page() {
        $form_id = absint(rgget('id'));
        $mapping = get_option("xcrm_gf_mapping_{$form_id}", []);

        if (isset($_POST['xcrm_save_mapping'])) {
            check_admin_referer("xcrm_gf_mapping_{$form_id}");

            $new_mapping = [
                'name'        => sanitize_text_field(wp_unslash($_POST['xcrm_field_name'] ?? '')),
                'email'       => sanitize_text_field(wp_unslash($_POST['xcrm_field_email'] ?? '')),
                'phone'       => sanitize_text_field(wp_unslash($_POST['xcrm_field_phone'] ?? '')),
                'pipeline_id' => intval($_POST['xcrm_pipeline_id'] ?? 0),
                'stage_id'    => intval($_POST['xcrm_stage_id'] ?? 0),
                'group_id'    => intval($_POST['xcrm_group_id'] ?? 0),
            ];

            update_option("xcrm_gf_mapping_{$form_id}", $new_mapping);
            $mapping = $new_mapping;
            $saved = true;
        }

        // قطع اتصال فرم
        if (isset($_POST['xcrm_disconnect_form'])) {
            check_admin_referer("xcrm_gf_mapping_{$form_id}");
            delete_option("xcrm_gf_mapping_{$form_id}");
            $mapping = [];
            $disconnected = true;
        }

        $form = GFAPI::get_form($form_id);
        $gravity_fields = $form ? $form['fields'] : [];

        // لیست پایپلاین‌ها، مراحل و گروه‌ها از طریق AJAX لود می‌شوند
        $pipelines = [];
        $groups = [];
        $stages = [];

        \GFFormSettings::page_header('اتصال فرم به XForosh');
        include XCRM_PLUGIN_DIR . 'admin/views/gravityforms/mapping.php';
        \GFFormSettings::page_footer();
    }

    /**
     * پردازش ارسال فرم
     */
    public function handle_submission($entry, $form) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return;
        }

        $form_id = absint($entry['form_id']);
        $mapping = get_option("xcrm_gf_mapping_{$form_id}", []);

        $full_name = '';
        $phone = '';
        $email = '';
        $client_pid = '';

        if (!empty($mapping) && !empty($mapping['name']) && !empty($mapping['phone'])) {
            $full_name = $this->get_field_value($entry, $mapping['name']);
            $phone = $this->get_field_value($entry, $mapping['phone']);

            if (!empty($full_name) && !empty($phone)) {
                $parts = explode(' ', $full_name, 2);
                $payload = [
                    'full_name'  => $full_name,
                    'first_name' => $parts[0] ?? '',
                    'last_name'  => $parts[1] ?? '',
                    'phone'      => $phone,
                    'source'     => 'gravity_forms',
                ];

                if (!empty($mapping['email'])) {
                    $email = $this->get_field_value($entry, $mapping['email']);
                    $payload['email'] = $email;
                }

                if (!empty($mapping['pipeline_id']) && !empty($mapping['stage_id'])) {
                    $payload['pipeline_id'] = $mapping['pipeline_id'];
                    $payload['stage_id'] = $mapping['stage_id'];
                }

                if (!empty($mapping['group_id'])) {
                    $payload['group_id'] = $mapping['group_id'];
                }

                try {
                    $response = xcrm_client()->register($payload);

                    if (isset($response['success']) && $response['success'] && isset($response['data']['id'])) {
                        if (isset($response['data']['PID'])) {
                            $client_pid = $response['data']['PID'];
                        } elseif (isset($response['data']['public_client_id'])) {
                            $client_pid = $response['data']['public_client_id'];
                        }

                        $user_id = get_current_user_id();
                        if ($user_id) {
                            if (!get_user_meta($user_id, 'xcrm_client_id', true)) {
                                update_user_meta($user_id, 'xcrm_client_id', $response['data']['id']);
                            }
                            if ($client_pid && !get_user_meta($user_id, 'xcrm_client_pid', true)) {
                                update_user_meta($user_id, 'xcrm_client_pid', $client_pid);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[XCRM] Gravity Forms client register failed: ' . $e->getMessage());
                }
            }
        }

        if (empty($client_pid)) {
            $user = is_user_logged_in() ? wp_get_current_user() : null;
            $client_pid = $user ? (get_user_meta($user->ID, 'xcrm_client_pid', true) ?: '') : '';
        }

        // Read LUID from cookie (set by SDK)
        $namespace = get_option('xcrm_namespace', 'xcrm');
        $luid = '';
        if (!empty($_COOKIE[$namespace . '_luid'])) {
            $luid = sanitize_text_field(wp_unslash($_COOKIE[$namespace . '_luid']));
        }

        // LUID is required — always present from SDK cookie
        if (empty($luid)) {
            return;
        }

        $this->send_form_submit_event($entry, $form, $client_pid, $luid);
    }

    /**
     * دریافت لیست فرایند فروش‌ها
     */
    private function get_pipelines_list() {
        $response = xcrm_pipelines()->get_pipelines();
        if (isset($response['success']) && $response['success']) {
            if (isset($response['data']['results'])) {
                return $response['data']['results'];
            }
            if (isset($response['data']) && is_array($response['data'])) {
                return $response['data'];
            }
        }
        return [];
    }

    /**
     * دریافت لیست گروه‌ها
     */
    private function get_groups_list() {
        $response = xcrm_pipelines()->get_groups();
        if (isset($response['success']) && $response['success']) {
            if (isset($response['data']['results'])) {
                return $response['data']['results'];
            }
            if (isset($response['data']) && is_array($response['data'])) {
                return $response['data'];
            }
        }
        return [];
    }

    /**
     * دریافت مراحل یک فرایند فروش
     */
    private function get_stages_list($pipeline_id) {
        $response = xcrm_pipelines()->get_stages($pipeline_id);
        if (isset($response['success']) && $response['success'] && isset($response['data']['results'])) {
            return $response['data']['results'];
        }
        return [];
    }

    /**
     * دریافت مقدار فیلد از entry
     */
    private function get_field_value($entry, $field_id) {
        if (empty($field_id)) {
            return '';
        }

        $value = rgar($entry, $field_id);
        return is_string($value) ? sanitize_text_field($value) : '';
    }

    /**
     * ارسال رویداد form_submit
     */
    private function send_form_submit_event($entry, $form, $client_pid = '', $luid = '') {
        try {
            $events = xcrm_events();
            if (!$events) {
                return;
            }

            if (empty($luid)) {
                return;
            }

            $user = is_user_logged_in() ? wp_get_current_user() : null;
            $company_pid = get_option('xcrm_company_id', '');

            $event = [
                'company_pid' => (int) $company_pid,
                'luid' => $luid,
                'client_pid' => $client_pid !== '' ? (string) $client_pid : null,
                'session_id' => '',
                'event_name' => 'form_submit',
                'event_time' => gmdate('c'),
                'device' => [
                    'platform' => 'web',
                    'os' => ['name' => '', 'version' => ''],
                    'browser' => ['name' => '', 'version' => ''],
                    'manufacturer' => '',
                    'model' => '',
                    'carrier' => '',
                ],
                'location' => [
                    'ip' => '',
                    'country' => '',
                    'city' => '',
                ],
                'marketing' => [
                    'channel' => '',
                    'utm' => ['source' => '', 'medium' => '', 'campaign' => ''],
                    'campaign_id' => '',
                    'journey_id' => '',
                ],
                'dynamic' => [
                    'event_properties' => [
                        'form_name'    => $form['title'] ?? '',
                        'form_id'      => (string) ($entry['form_id'] ?? ''),
                        'url'          => $this->get_current_url(),
                        'fields_count' => count($entry) - 4,
                        'success'      => ($entry['status'] === 'active'),
                    ],
                    'user_attributes' => [
                        'client_pid'  => $client_pid !== '' ? (string) $client_pid : null,
                        'CUID'        => $user ? (string) $user->ID : '',
                        'name'        => $user ? $user->display_name : '',
                        'first_name'  => $user ? $user->first_name : '',
                        'last_name'   => $user ? $user->last_name : '',
                        'email'       => $user ? $user->user_email : '',
                        'phone'       => $user ? (get_user_meta($user->ID, 'xcrm_phone', true) ?: '') : '',
                        'gender'      => '',
                        'city'        => '',
                        'country'     => '',
                    ],
                ],
            ];

            $events->track('form_submit', $event);
        } catch (\Throwable $e) {
            // silent fail
        }
    }

    private function get_current_url() {
        if (isset($_SERVER['REQUEST_URI'])) {
            return set_url_scheme(home_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))));
        }
        return '';
    }
}
