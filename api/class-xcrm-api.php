<?php
if (!defined('WPINC')) {
    die;
}

/**
 * XCRM HTTP client.
 *
 * Operation profiles (timeout is the WP HTTP API *total* request timeout —
 * WP does not expose a separate connect timeout):
 *
 *   auth         10s  critical auth/admin-config calls; bypass circuit breaker.
 *   interactive  8s   admin AJAX the operator is waiting on; cached reads.
 *   background   15s  queue-worker delivery (off the page-request path).
 *   fast         5s   health/verification probes.
 *
 * Retry policy:
 *   - GET only, max 1 retry, only on transport failure or 5xx.
 *   - POST/PUT/DELETE are NEVER retried here (duplicate-purchase safety);
 *     durable retries are the queue's job with dedupe keys.
 *   - 429 is surfaced with Retry-After — callers/queue back off.
 *   - 4xx (validation/auth) are never retried.
 *
 * Circuit breaker: repeated transport/5xx/429 failures open the breaker so
 * normal calls short-circuit in microseconds instead of pinning PHP workers.
 * `auth` profile bypasses it (login must always be attempted).
 */
class XCRM_API {
    private static $instance = null;
    private $base_url;
    private $api_key;
    private $token;

    /** Profile → total timeout seconds (documented above). */
    private static $timeouts = [
        'auth'        => 10,
        'interactive' => 8,
        'background'  => 15,
        'fast'        => 5,
        'events'      => 10, // outbox batch delivery (worker settings request_timeout)
    ];

    const MAX_RESPONSE_BYTES = 2097152; // 2MB safety cap
    const GET_RETRY_DELAY_MS = 300;

    /**
     * Timeout for a profile: the outbox batch profile ('events') follows
     * the worker's attempt timeouts (first attempt / request_timeout
     * fallback); other profiles keep the fixed documented table.
     */
    private function timeout_for($profile) {
        if ($profile === 'events' && class_exists('XCRM_Event_Queue_Worker')) {
            $settings = XCRM_Event_Queue_Worker::settings();
            if (!empty($settings['attempt_timeouts'][0])) {
                return (int) $settings['attempt_timeouts'][0];
            }
            if (!empty($settings['request_timeout'])) {
                return (int) $settings['request_timeout'];
            }
        }
        return self::$timeouts[$profile] ?? 8;
    }

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->base_url = rtrim(defined('XCRM_API_URL') ? XCRM_API_URL : 'https://xcrmforosh.com', '/') . '/api2/v1';
        // $this->base_url = rtrim(defined('XCRM_API_URL') ? XCRM_API_URL : 'http://127.0.0.1:8000', '/') . '/api2/v1';
        
        $this->load_credentials();
    }

    private function load_credentials() {
        $this->api_key = get_option('xcrm_api_key', '');
        $this->token = get_option('xcrm_token', '');
    }

    public function set_credentials($api_key, $token = '') {
        $this->api_key = $api_key;
        $this->token = $token;
        update_option('xcrm_api_key', $api_key);
        update_option('xcrm_token', $token);
    }

    // ── Public verbs ──────────────────────────────────────────

    public function get($endpoint, $params = [], $use_api_key = false) {
        // Category C — cached analytics/metadata reads with stale fallback.
        if (strpos($endpoint, 'stats/') === 0 || strpos($endpoint, 'groups/') === 0 || strpos($endpoint, 'analytics/') === 0) {
            $parts = XCRM_Cache::key_parts([
                get_option('xcrm_company_id', ''),
                (bool) get_option('xcrm_use_fake_data', false),
                $endpoint,
                $params,
            ]);
            $ttl = XCRM_Cache::ttl_for($endpoint);
            return XCRM_Cache::remember($parts, $ttl, function () use ($endpoint, $params, $use_api_key) {
                return $this->request('GET', $endpoint, $params, $use_api_key, 'interactive');
            });
        }
        return $this->request('GET', $endpoint, $params, $use_api_key, 'interactive');
    }

    /**
     * @param int|null $timeout total-request override (seconds); null = profile default
     */
    public function post($endpoint, $data = [], $use_api_key = false, $profile = 'background', $timeout = null) {
        return $this->request('POST', $endpoint, $data, $use_api_key, $profile, $timeout);
    }

    public function post_with_jwt($endpoint, $jwt, $data = [], $extra_headers = [], $profile = 'auth') {
        return $this->request_with_jwt('POST', $endpoint, $jwt, $data, $extra_headers, $profile);
    }

    public function put($endpoint, $data = [], $use_api_key = false, $profile = 'interactive') {
        return $this->request('PUT', $endpoint, $data, $use_api_key, $profile);
    }

    public function delete($endpoint, $use_api_key = false, $profile = 'interactive') {
        return $this->request('DELETE', $endpoint, [], $use_api_key, $profile);
    }

    // ── Transport ─────────────────────────────────────────────

    /**
     * @param string $profile auth|interactive|background|fast|events
     * @param int|null $timeout total-request override (seconds) — the outbox
     *        worker's per-attempt 10/20/40s cycle; null keeps the profile default.
     */
    public function request($method, $endpoint, $data = [], $use_api_key = false, $profile = 'interactive', $timeout = null) {
        $url = $this->base_url . '/' . ltrim($endpoint, '/');
        $is_get = ($method === 'GET');
        $source = $this->source_hint();

        // Circuit breaker: skip noncritical calls while the backend is down.
        $breaker_mode = ($profile === 'auth') ? 'critical' : 'normal';
        if (!XCRM_Perf::breaker_allow($breaker_mode)) {
            XCRM_Perf::record_request($this->category_for($endpoint), 'circuit_open', 0, $source);
            return [
                'success'    => false,
                'circuit_open' => true,
                'error'      => 'xcrm_circuit_open',
                'message'    => 'XCRM backend temporarily unavailable (circuit open)',
                'http_code'  => 0,
            ];
        }

        if ($is_get && !empty($data)) {
            $url .= '?' . http_build_query($data);
        }

        $args = [
            'method'              => $method,
            'timeout'             => $timeout ? (int) $timeout : $this->timeout_for($profile),
            'headers'             => $this->get_headers($use_api_key),
            'limit_response_size' => self::MAX_RESPONSE_BYTES,
            'redirection'         => 0,
        ];
        // Correlation id — ties WP-side metrics to backend logs (no PII).
        $request_id = bin2hex(random_bytes(8));
        $args['headers']['X-Request-Id'] = $request_id;

        if (!empty($data) && in_array($method, ['POST', 'PUT'], true)) {
            $args['body'] = wp_json_encode($data);
            $args['headers']['Content-Type'] = 'application/json';
        }

        $attempts = $is_get ? 2 : 1; // GET: one transport-level retry only
        $response = null;
        $wp_error = null;

        for ($try = 0; $try < $attempts; $try++) {
            if ($try > 0) {
                usleep(self::GET_RETRY_DELAY_MS * 1000);
            }
            $t0 = microtime(true);
            $response = wp_remote_request($url, $args);
            $duration_ms = (int) round((microtime(true) - $t0) * 1000);

            if (is_wp_error($response)) {
                $wp_error = $response;
                $is_timeout = (strpos($response->get_error_code(), 'http_request_timeout') !== false)
                    || (strpos($response->get_error_message(), 'timed out') !== false);
                $status = $is_timeout ? 'timeout' : 'error';
                XCRM_Perf::record_request($this->category_for($endpoint), $status, $duration_ms, $source);
                // Transport failure on a GET is worth one retry; POST is not retried.
                continue;
            }

            $status_code = (int) wp_remote_retrieve_response_code($response);
            $body = (string) wp_remote_retrieve_body($response);

            $http_status = $status_code >= 500 ? 'http_5xx'
                : ($status_code === 429 ? 'http_429'
                : ($status_code >= 400 ? 'http_4xx' : 'ok'));
            XCRM_Perf::record_request($this->category_for($endpoint), $http_status, $duration_ms, $source);

            if ($is_get && $status_code >= 500 && $try < $attempts - 1) {
                continue; // retry 5xx on GET once
            }

            return $this->parse_response($body, $status_code, $response, $request_id);
        }

        // Exhausted (WP_Error path).
        $breaker_mode2 = ($profile === 'auth') ? 'critical' : 'normal';
        if ($breaker_mode2 === 'normal') {
            XCRM_Perf::breaker_on_failure('transport', null);
        }
        $message = $wp_error ? $wp_error->get_error_message() : 'transport_failure';
        return [
            'success'     => false,
            'error'       => $message,
            'message'     => $this->humanize_transport_error($message),
            'http_code'   => 0,
            'request_id'  => $request_id,
            'retryable'   => true,
        ];
    }

    /**
     * @param string $profile auth|interactive|background|fast
     */
    public function request_with_jwt($method, $endpoint, $jwt, $data = [], $extra_headers = [], $profile = 'auth') {
        $url = $this->base_url . '/' . ltrim($endpoint, '/');

        $breaker_mode = ($profile === 'auth') ? 'critical' : 'normal';
        if (!XCRM_Perf::breaker_allow($breaker_mode)) {
            XCRM_Perf::record_request($this->category_for($endpoint), 'circuit_open', 0, 'auth');
            return [
                'success'      => false,
                'circuit_open' => true,
                'error'        => 'xcrm_circuit_open',
                'message'      => 'XCRM backend temporarily unavailable (circuit open)',
                'http_code'    => 0,
            ];
        }

        $request_id = bin2hex(random_bytes(8));
        $headers = array_merge([
            'Authorization' => 'Bearer ' . $jwt,
            'Content-Type'  => 'application/json',
            'X-Request-Id'  => $request_id,
        ], (array) $extra_headers);

        $args = [
            'method'              => $method,
            'timeout'             => self::$timeouts[$profile] ?? 10,
            'headers'             => $headers,
            'limit_response_size' => self::MAX_RESPONSE_BYTES,
            'redirection'         => 0,
        ];
        if (!empty($data)) {
            $args['body'] = wp_json_encode($data);
        }

        $t0 = microtime(true);
        $response = wp_remote_request($url, $args);
        $duration_ms = (int) round((microtime(true) - $t0) * 1000);

        if (is_wp_error($response)) {
            XCRM_Perf::record_request($this->category_for($endpoint), 'error', $duration_ms, 'auth');
            if ($breaker_mode === 'normal') {
                XCRM_Perf::breaker_on_failure('transport', null);
            }
            return [
                'success'    => false,
                'error'      => $response->get_error_message(),
                'message'    => $this->humanize_transport_error($response->get_error_message()),
                'http_code'  => 0,
                'request_id' => $request_id,
                'retryable'  => true,
            ];
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $http_status = $status_code >= 500 ? 'http_5xx'
            : ($status_code === 429 ? 'http_429'
            : ($status_code >= 400 ? 'http_4xx' : 'ok'));
        XCRM_Perf::record_request($this->category_for($endpoint), $http_status, $duration_ms, 'auth');

        return $this->parse_response($body, $status_code, $response, $request_id);
    }

    // ── Parsing ───────────────────────────────────────────────

    private function parse_response($body, $status_code, $response, $request_id) {
        $decoded = json_decode($body, true);

        if ($body !== '' && $decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success'    => false,
                'error'      => 'Invalid JSON response',
                'message'    => 'پاسخ نامعتبر از سرور دریافت شد',
                'http_code'  => $status_code,
                'request_id' => $request_id,
                'retryable'  => $status_code >= 500,
            ];
        }
        if ($decoded === null) {
            $decoded = []; // empty body on 204-style responses
        }

        $is_success = ($status_code >= 200 && $status_code < 300);

        $message = '';
        $error_data = null;
        if (!$is_success) {
            if (isset($decoded['message']) && is_string($decoded['message'])) {
                $message = $decoded['message'];
            } elseif (isset($decoded['detail']) && is_string($decoded['detail'])) {
                $message = $decoded['detail'];
            } else {
                $errors = [];
                foreach ((array) $decoded as $value) {
                    if (is_array($value)) {
                        foreach ($value as $msg) {
                            if (is_string($msg)) {
                                $errors[] = $msg;
                            }
                        }
                    }
                }
                if (!empty($errors)) {
                    $message = implode(' | ', $errors);
                }
            }
            $error_data = $decoded;
        }

        // Circuit breaker bookkeeping for HTTP statuses.
        if ($is_success) {
            XCRM_Perf::breaker_on_success();
        } elseif ($status_code === 429) {
            $retry_after = (int) wp_remote_retrieve_header($response, 'retry-after');
            XCRM_Perf::breaker_on_failure('http_429', 429, $retry_after ?: null);
        } elseif ($status_code >= 500) {
            XCRM_Perf::breaker_on_failure('http_5xx', $status_code);
        }

        $result = [
            'success'    => $is_success,
            'status'     => $decoded['status'] ?? ($is_success ? 'success' : 'error'),
            'message'    => $message,
            'data'       => $decoded['data'] ?? [],
            'error'      => $error_data,
            'http_code'  => $status_code,
            'request_id' => $request_id,
            // Raw decoded body — needed for endpoints whose fields sit at the
            // top level (e.g. SimpleJWT token/refresh → {access, refresh}).
            'payload'    => $decoded,
        ];

        if ($status_code === 429) {
            $retry_after = (int) wp_remote_retrieve_header($response, 'retry-after');
            if ($retry_after > 0) {
                $result['retry_after'] = $retry_after;
            }
        }

        return $result;
    }

    private function humanize_transport_error($message) {
        $lower = strtolower((string) $message);
        if (strpos($lower, 'timed out') !== false || strpos($lower, 'timeout') !== false) {
            return 'پاسخ سرور XForosh دریافت نشد (timeout)';
        }
        if (strpos($lower, 'resolve') !== false || strpos($lower, 'connect') !== false) {
            return 'ارتباط با سرور XForosh برقرار نشد';
        }
        return 'خطا در ارتباط با سرور XForosh';
    }

    private function category_for($endpoint) {
        $endpoint = (string) $endpoint;
        if (strpos($endpoint, 'auth/') === 0 || strpos($endpoint, 'companies/api-keys') === 0) {
            return 'auth';
        }
        if (strpos($endpoint, 'stats/') === 0) {
            return 'stats';
        }
        if (strpos($endpoint, 'groups/') === 0) {
            return 'groups';
        }
        if (strpos($endpoint, 'events/') === 0) {
            return 'events';
        }
        if (strpos($endpoint, 'clients') === 0) {
            return 'clients';
        }
        return 'other';
    }

    private function source_hint() {
        if (defined('DOING_CRON') && DOING_CRON) {
            return 'cron.queue';
        }
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return 'admin.ajax';
        }
        return 'web';
    }

    // ── Legacy helpers ────────────────────────────────────────

    public function get_error_message($response) {
        if (isset($response['message']) && !empty($response['message'])) {
            return $response['message'];
        }
        if (isset($response['error']['details'])) {
            return $response['error']['details'];
        }
        if (isset($response['error']) && is_string($response['error'])) {
            return $response['error'];
        }

        if (isset($response['error']) && is_array($response['error'])) {
            $errors = [];
            foreach ($response['error'] as $value) {
                if (is_array($value)) {
                    foreach ($value as $msg) {
                        if (is_string($msg)) {
                            $errors[] = $msg;
                        }
                    }
                } elseif (is_string($value)) {
                    $errors[] = $value;
                }
            }
            if (!empty($errors)) {
                return implode(' | ', $errors);
            }
        }

        return 'خطای ناشناخته';
    }

    private function get_headers($use_api_key = false) {
        $headers = [];
        if ($use_api_key) {
            $api_key = get_option('xcrm_api_key', '');
            if (!empty($api_key)) {
                $headers[defined('XCRM_API_KEY_HEADER') ? XCRM_API_KEY_HEADER : 'X-API-Key'] = $api_key;
            }
        }
        return $headers;
    }

    public function is_connected() {
        return !empty($this->api_key);
    }

    public function get_base_url() {
        return $this->base_url;
    }
}
