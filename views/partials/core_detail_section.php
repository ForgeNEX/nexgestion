<?php
/**
 * Superficie composable para detalle y configuración de una entidad.
 * El dominio conserva datos, permisos, acciones y HTML autorizado de regiones.
 */

$coreDetailSectionId = isset($coreDetailSectionId) ? trim((string) $coreDetailSectionId) : '';
$coreDetailSectionEyebrow = isset($coreDetailSectionEyebrow) ? trim((string) $coreDetailSectionEyebrow) : '';
$coreDetailSectionTitle = isset($coreDetailSectionTitle) ? trim((string) $coreDetailSectionTitle) : '';
$coreDetailSectionDescription = isset($coreDetailSectionDescription) ? trim((string) $coreDetailSectionDescription) : '';
$coreDetailSectionActionsHtml = isset($coreDetailSectionActionsHtml) ? trim((string) $coreDetailSectionActionsHtml) : '';
$coreDetailSectionContentHtml = isset($coreDetailSectionContentHtml) ? trim((string) $coreDetailSectionContentHtml) : '';
$coreDetailSectionFooterHtml = isset($coreDetailSectionFooterHtml) ? trim((string) $coreDetailSectionFooterHtml) : '';
$coreDetailSectionClass = isset($coreDetailSectionClass) ? trim((string) $coreDetailSectionClass) : 'rounded-2xl border border-secondary/10 bg-surface p-5 shadow-xs md:p-6';

if ($coreDetailSectionTitle === '' && $coreDetailSectionContentHtml === '') {
    return;
}
?>
<section<?php echo $coreDetailSectionId !== '' ? ' id="' . s($coreDetailSectionId) . '"' : ''; ?> data-ds-component="core-detail-section" class="<?php echo s($coreDetailSectionClass); ?>">
    <?php if ($coreDetailSectionTitle !== '' || $coreDetailSectionActionsHtml !== ''): ?>
        <header data-core-detail-section="header" class="flex flex-col gap-3 border-b border-secondary/10 pb-4 md:flex-row md:items-start md:justify-between">
            <div class="min-w-0">
                <?php if ($coreDetailSectionEyebrow !== ''): ?><p data-core-detail-section="eyebrow" class="label-mono text-[10px] uppercase text-secondary"><?php echo s($coreDetailSectionEyebrow); ?></p><?php endif; ?>
                <?php if ($coreDetailSectionTitle !== ''): ?><h2 data-core-detail-section="title" class="font-display text-lg font-bold text-primary"><?php echo s($coreDetailSectionTitle); ?></h2><?php endif; ?>
                <?php if ($coreDetailSectionDescription !== ''): ?><p data-core-detail-section="description" class="mt-1 text-sm text-secondary"><?php echo s($coreDetailSectionDescription); ?></p><?php endif; ?>
            </div>
            <?php if ($coreDetailSectionActionsHtml !== ''): ?><div data-core-detail-section="actions" class="flex flex-wrap items-center gap-2 md:justify-end"><?php echo $coreDetailSectionActionsHtml; ?></div><?php endif; ?>
        </header>
    <?php endif; ?>
    <?php if ($coreDetailSectionContentHtml !== ''): ?><div data-core-detail-section="content" class="pt-5"><?php echo $coreDetailSectionContentHtml; ?></div><?php endif; ?>
    <?php if ($coreDetailSectionFooterHtml !== ''): ?><footer data-core-detail-section="footer" class="mt-5 border-t border-secondary/10 pt-4"><?php echo $coreDetailSectionFooterHtml; ?></footer><?php endif; ?>
</section>
