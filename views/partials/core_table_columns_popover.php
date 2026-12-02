<?php
/** Selector canónico de columnas como popover del toolbar CoreList. */

$tableColumnsWrapId = isset($tableColumnsWrapId) ? trim((string) $tableColumnsWrapId) : '';
$tableColumnsButtonId = isset($tableColumnsButtonId) ? trim((string) $tableColumnsButtonId) : '';
$tableColumnsPopoverId = isset($tableColumnsPopoverId) ? trim((string) $tableColumnsPopoverId) : '';
$tableColumnsPopoverContentHtml = isset($tableColumnsPopoverContentHtml) ? trim((string) $tableColumnsPopoverContentHtml) : '';
$tableColumnsPopoverWidthClass = isset($tableColumnsPopoverWidthClass) ? trim((string) $tableColumnsPopoverWidthClass) : 'w-[360px]';
$tableColumnsButtonAttributes = isset($tableColumnsButtonAttributes) && is_array($tableColumnsButtonAttributes) ? $tableColumnsButtonAttributes : [];
$tableColumnsPopoverAttributes = isset($tableColumnsPopoverAttributes) && is_array($tableColumnsPopoverAttributes) ? $tableColumnsPopoverAttributes : [];
$tableColumnsPopoverAttributes = array_replace([
    'data-core-list-panel' => 'columns',
    'data-core-list-panel-dismiss-on-outside' => '1',
], $tableColumnsPopoverAttributes);
if ($tableColumnsWrapId === '' || $tableColumnsButtonId === '' || $tableColumnsPopoverId === '' || $tableColumnsPopoverContentHtml === '') {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<div id="<?php echo s($tableColumnsWrapId); ?>" data-ds-component="table-columns-popover" class="relative">
    <button type="button" id="<?php echo s($tableColumnsButtonId); ?>" title="Columnas visibles" data-core-list-toggle="columns" aria-expanded="false"<?php echo core_list_render_attributes($tableColumnsButtonAttributes); ?> class="h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-primary">Columnas</button>
    <?php $tableColumnsPopoverAttributes['data-core-list-floating-panel'] = '1'; ?>
    <div id="<?php echo s($tableColumnsPopoverId); ?>"<?php echo core_list_render_attributes($tableColumnsPopoverAttributes); ?> class="hidden absolute right-0 z-30 mt-2 <?php echo s($tableColumnsPopoverWidthClass); ?> max-w-[calc(100vw-2rem)] rounded-lg border border-secondary/20 bg-surface p-4 shadow-xl">
        <p class="mb-3 label-mono text-[9px] text-secondary">Columnas visibles</p>
        <?php echo $tableColumnsPopoverContentHtml; ?>
    </div>
</div>
