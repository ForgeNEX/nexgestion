<?php
/**
 * Encabezado compacto de una bandeja CoreList.
 * No sustituye el hero del módulo: sirve para el contexto inmediato de la tabla.
 */

$coreListHeaderId = isset($coreListHeaderId) ? trim((string) $coreListHeaderId) : '';
$coreListHeaderEyebrow = isset($coreListHeaderEyebrow) ? trim((string) $coreListHeaderEyebrow) : '';
$coreListHeaderTitle = trim((string) ($coreListHeaderTitle ?? ''));
$coreListHeaderDescription = isset($coreListHeaderDescription) ? trim((string) $coreListHeaderDescription) : '';
$coreListHeaderMetaHtml = isset($coreListHeaderMetaHtml) ? trim((string) $coreListHeaderMetaHtml) : '';
$coreListHeaderActionsHtml = isset($coreListHeaderActionsHtml) ? trim((string) $coreListHeaderActionsHtml) : '';
$coreListHeaderAttributes = isset($coreListHeaderAttributes) && is_array($coreListHeaderAttributes) ? $coreListHeaderAttributes : [];
$coreListHeaderClass = isset($coreListHeaderClass) ? trim((string) $coreListHeaderClass) : 'rounded-xl border border-secondary/10 bg-surface px-4 py-3';

if ($coreListHeaderTitle === '' && $coreListHeaderMetaHtml === '' && $coreListHeaderActionsHtml === '') {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<section<?php echo $coreListHeaderId !== '' ? ' id="' . s($coreListHeaderId) . '"' : ''; ?> data-ds-component="core-list-header"<?php echo core_list_render_attributes($coreListHeaderAttributes); ?> class="<?php echo s($coreListHeaderClass); ?> flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <div class="min-w-0">
        <?php if ($coreListHeaderEyebrow !== ''): ?><p data-core-list-header="eyebrow" class="label-mono text-[10px] text-secondary uppercase"><?php echo s($coreListHeaderEyebrow); ?></p><?php endif; ?>
        <?php if ($coreListHeaderTitle !== ''): ?><h2 data-core-list-header="title" class="font-display text-lg font-bold text-primary"><?php echo s($coreListHeaderTitle); ?></h2><?php endif; ?>
        <?php if ($coreListHeaderDescription !== ''): ?><p data-core-list-header="description" class="mt-1 text-sm text-secondary"><?php echo s($coreListHeaderDescription); ?></p><?php endif; ?>
        <?php if ($coreListHeaderMetaHtml !== ''): ?><div data-core-list-header="meta" class="mt-2 flex flex-wrap items-center gap-2"><?php echo $coreListHeaderMetaHtml; ?></div><?php endif; ?>
    </div>
    <?php if ($coreListHeaderActionsHtml !== ''): ?><div data-core-list-header="actions" class="flex flex-wrap items-center gap-2 md:justify-end"><?php echo $coreListHeaderActionsHtml; ?></div><?php endif; ?>
</section>
