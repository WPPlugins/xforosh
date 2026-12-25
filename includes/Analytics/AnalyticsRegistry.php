<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Analytics page + navigation-group registry.
 *
 * Single source for: grouped in-app navigation, cross-navigation links and
 * availability resolution. Adding a new analytics page = one entry here +
 * one view + one page script (see AGENTS.md).
 *
 * SLUGS ARE A CONTRACT — do not rename existing slugs (AJAX/bookmarks/back-compat).
 */
class XCRM_AnalyticsRegistry {

    /** Navigation groups in canonical display order. */
    public static function groups() {
        return [
            'overview'     => ['label' => 'پیشخوان'],
            'behavior'     => ['label' => 'رفتار و تعامل مشتریان'],
            'acquisition'  => ['label' => 'جذب و بازاریابی'],
            'sales'        => ['label' => 'تحلیل فروش و درآمد'],
            'integrations' => ['label' => 'یکپارچه‌سازی و داده'],
            'settings'     => ['label' => 'تنظیمات'],
        ];
    }

    /**
     * Page records.
     * requires: '' | 'woocommerce' — integration gate for visibility.
     */
    public static function pages() {
        return [
            [
                'slug'      => 'xcrm',
                'group'     => 'overview',
                'label'     => 'پیشخوان',
                'desc'      => 'نمای کلی کسب‌وکار و آمادگی داده‌ها',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-behavior',
                'group'     => 'behavior',
                'label'     => 'رفتار مشتریان',
                'desc'      => 'قیف تبدیل و نقاط ریزش',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-journey',
                'group'     => 'behavior',
                'label'     => 'سفر مشتری',
                'desc'      => 'رویدادهای تک‌مشتری به ترتیب زمانی',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-traffic',
                'group'     => 'acquisition',
                'label'     => 'منابع ترافیک',
                'desc'      => 'کانال‌ها و بازدیدهای ورودی',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-acquisition',
                'group'     => 'acquisition',
                'label'     => 'مسیر جذب مشتری',
                'desc'      => 'نحوه ورود هر مشتری و مسیر تبدیل',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-market-automation',
                'group'     => 'acquisition',
                'label'     => 'مارکتینگ اتومیشن',
                'desc'      => 'اتوماسیون بازاریابی با Xcrm فروش و n8n اختصاصی',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-revenue',
                'group'     => 'sales',
                'label'     => 'منابع درآمد',
                'desc'      => 'درآمد و تبدیل از هر منبع ترافیک',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-stats-opportunity',
                'group'     => 'sales',
                'label'     => 'فرصت‌های فروش',
                'desc'      => 'محصولات و مشتریان با بیشترین پتانسیل',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-health',
                'group'     => 'integrations',
                'label'     => 'سلامت رهگیری',
                'desc'      => 'متریک‌ها، صف پس‌زمینه و وضعیت اتصال',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-settings',
                'group'     => 'settings',
                'label'     => 'تنظیمات',
                'desc'      => 'حساب، حریم خصوصی و یکپارچه‌سازی‌ها',
                'requires'  => '',
            ],
        ];
    }

    /** Cross-navigation: related slugs shown as chips on each analytics page. */
    public static function related($slug) {
        $map = [
            'xcrm-stats-revenue'     => ['xcrm-stats-traffic', 'xcrm-stats-acquisition', 'xcrm-stats-behavior'],
            'xcrm-stats-opportunity' => ['xcrm-stats-revenue', 'xcrm-stats-behavior', 'xcrm'],
            'xcrm-stats-traffic'     => ['xcrm-stats-acquisition', 'xcrm-stats-revenue', 'xcrm-stats-journey'],
            'xcrm-stats-acquisition' => ['xcrm-stats-traffic', 'xcrm-stats-journey', 'xcrm-stats-revenue'],
            'xcrm-stats-behavior'    => ['xcrm-stats-journey', 'xcrm-stats-opportunity', 'xcrm-stats-revenue'],
            'xcrm-stats-journey'     => ['xcrm-stats-acquisition', 'xcrm-stats-behavior', 'xcrm-stats-traffic'],
            'xcrm-health'            => ['xcrm-settings', 'xcrm'],
            'xcrm-settings'          => ['xcrm-health', 'xcrm'],
            'xcrm-market-automation' => ['xcrm', 'xcrm-stats-acquisition', 'xcrm-health'],
            'xcrm'                   => ['xcrm-stats-revenue', 'xcrm-stats-behavior', 'xcrm-health'],
        ];
        return $map[$slug] ?? [];
    }

    public static function page_by_slug($slug) {
        foreach (self::pages() as $page) {
            if ($page['slug'] === $slug) {
                return $page;
            }
        }
        return null;
    }
}
