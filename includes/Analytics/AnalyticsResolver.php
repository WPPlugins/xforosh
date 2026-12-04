<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Resolves everything an admin screen needs to know about the current
 * company's analytics context:
 *
 *   Company → Category → Industry config → {terminology, nav, widgets,
 *   KPI plan, page availability}
 *
 * Availability = company category + integrations + consent + connection.
 * Fallback = universal config whenever the category is missing/unknown/API
 * is down — the admin experience never breaks.
 *
 * Memoized per request; cheap when caches are warm (no remote calls).
 */
class XCRM_AnalyticsResolver {

    /** @var array|null */
    private static $context = null;

    public static function reset() {
        self::$context = null;
    }

    public static function context() {
        if (self::$context !== null) {
            return self::$context;
        }

        $connected = !empty(get_option('xcrm_api_key', ''));
        $consent   = (bool) get_option(XCRM_CONSENT_OPTION, false);
        $woo       = class_exists('WooCommerce');
        $gf        = class_exists('GFCommon') || class_exists('GFAPI');

        $profile = ['state' => 'missing'];
        if ($connected) {
            try {
                $profile = XCRM_Company_ProfileService::get_category();
            } catch (\Throwable $e) {
                $profile = ['state' => 'unavailable'];
            }
        }

        $main_code = ($profile['state'] ?? '') === 'configured' ? ($profile['main_code'] ?? '') : '';
        $config = XCRM_Analytics_IndustryConfigRepository::get($main_code);
        $configured = ($profile['state'] ?? '') === 'configured'
            && in_array($main_code, XCRM_Analytics_IndustryConfigRepository::supported_codes(), true);

        // Page availability (integration gates only — data emptiness is
        // handled per-screen by real empty states).
        $pages = [];
        foreach (XCRM_AnalyticsRegistry::pages() as $page) {
            $state = 'data_available';
            if (!$connected) {
                $state = 'unavailable';
            } elseif ($page['requires'] === 'woocommerce' && !$woo) {
                $state = 'integration_missing';
            }
            $page['availability'] = $state;
            $page['visible'] = ($state !== 'integration_missing'); // hidden w/o Woo (per spec §7.6)
            $pages[] = $page;
        }

        // Nav groups in industry-emphasized order, empty groups dropped.
        $groups_out = [];
        foreach ($config['nav_emphasis'] as $group_id) {
            $group_meta = XCRM_AnalyticsRegistry::groups()[$group_id] ?? null;
            if (!$group_meta) {
                continue;
            }
            $group_pages = array_values(array_filter($pages, function ($p) use ($group_id) {
                return $p['group'] === $group_id && $p['visible'];
            }));
            if (!$group_pages) {
                continue;
            }
            $groups_out[] = [
                'id'     => $group_id,
                'label'  => $group_meta['label'],
                'pages'  => $group_pages,
            ];
        }

        // Registry groups the industry's emphasis omitted are appended after
        // the emphasized ones — a nav-completeness safety net so newly
        // registered groups can never vanish from navigation.
        foreach (array_keys(XCRM_AnalyticsRegistry::groups()) as $group_id) {
            if (in_array($group_id, $config['nav_emphasis'], true)) {
                continue;
            }
            $group_meta = XCRM_AnalyticsRegistry::groups()[$group_id] ?? null;
            if (!$group_meta) {
                continue;
            }
            $group_pages = array_values(array_filter($pages, function ($p) use ($group_id) {
                return $p['group'] === $group_id && $p['visible'];
            }));
            if (!$group_pages) {
                continue;
            }
            $groups_out[] = [
                'id'     => $group_id,
                'label'  => $group_meta['label'],
                'pages'  => $group_pages,
            ];
        }

        self::$context = [
            'company' => [
                'category_state' => $profile['state'] ?? 'missing',
                'sub_id'         => (int) ($profile['sub_id'] ?? 0),
                'sub_code'       => (string) ($profile['sub_code'] ?? ''),
                'sub_name'       => (string) ($profile['sub_name'] ?? ''),
                'sub_description'=> (string) ($profile['sub_description'] ?? ''),
                'main_code'      => (string) ($profile['main_code'] ?? ''),
                'main_name'      => (string) ($profile['main_name'] ?? ''),
                'main_icon'      => (string) ($profile['main_icon'] ?? ''),
                'stale'          => !empty($profile['stale']),
            ],
            'config_state'        => $configured ? 'configured' : 'universal',
            'industry_label'      => $config['industry_label'],
            'terminology'         => $config['terminology'],
            'nav_groups'          => $groups_out,
            'widgets'             => $config['widgets'],
            'primary_stats_endpoint' => $config['primary_stats_endpoint'],
            'kpi_plan'            => $config['kpi_plan'],
            'integrations'        => [
                'woocommerce'  => $woo,
                'gravityforms' => $gf,
                'consent'      => $consent,
                'connected'    => $connected,
            ],
        ];

        return self::$context;
    }

    /** Terminology lookup with generic fallback. */
    public static function term($key, $default = null) {
        $ctx = self::context();
        return $ctx['terminology'][$key] ?? ($default ?? $key);
    }

    /**
     * Evaluate a KPI plan against a stats payload.
     * Supports: path (dotted, negative index), sum (array of objects),
     * calc rate (paths or sums). Only reads real payload fields — a missing
     * field yields no KPI (never a fabricated zero).
     *
     * @return array<int, array{label: string, value: string, format: string}>
     */
    public static function evaluate_kpi_plan(array $plan, $data) {
        $out = [];
        foreach ($plan as $kpi) {
            $value = null;
            $format = $kpi['format'] ?? 'number';

            if (isset($kpi['calc']) && is_array($kpi['calc'])) {
                $calc = $kpi['calc'];
                $num = self::resolve_rate_operand($data, $calc);
                if ($num === null) {
                    continue;
                }
                [$numerator, $denominator] = $num;
                $value = $denominator > 0 ? round(($numerator / $denominator) * 100, 2) : null;
                if ($value === null) {
                    continue;
                }
            } elseif (isset($kpi['sum']) && is_string($kpi['sum'])) {
                $value = self::sum_path($data, $kpi['sum']);
                if ($value === null) {
                    continue;
                }
            } elseif (isset($kpi['path']) && is_string($kpi['path'])) {
                $value = self::get_path($data, $kpi['path']);
                if ($value === null || !is_numeric($value) && $value === '') {
                    continue;
                }
            } else {
                continue;
            }

            if (!is_numeric($value)) {
                continue;
            }

            $out[] = [
                'label'  => (string) ($kpi['label'] ?? ''),
                'value'  => self::format_value((float) $value, $format, (string) ($kpi['suffix'] ?? '')),
                'format' => $format,
            ];
        }
        return $out;
    }

    private static function resolve_rate_operand(array $data, array $calc) {
        $op = $calc['op'] ?? '';
        if ($op !== 'rate') {
            return null;
        }
        $num = null;
        $den = null;
        if (!empty($calc['sum_num'])) {
            $num = self::sum_path($data, $calc['sum_num']);
        } elseif (!empty($calc['num'])) {
            $raw = self::get_path($data, $calc['num']);
            $num = is_numeric($raw) ? (float) $raw : null;
        }
        if (!empty($calc['sum_den'])) {
            $den = self::sum_path($data, $calc['sum_den']);
        } elseif (!empty($calc['den'])) {
            $raw = self::get_path($data, $calc['den']);
            $den = is_numeric($raw) ? (float) $raw : null;
        }
        if ($num === null || $den === null) {
            return null;
        }
        return [$num, $den];
    }

    private static function get_path($data, $path) {
        $segments = explode('.', (string) $path);
        $current = $data;
        foreach ($segments as $segment) {
            if (!is_array($current)) {
                return null;
            }
            if ($segment === '-1') {
                $current = end($current);
                continue;
            }
            if (!array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }
        return $current;
    }

    private static function sum_path($data, $path) {
        $segments = explode('.', (string) $path);
        $field = array_pop($segments);
        $list = $data;
        foreach ($segments as $segment) {
            if (!is_array($list) || !isset($list[$segment])) {
                return null;
            }
            $list = $list[$segment];
        }
        if (!is_array($list)) {
            return null;
        }
        $sum = 0;
        $found = false;
        foreach ($list as $row) {
            if (is_array($row) && isset($row[$field]) && is_numeric($row[$field])) {
                $sum += (float) $row[$field];
                $found = true;
            }
        }
        return $found ? $sum : null;
    }

    private static function format_value($value, $format, $suffix = '') {
        switch ($format) {
            case 'currency':
                return XCRMAdmin_php_format_currency($value) . $suffix;
            case 'percent':
                $trimmed = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
                return $trimmed . '%' . $suffix;
            case 'number':
            default:
                if ($suffix !== '') {
                    $trimmed = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
                    return $trimmed . $suffix;
                }
                return number_format($value, 0, '.', ',');
        }
    }
}

/** Currency formatting mirroring the JS XCRMAdmin.formatCurrency (K/M/B). */
if (!function_exists('XCRMAdmin_php_format_currency')) {
    function XCRMAdmin_php_format_currency($num) {
        $num = (float) $num;
        if ($num >= 1000000000) {
            return rtrim(rtrim(number_format($num / 1000000000, 1, '.', ''), '0'), '.') . 'B';
        }
        if ($num >= 1000000) {
            return rtrim(rtrim(number_format($num / 1000000, 1, '.', ''), '0'), '.') . 'M';
        }
        if ($num >= 1000) {
            return rtrim(rtrim(number_format($num / 1000, 1, '.', ''), '0'), '.') . 'K';
        }
        return number_format($num, 0, '.', '');
    }
}
