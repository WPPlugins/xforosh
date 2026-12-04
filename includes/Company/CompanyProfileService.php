<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Canonical company profile / business category.
 *
 * Source of truth is the backend (Company.sub_category FK). The local
 * transient is a CACHE ONLY — refreshed from the server on login, on demand,
 * and after every category change. Never trusted over a live server value.
 *
 * States: configured | missing | unknown | inactive | unavailable
 *   configured — valid, active sub-category known to the current catalog
 *   missing    — server returned null category (new/existing account w/o one)
 *   unknown    — server has a category id absent from the catalog (stale/odd)
 *   inactive   — server category exists but is marked inactive
 *   unavailable— API/JWT failure and no cache (degrade gracefully)
 */
class XCRM_Company_ProfileService {

    const CACHE_KEY = 'xcrm_company_category';
    const TTL = HOUR_IN_SECONDS;          // 1h fresh
    const STALE_TTL = 6 * HOUR_IN_SECONDS;

    /**
     * @return array{state: string, sub_id?: int, main_code?: string, sub_code?: string,
     *               main_name?: string, sub_name?: string, sub_description?: string,
     *               main_icon?: string, stale?: bool, message?: string}
     */
    public static function get_category($force = false) {
        if (!$force) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['state'])) {
                return $cached;
            }
        }

        $company = xcrm_company();
        if (!$company) {
            return self::with_stale_fallback(['state' => 'unavailable', 'message' => 'company_module_missing']);
        }

        $response = $company->get_current_category();

        if (empty($response['success'])) {
            return self::with_stale_fallback([
                'state'   => 'unavailable',
                'message' => is_array($response) ? ($response['message'] ?? $response['error'] ?? '') : '',
            ]);
        }

        $payload = is_array($response['data']) ? $response['data'] : [];
        $sub = $payload['sub_category'] ?? null;

        if (empty($sub) || !is_array($sub)) {
            // Server truth: no category set yet. Cache the miss briefly so a
            // missing-category user doesn't hammer the endpoint.
            $result = ['state' => 'missing'];
            set_transient(self::CACHE_KEY, $result, 5 * MINUTE_IN_SECONDS);
            return $result;
        }

        $sub_id = (int) ($sub['id'] ?? 0);
        $main = is_array($payload['main_category'] ?? null) ? $payload['main_category'] : null;

        // Validate against the current catalog (unknown / inactive detection).
        $catalog = XCRM_Company_CategoryService::get_catalog();
        $found = XCRM_Company_CategoryService::find_sub($sub_id, $catalog);

        $state = 'configured';
        if (!$found) {
            $state = 'unknown';
        } elseif (empty($found['sub']['is_active']) || empty($found['main']['is_active'])) {
            $state = 'inactive';
        }

        $result = [
            'state'           => $state,
            'sub_id'          => $sub_id,
            'sub_code'        => (string) ($sub['code'] ?? ''),
            'sub_name'        => (string) ($sub['name'] ?? ''),
            'sub_description' => (string) ($sub['description'] ?? ''),
            'main_code'       => $found ? $found['main']['code'] : (string) ($main['code'] ?? ''),
            'main_name'       => $found ? $found['main']['name'] : (string) ($main['name'] ?? ''),
            'main_icon'       => $found ? $found['main']['icon'] : (string) ($main['icon'] ?? ''),
        ];

        set_transient(self::CACHE_KEY, $result, self::TTL);
        set_transient(self::CACHE_KEY . '_stale', $result, self::STALE_TTL);
        return $result;
    }

    /**
     * Set (or switch) the company category through the backend contract:
     * PATCH companies/category/ {sub_category_id}. Validated against the
     * server catalog first; the backend validates exists+is_active again.
     *
     * @return array{ok: bool, category?: array, error?: string, message?: string}
     */
    public static function set_category($sub_category_id) {
        $sub_category_id = (int) $sub_category_id;
        if ($sub_category_id <= 0) {
            return ['ok' => false, 'error' => 'invalid', 'message' => 'دسته‌بندی انتخاب نشده است'];
        }

        $catalog = XCRM_Company_CategoryService::get_catalog();
        if (($catalog['state'] ?? '') !== 'ok') {
            return ['ok' => false, 'error' => 'catalog_unavailable', 'message' => 'فهرست دسته‌بندی‌ها در دسترس نیست'];
        }

        $found = XCRM_Company_CategoryService::find_sub($sub_category_id, $catalog);
        if (!$found) {
            return ['ok' => false, 'error' => 'not_in_catalog', 'message' => 'دسته‌بندی انتخابی معتبر نیست'];
        }
        if (empty($found['sub']['is_active']) || empty($found['main']['is_active'])) {
            return ['ok' => false, 'error' => 'inactive', 'message' => 'این دسته‌بندی غیرفعال است'];
        }

        $company = xcrm_company();
        if (!$company) {
            return ['ok' => false, 'error' => 'company_module_missing', 'message' => 'ماژول شرکت در دسترس نیست'];
        }

        $response = $company->set_category($sub_category_id);
        if (empty($response['success'])) {
            $message = is_array($response) ? ($response['message'] ?? $response['error'] ?? '') : '';
            return ['ok' => false, 'error' => 'api_error', 'message' => $message ?: 'خطا در ذخیره دسته‌بندی'];
        }

        // Server accepted → refresh canonical cache from server truth.
        self::invalidate();
        $fresh = self::get_category(true);
        return ['ok' => true, 'category' => $fresh];
    }

    /**
     * Warm the cache right after authentication (login/OTP success).
     * Non-fatal: failures fall back to the dashboard completion banner.
     */
    public static function warm_after_auth() {
        try {
            self::get_category(true);
        } catch (\Throwable $e) {
            // Never break the login flow.
        }
    }

    private static function with_stale_fallback(array $result) {
        $stale = get_transient(self::CACHE_KEY . '_stale');
        if (is_array($stale) && isset($stale['state']) && $stale['state'] !== 'unavailable') {
            XCRM_Perf::increment('cache_stale');
            $stale['stale'] = true;
            return $stale;
        }
        return $result;
    }

    public static function invalidate() {
        delete_transient(self::CACHE_KEY);
        delete_transient(self::CACHE_KEY . '_stale');
    }
}
