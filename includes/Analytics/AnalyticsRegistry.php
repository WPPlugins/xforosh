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
            'sales'        => ['label' => 'تحلیل فروش و درآمد'],
            'acquisition'  => ['label' => 'جذب و بازاریابی'],
            'behavior'     => ['label' => 'رفتار و تعامل مشتریان'],
            // 'analytics'    => ['label' => 'تحلیل پیشرفته'],
            // 'crm'          => ['label' => 'مدیریت مشتریان'],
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
                'slug'      => 'xcrm-stats-abandoned',
                'group'     => 'sales',
                'label'     => 'سبدهای رهاشده',
                'desc'      => 'سبدهای خرید بدون تکمیل',
                'requires'  => 'woocommerce',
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
            [
                'slug'      => 'xcrm-funnels',
                'group'     => 'analytics',
                'label'     => 'قیف‌های فروش',
                'desc'      => 'مسیر تبدیل، ریزش گام‌ها و مقایسه قیف‌ها',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-cohorts',
                'group'     => 'analytics',
                'label'     => 'کوهورت‌ها',
                'desc'      => 'ماندگاری گروه‌های کاربران به تفکیک دوره',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-ltv',
                'group'     => 'analytics',
                'label'     => 'ارزش عمر مشتری',
                'desc'      => 'منحنی درآمد مشتری و ماندگاری به تفکیک کانال',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-rfm',
                'group'     => 'analytics',
                'label'     => 'تحلیل RFM',
                'desc'      => 'ماتریس تازگی، دفعات و ارزش خرید',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-paths',
                'group'     => 'analytics',
                'label'     => 'تحلیل مسیر',
                'desc'      => 'مسیرهای حرکت کاربران و گذارهای میان رویدادها',
                'requires'  => '',
            ],
            // [
            //     'slug'      => 'xcrm-sessions',
            //     'group'     => 'analytics',
            //     'label'     => 'نشست‌ها',
            //     'desc'      => 'آمار نشست، مدت زمان و روند بازدید',
            //     'requires'  => '',
            // ],
            [
                'slug'      => 'xcrm-segments',
                'group'     => 'analytics',
                'label'     => 'بخش‌بندی کاربران',
                'desc'      => 'فهرست بخش‌ها و تحلیل هر بخش',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-reports',
                'group'     => 'analytics',
                'label'     => 'مرکز گزارش‌ها',
                'desc'      => 'پیش‌نمایش گزارش‌ها و خروجی CSV',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-clients',
                'group'     => 'crm',
                'label'     => 'مشتریان',
                'desc'      => 'دایرکتوری مشتریان با جست‌وجو و جزئیات',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-pipelines',
                'group'     => 'crm',
                'label'     => 'پیپ‌لاین فروش',
                'desc'      => 'مراحل، توزیع و نرخ تبدیل پیپ‌لاین',
                'requires'  => '',
            ],
            [
                'slug'      => 'xcrm-campaigns',
                'group'     => 'crm',
                'label'     => 'کمپین‌ها',
                'desc'      => 'فهرست کمپین‌ها، آمار و لاگ اجراها',
                'requires'  => '',
            ],
        ];
    }

    /** Cross-navigation: related slugs shown as chips on each analytics page. */
    public static function related($slug) {
        $map = [
            'xcrm-stats-revenue'     => ['xcrm-stats-traffic', 'xcrm-stats-acquisition', 'xcrm-stats-behavior'],
            'xcrm-stats-opportunity' => ['xcrm-stats-revenue', 'xcrm-stats-behavior', 'xcrm-stats-abandoned'],
            'xcrm-stats-abandoned'   => ['xcrm-stats-opportunity', 'xcrm-stats-revenue', 'xcrm-stats-behavior'],
            'xcrm-stats-traffic'     => ['xcrm-stats-acquisition', 'xcrm-stats-revenue', 'xcrm-stats-journey'],
            'xcrm-stats-acquisition' => ['xcrm-stats-traffic', 'xcrm-stats-journey', 'xcrm-stats-revenue'],
            'xcrm-stats-behavior'    => ['xcrm-stats-journey', 'xcrm-stats-opportunity', 'xcrm-stats-revenue'],
            'xcrm-stats-journey'     => ['xcrm-stats-acquisition', 'xcrm-stats-behavior', 'xcrm-stats-traffic'],
            'xcrm-health'            => ['xcrm-settings', 'xcrm'],
            'xcrm-settings'          => ['xcrm-health', 'xcrm'],
            'xcrm-funnels'           => ['xcrm-cohorts', 'xcrm-ltv', 'xcrm'],
            'xcrm-cohorts'           => ['xcrm-ltv', 'xcrm-funnels', 'xcrm'],
            'xcrm-ltv'               => ['xcrm-cohorts', 'xcrm-funnels', 'xcrm'],
            'xcrm-rfm'               => ['xcrm-segments', 'xcrm-cohorts', 'xcrm'],
            'xcrm-paths'             => ['xcrm-sessions', 'xcrm-funnels', 'xcrm'],
            'xcrm-sessions'          => ['xcrm-paths', 'xcrm-segments', 'xcrm'],
            'xcrm-segments'          => ['xcrm-rfm', 'xcrm-cohorts', 'xcrm'],
            'xcrm-reports'           => ['xcrm-funnels', 'xcrm-cohorts', 'xcrm'],
            'xcrm-clients'           => ['xcrm-pipelines', 'xcrm-campaigns', 'xcrm-settings'],
            'xcrm-pipelines'         => ['xcrm-clients', 'xcrm-campaigns', 'xcrm-settings'],
            'xcrm-campaigns'         => ['xcrm-clients', 'xcrm-pipelines', 'xcrm-settings'],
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
