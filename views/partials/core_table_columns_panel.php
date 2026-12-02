<?php
/**
 * Panel reusable para columnas visibles.
 *
 * Variables esperadas:
 * - $tableColumnsId
 * - $tableColumnsContentHtml
 * - $tableColumnsClass (opcional)
 * - $tableColumnsAttributes (opcional; mapa de atributos data de contrato)
 */

$tableColumnsId = isset($tableColumnsId) ? trim((string) $tableColumnsId) : '';
$tableColumnsContentHtml = isset($tableColumnsContentHtml) ? trim((string) $tableColumnsContentHtml) : '';
$tableColumnsClass = isset($tableColumnsClass) ? trim((string) $tableColumnsClass) : 'hidden mb-4 bg-surface border border-secondary/10 rounded-md p-3';
$tableColumnsAttributes = isset($tableColumnsAttributes) && is_array($tableColumnsAttributes) ? $tableColumnsAttributes : [];
if ($tableColumnsId === '' || $tableColumnsContentHtml === '') {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<div id="<?php echo s($tableColumnsId); ?>" data-ds-component="table-columns"<?php echo core_list_render_attributes($tableColumnsAttributes); ?> class="<?php echo s($tableColumnsClass); ?>">
    <p class="label-mono text-[9px] text-secondary mb-2">Columnas visibles</p>
    <?php echo $tableColumnsContentHtml; ?>
</div>
