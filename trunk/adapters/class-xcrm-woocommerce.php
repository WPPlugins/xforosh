<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_WooCommerce_Adapter extends XCRM_Adapter {

    /**
     * Cache cart_item_key → product data for remove_from_cart.
     * Populated on add_to_cart, consumed on remove_from_cart.
     * Stored in WC session to survive across requests (Store API).
     */
    private static $cart_cache_key = 'xcrm_cart_cache';

    public function get_name() {
        return 'woocommerce';
    }

    public function register_hooks() {
        if (!class_exists('WooCommerce')) {
            return;
        }

        $this->safe_hook('woocommerce_add_to_cart', 'add_to_cart', 10, 6);
        $this->safe_hook('woocommerce_cart_item_removed', 'remove_from_cart', 10, 2);

        $this->safe_hook('woocommerce_checkout_order_processed', 'checkout_processed', 10, 3);
        $this->safe_hook('woocommerce_before_checkout_form', 'begin_checkout');
        // Block-based checkout (WooCommerce Blocks / Store API)
        $this->safe_hook('woocommerce_store_api_checkout_order_processed', 'checkout_processed', 10, 1);
        $this->safe_hook('woocommerce_blocks_loaded', 'debug_blocks_loaded');

        $this->safe_hook('woocommerce_new_order', 'purchase', 10, 2);
        $this->safe_hook('woocommerce_order_status_changed', 'order_status_changed', 10, 4);
        $this->safe_hook('woocommerce_payment_complete', 'order_paid');
        $this->safe_hook('woocommerce_order_status_cancelled', 'order_cancelled');
        $this->safe_hook('woocommerce_order_refunded', 'order_refunded');

        $this->safe_hook('woocommerce_applied_coupon', 'coupon_applied');
        $this->safe_hook('woocommerce_removed_coupon', 'coupon_removed');

        $this->safe_hook('wp_head', 'add_product_meta');
        $this->safe_hook('wp_head', 'add_identify_meta');
        // Use 'wp' hook (later than wp_head) for block checkout detection
        $this->safe_hook('wp', 'detect_block_checkout');
    }

    /**
     * Debug: WooCommerce Blocks loaded
     */
    public function debug_blocks_loaded() {
        // Placeholder for future use
    }

    /**
     * Detect block-based checkout and fire begin_checkout.
     * Classic checkout: woocommerce_before_checkout_form fires automatically.
     * Block checkout: that hook never fires — we detect and fire here.
     */
    public function detect_block_checkout() {
        if (!function_exists('is_checkout') || !is_checkout()) {
            return;
        }

        // Only for block-based checkout
        if (!function_exists('wc_get_page_id')) {
            return;
        }

        $checkout_page_id = wc_get_page_id('checkout');
        if ($checkout_page_id <= 0) {
            return;
        }

        $content = get_post_field('post_content', $checkout_page_id);
        if (!has_blocks($content, 'woocommerce/checkout-block')) {
            return; // classic checkout — hook fires normally
        }

        $this->begin_checkout();
    }

    // ── Cart item cache (for remove_from_cart) ──────────────

    private function cache_cart_item($cart_item_key, $data) {
        try {
            if (!WC()->session) return;
            $cache = WC()->session->get(self::$cart_cache_key, []);
            $cache[$cart_item_key] = $data;
            if (count($cache) > 50) {
                $cache = array_slice($cache, -50, null, true);
            }
            WC()->session->set(self::$cart_cache_key, $cache);
        } catch (\Throwable $e) {
            // Silent fail
        }
    }

    private function get_cached_cart_item($cart_item_key) {
        try {
            if (!WC()->session) return null;
            $cache = WC()->session->get(self::$cart_cache_key, []);
            return $cache[$cart_item_key] ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function clear_cached_cart_item($cart_item_key) {
        try {
            if (!WC()->session) return;
            $cache = WC()->session->get(self::$cart_cache_key, []);
            unset($cache[$cart_item_key]);
            WC()->session->set(self::$cart_cache_key, $cache);
        } catch (\Throwable $e) {
            // Silent fail
        }
    }

    public function add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
        $product = wc_get_product($variation_id ?: $product_id);

        $item_data = [
            'product_id'   => (string) $product_id,
            'product_name' => $product ? $product->get_name() : '',
            'category'     => $product ? $this->get_first_category($product) : '',
            'price'        => $product ? (float) $product->get_price() : 0,
            'quantity'     => $quantity,
            'variation_id' => (string) $variation_id,
            'currency'     => get_woocommerce_currency(),
            'cart_item_key' => $cart_item_key,
        ];

        // Cache for potential remove_from_cart later
        $this->cache_cart_item($cart_item_key, $item_data);

        $this->send_event('add_to_cart_server', $item_data);
    }

    public function remove_from_cart($cart_item_key, $cart) {
        // Hook passes WC_Cart object, not cart item array.
        // Retrieve product data from cache populated on add_to_cart.
        $item_data = $this->get_cached_cart_item($cart_item_key);

        if (!$item_data) {
            // Cache miss — try to find in current cart (item may still be present in some flows)
            if (is_object($cart) && method_exists($cart, 'get_cart')) {
                $cart_items = $cart->get_cart();
                if (isset($cart_items[$cart_item_key])) {
                    $ci = $cart_items[$cart_item_key];
                    $product_id = $ci['product_id'] ?? 0;
                    $variation_id = $ci['variation_id'] ?? 0;
                    $product = wc_get_product($variation_id ?: $product_id);
                    $item_data = [
                        'product_id'   => (string) $product_id,
                        'product_name' => $product ? $product->get_name() : '',
                        'category'     => $product ? $this->get_first_category($product) : '',
                        'price'        => $product ? (float) $product->get_price() : 0,
                        'quantity'     => $ci['quantity'] ?? 1,
                        'variation_id' => (string) $variation_id,
                        'currency'     => get_woocommerce_currency(),
                        'cart_item_key' => $cart_item_key,
                    ];
                }
            }
        }

        $this->clear_cached_cart_item($cart_item_key);

        if (!$item_data) {
            return;
        }

        $this->send_event('remove_from_cart_server', $item_data);
    }

    public function begin_checkout() {
        // Skip if cart is empty (e.g., after order placed)
        $cart_total = 0;
        $items_count = 0;
        try {
            if (WC()->cart) {
                $cart_total = (float) WC()->cart->get_cart_contents_total();
                $items_count = WC()->cart->get_cart_contents_count();
            }
        } catch (\Throwable $e) {
            // Silent fail
        }

        if ($items_count === 0) {
            return;
        }

        // before_checkout_form fires on each checkout page load
        if ($this->is_duplicate_event('begin_checkout', 300)) {
            return;
        }

        $this->send_event('begin_checkout', [
            'cart_total'      => $cart_total,
            'items_count'     => $items_count,
            'coupon_code'     => $this->get_applied_coupons(),
            'payment_method'  => '',
            'shipping_method' => '',
        ]);
    }

    /**
     * Check if event was sent recently (prevents duplicates from hooks that fire multiple times).
     * Uses transients so it persists across requests within TTL window.
     */
    private function is_duplicate_event($event_name, $ttl = 300) {
        try {
            $scope = get_current_user_id();
            if (!$scope && function_exists('WC') && WC()->session) {
                $scope = (string) WC()->session->get_customer_id();
            }
            $key = 'xcrm_evt_' . md5($event_name . '|' . $scope);
            if (get_transient($key)) {
                return true;
            }
            set_transient($key, 1, $ttl);
            return false;
        } catch (\Throwable $e) {
            return false; // On error, allow event (better to send twice than not at all)
        }
    }

    public function checkout_processed($order_id = null, $posted_data = null, $order = null) {
        // Handle both hook signatures:
        // - woocommerce_checkout_order_processed: ($order_id, $posted_data, $order)
        // - woocommerce_store_api_checkout_order_processed: ($order)
        if ($order instanceof WC_Order) {
            // Store API hook - order is first param
            $order_id = $order->get_id();
        } elseif ($order_id instanceof WC_Order) {
            // Fallback - order passed as first param
            $order = $order_id;
            $order_id = $order->get_id();
        }

        if (!$order || !($order instanceof WC_Order)) {
            return;
        }

        // Dedup guard #1: this flag is written by the queue worker AFTER the
        // backend accepts the event (never at enqueue time). Classic and
        // Store API hooks both land here for the same order.
        if ($order->get_meta('_xcrm_checkout_processed')) {
            return;
        }

        $this->send_event('checkout_processed', [
            'price'           => (float) $order->get_total(),
            'currency'        => $order->get_currency(),
            'cart_total'      => (float) $order->get_total(),
            'items_count'     => $order->get_item_count(),
            'coupon_code'     => $this->get_order_coupons($order),
            'payment_method'  => $order->get_payment_method(),
            'shipping_method' => $order->get_shipping_method(),
        ], $order, [
            'meta_key'   => '_xcrm_checkout_processed',
        ]);
    }

    public function purchase($order_id, $order) {
        $items = [];
        $first_item = null;

        foreach ($order->get_items() as $item) {
            $item_data = [
                'product_id'   => (string) $item->get_product_id(),
                'product_name' => $item->get_name(),
                'price'        => (float) $item->get_total(),
                'quantity'     => $item->get_quantity(),
                'category'     => $this->get_item_category($item),
            ];
            $items[] = $item_data;

            if (!$first_item) {
                $first_item = $item_data;
            }
        }

        // Dedup guard #1: written by the queue worker after backend acceptance.
        if ($order->get_meta('_xcrm_purchase')) {
            return;
        }

        $this->send_event('purchase', array_merge([
            'order_id'        => (string) $order_id,
            'product_id'      => $first_item ? $first_item['product_id'] : '',
            'product_name'    => $first_item ? $first_item['product_name'] : '',
            'price'           => (float) $order->get_total(),
            'quantity'        => $first_item ? $first_item['quantity'] : 0,
            'currency'        => $order->get_currency(),
            'coupon_code'     => $this->get_order_coupons($order),
            'payment_method'  => $order->get_payment_method(),
            'category'        => $first_item ? $first_item['category'] : '',
            'revenue'         => (float) $order->get_total(),
            'items'           => $items,
        ]), $order, [
            'meta_key'   => '_xcrm_purchase',
        ]);
    }

    public function order_status_changed($order_id, $old_status, $new_status, $order) {
        $this->send_event('order_status_changed', [
            'order_id'  => (string) $order_id,
            'old_status' => $old_status,
            'new_status' => $new_status,
            'price'     => (float) $order->get_total(),
            'currency'  => $order->get_currency(),
        ], $order);
    }

    public function order_paid($order_id) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $this->send_event('order_paid', [
            'order_id'       => (string) $order_id,
            'payment_method' => $order->get_payment_method(),
            'price'          => (float) $order->get_total(),
            'currency'       => $order->get_currency(),
            'revenue'        => (float) $order->get_total(),
        ], $order);
    }

    public function order_cancelled($order_id) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $this->send_event('order_cancelled', [
            'order_id' => (string) $order_id,
            'reason'   => $order->get_cancel_order_reason(),
            'price'    => (float) $order->get_total(),
            'currency' => $order->get_currency(),
        ], $order);
    }

    public function order_refunded($order_id, $refund_id = false) {
        $order = wc_get_order($order_id);

        if (!$order) {
            return;
        }

        $refund = $refund_id ? wc_get_order($refund_id) : null;

        $this->send_event('order_refunded', [
            'order_id'      => (string) $order_id,
            'refund_id'     => (string) $refund_id,
            'refund_amount' => $refund ? (float) $refund->get_amount() : 0,
            'price'         => (float) $order->get_total(),
            'currency'      => $order->get_currency(),
        ], $order);
    }

    public function coupon_applied($coupon) {
        $this->send_event('coupon_applied', [
            'coupon_code'     => $coupon->get_code(),
            'discount_amount' => (float) $coupon->get_discount_amount(),
            'price'           => (float) $coupon->get_discount_amount(),
        ]);
    }

    public function coupon_removed($coupon) {
        $this->send_event('coupon_removed', [
            'coupon_code' => $coupon->get_code(),
        ]);
    }

    public function add_product_meta() {
        if (!is_product()) {
            return;
        }

        global $product;

        if (!$product) {
            return;
        }

        $product_id   = $product->get_id();
        $variation_id = 0;

        if ($product->is_type('variation')) {
            $variation_id = $product->get_variation_id();
            $parent       = wc_get_product($product->get_parent_id());
        } else {
            $parent = $product;
        }

        $data = [
            'type'         => 'product',
            'product_id'   => (string) $product_id,
            'variation_id' => (string) $variation_id,
            'product_name' => $product->get_name(),
            'price'        => round((float) $product->get_price()),
            'currency'     => get_woocommerce_currency(),
            'category'     => $parent ? $this->get_first_category($parent) : '',
        ];

        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE);

        printf(
            '<meta name="xcrm-page" content="%s">' . "\n",
            esc_attr($json)
        );
    }

    public function add_identify_meta() {
        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }

        $order_id = absint(get_query_var('order-received'));
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // LOCAL-ONLY pid lookup — never perform remote HTTP on a
        // customer-facing page (order-received). If the pid is not cached
        // yet, the queued purchase/order job resolves and stores it in the
        // background; this page simply ships without client_pid.
        $client_pid = (string) $order->get_meta('_xcrm_client_pid');
        if ($client_pid === '' && $order->get_customer_id()) {
            $client_pid = (string) get_user_meta($order->get_customer_id(), 'xcrm_client_pid', true);
        }

        $customer = $this->customer_from_order($order);
        $customer['client_pid'] = $client_pid;

        $data = [
            'type'        => 'identify',
            'client_pid'  => $client_pid !== '' ? (string) $client_pid : null,
            'CUID'        => (string) ($customer['CUID'] ?: $order->get_customer_id()),
            'name'        => $customer['full_name'],
            'first_name'  => $customer['first_name'],
            'last_name'   => $customer['last_name'],
            'email'       => $customer['email'],
            'phone'       => $customer['phone'],
            'city'        => $customer['city'],
            'country'     => $customer['country'],
        ];

        $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE);

        printf(
            '<meta name="xcrm-page" content="%s">' . "\n",
            esc_attr($json)
        );
    }

    private function get_first_category($product) {
        try {
            if (!$product || !method_exists($product, 'get_category_ids')) {
                return '';
            }
            $category_ids = $product->get_category_ids();

            if (empty($category_ids)) {
                return '';
            }

            $term = get_term($category_ids[0], 'product_cat');

            if ($term && !is_wp_error($term)) {
                return $term->name;
            }
        } catch (\Throwable $e) {
            // Silent fail
        }

        return '';
    }

    private function get_item_category($item) {
        try {
            if (!$item || !method_exists($item, 'get_product')) {
                return '';
            }
            $product = $item->get_product();

            if (!$product) {
                return '';
            }

            return $this->get_first_category($product);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function get_applied_coupons() {
        try {
            if (!WC()->cart) {
                return '';
            }

            $coupons = WC()->cart->get_applied_coupons();

            return !empty($coupons) ? implode(', ', $coupons) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function get_order_coupons($order) {
        try {
            if (!$order || !method_exists($order, 'get_coupon_codes')) {
                return '';
            }
            $coupons = $order->get_coupon_codes();

            return !empty($coupons) ? implode(', ', $coupons) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}
