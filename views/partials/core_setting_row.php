<?php
/** Fila de configuración con estado y acción de dominio opcionales. */

$coreSettingRowTitle = isset($coreSettingRowTitle) ? trim((string) $coreSettingRowTitle) : '';
$coreSettingRowDescription = isset($coreSettingRowDescription) ? trim((string) $coreSettingRowDescription) : '';
$coreSettingRowStatus = isset($coreSettingRowStatus) ? trim((string) $coreSettingRowStatus) : '';
$coreSettingRowTone = strtolower(trim((string) ($coreSettingRowTone ?? 'neutral')));
$coreSettingRowTone = in_array($coreSettingRowTone, ['neutral', 'success', 'warning', 'danger', 'info'], true) ? $coreSettingRowTone : 'neutral';
$coreSettingRowActionHtml = isset($coreSettingRowActionHtml) ? trim((string) $coreSettingRowActionHtml) : '';

if ($coreSettingRowTitle === '') {
    return;
}
?>
<div data-ds-component="core-setting-row" data-ds-tone="<?php echo s($coreSettingRowTone); ?>" class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 md:flex-row md:items-center md:justify-between">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2">
            <h3 data-core-setting-row="title" class="text-sm font-semibold text-primary"><?php echo s($coreSettingRowTitle); ?></h3>
            <?php if ($coreSettingRowStatus !== ''): ?><span data-core-setting-row="status" class="label-mono text-[9px] uppercase"><?php echo s($coreSettingRowStatus); ?></span><?php endif; ?>
        </div>
        <?php if ($coreSettingRowDescription !== ''): ?><p data-core-setting-row="description" class="mt-1 text-sm text-secondary"><?php echo s($coreSettingRowDescription); ?></p><?php endif; ?>
    </div>
    <?php if ($coreSettingRowActionHtml !== ''): ?><div data-core-setting-row="action" class="shrink-0"><?php echo $coreSettingRowActionHtml; ?></div><?php endif; ?>
</div>
