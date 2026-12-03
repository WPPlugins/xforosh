<?php
if (!defined('WPINC')) {
    die;
}

$xcrm_gf_connected = get_option('xcrm_wizard_completed') && !empty(get_option('xcrm_api_key'));
?>
<div class="gform-settings__content xcrm-gf-mapping" id="xcrm-admin-root" data-theme="light">
<div class="xcrm-theme-scope">
    <h2>اتصال فرم به XForosh</h2>

    <?php if (!$xcrm_gf_connected): ?>
        <div class="xcrm-banner xcrm-banner--info" role="status">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
                <strong class="xcrm-banner-title">⚙ برای فعال‌سازی این بخش، ابتدا به حساب XForosh خود متصل شوید.</strong>
                <p>پس از تکمیل فرایند راه‌اندازی، می‌توانید فرم‌های Gravity Forms خود را به XForosh متصل کنید تا با پر شدن فرم، مشتری به صورت خودکار در پنل شما ساخته شود.</p>
                <p style="margin-top:10px">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm')); ?>" class="xcrm-btn xcrm-btn--primary xcrm-btn--sm">
                        رفتن به راه‌اندازی XForosh
                    </a>
                </p>
            </div>
        </div>
    <?php else: ?>

        <?php if (isset($saved)): ?>
            <div class="xcrm-banner xcrm-banner--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <span>تنظیمات با موفقیت ذخیره شد.</span>
            </div>
        <?php endif; ?>

        <?php if (isset($disconnected)): ?>
            <div class="xcrm-banner xcrm-banner--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <span>اتصال فرم از XForosh قطع شد.</span>
            </div>
        <?php endif; ?>

        <?php if (!empty($mapping['name']) && !empty($mapping['phone'])): ?>
            <div class="xcrm-banner xcrm-banner--success" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <div>
                    <strong class="xcrm-banner-title">✓ تنظیمات انجام شده</strong>
                    این فرم به XForosh متصل است. با پر کردن فرم، اطلاعات مشتری به صورت خودکار در پنل XForosh شما ثبت می‌شود.
                </div>
            </div>
            <div class="xcrm-gf-actions" style="margin-bottom:16px">
                <form method="post" onsubmit="return confirm('آیا مطمئن هستید؟ اتصال این فرم از XForosh قطع خواهد شد.')">
                    <?php wp_nonce_field("xcrm_gf_mapping_{$form_id}"); ?>
                    <button type="submit" name="xcrm_disconnect_form" class="xcrm-btn xcrm-btn--danger xcrm-btn--sm">
                        قطع اتصال فرم از XForosh
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="xcrm-banner xcrm-banner--warn" role="status">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                <div>
                    <strong class="xcrm-banner-title">⚠ فرم شما هنوز به XForosh متصل نشده</strong>
                    با انجام تنظیمات زیر، هر بار کسی این فرم را پر کند، یک مشتری جدید در پنل XForosh شما ساخته می‌شود.
                </div>
            </div>
        <?php endif; ?>

        <form method="post" class="xcrm-gf-card">
            <?php wp_nonce_field("xcrm_gf_mapping_{$form_id}"); ?>

            <div class="xcrm-gf-section-title">فیلدهای مشتری</div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_field_name"><span class="required">*</span> نام مشتری</label>
                </div>
                <div class="xcrm-gf-field">
                    <select name="xcrm_field_name" id="xcrm_field_name" required>
                        <option value="">-- انتخاب فیلد --</option>
                        <?php foreach ($gravity_fields as $xcrm_field): ?>
                            <option value="<?php echo esc_attr($xcrm_field->id); ?>"
                                <?php selected($mapping['name'] ?? '', $xcrm_field->id); ?>>
                                <?php echo esc_html($xcrm_field->label); ?> (فیلد #<?php echo esc_html($xcrm_field->id); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="xcrm-gf-desc">فیلدی که نام کامل مشتری را نگه می‌دارد.</p>
                </div>
            </div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_field_phone"><span class="required">*</span> شماره تماس</label>
                </div>
                <div class="xcrm-gf-field">
                    <select name="xcrm_field_phone" id="xcrm_field_phone" required>
                        <option value="">-- انتخاب فیلد --</option>
                        <?php foreach ($gravity_fields as $xcrm_field): ?>
                            <option value="<?php echo esc_attr($xcrm_field->id); ?>"
                                <?php selected($mapping['phone'] ?? '', $xcrm_field->id); ?>>
                                <?php echo esc_html($xcrm_field->label); ?> (فیلد #<?php echo esc_html($xcrm_field->id); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <hr class="xcrm-gf-divider">

            <div class="xcrm-gf-section-title">فیلدهای اختیاری</div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_field_email">ایمیل</label>
                </div>
                <div class="xcrm-gf-field">
                    <select name="xcrm_field_email" id="xcrm_field_email">
                        <option value="">-- انتخاب فیلد --</option>
                        <?php foreach ($gravity_fields as $xcrm_field): ?>
                            <option value="<?php echo esc_attr($xcrm_field->id); ?>"
                                <?php selected($mapping['email'] ?? '', $xcrm_field->id); ?>>
                                <?php echo esc_html($xcrm_field->label); ?> (فیلد #<?php echo esc_html($xcrm_field->id); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_pipeline_id">فرایند فروش</label>
                </div>
                <div class="xcrm-gf-field">
                    <div class="xcrm-gf-field-row-inline">
                        <select name="xcrm_pipeline_id" id="xcrm_pipeline_id" data-selected="<?php echo esc_attr($mapping['pipeline_id'] ?? 0); ?>">
                            <option value="0">-- بارگذاری...</option>
                        </select>
                        <button type="button" id="xcrm-refresh-pipelines" class="xcrm-gf-refresh-btn"
                                title="به‌روزرسانی لیست فرایندهای فروش" aria-label="به‌روزرسانی لیست فرایندهای فروش">⟳</button>
                    </div>
                    <p class="xcrm-gf-desc">مشتری به صورت خودکار به این فرایند فروش اضافه می‌شود.</p>
                </div>
            </div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_stage_id">مرحله فرایند فروش</label>
                </div>
                <div class="xcrm-gf-field">
                    <select name="xcrm_stage_id" id="xcrm_stage_id" data-selected="<?php echo esc_attr($mapping['stage_id'] ?? 0); ?>">
                        <option value="0">-- انتخاب مرحله --</option>
                        <?php foreach ($stages as $xcrm_stage): ?>
                            <option value="<?php echo esc_attr($xcrm_stage->id); ?>"
                                <?php selected($mapping['stage_id'] ?? 0, $xcrm_stage->id); ?>>
                                <?php echo esc_html($xcrm_stage->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="xcrm-gf-row">
                <div class="xcrm-gf-label">
                    <label for="xcrm_group_id">گروه</label>
                </div>
                <div class="xcrm-gf-field">
                    <div class="xcrm-gf-field-row-inline">
                        <select name="xcrm_group_id" id="xcrm_group_id" data-selected="<?php echo esc_attr($mapping['group_id'] ?? 0); ?>">
                            <option value="0">-- بارگذاری...</option>
                        </select>
                        <button type="button" id="xcrm-refresh-groups" class="xcrm-gf-refresh-btn"
                                title="به‌روزرسانی لیست گروه‌ها" aria-label="به‌روزرسانی لیست گروه‌ها">⟳</button>
                    </div>
                    <p class="xcrm-gf-desc">مشتری به صورت خودکار به این گروه اضافه می‌شود.</p>
                </div>
            </div>

            <hr class="xcrm-gf-divider">

            <div class="xcrm-gf-actions" style="padding-top:4px">
                <button type="submit" name="xcrm_save_mapping" class="xcrm-btn xcrm-btn--primary">ذخیره تنظیمات</button>
            </div>
        </form>

    <?php endif; ?>
</div>
</div>
