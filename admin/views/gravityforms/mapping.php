<?php
if (!defined('WPINC')) {
    die;
}
?>

<div class="gform-settings__content xcrm-gf-mapping">
    <h2>اتصال فرم به XForosh</h2>

    <?php if (!get_option('xcrm_wizard_completed') || empty(get_option('xcrm_api_key'))): ?>
        <div class="alert gforms_note_success">
            <p><strong>⚙ برای فعال‌سازی این بخش، ابتدا به حساب XForosh خود متصل شوید.</strong></p>
            <p>پس از تکمیل فرایند راه‌اندازی، می‌توانید فرم‌های Gravity Forms خود را به XForosh متصل کنید تا با پر شدن فرم، مشتری به صورت خودکار در پنل شما ساخته شود.</p>
            <p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=xcrm')); ?>" class="button button-primary">
                    رفتن به راه‌اندازی XForosh
                </a>
            </p>
        </div>
    <?php else: ?>

    <?php if (isset($saved)): ?>
        <div class="alert gforms_note_success"><p>تنظیمات با موفقیت ذخیره شد.</p></div>
    <?php endif; ?>

    <?php if (isset($disconnected)): ?>
        <div class="alert gforms_note_success"><p>اتصال فرم از XForosh قطع شد.</p></div>
    <?php endif; ?>

    <?php if (!empty($mapping['name']) && !empty($mapping['phone'])): ?>
        <div class="alert gforms_note_success">
            <p><strong>✓ تنظیمات انجام شده</strong> — این فرم به XForosh متصل است. با پر کردن فرم، اطلاعات مشتری به صورت خودکار در پنل XForosh شما ثبت می‌شود.</p>
        </div>
        <form method="post" style="margin-bottom:16px;" onsubmit="return confirm('آیا مطمئن هستید؟ اتصال این فرم از XForosh قطع خواهد شد.')">
            <?php wp_nonce_field("xcrm_gf_mapping_{$form_id}"); ?>
            <button type="submit" name="xcrm_disconnect_form" class="button" style="color:#dc3232;border-color:#dc3232;">
                قطع اتصال فرم از XForosh
            </button>
        </form>
    <?php else: ?>
        <div class="alert gforms_note_error">
            <p><strong>⚠ فرم شما هنوز به XForosh متصل نشده</strong> — با انجام تنظیمات زیر، هر بار کسی این فرم را پر کند، یک مشتری جدید در پنل XForosh شما ساخته می‌شود.</p>
        </div>
    <?php endif; ?>

    <form method="post">
        <?php wp_nonce_field("xcrm_gf_mapping_{$form_id}"); ?>

        <!-- فیلدهای اصلی -->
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

        <!-- فیلدهای اختیاری -->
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
                <div style="display:flex;gap:8px;align-items:center">
                    <select name="xcrm_pipeline_id" id="xcrm_pipeline_id" style="flex:1" data-selected="<?php echo esc_attr($mapping['pipeline_id'] ?? 0); ?>">
                        <option value="0">-- بارگذاری...</option>
                    </select>
                    <button type="button" id="xcrm-refresh-pipelines" class="button" title="به‌روزرسانی لیست فرایندهای فروش" style="flex-shrink:0">
                        ⟳
                    </button>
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
                <div style="display:flex;gap:8px;align-items:center">
                    <select name="xcrm_group_id" id="xcrm_group_id" style="flex:1" data-selected="<?php echo esc_attr($mapping['group_id'] ?? 0); ?>">
                        <option value="0">-- بارگذاری...</option>
                    </select>
                    <button type="button" id="xcrm-refresh-groups" class="button" title="به‌روزرسانی لیست گروه‌ها" style="flex-shrink:0">
                        ⟳
                    </button>
                </div>
                <p class="xcrm-gf-desc">مشتری به صورت خودکار به این گروه اضافه می‌شود.</p>
            </div>
        </div>

        <hr class="xcrm-gf-divider">

        <p class="submit" style="padding-top: 8px;">
            <button type="submit" name="xcrm_save_mapping" class="button button-primary button-hero">ذخیره تنظیمات</button>
        </p>
    </form>

    <?php endif; ?>
</div>
