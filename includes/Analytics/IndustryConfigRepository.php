<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Industry configuration — keyed by the SERVER's main-category code
 * (e.g. "medical", "ecommerce-marketplace"). The category CATALOG itself is
 * never hardcoded here (it comes from companies/categories/); this repository
 * only maps known codes → presentation config, with a universal fallback.
 *
 * Adding a new supported industry = one array entry (see AGENTS.md).
 *
 * Config contract:
 *   industry_label       fa display name for the industry
 *   terminology          presentation-layer labels (event/API names unchanged)
 *   nav_emphasis         nav group order for this industry
 *   primary_stats_endpoint  one cached stats endpoint for the dashboard KPI strip
 *   kpi_plan             KPI definitions evaluated against that endpoint's payload
 *                        [{label, path|sum|calc, format}] — only real fields
 *   widgets              dashboard deep-link cards (no fabricated metrics)
 */
class XCRM_Analytics_IndustryConfigRepository {

    private static $configs = null;

    private static function base() {
        return [
            'industry_label'           => 'کسب‌وکار',
            'terminology'              => [
                'conversion'   => 'تبدیل',
                'lead'         => 'مشتری بالقوه',
                'interest'     => 'علاقه‌مندی',
                'journey'      => 'مسیر مشتری',
                'abandonment'  => 'ریزش',
                'customer'     => 'مشتری',
                'product'      => 'محصول',
                'revenue'      => 'درآمد',
                // Advanced-page terms (Task 21): generic Persian fallbacks every
                // industry inherits; configs below override only where the
                // industry has a natural term. Keys align with the registry's
                // page labels (AnalyticsRegistry).
                'funnel'       => 'قیف',
                'cohort'       => 'کوهورت',
                'ltv'          => 'ارزش عمر مشتری',
                'retention'    => 'نگه‌داشت مشتری',
                'rfm'          => 'تحلیل رفتار خرید',
                'path'         => 'مسیر',
                'session'      => 'نشست',
                'segment'      => 'بخش‌بندی',
                'client'       => 'مشتری',
                'pipeline'     => 'پیپ‌لاین فروش',
                'campaign'     => 'کمپین',
            ],
            'nav_emphasis'             => ['overview', 'analytics', 'sales', 'acquisition', 'behavior', 'crm', 'integrations', 'settings'],
            'primary_stats_endpoint'   => 'stats/customer-behavior/',
            'kpi_plan'                 => [],
            'widgets'                  => [],
        ];
    }

    public static function get($main_code) {
        $configs = self::configs();
        $main_code = (string) $main_code;
        if ($main_code !== '' && isset($configs[$main_code])) {
            return $configs[$main_code];
        }
        return $configs['default'];
    }

    public static function supported_codes() {
        return array_keys(self::configs());
    }

    private static function configs() {
        if (self::$configs !== null) {
            return self::$configs;
        }

        // Shared KPI plans (real payload fields only).
        $behavior_plan = [
            ['label' => 'بازدیدکنندگان', 'path' => 'funnel.0.count', 'format' => 'number'],
            ['label' => 'تبدیل نهایی', 'path' => 'funnel.-1.count', 'format' => 'number'],
            ['label' => 'نرخ تبدیل کل', 'calc' => ['op' => 'rate', 'num' => 'funnel.-1.count', 'den' => 'funnel.0.count'], 'format' => 'percent'],
            ['label' => 'بیشترین ریزش', 'path' => 'drop_offs.0.drop', 'suffix' => '%', 'format' => 'number'],
        ];
        $revenue_plan = [
            ['label' => 'کل درآمد', 'path' => 'total_revenue', 'format' => 'currency'],
            ['label' => 'تعداد خرید', 'sum' => 'sources.purchases', 'format' => 'number'],
            ['label' => 'بازدیدها', 'sum' => 'sources.visits', 'format' => 'number'],
            ['label' => 'نرخ تبدیل', 'calc' => ['op' => 'rate', 'sum_num' => 'sources.purchases', 'sum_den' => 'sources.visits'], 'format' => 'percent'],
        ];

        $c = [];

        // ── E-commerce ─────────────────────────────────────────
        $c['ecommerce-marketplace'] = [
            'industry_label'         => 'فروشگاه اینترنتی',
            'terminology'            => [
                'conversion'  => 'خرید',
                'lead'        => 'مشتری بالقوه',
                'interest'    => 'علاقه به محصول',
                'journey'     => 'مسیر خرید',
                'abandonment' => 'سبد رهاشده',
                'customer'    => 'مشتری',
                'product'     => 'محصول',
                'revenue'     => 'درآمد',
                'funnel'      => 'قیف خرید',
                'retention'   => 'خرید مجدد',
                'campaign'    => 'کمپین فروش',
            ],
            'nav_emphasis'           => ['overview', 'analytics', 'sales', 'acquisition', 'behavior', 'crm', 'integrations', 'settings'],
            'primary_stats_endpoint' => 'stats/revenue-sources/',
            'kpi_plan'               => $revenue_plan,
            'widgets'                => [
                ['id' => 'revenue', 'title' => 'منابع درآمد', 'desc' => 'ببینید پول شما از کجا می‌آید', 'slug' => 'xcrm-stats-revenue', 'icon' => 'money'],
                ['id' => 'abandoned', 'title' => 'سبدهای رهاشده', 'desc' => 'خریدهای ناتمام را بازیابی کنید', 'slug' => 'xcrm-stats-abandoned', 'icon' => 'cart', 'requires' => 'woocommerce'],
                ['id' => 'opportunity', 'title' => 'فرصت‌های فروش', 'desc' => 'محصولات با بازدید بالا و تبدیل پایین', 'slug' => 'xcrm-stats-opportunity', 'icon' => 'target'],
                ['id' => 'acquisition', 'title' => 'مسیر جذب مشتری', 'desc' => 'مشتریان از کجا رسیده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
            ],
        ];

        // ── Healthcare ─────────────────────────────────────────
        $c['medical'] = [
            'industry_label'         => 'سلامت و درمان',
            'terminology'            => [
                'conversion'  => 'درخواست نوبت',
                'lead'        => 'متقاضی خدمت',
                'interest'    => 'علاقه به خدمت',
                'journey'     => 'مسیر درخواست',
                'abandonment' => 'درخواست نیمه‌کاره',
                'customer'    => 'بیمار/مراجعه‌کننده',
                'product'     => 'خدمت',
                'revenue'     => 'درآمد',
                'funnel'      => 'قیف درخواست‌ها',
                'cohort'      => 'بازگشت بیماران',
                'retention'   => 'بازگشت مراجعان',
                'client'      => 'مراجعه‌کننده',
            ],
            'nav_emphasis'           => ['overview', 'analytics', 'behavior', 'crm', 'acquisition', 'sales', 'integrations', 'settings'],
            'primary_stats_endpoint' => 'stats/customer-behavior/',
            'kpi_plan'               => $behavior_plan,
            'widgets'                => [
                ['id' => 'behavior', 'title' => 'قیف درخواست‌ها', 'desc' => 'از بازدید تا درخواست نوبت', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                ['id' => 'journey', 'title' => 'مسیر مراجعان', 'desc' => 'سفر هر مراجعه‌کننده', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
                ['id' => 'acquisition', 'title' => 'منابع جذب', 'desc' => 'بیماران از کجا رسیده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                ['id' => 'traffic', 'title' => 'منابع ترافیک', 'desc' => 'کانال‌های ورودی', 'slug' => 'xcrm-stats-traffic', 'icon' => 'chart'],
            ],
        ];

        // ── Education ──────────────────────────────────────────
        $c['education'] = [
            'industry_label'         => 'آموزش و یادگیری',
            'terminology'            => [
                'conversion'  => 'ثبت‌نام',
                'lead'        => 'متقاضی',
                'interest'    => 'علاقه به دوره',
                'journey'     => 'مسیر ثبت‌نام',
                'abandonment' => 'ثبت‌نام نیمه‌کاره',
                'customer'    => 'دانش‌آموز/زبان‌آموز',
                'product'     => 'دوره',
                'revenue'     => 'درآمد',
                'funnel'      => 'قیف ثبت‌نام',
                'retention'   => 'بازگشت دانش‌آموزان',
                'client'      => 'دانش‌آموز',
            ],
            'nav_emphasis'           => ['overview', 'analytics', 'behavior', 'crm', 'acquisition', 'sales', 'integrations', 'settings'],
            'primary_stats_endpoint' => 'stats/customer-behavior/',
            'kpi_plan'               => $behavior_plan,
            'widgets'                => [
                ['id' => 'behavior', 'title' => 'قیف ثبت‌نام', 'desc' => 'از بازدید تا ثبت‌نام', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                ['id' => 'opportunity', 'title' => 'دوره‌های پرتقاضا', 'desc' => 'علاقه بالا، ثبت‌نام پایین', 'slug' => 'xcrm-stats-opportunity', 'icon' => 'target'],
                ['id' => 'journey', 'title' => 'مسیر متقاضیان', 'desc' => 'سفر هر زبان‌آموز', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
                ['id' => 'acquisition', 'title' => 'منابع جذب', 'desc' => 'ثبت‌نام‌ها از کجا آمده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
            ],
        ];

        // ── Real estate ────────────────────────────────────────
        foreach (['online-classifieds-realestate', 'real-estate'] as $code) {
            $c[$code] = [
                'industry_label'         => 'املاک',
                'terminology'            => [
                    'conversion'  => 'درخواست بازدید',
                    'lead'        => 'خریدار/مستأجر بالقوه',
                    'interest'    => 'علاقه به ملک',
                    'journey'     => 'مسیر استعلام',
                    'abandonment' => 'استعلام نیمه‌کاره',
                    'customer'    => 'متقاضی ملک',
                    'product'     => 'ملک',
                    'revenue'     => 'درآمد',
                    'funnel'      => 'قیف استعلام',
                    'client'      => 'متقاضی ملک',
                ],
                'nav_emphasis'           => ['overview', 'analytics', 'acquisition', 'behavior', 'crm', 'sales', 'integrations', 'settings'],
                'primary_stats_endpoint' => 'stats/customer-behavior/',
                'kpi_plan'               => $behavior_plan,
                'widgets'                => [
                    ['id' => 'acquisition', 'title' => 'منابع استعلام', 'desc' => 'متقاضیان از کجا رسیده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                    ['id' => 'behavior', 'title' => 'قیف استعلام', 'desc' => 'از بازدید تا درخواست', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                    ['id' => 'journey', 'title' => 'مسیر متقاضیان', 'desc' => 'سفر هر استعلام‌کننده', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
                    ['id' => 'traffic', 'title' => 'منابع ترافیک', 'desc' => 'بازدید ملک‌ها از کجا', 'slug' => 'xcrm-stats-traffic', 'icon' => 'chart'],
                ],
            ];
        }

        // ── Professional services ──────────────────────────────
        $c['professional-services'] = [
            'industry_label'         => 'خدمات حرفه‌ای',
            'terminology'            => [
                'conversion'  => 'درخواست خدمات',
                'lead'        => 'پروژه بالقوه',
                'interest'    => 'علاقه به خدمت',
                'journey'     => 'مسیر درخواست',
                'abandonment' => 'درخواست نیمه‌کاره',
                'customer'    => 'مشتری',
                'product'     => 'خدمت',
                'revenue'     => 'درآمد',
                'funnel'      => 'قیف تبدیل',
                'client'      => 'کارفرما',
            ],
            'nav_emphasis'           => ['overview', 'analytics', 'acquisition', 'behavior', 'crm', 'sales', 'integrations', 'settings'],
            'primary_stats_endpoint' => 'stats/customer-behavior/',
            'kpi_plan'               => $behavior_plan,
            'widgets'                => [
                ['id' => 'acquisition', 'title' => 'منابع درخواست', 'desc' => 'پروژه‌ها از کجا رسیده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                ['id' => 'behavior', 'title' => 'قیف تبدیل', 'desc' => 'از بازدید تا درخواست خدمات', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                ['id' => 'journey', 'title' => 'مسیر مشتریان', 'desc' => 'سفر هر مشتری بالقوه', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
                ['id' => 'revenue', 'title' => 'منابع درآمد', 'desc' => 'درآمد از کدام کانال', 'slug' => 'xcrm-stats-revenue', 'icon' => 'money'],
            ],
        ];

        // ── Marketing / advertising agencies ───────────────────
        foreach (['marketing-advertising-agencies', 'marketing-advertising'] as $code) {
            $c[$code] = [
                'industry_label'         => 'بازاریابی و تبلیغات',
                'terminology'            => [
                    'conversion'  => 'سرنخ تبدیل‌شده',
                    'lead'        => 'سرنخ',
                    'interest'    => 'علاقه به کمپین',
                    'journey'     => 'مسیر کمپین',
                    'abandonment' => 'کمپین نیمه‌کاره',
                    'customer'    => 'مشتری کمپین',
                    'product'     => 'کمپین',
                    'revenue'     => 'درآمد کمپین',
                    'campaign'    => 'کمپین تبلیغاتی',
                ],
                'nav_emphasis'           => ['overview', 'analytics', 'acquisition', 'sales', 'behavior', 'crm', 'integrations', 'settings'],
                'primary_stats_endpoint' => 'stats/revenue-sources/',
                'kpi_plan'               => $revenue_plan,
                'widgets'                => [
                    ['id' => 'revenue', 'title' => 'درآمد کمپین‌ها', 'desc' => 'کمپین‌ها چقدر درآمد ساخته‌اند', 'slug' => 'xcrm-stats-revenue', 'icon' => 'money'],
                    ['id' => 'traffic', 'title' => 'منابع ترافیک', 'desc' => 'عملکرد کانال‌ها', 'slug' => 'xcrm-stats-traffic', 'icon' => 'chart'],
                    ['id' => 'acquisition', 'title' => 'مسیر جذب', 'desc' => 'اتریبیوشن اولین و آخرین لمس', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'target'],
                ],
            ];
        }

        // ── Food & hospitality & beauty & fitness (engagement-led) ─
        foreach (['food', 'hospitality', 'beauty', 'sports-fitness', 'home-services', 'personal-services'] as $code) {
            $labels = [
                'food'            => 'رستوران و غذا',
                'hospitality'     => 'اقامت و مهمان‌نوازی',
                'beauty'          => 'زیبایی و سلامت',
                'sports-fitness'  => 'ورزش و تناسب اندام',
                'home-services'   => 'خدمات منزل',
                'personal-services' => 'خدمات شخصی',
            ];
            $c[$code] = [
                'industry_label'         => $labels[$code],
                'terminology'            => [
                    'conversion'  => 'رزرو/خرید',
                    'lead'        => 'متقاضی رزرو',
                    'interest'    => 'علاقه به خدمات',
                    'journey'     => 'مسیر رزرو',
                    'abandonment' => 'رزرو نیمه‌کاره',
                    'customer'    => 'مشتری',
                    'product'     => 'خدمت',
                    'revenue'     => 'درآمد',
                    'funnel'      => 'قیف رزرو',
                    'retention'   => 'مشتریان وفادار',
                ],
                'nav_emphasis'           => ['overview', 'analytics', 'sales', 'acquisition', 'behavior', 'crm', 'integrations', 'settings'],
                'primary_stats_endpoint' => 'stats/customer-behavior/',
                'kpi_plan'               => $behavior_plan,
                'widgets'                => [
                    ['id' => 'behavior', 'title' => 'قیف تبدیل', 'desc' => 'از بازدید تا رزرو/خرید', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                    ['id' => 'acquisition', 'title' => 'منابع جذب', 'desc' => 'مشتریان از کجا رسیده‌اند', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                    ['id' => 'traffic', 'title' => 'منابع ترافیک', 'desc' => 'کانال‌های ورودی', 'slug' => 'xcrm-stats-traffic', 'icon' => 'chart'],
                    ['id' => 'journey', 'title' => 'مسیر مشتریان', 'desc' => 'سفر مشتریان وفادار', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
                ],
            ];
        }

        // ── Technology / SaaS ──────────────────────────────────
        foreach (['technology', 'enterprise-saas-cloud'] as $code) {
            $c[$code] = [
                'industry_label'         => 'فناوری و نرم‌افزار',
                'terminology'            => [
                    'conversion'  => 'فعال‌سازی/خرید اشتراک',
                    'lead'        => 'کاربر بالقوه',
                    'interest'    => 'علاقه به محصول',
                    'journey'     => 'مسیر فعال‌سازی',
                    'abandonment' => 'ثبت‌نام نیمه‌کاره',
                    'customer'    => 'کاربر',
                    'product'     => 'محصول',
                    'revenue'     => 'درآمد',
                    'funnel'      => 'قیف فعال‌سازی',
                    'cohort'      => 'کوهورت کاربران',
                    'retention'   => 'نگه‌داشت کاربران',
                    'client'      => 'کاربر',
                ],
                'nav_emphasis'           => ['overview', 'analytics', 'sales', 'acquisition', 'behavior', 'crm', 'integrations', 'settings'],
                'primary_stats_endpoint' => 'stats/revenue-sources/',
                'kpi_plan'               => $revenue_plan,
                'widgets'                => [
                    ['id' => 'revenue', 'title' => 'منابع درآمد', 'desc' => 'درآمد اشتراک‌ها', 'slug' => 'xcrm-stats-revenue', 'icon' => 'money'],
                    ['id' => 'behavior', 'title' => 'قیف فعال‌سازی', 'desc' => 'از بازدید تا خرید', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                    ['id' => 'acquisition', 'title' => 'منابع جذب', 'desc' => 'کاربران از کجا', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                ],
            ];
        }

        // ── Universal fallback (incl. code "other") ────────────
        $c['default'] = array_merge(self::base(), [
            'industry_label'         => 'کسب‌وکار',
            'primary_stats_endpoint' => 'stats/customer-behavior/',
            'kpi_plan'               => $behavior_plan,
            'widgets'                => [
                ['id' => 'behavior', 'title' => 'رفتار مشتریان', 'desc' => 'قیف تبدیل و نقاط ریزش', 'slug' => 'xcrm-stats-behavior', 'icon' => 'funnel'],
                ['id' => 'traffic', 'title' => 'منابع ترافیک', 'desc' => 'کاربران از کجا آمده‌اند', 'slug' => 'xcrm-stats-traffic', 'icon' => 'chart'],
                ['id' => 'acquisition', 'title' => 'مسیر جذب مشتری', 'desc' => 'نحوه ورود مشتریان', 'slug' => 'xcrm-stats-acquisition', 'icon' => 'users'],
                ['id' => 'journey', 'title' => 'سفر مشتری', 'desc' => 'رویدادهای هر مشتری', 'slug' => 'xcrm-stats-journey', 'icon' => 'activity'],
            ],
        ]);
        $c['other'] = $c['default'];

        // Every configured industry inherits base keys it didn't define.
        // Terminology merges KEY-BY-KEY: a config defining only its own
        // labels still inherits the rest (incl. the advanced-page terms)
        // from base — that is the fallback chain Task 21 pins.
        $base_terms = self::base()['terminology'];
        foreach ($c as $key => $config) {
            $merged = array_merge(self::base(), $config);
            $merged['terminology'] = array_merge($base_terms, $config['terminology'] ?? []);
            $c[$key] = $merged;
        }

        self::$configs = $c;
        return self::$configs;
    }
}
