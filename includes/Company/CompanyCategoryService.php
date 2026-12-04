<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Server-driven company category catalog.
 *
 * Source of truth: GET companies/categories/ (main + sub tree, server ids/codes).
 * Cached in a transient (24h fresh / 7d stale) — never stored in autoloaded
 * options, never rebuilt client-side. The plugin NEVER hardcodes the catalog;
 * it only normalizes the server response.
 */
class XCRM_Company_CategoryService {

    const CACHE_KEY = 'xcrm_category_catalog';
    const TTL = DAY_IN_SECONDS;          // 24h fresh
    const STALE_TTL = 7 * DAY_IN_SECONDS; // keep 7d for stale-on-error

    /**
     * @return array{state: string, mains: array, message?: string}
     *   state: ok | empty | error
     */
    public static function get_catalog($force = false) {
        if (!$force) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['state'])) {
                if ($cached['state'] === 'ok') {
                    $cached['from_cache'] = true;
                    return $cached;
                }
                // empty/error cached briefly — fall through to refetch below
            }
        }

        $company = xcrm_company();
        if (!$company) {
            return self::error_result('company_module_missing');
        }

        $response = $company->get_categories();

        if (empty($response['success'])) {
            // Serve stale copy on API failure (outage-safe).
            $stale = get_transient(self::CACHE_KEY . '_stale');
            if (is_array($stale) && ($stale['state'] ?? '') === 'ok') {
                XCRM_Perf::increment('cache_stale');
                $stale['from_cache'] = true;
                $stale['stale'] = true;
                return $stale;
            }
            $msg = is_array($response) ? ($response['message'] ?? $response['error'] ?? '') : '';
            return self::error_result($msg ?: 'categories_unavailable');
        }

        $raw = $response['data'] ?? [];
        if (!is_array($raw) || count($raw) === 0) {
            $result = ['state' => 'empty', 'mains' => []];
            set_transient(self::CACHE_KEY, $result, self::TTL);
            return $result;
        }

        $result = [
            'state' => 'ok',
            'mains' => self::normalize($raw),
        ];
        set_transient(self::CACHE_KEY, $result, self::TTL);
        set_transient(self::CACHE_KEY . '_stale', $result, self::STALE_TTL);
        XCRM_Perf::increment('category_catalog_fetched');
        return $result;
    }

    /**
     * Normalize the server tree: preserve ids/codes/labels, keep inactive
     * entries flagged (callers filter), attach main refs to subs.
     */
    private static function normalize(array $raw) {
        $mains = [];
        foreach ($raw as $main) {
            if (!is_array($main)) {
                continue;
            }
            $subs = [];
            foreach (($main['sub_categories'] ?? []) as $sub) {
                if (!is_array($sub)) {
                    continue;
                }
                $subs[] = [
                    'id'          => (int) ($sub['id'] ?? 0),
                    'code'        => (string) ($sub['code'] ?? ''),
                    'name'        => (string) ($sub['name'] ?? ''),
                    'name_en'     => (string) ($sub['name_en'] ?? ''),
                    'description' => (string) ($sub['description'] ?? ''),
                    'icon'        => (string) ($sub['icon'] ?? ''),
                    'sort_order'  => (int) ($sub['sort_order'] ?? 0),
                    'is_active'   => (bool) ($sub['is_active'] ?? true),
                ];
            }
            usort($subs, function ($a, $b) {
                return $a['sort_order'] <=> $b['sort_order'];
            });

            $mains[] = [
                'id'          => (int) ($main['id'] ?? 0),
                'code'        => (string) ($main['code'] ?? ''),
                'name'        => (string) ($main['name'] ?? ''),
                'name_en'     => (string) ($main['name_en'] ?? ''),
                'description' => (string) ($main['description'] ?? ''),
                'icon'        => (string) ($main['icon'] ?? ''),
                'sort_order'  => (int) ($main['sort_order'] ?? 0),
                'is_active'   => (bool) ($main['is_active'] ?? true),
                'subs'        => $subs,
            ];
        }
        usort($mains, function ($a, $b) {
            return $a['sort_order'] <=> $b['sort_order'];
        });
        return $mains;
    }

    private static function error_result($message) {
        return ['state' => 'error', 'mains' => [], 'message' => (string) $message];
    }

    /** Find a subcategory by server id across the catalog. */
    public static function find_sub($sub_id, $catalog = null) {
        $catalog = $catalog ?: self::get_catalog();
        if (($catalog['state'] ?? '') !== 'ok') {
            return null;
        }
        $sub_id = (int) $sub_id;
        foreach ($catalog['mains'] as $main) {
            foreach ($main['subs'] as $sub) {
                if ($sub['id'] === $sub_id) {
                    return ['main' => $main, 'sub' => $sub];
                }
            }
        }
        return null;
    }

    public static function invalidate() {
        delete_transient(self::CACHE_KEY);
        delete_transient(self::CACHE_KEY . '_stale');
    }
}
