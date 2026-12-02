<?php
/**
 * Variante reusable para filtros de tabla en formato popover.
 *
 * El contenido se declara con `$tableFilterGroups` y lo pinta
 * `core_table_filter_groups.php`. `$tableFiltersPopoverContentHtml` sigue
 * aceptandose como SALIDA DE ESCAPE declarada, para el contenido que no es un
 * conjunto de opciones (un formulario con estado oculto, un rango de fechas,
 * un boton de aplicar). Los dos pueden convivir: primero los grupos, despues
 * el escape.
 *
 * Variables esperadas:
 * - $tableFiltersWrapId
 * - $tableFiltersButtonId
 * - $tableFiltersPopoverId
 * - $tableFilterGroups (vocabulario declarativo; ver core_table_filter_groups.php)
 * - $tableFiltersPopoverContentHtml (SALIDA DE ESCAPE: bloque de HTML crudo)
 * - $tableFiltersButtonLabel (opcional)
 * - $tableFiltersPopoverWidthClass (opcional)
 * - $tableFiltersCoreListPanel (opcional)
 * - $tableFiltersButtonAttributes (opcional)
 */

$tableFiltersWrapId = isset($tableFiltersWrapId) ? trim((string) $tableFiltersWrapId) : '';
$tableFiltersButtonId = isset($tableFiltersButtonId) ? trim((string) $tableFiltersButtonId) : '';
$tableFiltersPopoverId = isset($tableFiltersPopoverId) ? trim((string) $tableFiltersPopoverId) : '';
$tableFiltersPopoverContentHtml = isset($tableFiltersPopoverContentHtml) ? trim((string) $tableFiltersPopoverContentHtml) : '';
$tableFilterGroups = isset($tableFilterGroups) && is_array($tableFilterGroups) ? $tableFilterGroups : [];
$tableFiltersButtonLabel = isset($tableFiltersButtonLabel) ? trim((string) $tableFiltersButtonLabel) : 'Filtros';
$tableFiltersPopoverWidthClass = isset($tableFiltersPopoverWidthClass) ? trim((string) $tableFiltersPopoverWidthClass) : 'w-[320px]';
$tableFiltersCoreListPanel = isset($tableFiltersCoreListPanel) ? trim((string) $tableFiltersCoreListPanel) : '';
$tableFiltersButtonAttributes = isset($tableFiltersButtonAttributes) && is_array($tableFiltersButtonAttributes) ? $tableFiltersButtonAttributes : [];
if ($tableFiltersWrapId === '' || $tableFiltersButtonId === '' || $tableFiltersPopoverId === '') {
    return;
}
if ($tableFilterGroups === [] && $tableFiltersPopoverContentHtml === '') {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<div class="relative" id="<?php echo s($tableFiltersWrapId); ?>">
    <button type="button" id="<?php echo s($tableFiltersButtonId); ?>" title="<?php echo s($tableFiltersButtonLabel); ?>"<?php if ($tableFiltersCoreListPanel !== ''): ?> data-core-list-toggle="<?php echo s($tableFiltersCoreListPanel); ?>" aria-expanded="false"<?php endif; ?><?php echo core_list_render_attributes($tableFiltersButtonAttributes); ?> class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><?php echo s($tableFiltersButtonLabel); ?></button>
    <div id="<?php echo s($tableFiltersPopoverId); ?>"<?php if ($tableFiltersCoreListPanel !== ''): ?> data-core-list-panel="<?php echo s($tableFiltersCoreListPanel); ?>" data-core-list-panel-dismiss-on-outside="1" data-core-list-floating-panel="1"<?php endif; ?> class="hidden absolute right-0 mt-2 <?php echo s($tableFiltersPopoverWidthClass); ?> max-w-[calc(100vw-2rem)] z-30 bg-surface border border-secondary/20 rounded-lg shadow-xl p-4 space-y-3">
        <p class="label-mono text-[9px] text-secondary">Filtros de tabla</p>
        <?php if ($tableFilterGroups !== []): ?>
            <div class="space-y-4"><?php include __DIR__ . '/core_table_filter_groups.php'; ?></div>
        <?php endif; ?>
        <?php echo $tableFiltersPopoverContentHtml; ?>
    </div>
</div>
