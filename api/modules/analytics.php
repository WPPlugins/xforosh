<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Whitelisted analytics report gateway — `XCRM_Analytics_API`.
 *
 * Every new admin page's data flows through this module. `report_map()` is
 * a security boundary (design doc §3.2): report ids map to fixed backend
 * paths, client input never becomes an endpoint.
 *
 * Contracts verified against the live probe (docs/designs/probe-results.md)
 * and backend source (Analytics/v1/views/):
 *   - methods/paths: design doc §2.1 table + probe envelope fixtures
 *     (tests/fixtures/reports/*.json); demoted ids are NOT mapped.
 *   - param schemas pin the exact keys each view reads (cohorts.py,
 *     funnels.py, cohorts_compare.py, ltv.py, retention.py, rfm.py,
 *     paths.py, pipeline.py, sessions.py, export.py:68-124 GET branch).
 *   - date range keys are never client-supplied: clients send `range`
 *     (7d|30d|90d|365d|custom + from/to) and `resolve_range()` derives
 *     start_date/end_date, enforcing the backend's hard 365-day cap
 *     (validate_date_range() → "Date range cannot exceed 365 days").
 *
 * Demo mode (xcrm_use_fake_data): POST endpoints get `?demo=true` appended
 * to the endpoint string (XCRM_API only builds query strings for GET — see
 * class-xcrm-api.php request()), GET reports get `demo=true` in $params —
 * the same rule as XCRM_Stats_API::demo_param().
 *
 * JWT fallback: a report rejected with HTTP 401/403 is retried exactly once
 * with `Authorization: Bearer {xcrm_token}` when that option holds a token
 * (mirrors XCRM_Company_API::jwt_request()'s transparent single retry).
 * With no stored token the first response is returned unchanged.
 */
class XCRM_Analytics_API {

    /**
     * Whitelist: report_id => [method, path, param schema].
     *
     * Schema entry: 'type' date|int|string|enum|array, 'required' bool,
     * 'default' mixed (filled when the key is absent), 'enum' [...]?,
     * 'max' int?. Date range keys (start_date/end_date) are produced by
     * resolve_range(), not mapped here; `range`/`from`/`to` are universal
     * (see universal_params()).
     *
     * @return array<string, array{method: string, path: string, params: array}>
     */
    public static function report_map(): array {
        return [
            // ── Deep analytics (design doc §2.1) ──
            'cohorts' => [
                'method' => 'POST',
                'path'   => 'analytics/cohorts/',
                'params' => [
                    'period'      => ['type' => 'enum', 'required' => false, 'default' => 'month', 'enum' => ['day', 'week', 'month']],
                    'cohort_type' => ['type' => 'enum', 'required' => false, 'default' => 'first_event', 'enum' => ['registration', 'first_event', 'custom']],
                    'event_name'  => ['type' => 'string', 'required' => false],
                ],
            ],
            'cohorts_compare' => [
                'method' => 'POST',
                'path'   => 'analytics/cohorts/compare/',
                'params' => [
                    'cohort_a'    => ['type' => 'array', 'required' => true],
                    'cohort_b'    => ['type' => 'array', 'required' => true],
                    'period_type' => ['type' => 'enum', 'required' => false, 'default' => 'month', 'enum' => ['day', 'week', 'month']],
                ],
            ],
            'cohorts_saved' => [
                'method' => 'GET',
                'path'   => 'analytics/cohorts/saved/',
                'params' => [],
            ],
            'funnels' => [
                'method' => 'POST',
                'path'   => 'analytics/funnels/',
                'params' => [
                    'steps'       => ['type' => 'array', 'required' => true],
                    'window_days' => ['type' => 'int', 'required' => false],
                    'filters'     => ['type' => 'array', 'required' => false],
                ],
            ],
            'funnels_compare' => [
                'method' => 'POST',
                'path'   => 'analytics/funnels/compare/',
                // funnels.py:95-101 — body is {current, previous}, each a
                // full funnel payload (steps/window_days/filters inside).
                'params' => [
                    'current'  => ['type' => 'array', 'required' => true],
                    'previous' => ['type' => 'array', 'required' => true],
                ],
            ],
            'funnels_saved' => [
                'method' => 'GET',
                'path'   => 'analytics/funnels/saved/',
                'params' => [],
            ],
            'ltv' => [
                'method' => 'POST',
                'path'   => 'analytics/ltv/',
                'params' => [
                    'cohort_period'    => ['type' => 'enum', 'required' => false, 'default' => 'month', 'enum' => ['month', 'week']],
                    'conversion_event' => ['type' => 'string', 'required' => false, 'default' => 'purchase'],
                ],
            ],
            'ltv_by_channel' => [
                'method' => 'GET',
                'path'   => 'analytics/ltv/by-channel/',
                'params' => [
                    'conversion_event' => ['type' => 'string', 'required' => false, 'default' => 'purchase'],
                ],
            ],
            'retention' => [
                'method' => 'POST',
                'path'   => 'analytics/retention/',
                'params' => [
                    'period'    => ['type' => 'enum', 'required' => false, 'default' => 'day', 'enum' => ['day', 'week', 'month']],
                    'event_name' => ['type' => 'string', 'required' => false],
                ],
            ],
            'rfm' => [
                'method' => 'POST',
                'path'   => 'analytics/rfm/',
                'params' => [
                    'recency_bins'        => ['type' => 'int', 'required' => false],
                    'frequency_bins'      => ['type' => 'int', 'required' => false],
                    'monetary_bins'       => ['type' => 'int', 'required' => false],
                    'purchase_event_name' => ['type' => 'string', 'required' => false],
                    'revenue_field'       => ['type' => 'string', 'required' => false],
                ],
            ],
            'paths' => [
                'method' => 'POST',
                'path'   => 'analytics/paths/',
                'params' => [
                    'path_type'       => ['type' => 'enum', 'required' => false, 'default' => 'event', 'enum' => ['page', 'event', 'hybrid']],
                    'start_event'     => ['type' => 'string', 'required' => false],
                    'end_event'       => ['type' => 'string', 'required' => false],
                    'max_steps'       => ['type' => 'int', 'required' => false],
                    'min_occurrences' => ['type' => 'int', 'required' => false],
                    'filters'         => ['type' => 'array', 'required' => false],
                ],
            ],
            'sessions_duration' => [
                'method' => 'GET',
                'path'   => 'analytics/sessions/duration/',
                'params' => [
                    'days' => ['type' => 'int', 'required' => false, 'default' => 30, 'max' => 365],
                ],
            ],
            'segments' => [
                'method' => 'GET',
                'path'   => 'analytics/segments/',
                'params' => [],
            ],

            // ── Pipeline health (pipeline.py: pipeline_id is required) ──
            'pipeline_conversion' => [
                'method' => 'GET',
                'path'   => 'analytics/pipeline/conversion/',
                'params' => ['pipeline_id' => ['type' => 'int', 'required' => true]],
            ],
            'pipeline_distribution' => [
                'method' => 'GET',
                'path'   => 'analytics/pipeline/distribution/',
                'params' => ['pipeline_id' => ['type' => 'int', 'required' => true]],
            ],
            'pipeline_funnel' => [
                'method' => 'GET',
                'path'   => 'analytics/pipeline/funnel/',
                'params' => ['pipeline_id' => ['type' => 'int', 'required' => true]],
            ],
            'pipeline_removed' => [
                'method' => 'GET',
                'path'   => 'analytics/pipeline/removed/',
                'params' => ['pipeline_id' => ['type' => 'int', 'required' => true]],
            ],

            // Provenance: export.py GET branch (export.py:66-124) proves view/format/days; the POST explorer contract stays unmapped until verified.
            'export' => [
                'method' => 'GET',
                'path'   => 'analytics/export/',
                'params' => [
                    'view'   => ['type' => 'enum', 'required' => true, 'enum' => [
                        'traffic_sources', 'revenue_sources', 'top_products',
                        'abandoned_carts', 'inactive_customers', 'customer_behavior',
                    ]],
                    'format' => ['type' => 'enum', 'required' => false, 'default' => 'csv', 'enum' => ['csv', 'xlsx']],
                    'days'   => ['type' => 'int', 'required' => false, 'default' => 30, 'max' => 365],
                ],
            ],
        ];
    }

    /**
     * Params accepted for EVERY report (never forwarded as backend schema —
     * `range` survives into the output, `from`/`to` are consumed into
     * start_date/end_date by resolve_range()).
     */
    private static function universal_params(): array {
        return [
            'range' => [
                'type'     => 'enum',
                'required' => false,
                'default'  => '30d',
                'enum'     => ['7d', '30d', '90d', '365d', 'custom'],
            ],
            'from' => ['type' => 'date', 'required' => false],
            'to'   => ['type' => 'date', 'required' => false],
        ];
    }

    /**
     * Validate client params against the report's schema and resolve the
     * date range. Never throws; every failure carries a Persian message.
     *
     * @return array{ok: bool, params?: array, error?: string}
     *         ok=true  → defaults filled, `range` present, start_date/end_date set;
     *         ok=false → unknown report/key, bad type/enum, missing required,
     *                    or a range error (start>end, >365d, incomplete custom).
     */
    public static function validate_params(string $report_id, array $params): array {
        $map = self::report_map();
        if (!isset($map[$report_id])) {
            return ['ok' => false, 'error' => 'شناسه گزارش نامعتبر است: ' . $report_id];
        }

        $schema = array_merge($map[$report_id]['params'], self::universal_params());

        // No unknown keys ever reach the transport (security boundary).
        foreach (array_keys($params) as $key) {
            if (!is_string($key) || !array_key_exists($key, $schema)) {
                return ['ok' => false, 'error' => 'پارامتر نامعتبر است: ' . (is_string($key) ? $key : gettype($key))];
            }
        }

        $out = [];
        foreach ($schema as $key => $spec) {
            $provided = array_key_exists($key, $params);
            $value = $provided ? $params[$key] : null;

            // Absent, null or '' → required must fail, else default wins.
            if (!$provided || $value === null || $value === '') {
                if (!empty($spec['required'])) {
                    return ['ok' => false, 'error' => 'پارامتر ' . $key . ' الزامی است'];
                }
                if (array_key_exists('default', $spec)) {
                    $out[$key] = $spec['default'];
                }
                continue;
            }

            $error = self::check_value($key, $value, $spec);
            if ($error !== '') {
                return ['ok' => false, 'error' => $error];
            }
            $out[$key] = $value;
        }

        $resolved = self::resolve_range($out);
        if (empty($resolved['ok'])) {
            return ['ok' => false, 'error' => $resolved['error']];
        }
        $out = $resolved['params'];
        unset($out['from'], $out['to']); // consumed into start_date/end_date

        return ['ok' => true, 'params' => $out];
    }

    /**
     * Sanitize + validate a report request BEFORE any transport — the
     * decision layer extracted from the `xcrm_run_report` AJAX handler
     * so it stays testable as thin logic.
     *
     * - id must exist in report_map() → otherwise code `unknown_report`
     *   with the handler's Persian message (zero transport either way).
     * - params go through validate_params(): unknown keys rejected
     *   (fail closed — a client can never supply `demo` or any non-schema
     *   key), types/enums/required checked, defaults filled, `range`
     *   resolved into ISO start_date/end_date.
     * - int-typed schema values are cast to int (validate only checks
     *   them; $_POST delivers everything as strings).
     * - `demo` is mirrored from the option into the params: the handler
     *   strips it before run() — run() injects demo itself and rejects
     *   a caller-supplied key.
     *
     * @return array{ok: bool, params?: array, error?: string, code?: string}
     *         ok=false → code ∈ unknown_report|invalid_params, error Persian.
     */
    public static function prepare(string $report_id, array $params): array {
        $map = self::report_map();
        if (!isset($map[$report_id])) {
            return ['ok' => false, 'code' => 'unknown_report', 'error' => 'گزارش ناشناخته'];
        }

        $validated = self::validate_params($report_id, $params);
        if (empty($validated['ok'])) {
            return [
                'ok'    => false,
                'code'  => 'invalid_params',
                'error' => (string) ($validated['error'] ?? 'پارامتر نامعتبر است'),
            ];
        }

        $out = $validated['params'];

        // Cast int-typed schema values (validate_params() only verifies them).
        foreach ($map[$report_id]['params'] as $key => $spec) {
            if (($spec['type'] ?? '') === 'int' && isset($out[$key])) {
                $out[$key] = (int) $out[$key];
            }
        }

        if ((bool) get_option('xcrm_use_fake_data', false)) {
            $out['demo'] = true;
        }

        return ['ok' => true, 'params' => $out];
    }

    /**
     * Derive ISO start_date/end_date from `range` ∈ 7d|30d|90d|365d|custom
     * (+`from`/`to`), enforcing the backend's 365-day cap
     * (Analytics/v1/services/common.py validate_date_range()).
     *
     * @return array{ok: bool, params?: array, error?: string}
     */
    public static function resolve_range(array $params): array {
        $range = (string) ($params['range'] ?? '30d');
        $today = self::today();

        if ($range === 'custom') {
            $from = (string) ($params['from'] ?? '');
            $to = (string) ($params['to'] ?? '');
            if ($from === '' || $to === '') {
                return ['ok' => false, 'error' => 'برای بازه دلخواه، تاریخ شروع و پایان را وارد کنید'];
            }
            if (!self::is_iso_date($from) || !self::is_iso_date($to)) {
                return ['ok' => false, 'error' => 'تاریخ شروع یا پایان معتبر نیست'];
            }
            $start = $from;
            $end = $to;
        } else {
            $days = (int) rtrim($range, 'd');
            if ($days < 1) {
                return ['ok' => false, 'error' => 'بازه زمانی نامعتبر است'];
            }
            $end = $today;
            $start = (new DateTime($today))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        }

        $diff = (new DateTime($start))->diff(new DateTime($end));
        if ($diff->invert) {
            return ['ok' => false, 'error' => 'تاریخ شروع باید قبل از تاریخ پایان باشد'];
        }
        if ($diff->days > 365) {
            return ['ok' => false, 'error' => 'بازه تاریخ نمی‌تواند بیش از 365 روز باشد'];
        }

        $params['start_date'] = $start;
        $params['end_date'] = $end;

        return ['ok' => true, 'params' => $params];
    }

    /**
     * Execute a whitelisted report. Params are expected to have passed
     * validate_params() first (the generic handler runs prepare() before
     * run()); regardless, this method enforces BOTH boundaries itself:
     * the id whitelist (never an endpoint from client input) and a
     * fail-closed param-key guard — any key outside the report's schema ∪
     * {range, from, to} ∪ {start_date, end_date} (the dates prepare()
     * derives) is rejected before any transport call, never stripped.
     *
     * GET  → XCRM_API::get(path, params, true) (cached inside get() for
     *        analytics/ paths), demo=true in $params when demo mode is on
     *        (injected here from the option — callers cannot pass `demo`).
     * POST → XCRM_Cache::remember(company id + demo + report id + ksorted
     *        params) wrapping XCRM_API::post(path[?demo=true], body, true,
     *        'interactive'); failures are never cached (remember serves
     *        stale instead).
     * 401/403 + stored xcrm_token → exactly one Bearer retry (post_with_jwt
     *        for POST, request_with_jwt('GET', …?query) for GET).
     *
     * @return array XCRM_API response {success, status, message, data, http_code, …}
     *               or, on an unknown param key, the validate_params()-style
     *               failure envelope {ok:false, error:'<Persian>'}.
     */
    public static function run(string $report_id, array $params): array {
        $map = self::report_map();
        if (!isset($map[$report_id])) {
            return [
                'success'   => false,
                'status'    => 'error',
                'message'   => 'شناسه گزارش نامعتبر است: ' . $report_id,
                'error'     => 'unknown_report',
                'data'      => [],
                'http_code' => 0,
            ];
        }

        // Fail closed on unknown keys — direct callers (e.g. a raw
        // $_REQUEST passthrough) must never forward `demo` or any other
        // non-schema key to the backend. Prepared dates pass untouched.
        $allowed = array_merge(
            array_keys($map[$report_id]['params']),
            array_keys(self::universal_params()),
            ['start_date', 'end_date'] // output-only: derived by validate_params/prepare()
        );
        foreach (array_keys($params) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                return [
                    'ok'      => false,
                    'error'   => 'پارامتر نامعتبر است: ' . (is_string($key) ? $key : gettype($key)),
                    'success' => false,
                ];
            }
        }

        $entry = $map[$report_id];
        $path = $entry['path'];
        $demo = (bool) get_option('xcrm_use_fake_data', false);
        $api = XCRM_API::get_instance();

        if ($entry['method'] === 'GET') {
            $get_params = $params;
            if ($demo) {
                $get_params['demo'] = 'true';
            }
            $response = $api->get($path, $get_params, true);
            if (!self::needs_jwt_retry($response)) {
                return $response;
            }
            // JWT GET equivalent: query on the endpoint (request_with_jwt
            // puts $data in the body, which GET handlers ignore).
            $query = http_build_query($get_params);
            return $api->request_with_jwt(
                'GET',
                $path . ($query !== '' ? '?' . $query : ''),
                (string) get_option('xcrm_token', ''),
                [],
                [],
                'interactive'
            );
        }

        // POST — cached with full context; failures bypass the fresh cache.
        $sorted = $params;
        ksort($sorted);
        $parts = XCRM_Cache::key_parts([
            get_option('xcrm_company_id', ''),
            $demo,
            'report',
            $report_id,
            $sorted,
        ]);
        $endpoint = $path . ($demo ? '?demo=true' : '');

        return XCRM_Cache::remember($parts, XCRM_Cache::ttl_for($path), function () use ($api, $endpoint, $sorted) {
            $response = $api->post($endpoint, $sorted, true, 'interactive');
            if (!self::needs_jwt_retry($response)) {
                return $response;
            }
            return $api->post_with_jwt(
                $endpoint,
                (string) get_option('xcrm_token', ''),
                $sorted,
                [],
                'interactive'
            );
        });
    }

    /**
     * Retry condition: explicit success=false + HTTP 401/403 + a stored
     * token. Single-shot by construction — the caller retries once.
     */
    private static function needs_jwt_retry($response): bool {
        if (!is_array($response) || ($response['success'] ?? true) !== false) {
            return false;
        }
        $code = (int) ($response['http_code'] ?? 0);
        if ($code !== 401 && $code !== 403) {
            return false;
        }
        return (string) get_option('xcrm_token', '') !== '';
    }

    /** @return string '' when valid, otherwise a Persian error message. */
    private static function check_value(string $key, $value, array $spec): string {
        switch ($spec['type']) {
            case 'enum':
                if (!is_string($value) || !in_array($value, $spec['enum'], true)) {
                    return 'مقدار نامعتبر برای ' . $key . '؛ مقادیر مجاز: ' . implode('، ', $spec['enum']);
                }
                return '';

            case 'int':
                $int = filter_var($value, FILTER_VALIDATE_INT);
                if ($int === false) {
                    return 'مقدار ' . $key . ' باید عدد صحیح باشد';
                }
                if (isset($spec['max']) && $int > (int) $spec['max']) {
                    return 'مقدار ' . $key . ' نمی‌تواند بیش از ' . (int) $spec['max'] . ' باشد';
                }
                return '';

            case 'date':
                if (!self::is_iso_date($value)) {
                    return 'تاریخ ' . $key . ' باید با فرمت YYYY-MM-DD وارد شود';
                }
                return '';

            case 'array':
                if (!is_array($value)) {
                    return 'پارامتر ' . $key . ' باید آرایه باشد';
                }
                return '';

            case 'string':
            default:
                if (!is_string($value)) {
                    return 'پارامتر ' . $key . ' باید متن باشد';
                }
                return '';
        }
    }

    private static function is_iso_date($value): bool {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $parts = explode('-', $value);
        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }

    private static function today(): string {
        // WP forces PHP's default timezone to UTC — gmdate() is behavior-identical to date() here.
        return gmdate('Y-m-d');
    }
}
