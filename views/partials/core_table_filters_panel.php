<?php
/**
 * Panel reusable para filtros de tabla.
 *
 * Hermano de `core_table_filters_popover.php` y con el mismo contrato de
 * contenido: la vista DECLARA sus grupos en `$tableFilterGroups` y los pinta
 * `core_table_filter_groups.php`. `$tableFiltersContentHtml` sigue aceptandose
 * como SALIDA DE ESCAPE declarada para lo que no es un conjunto de opciones.
 *
 * Variables esperadas:
 * - $tableFiltersId
 * - $tableFilterGroups (vocabulario declarativo)
 * - $tableFiltersContentHtml (SALIDA DE ESCAPE: bloque de HTML crudo)
 * - $tableFiltersClass (opcional)
 * - $tableFiltersAttributes (opcional; mapa de atributos data de contrato)
 */

$tableFiltersId = isset($tableFiltersId) ? trim((string) $tableFiltersId) : '';
$tableFiltersContentHtml = isset($tableFiltersContentHtml) ? trim((string) $tableFiltersContentHtml) : '';
$tableFilterGroups = isset($tableFilterGroups) && is_array($tableFilterGroups) ? $tableFilterGroups : [];
$tableFiltersClass = isset($tableFiltersClass) ? trim((string) $tableFiltersClass) : 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
$tableFiltersAttributes = isset($tableFiltersAttributes) && is_array($tableFiltersAttributes) ? $tableFiltersAttributes : [];
if ($tableFiltersId === '') {
    return;
}
if ($tableFilterGroups === [] && $tableFiltersContentHtml === '') {
    return;
}
?>
<section id="<?php echo s($tableFiltersId); ?>" data-ds-component="table-filters"<?php foreach ($tableFiltersAttributes as $name => $value): ?> <?php echo s((string) $name); ?>="<?php echo s((string) $value); ?>"<?php endforeach; ?> class="<?php echo s($tableFiltersClass); ?>">
    <p class="label-mono text-[9px] text-secondary">Filtros de tabla</p>
    <?php if ($tableFilterGroups !== []): ?>
        <div class="grid gap-3 md:grid-cols-2 min-w-0"><?php include __DIR__ . '/core_table_filter_groups.php'; ?></div>
    <?php endif; ?>
    <?php echo $tableFiltersContentHtml; ?>
</section>
