<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Background job handlers executed by XCRM_Queue::run() (WP-Cron worker).
 * All remote calls here happen off the customer-facing request path.
 *
 * Result contract:
 *   ['ok' => true]
 *   ['ok' => false, 'dead' => true,  'error' => ...]  permanent → dead-letter
 *   ['ok' => false, 'dead' => false, 'error' => ...]  retryable → backoff
 *   ['ok' => false, 'dead' => false, 'error' => ..., 'delay' => N] retry after N seconds
 */


class XCRM_Worker {

    /**
     * Deliver one behavioral event.
     *
     * Payload:
     *   event_name  string
     *   envelope    array  full events/ingest envelope (client_pid may be '')
     *   customer    array|null  normalized customer for pid resolution (Woo)
     *   client_register array|null  explicit clients/ payload (GravityForms)
     *   order_id    int|null
     *   meta_key    string|null  order meta to mark after backend acceptance
     */
    public static function handle_event(array $payload) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return ['ok' => true]; // consent withdrawn — drop quietly, no retry storm
        }

        $envelope = isset($payload['envelope']) && is_array($payload['envelope']) ? $payload['envelope'] : null;
        if (!$envelope || empty($envelope['event_name'])) {
            return ['ok' => false, 'dead' => true, 'error' => 'missing_envelope'];
        }
        if (empty($envelope['luid'])) {
            return ['ok' => false, 'dead' => true, 'error' => 'missing_luid'];
        }

        $order_id = !empty($payload['order_id']) ? (int) $payload['order_id'] : null;
        $meta_key = !empty($payload['meta_key']) ? (string) $payload['meta_key'] : null;

        // Resolve client_pid in the background (may register the customer once).
        if (!empty($payload['client_register']) && is_array($payload['client_register'])) {
            // GravityForms: always run the mapped register (applies pipeline/
            // stage/group assignment even when a pid is already known).
            $reg = self::register_client_payload($payload['client_register'], self::payload_user_id($payload));
            if (empty($reg['ok'])) {
                // Register failed — fail the whole job so register+event retry together.
                return self::classify($reg['response'] ?? []);
            }
            if (!empty($reg['pid'])) {
                $envelope['client_pid'] = $reg['pid'];
            }
        } elseif (empty($envelope['client_pid']) && !empty($payload['customer']) && is_array($payload['customer'])) {
            $adapter = xcrm_adapter_manager() ? xcrm_adapter_manager()->get_adapter('woocommerce') : null;
            if ($adapter && method_exists($adapter, 'resolve_client_pid')) {
                $pid = $adapter->resolve_client_pid($payload['customer']);
                if ($pid !== '') {
                    $envelope['client_pid'] = $pid;
                    if ($order_id && function_exists('wc_get_order')) {
                        $order = wc_get_order($order_id);
                        if ($order) {
                            $order->update_meta_data('_xcrm_client_pid', $pid);
                            $order->save();
                        }
                    }
                }
            }
        }

        $events = xcrm_events();
        if (!$events) {
            return ['ok' => false, 'dead' => true, 'error' => 'events_module_missing'];
        }

        $result = $events->track($payload['event_name'], $envelope);
        $classification = self::classify($result);

        if ($classification['ok'] && $meta_key && $order_id && function_exists('wc_get_order')) {
            // Mark delivered ONLY after backend acceptance.
            $order = wc_get_order($order_id);
            if ($order) {
                $order->update_meta_data($meta_key, 1);
                $order->save();
            }
        }

        return $classification;
    }

    /**
     * Register (or pre-register) a client — used by GravityForms and sync.
     * Payload: {data: {...clients/ payload...}, user_id: int}
     */
    public static function handle_register_client(array $payload) {
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : null;
        if (!$data) {
            return ['ok' => false, 'dead' => true, 'error' => 'missing_payload'];
        }
        $reg = self::register_client_payload($data, (int) ($payload['user_id'] ?? 0));
        if (empty($reg['ok'])) {
            return self::classify($reg['response'] ?? []);
        }
        return ['ok' => true];
    }

    /**
     * Sync one WP user with XCRM (register or update).
     * Payload: {user_id: int}
     */
    public static function handle_sync_user(array $payload) {
        $user_id = (int) ($payload['user_id'] ?? 0);
        if (!$user_id) {
            return ['ok' => false, 'dead' => true, 'error' => 'missing_user'];
        }
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return ['ok' => true];
        }
        $user = get_userdata($user_id);
        if (!$user) {
            return ['ok' => true]; // user deleted — nothing to sync
        }

        $client = xcrm_client();
        if (!$client) {
            return ['ok' => false, 'dead' => false, 'error' => 'client_module_missing'];
        }

        $full_name = trim($user->first_name . ' ' . $user->last_name);
        if ($full_name === '') {
            $full_name = $user->display_name;
        }
        $user_data = [
            'full_name'  => $full_name,
            'first_name' => $user->first_name,
            'last_name'  => $user->last_name,
            'CUID'       => (string) $user->ID,
            'email'      => $user->user_email,
            'phone'      => get_user_meta($user->ID, 'xcrm_phone', true) ?: '',
        ];

        $client_id = get_user_meta($user->ID, 'xcrm_client_id', true);
        try {
            if (empty($client_id)) {
                $user_data['source'] = 'wordpress';
                $response = $client->register($user_data);
                $classification = self::classify($response);
                if ($classification['ok'] && isset($response['data']['id'])) {
                    if (isset($response['data']['id'])) {
                        update_user_meta($user->ID, 'xcrm_client_id', $response['data']['id']);
                    }
                    if (isset($response['data']['PID'])) {
                        update_user_meta($user->ID, 'xcrm_client_pid', $response['data']['PID']);
                    }
                    delete_transient('xcrm_id_' . $user->ID); // identity cache invalidation
                }
                return $classification;
            }
            $response = $client->update($client_id, $user_data);
            $classification = self::classify($response);
            if ($classification['ok']) {
                delete_transient('xcrm_id_' . $user->ID);
            }
            return $classification;
        } catch (\Throwable $e) {
            return ['ok' => false, 'dead' => false, 'error' => 'exception: ' . substr($e->getMessage(), 0, 120)];
        }
    }

    // ── Outbox pre-batch helpers (XCRM_Event_Queue_Worker) ────

    /**
     * Resolve identity for an outbox event BEFORE it joins a delivery
     * batch: GravityForms client registration (with pipeline mapping)
     * and/or customer → client_pid resolution, exactly as the legacy
     * per-event worker did. Mutates $envelope (client_pid) in place.
     *
     * @param array $envelope full ingest envelope (by reference)
     * @param array $ctx      {client_register, customer, order_id, meta_key, user_id}
     * @return array{ok: bool, dead?: bool, error?: string}
     */
    public static function outbox_prepare_identity(array &$envelope, array $ctx) {
        if (!get_option(XCRM_CONSENT_OPTION, false)) {
            return ['ok' => false, 'dead' => true, 'error' => 'consent_withdrawn'];
        }
        if (empty($envelope['event_name'])) {
            return ['ok' => false, 'dead' => true, 'error' => 'missing_envelope'];
        }

        $order_id = !empty($ctx['order_id']) ? (int) $ctx['order_id'] : null;
        $meta_key = !empty($ctx['meta_key']) ? (string) $ctx['meta_key'] : null;

        if (!empty($ctx['client_register']) && is_array($ctx['client_register'])) {
            // GravityForms: always run the mapped register (applies
            // pipeline/stage/group assignment even when a pid is known).
            $reg = self::register_client_payload($ctx['client_register'], self::payload_user_id($ctx));
            if (empty($reg['ok'])) {
                return self::classify($reg['response'] ?? []);
            }
            if (!empty($reg['pid'])) {
                $envelope['client_pid'] = $reg['pid'];
            }
        } elseif (empty($envelope['client_pid']) && !empty($ctx['customer']) && is_array($ctx['customer'])) {
            $adapter = xcrm_adapter_manager() ? xcrm_adapter_manager()->get_adapter('woocommerce') : null;
            if ($adapter && method_exists($adapter, 'resolve_client_pid')) {
                $pid = $adapter->resolve_client_pid($ctx['customer']);
                if ($pid !== '') {
                    $envelope['client_pid'] = $pid;
                    if ($order_id && function_exists('wc_get_order')) {
                        $order = wc_get_order($order_id);
                        if ($order) {
                            $order->update_meta_data('_xcrm_client_pid', $pid);
                            $order->save();
                        }
                    }
                }
            }
        }

        return ['ok' => true, 'meta_key' => $meta_key, 'order_id' => $order_id];
    }

    /**
     * Mark the order meta flag AFTER backend acceptance (both the legacy
     * queue worker and the outbox batch worker call this).
     */
    public static function mark_order_delivered($order_id, $meta_key) {
        if (!$order_id || !$meta_key || !function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order((int) $order_id);
        if ($order) {
            $order->update_meta_data((string) $meta_key, 1);
            $order->save();
        }
    }

    // ── Helpers ───────────────────────────────────────────────

    /**
     * @return array{ok: bool, pid: string, response: array}
     */
    private static function register_client_payload(array $data, $user_id = 0) {
        $client = xcrm_client();
        if (!$client) {
            return ['ok' => false, 'pid' => '', 'response' => ['error' => 'client_module_missing']];
        }
        try {
            $response = $client->register($data);
            $classification = self::classify($response);
            if (!$classification['ok'] || !isset($response['data']['id'])) {
                return ['ok' => false, 'pid' => '', 'response' => $response];
            }
            $pid = '';
            if (isset($response['data']['PID'])) {
                $pid = (string) $response['data']['PID'];
            } elseif (isset($response['data']['public_client_id'])) {
                $pid = (string) $response['data']['public_client_id'];
            }
            if ($user_id && !empty($response['data']['id'])) {
                if (!get_user_meta($user_id, 'xcrm_client_id', true)) {
                    update_user_meta($user_id, 'xcrm_client_id', $response['data']['id']);
                }
                if ($pid && !get_user_meta($user_id, 'xcrm_client_pid', true)) {
                    update_user_meta($user_id, 'xcrm_client_pid', $pid);
                }
                delete_transient('xcrm_id_' . $user_id);
            }
            return ['ok' => true, 'pid' => $pid, 'response' => $response];
        } catch (\Throwable $e) {
            return ['ok' => false, 'pid' => '', 'response' => ['error' => 'exception: ' . substr($e->getMessage(), 0, 120)]];
        }
    }

    private static function payload_user_id(array $payload) {
        if (!empty($payload['user_id'])) {
            return (int) $payload['user_id'];
        }
        if (!empty($payload['client_register']['user_id'])) {
            return (int) $payload['client_register']['user_id'];
        }
        return 0;
    }

    private static function describe_failure($response): string {
        if (!is_array($response)) {
            return 'request_failed';
        }

        // 1) خطاهای سطح فیلد معمولاً اینجاست: data / error
        $parts = [];
        foreach ([$response['data'] ?? null, $response['error'] ?? null] as $bag) {
            if (!is_array($bag)) {
                continue;
            }
            foreach ($bag as $key => $value) {
                if (is_string($value) && $value !== '') {
                    $parts[] = is_string($key) ? $key . ': ' . $value : $value;
                } elseif (is_array($value)) {
                    foreach ($value as $item) {
                        if (is_string($item) && $item !== '') {
                            $parts[] = (is_string($key) ? $key . ': ' : '') . $item;
                        }
                    }
                }
                if (count($parts) >= 5) {
                    break 2;
                }
            }
        }
        if ($parts) {
            $text = implode(' | ', $parts);
        } elseif (!empty($response['message']) && is_string($response['message'])) {
            // 2) message فقط اگر واقعاً متن باشد
            $text = $response['message'];
        } elseif (!empty($response['error']) && is_string($response['error'])) {
            $text = $response['error'];
        } else {
            $text = 'request_failed';
        }

        // 3) شمارهٔ ردیابی سرور — برای لاگ، نه به‌جای متن خطا
        if (!empty($response['request_id']) && is_string($response['request_id'])) {
            $text .= ' [rid=' . $response['request_id'] . ']';
        }

        return $text;
    }

    /**
     * Map an API response to a queue action using HTTP status semantics:
     * - 2xx            → done
     * - 429            → retry with delay (Retry-After honored)
     * - other 4xx      → dead (permanent validation/auth error — never retry)
     * - 5xx / network  → retry with backoff
     * - circuit open   → retry with delay
     */
    public static function classify($response) {
        if (is_array($response) && !empty($response['success'])) {
            XCRM_Perf::breaker_on_success();
            return ['ok' => true];
        }

        $code = is_array($response) ? (int) ($response['http_code'] ?? 0) : 0;
        $error = is_array($response)
            ? (string) ($response['message'] ?? $response['error'] ?? 'request_failed')
            : 'request_failed';
        if (is_array($response) && isset($response['error']) && is_string($response['error'])) {
            $error = $response['error'];
        }

        if (!empty($response['circuit_open'])) {
            return ['ok' => false, 'dead' => false, 'error' => 'circuit_open', 'delay' => 60];
        }

        if ($code === 429) {
            $retry_after = is_array($response) ? (int) ($response['retry_after'] ?? 0) : 0;
            XCRM_Perf::breaker_on_failure('http_429', 429, $retry_after ?: null);
            return [
                'ok'    => false,
                'dead'  => false,
                'error' => 'rate_limited',
                'delay' => $retry_after ?: 60,
            ];
        }

        if ($code >= 400 && $code < 500) {
            
            return [
                'ok'    => false,
                'dead'  => true,
                'error' => 'http_' . $code . ': ' . substr(self::describe_failure($response), 0, 140),
            ];
            
        }

        // Network error (0), timeout, 5xx — retryable.
        if ($code >= 500) {
            XCRM_Perf::breaker_on_failure('http_5xx', $code);
        }
        return ['ok' => false, 'dead' => false, 'error' => substr('http_' . $code . ': ' . $error, 0, 180)];
    }
}
