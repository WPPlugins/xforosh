<?php
if (!defined('WPINC')) {
    die;
}

abstract class XCRM_Adapter {

    abstract public function register_hooks();

    abstract public function get_name();

    /**
     * Register an action hook with error isolation.
     * If callback throws, site continues working normally.
     */
    protected function safe_hook($hook, $callback, $priority = 10, $accepted_args = 1) {
        $self = $this;
        XCRM_Log::event('hook', 'registered', [
            'adapter'  => $this->get_name(),
            'hook'     => (string) $hook,
            'callback' => (string) $callback,
            'priority' => (int) $priority,
        ]);
        add_action($hook, function () use ($self, $callback, $accepted_args, $hook) {
            XCRM_Log::event('hook', 'fired', [
                'adapter'  => $self->get_name(),
                'hook'     => (string) $hook,
                'callback' => (string) $callback,
                'args'     => func_num_args(),
            ]);
            try {
                $args = func_get_args();
                call_user_func_array([$self, $callback], array_slice($args, 0, $accepted_args));
                XCRM_Log::event('hook', 'callback_ok', [
                    'adapter'  => $self->get_name(),
                    'hook'     => (string) $hook,
                    'callback' => (string) $callback,
                ]);
            } catch (\Throwable $e) {
                XCRM_Log::event('hook', 'callback_exception', [
                    'adapter'  => $self->get_name(),
                    'hook'     => (string) $hook,
                    'callback' => (string) $callback,
                    'error'    => $e->getMessage(),
                ]);
                if (defined('XCRM_DEBUG') && XCRM_DEBUG) {
                    error_log('[XCRM] Hook error (' . $hook . ' → ' . $callback . '): ' . $e->getMessage());
                }
                // Silent fail — never break site functionality
            }
        }, $priority, $accepted_args);
    }

    /**
     * Unified: customer info → client_pid.
     *
     * Accepts:
     * - array  (client_pid, user_id, first_name, last_name, email, phone, CUID, source, ...)
     * - WP_User
     * - WC_Order (or any object with get_billing_email)
     *
     * If client_pid missing → registers customer in XCRM → returns PID.
     *
     * @return string client_pid or ''
     */
    protected function ensure_client_pid($customer) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return '';
        }

        $data = $this->normalize_customer($customer);

        if (!empty($data['client_pid'])) {
            return (string) $data['client_pid'];
        }

        if (!empty($data['user_id'])) {
            $pid = get_user_meta($data['user_id'], 'xcrm_client_pid', true);
            if (!empty($pid)) {
                return (string) $pid;
            }
        }

        if ($this->has_identity($data)) {
            $registered = $this->register_customer($data);
            $pid = $registered['client_pid'] ?: '';
            $client_id = $registered['client_id'] ?: null;

            if (!empty($pid) && !empty($data['user_id'])) {
                update_user_meta($data['user_id'], 'xcrm_client_pid', $pid);
            }
            if (!empty($client_id) && !empty($data['user_id'])) {
                update_user_meta($data['user_id'], 'xcrm_client_id', $client_id);
            }

            return $pid ? (string) $pid : '';
        }

        return '';
    }

    /**
     * Normalize any customer input to a common array.
     */
    protected function normalize_customer($customer) {
        $empty = [
            'client_pid' => '',
            'user_id'    => 0,
            'first_name' => '',
            'last_name'  => '',
            'full_name'  => '',
            'email'      => '',
            'phone'      => '',
            'CUID'       => '',
            'source'     => '',
            'gender'     => '',
            'city'       => '',
            'country'    => '',
        ];

        if (empty($customer)) {
            return $empty;
        }

        if ($customer instanceof WP_User) {
            return $this->customer_from_user($customer);
        }

        if (is_object($customer) && method_exists($customer, 'get_billing_email')) {
            return $this->customer_from_order($customer);
        }

        if (is_array($customer)) {
            $data = array_merge($empty, $customer);

            $data['client_pid'] = ($data['client_pid'] !== null && $data['client_pid'] !== '')
                ? (string) $data['client_pid']
                : '';
            $data['user_id']    = (int) ($data['user_id'] ?? 0);
            $data['first_name'] = (string) ($data['first_name'] ?? '');
            $data['last_name']  = (string) ($data['last_name'] ?? '');
            $data['email']      = (string) ($data['email'] ?? '');
            $data['phone']      = (string) ($data['phone'] ?? '');
            $data['CUID']       = ($data['CUID'] !== null && $data['CUID'] !== '')
                ? (string) $data['CUID']
                : ($data['user_id'] > 0 ? (string) $data['user_id'] : '');
            $data['source']     = (string) ($data['source'] ?? '');
            $data['full_name']  = (string) ($data['full_name'] ?? '');
            $data['gender']     = (string) ($data['gender'] ?? '');
            $data['city']       = (string) ($data['city'] ?? '');
            $data['country']    = (string) ($data['country'] ?? '');

            if ($data['full_name'] === '') {
                $data['full_name'] = trim($data['first_name'] . ' ' . $data['last_name']);
            }
            if ($data['full_name'] === '') {
                $data['full_name'] = $data['email'] ?: $data['phone'];
            }

            return $data;
        }

        return $empty;
    }

    protected function customer_from_user(WP_User $user) {
        $first = $user->first_name ?: '';
        $last  = $user->last_name ?: '';
        $full  = trim($first . ' ' . $last);
        if ($full === '') {
            $full = $user->display_name ?: $user->user_email;
        }

        return [
            'client_pid' => (string) (get_user_meta($user->ID, 'xcrm_client_pid', true) ?: ''),
            'user_id'    => (int) $user->ID,
            'first_name' => $first,
            'last_name'  => $last,
            'full_name'  => $full,
            'email'      => (string) $user->user_email,
            'phone'      => (string) (get_user_meta($user->ID, 'xcrm_phone', true) ?: ''),
            'CUID'       => (string) $user->ID,
            'source'     => 'wordpress',
            'gender'     => (string) (get_user_meta($user->ID, 'xcrm_gender', true) ?: ''),
            'city'       => (string) (get_user_meta($user->ID, 'xcrm_city', true) ?: ''),
            'country'    => (string) (get_user_meta($user->ID, 'xcrm_country', true) ?: ''),
        ];
    }

    protected function customer_from_order($order) {
        $customer_id = (int) $order->get_customer_id();
        $first = $order->get_billing_first_name() ?: '';
        $last  = $order->get_billing_last_name() ?: '';
        $full  = trim($first . ' ' . $last);
        if ($full === '') {
            $full = $order->get_billing_email() ?: $order->get_billing_phone();
        }

        $pid = '';
        if ($customer_id > 0) {
            $pid = (string) (get_user_meta($customer_id, 'xcrm_client_pid', true) ?: '');
        }

        return [
            'client_pid' => $pid,
            'user_id'    => $customer_id,
            'first_name' => $first,
            'last_name'  => $last,
            'full_name'  => $full,
            'email'      => (string) $order->get_billing_email(),
            'phone'      => (string) $order->get_billing_phone(),
            'CUID'       => $customer_id > 0 ? (string) $customer_id : '',
            'source'     => 'woocommerce_order',
            'gender'     => '',
            'city'       => (string) $order->get_billing_city(),
            'country'    => (string) $order->get_billing_country(),
        ];
    }

    /**
     * Build customer array for server events from current context + optional order.
     */
    protected function build_event_customer($order = null) {
        if ($order) {
            return $this->customer_from_order($order);
        }

        $user = is_user_logged_in() ? wp_get_current_user() : null;
        if ($user && $user->ID) {
            return $this->customer_from_user($user);
        }

        return $this->normalize_customer(null);
    }

    /**
     * Customer attributes for event payload.
     */
    protected function customer_to_attributes(array $data, $client_pid = null) {
        $pid = ($client_pid !== null && $client_pid !== '')
            ? (string) $client_pid
            : (string) ($data['client_pid'] ?? '');

        return [
            'client_pid'  => $pid !== '' ? $pid : null,
            'CUID'        => (string) ($data['CUID'] ?? ''),
            'name'        => (string) ($data['full_name'] ?? ''),
            'first_name'  => (string) ($data['first_name'] ?? ''),
            'last_name'   => (string) ($data['last_name'] ?? ''),
            'email'       => (string) ($data['email'] ?? ''),
            'phone'       => (string) ($data['phone'] ?? ''),
            'gender'      => (string) ($data['gender'] ?? ''),
            'city'        => (string) ($data['city'] ?? ''),
            'country'     => (string) ($data['country'] ?? ''),
        ];
    }

    private function has_identity(array $data) {
        return !empty($data['email']) || !empty($data['phone']);
    }

    /**
     * Register customer in XCRM.
     * @return array{client_id: mixed, client_pid: string}
     */
    private function register_customer(array $data) {
        if (!function_exists('xcrm_client') || !xcrm_client()) {
            return ['client_id' => null, 'client_pid' => ''];
        }

        $full_name = $data['full_name'] ?: trim($data['first_name'] . ' ' . $data['last_name']);
        if ($full_name === '') {
            $full_name = $data['email'] ?: $data['phone'];
        }

        if ($full_name === '' && empty($data['email']) && empty($data['phone'])) {
            return ['client_id' => null, 'client_pid' => ''];
        }

        try {
            $payload = [
                'full_name'  => $full_name,
                'first_name' => $data['first_name'],
                'last_name'  => $data['last_name'],
                'source'     => $data['source'] !== '' ? $data['source'] : 'wordpress',
            ];

            // Pass LUID so Django can find existing client
            $namespace = get_option('xcrm_namespace', 'xcrm');
            if (!empty($_COOKIE[$namespace . '_luid'])) {
                $payload['luid'] = sanitize_text_field(wp_unslash($_COOKIE[$namespace . '_luid']));
            }

            if (!empty($data['email'])) {
                $payload['email'] = $data['email'];
            }
            if (!empty($data['phone'])) {
                $payload['phone'] = $data['phone'];
            }
            if (!empty($data['CUID'])) {
                $payload['CUID'] = (string) $data['CUID'];
            }
            if (!empty($data['gender'])) {
                $payload['gender'] = $data['gender'];
            }
            if (!empty($data['city'])) {
                $payload['city'] = $data['city'];
            }
            if (!empty($data['country'])) {
                $payload['country'] = $data['country'];
            }

            $response = xcrm_client()->register($payload);

            if (!isset($response['success']) || !$response['success']) {
                return ['client_id' => null, 'client_pid' => ''];
            }

            $client_id = $response['data']['id'] ?? null;
            $pid = $response['data']['PID']
                ?? $response['data']['public_client_id']
                ?? '';

            return [
                'client_id'  => $client_id,
                'client_pid' => $pid ? (string) $pid : '',
            ];
        } catch (\Throwable $e) {
            return ['client_id' => null, 'client_pid' => ''];
        }
    }

    /**
     * Enqueue an event for durable background delivery.
     *
     * IMPORTANT (performance): this runs on hot WooCommerce/customer hooks and
     * must NEVER perform remote HTTP. It builds the envelope locally and
     * pushes a bounded queue job; XCRM_Queue's WP-Cron worker delivers it.
     *
     * @param string      $event_name
     * @param array       $event_properties
     * @param object|null $order
     * @param array       $options {meta_key: string}
     * @return bool true when the job is queued (or already queued as a duplicate)
     */
    protected function send_event($event_name, $event_properties = [], $order = null, $options = []) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            XCRM_Perf::increment('events_dropped_no_consent');
            XCRM_Log::event('send_event', 'DROP no_consent', ['event' => (string) $event_name]);
            return false;
        }

        try {
            $company_pid = get_option('xcrm_company_id', '');

            // Read LUID from cookie (set by SDK)
            $namespace = get_option('xcrm_namespace', 'xcrm');
            $luid = '';
            if (!empty($_COOKIE[$namespace . '_luid'])) {
                $luid = sanitize_text_field(wp_unslash($_COOKIE[$namespace . '_luid']));
            }

            // LUID is required — always present from SDK cookie
            if (empty($luid)) {
                XCRM_Perf::increment('events_dropped_no_luid');
                XCRM_Log::event('send_event', 'DROP no_luid', [
                    'event'    => (string) $event_name,
                    'cookie'   => $namespace . '_luid',
                    'has_cookie_key' => isset($_COOKIE[$namespace . '_luid']),
                ]);
                return false;
            }

            // Resolve client_pid from LOCAL sources only (order meta / user meta).
            // Remote registration happens in the queue worker when needed.
            $client_pid = '';
            $customer = null;
            if ($order && is_object($order) && method_exists($order, 'get_meta')) {
                $client_pid = (string) $order->get_meta('_xcrm_client_pid');
            }

            if (empty($client_pid)) {
                $customer = $this->build_event_customer($order);
                $client_pid = $this->local_client_pid($customer);
            }

            $event = [
                'company_pid' => (int) $company_pid,
                'luid' => $luid,
                'client_pid' => $client_pid !== '' ? (string) $client_pid : null,
                'session_id' => '',
                'event_name' => $event_name,
                'event_time' => gmdate('c'),

                'device' => [
                    'platform' => 'web',
                    'os' => [
                        'name' => '',
                        'version' => '',
                    ],
                    'browser' => [
                        'name' => '',
                        'version' => '',
                    ],
                    'manufacturer' => '',
                    'model' => '',
                    'carrier' => '',
                ],

                'location' => [
                    'ip' => $this->get_client_ip(),
                    'country' => '',
                    'city' => '',
                ],

                'marketing' => [
                    'channel' => 'wordpress',
                    'utm' => [
                        'source' => '',
                        'medium' => '',
                        'campaign' => '',
                    ],
                    'campaign_id' => '',
                    'journey_id' => '',
                ],

                'dynamic' => [
                    'event_properties' => $event_properties,
                    'user_attributes' => $this->customer_to_attributes(
                        $order ? $this->customer_from_order($order) : $this->normalize_customer(null),
                        $client_pid
                    ),
                ],
            ];

            $payload_ctx = [
                'customer'       => $customer,
                'client_register'=> null,
                'order_id'       => ($order && is_object($order) && method_exists($order, 'get_id')) ? (int) $order->get_id() : null,
                'meta_key'       => !empty($options['meta_key']) ? (string) $options['meta_key'] : null,
                'user_id'        => 0,
            ];

            // Durable queue capture: DB insert only — NO HTTP from this
            // hook. The batch worker resolves identity and delivers later.
            $result = XCRM_Event_Factory::enqueue($event_name, $event, $payload_ctx);

            XCRM_Log::event('send_event', 'enqueue_result', [
                'event'   => (string) $event_name,
                'result'  => (string) $result,
                'luid'    => substr($luid, 0, 12) . '…',
                'pid'     => $client_pid !== '' ? 'set' : 'empty',
                'order'   => $order ? (int) $order->get_id() : 0,
                'company' => (int) $company_pid,
            ]);

            // 'dropped'/'rejected' are the only failures; 'inserted'/'duplicate'
            // both mean the event is durably queued.
            return $result !== 'dropped' && $result !== 'rejected';
        } catch (\Throwable $e) {
            XCRM_Perf::increment('events_dropped_exception');
            XCRM_Log::event('send_event', 'DROP exception', [
                'event' => (string) $event_name,
                'error' => $e->getMessage(),
            ]);
            if (defined('XCRM_DEBUG') && XCRM_DEBUG) {
                error_log('[XCRM] send_event enqueue error (' . $event_name . '): ' . $e->getMessage());
            }
            return false;
        }
    }

    /**
     * Worker-side resolution: local pid lookup, remote register only when
     * genuinely missing (safe — runs in background, not on a page request).
     */
    public function resolve_client_pid($customer) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return '';
        }
        try {
            return $this->ensure_client_pid($customer);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** Local-only pid lookup (order meta already checked by caller). */
    private function local_client_pid($customer) {
        $data = $this->normalize_customer($customer);
        if (!empty($data['client_pid'])) {
            return (string) $data['client_pid'];
        }
        if (!empty($data['user_id'])) {
            $pid = get_user_meta($data['user_id'], 'xcrm_client_pid', true);
            if (!empty($pid)) {
                return (string) $pid;
            }
        }
        return '';
    }

    private function get_client_ip() {
        $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER[$key]));
                $parts = explode(',', $ip);
                return trim($parts[0]);
            }
        }
        return '';
    }
}

class XCRM_Adapter_Manager {
    private static $instance = null;
    private $adapters = [];

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register(XCRM_Adapter $adapter) {
        $this->adapters[$adapter->get_name()] = $adapter;
    }

    public function init_all() {
        foreach ($this->adapters as $adapter) {
            $adapter->register_hooks();
        }
    }

    public function get_adapter($name) {
        return isset($this->adapters[$name]) ? $this->adapters[$name] : null;
    }
}

function xcrm_register_adapter(XCRM_Adapter $adapter) {
    XCRM_Adapter_Manager::get_instance()->register($adapter);
}

function xcrm_adapter_manager() {
    return XCRM_Adapter_Manager::get_instance();
}
