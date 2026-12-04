<?php
if (!defined('WPINC')) {
    die;
}
/**
 * Loading skeletons.
 *
 * Vars: kpi (int, count), insight (bool), table (int, rows), funnel (bool)
 *       kpi_id / insight_id / table_id / funnel_id override element ids.
 */
$kpi        = $kpi ?? 0;
$insight    = !empty($insight);
$table      = $table ?? 0;
$funnel     = !empty($funnel);
$kpi_id     = $kpi_id ?? 'xcrm-skeleton-kpi';
$insight_id = $insight_id ?? 'xcrm-skeleton-insight';
$table_id   = $table_id ?? 'xcrm-skeleton-table';
$funnel_id  = $funnel_id ?? 'xcrm-skeleton-funnel';
?>
<?php if ($kpi > 0): ?>
    <div id="<?php echo esc_attr($kpi_id); ?>" class="xcrm-kpi-grid" aria-hidden="true">
        <?php for ($xcrm_i = 0; $xcrm_i < $kpi; $xcrm_i++): ?>
            <div class="xcrm-skeleton-kpi">
                <div class="xcrm-skeleton xcrm-skeleton-text" style="width:45%"></div>
                <div class="xcrm-skeleton xcrm-skeleton-text--xl" style="width:75%"></div>
                <div class="xcrm-skeleton xcrm-skeleton-text--sm" style="width:60%"></div>
            </div>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<?php if ($insight): ?>
    <div id="<?php echo esc_attr($insight_id); ?>" class="xcrm-insight" aria-hidden="true">
        <div class="xcrm-insight-header">
            <div class="xcrm-skeleton xcrm-skeleton-circle" style="width:26px;height:26px"></div>
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:90px;margin-bottom:0"></div>
        </div>
        <div class="xcrm-skeleton xcrm-skeleton-text--lg" style="width:70%;margin-bottom:0"></div>
    </div>
<?php endif; ?>

<?php if ($table > 0 || $funnel): ?>
    <div id="<?php echo esc_attr($funnel ? $funnel_id : $table_id); ?>" class="xcrm-data-section" aria-hidden="true">
        <div class="xcrm-data-section-header">
            <div class="xcrm-skeleton xcrm-skeleton-text" style="width:140px;margin-bottom:0"></div>
        </div>
        <div class="xcrm-data-section-body">
            <?php
            $xcrm_rows = $funnel ? 3 : max(1, (int) $table);
            for ($xcrm_r = 0; $xcrm_r < $xcrm_rows; $xcrm_r++):
                ?>
                <div class="xcrm-skeleton-row">
                    <div class="xcrm-skeleton xcrm-skeleton-text" style="width:<?php echo esc_attr(100 - ($xcrm_r * 12)); ?>%"></div>
                </div>
            <?php endfor; ?>
        </div>
    </div>
<?php endif; ?>
