<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Company & category endpoints (JWT-authenticated).
 *
 * Confirmed backend contract (Backend/Server/Companies/v1/routers/companies/company_router.py):
 *   GET    companies/categories/       — category tree (main + sub)
 *   GET    companies/categories/{id}/  — subcategory detail
 *   GET    companies/category/         — current company category
 *   PATCH  companies/category/         — set category  {sub_category_id: int}
 *   GET    companies/current/          — current company profile
 *   POST   auth/token/refresh/         — rotate JWT {refresh} → {access, refresh?}
 *
 * Auth: JWT (CEO employee) — the WordPress API key scopes do NOT include
 * dashboard.companies.category.view/edit (1020901/1020902), so every call
 * here uses the stored JWT and transparently refreshes it on 401.
 */
class XCRM_Company_API {
    private $api;

    public function __construct() {
        $this->api = XCRM_API::get_instance();
    }

    public function get_categories() {
        return $this->jwt_request('GET', 'companies/categories/');
    }

    public function get_current_category() {
        return $this->jwt_request('GET', 'companies/category/');
    }

    /** @param int $sub_category_id Server-validated (exists + is_active). */
    public function set_category($sub_category_id) {
        return $this->jwt_request('PATCH', 'companies/category/', [
            'sub_category_id' => (int) $sub_category_id,
        ]);
    }

    public function get_current_company() {
        return $this->jwt_request('GET', 'companies/current/');
    }

    /**
     * JWT request with a single transparent refresh-and-retry on 401.
     * Auth profile: critical (bypasses circuit breaker — login/config paths).
     */
    private function jwt_request($method, $endpoint, $data = []) {
        $jwt = get_option('xcrm_jwt_token', '');
        if (empty($jwt)) {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => 'no_jwt',
                'message'   => 'احراز هویت منقضی شده است؛ لطفاً دوباره وارد شوید',
            ];
        }

        $response = $this->api->request_with_jwt($method, $endpoint, $jwt, $data, [], 'interactive');

        if ((int) ($response['http_code'] ?? 0) === 401 && $this->refresh_jwt()) {
            $jwt = get_option('xcrm_jwt_token', '');
            $response = $this->api->request_with_jwt($method, $endpoint, $jwt, $data, [], 'interactive');
        }

        return $response;
    }

    /**
     * POST auth/token/refresh/ — SimpleJWT returns {access, refresh?} at the
     * TOP LEVEL (not nested under data), so we read the raw payload key that
     * XCRM_API exposes. Rotation grace (60s) makes this concurrency-safe.
     */
    public function refresh_jwt() {
        $refresh = get_option('xcrm_jwt_refresh', '');
        if (empty($refresh)) {
            return false;
        }

        $response = $this->api->post('auth/token/refresh/', ['refresh' => $refresh], false, 'auth');
        $access = $response['data']['access']
            ?? (($response['payload']['access'] ?? '') ?: '');
        $new_refresh = $response['data']['refresh']
            ?? (($response['payload']['refresh'] ?? '') ?: '');

        if (!empty($access)) {
            update_option('xcrm_jwt_token', $access);
            if (!empty($new_refresh)) {
                update_option('xcrm_jwt_refresh', $new_refresh);
            }
            XCRM_Perf::increment('jwt_refreshed');
            return true;
        }

        return false;
    }
}
