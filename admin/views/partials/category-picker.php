<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Shared company-category picker (server-driven catalog).
 *
 * Used by: wizard step 5, dashboard completion banner, settings change flow.
 * One instance per screen. JS: XCRMAdmin.initCategoryPicker().
 *
 * Vars: context (string) — 'wizard' | 'dashboard' | 'settings' (styling hooks)
 *       show_skip (bool) — render the "later" link slot (wizard only)
 */
$context = $context ?? 'dashboard';
?>
<div class="xcrm-cat-picker" id="xcrm-cat-picker" data-context="<?php echo esc_attr($context); ?>">
    <!-- Loading skeletons -->
    <div id="xcrm-cat-loading" class="xcrm-cat-loading" aria-hidden="true">
        <div class="xcrm-cat-card xcrm-skeleton" style="height:86px"></div>
        <div class="xcrm-cat-card xcrm-skeleton" style="height:86px"></div>
        <div class="xcrm-cat-card xcrm-skeleton" style="height:86px"></div>
        <div class="xcrm-cat-card xcrm-skeleton" style="height:86px"></div>
    </div>

    <!-- Error + retry (API down / JWT invalid) -->
    <div id="xcrm-cat-error" class="xcrm-hidden">
        <div class="xcrm-empty-state" role="alert">
            <div class="xcrm-empty-state-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">دریافت فهرست دسته‌بندی‌ها ناموفق بود</h3>
            <p class="xcrm-empty-state-description" id="xcrm-cat-error-msg">ارتباط با سرور XForosh برقرار نشد.</p>
            <button type="button" id="xcrm-cat-retry" class="xcrm-btn xcrm-btn--primary">تلاش مجدد</button>
        </div>
    </div>

    <!-- Empty catalog -->
    <div id="xcrm-cat-empty" class="xcrm-hidden">
        <div class="xcrm-empty-state" role="status">
            <div class="xcrm-empty-state-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            </div>
            <h3 class="xcrm-empty-state-title">دسته‌بندی‌ای ثبت نشده</h3>
            <p class="xcrm-empty-state-description">فهرست دسته‌بندی‌ها از سرور دریافت شد اما موردی موجود نیست. بعداً دوباره بررسی کنید.</p>
        </div>
    </div>

    <!-- Body -->
    <div id="xcrm-cat-body" class="xcrm-hidden">
        <label class="xcrm-form-hint" for="xcrm-cat-search" style="display:block;margin-bottom:8px;font-weight:600;color:var(--xcrm-text)">
            نوع فعالیت کسب‌وکار خود را انتخاب کنید
        </label>
        <div class="xcrm-search-input-wrapper" style="max-width:420px;margin-bottom:16px">
            <span class="xcrm-search-input-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </span>
            <input type="text" id="xcrm-cat-search" class="xcrm-search-input"
                   placeholder="جستجوی دسته‌بندی..." autocomplete="off"
                   aria-label="جستجوی دسته‌بندی" aria-controls="xcrm-cat-mains">
        </div>

        <div id="xcrm-cat-no-results" class="xcrm-search-input-no-results xcrm-hidden">دسته‌بندی‌ای با این عبارت یافت نشد</div>

        <!-- Main category cards -->
        <div id="xcrm-cat-mains" class="xcrm-cat-grid" role="listbox" aria-label="دسته‌بندی‌های اصلی"></div>

        <!-- Sub categories (required — PATCH contract takes sub_category_id) -->
        <div id="xcrm-cat-subs-wrap" class="xcrm-hidden" style="margin-top:20px">
            <div class="xcrm-attribution-label" id="xcrm-cat-subs-label" style="margin-bottom:10px">زیردسته</div>
            <div id="xcrm-cat-subs" class="xcrm-chip-row" role="listbox" aria-label="زیردسته‌ها"></div>
            <p class="xcrm-form-hint" id="xcrm-cat-subs-hint">برای ادامه، یک زیردسته انتخاب کنید.</p>
        </div>

        <!-- Selection summary -->
        <div id="xcrm-cat-selected" class="xcrm-hidden" style="margin-top:16px">
            <div class="xcrm-banner xcrm-banner--success" style="margin-bottom:0">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <div>
                    <strong class="xcrm-banner-title">انتخاب شما</strong>
                    <span id="xcrm-cat-selected-label"></span>
                </div>
            </div>
        </div>
    </div>
</div>
