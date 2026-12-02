<?php
/**
 * Grid semántico de pares etiqueta/valor para superficies de solo lectura.
 * No acepta HTML en valores para mantener el escape en la frontera del core.
 */

$coreFieldGridId = isset($coreFieldGridId) ? trim((string) $coreFieldGridId) : '';
$coreFieldGridItems = isset($coreFieldGridItems) && is_array($coreFieldGridItems) ? $coreFieldGridItems : [];
$coreFieldGridColumns = (int) ($coreFieldGridColumns ?? 2);
$coreFieldGridColumns = in_array($coreFieldGridColumns, [1, 2, 3], true) ? $coreFieldGridColumns : 2;
$coreFieldGridClass = isset($coreFieldGridClass) ? trim((string) $coreFieldGridClass) : '';
$coreFieldGridColumnClass = [1 => 'grid-cols-1', 2 => 'grid-cols-1 md:grid-cols-2', 3 => 'grid-cols-1 md:grid-cols-2 xl:grid-cols-3'][$coreFieldGridColumns];

if ($coreFieldGridItems === []) {
    return;
}
?>
<dl<?php echo $coreFieldGridId !== '' ? ' id="' . s($coreFieldGridId) . '"' : ''; ?> data-ds-component="core-field-grid" class="grid <?php echo s($coreFieldGridColumnClass); ?> gap-x-6 gap-y-5<?php echo $coreFieldGridClass !== '' ? ' ' . s($coreFieldGridClass) : ''; ?>">
    <?php foreach ($coreFieldGridItems as $coreFieldGridItem): ?>
        <?php
        if (!is_array($coreFieldGridItem)) {
            continue;
        }
        $coreFieldLabel = trim((string) ($coreFieldGridItem['label'] ?? ''));
        if ($coreFieldLabel === '') {
            continue;
        }
        $coreFieldValue = trim((string) ($coreFieldGridItem['value'] ?? ''));
        $coreFieldSpan = ($coreFieldGridItem['span'] ?? '') === 'full' ? ' md:col-span-2 xl:col-span-3' : '';
        ?>
        <div data-core-field="item" class="min-w-0<?php echo $coreFieldSpan; ?>">
            <dt data-core-field="label" class="label-mono text-[10px] uppercase text-secondary"><?php echo s($coreFieldLabel); ?></dt>
            <dd data-core-field="value"<?php echo $coreFieldValue === '' ? ' data-core-field-empty="1"' : ''; ?> class="mt-1 break-words text-sm font-semibold text-primary"><?php echo s($coreFieldValue !== '' ? $coreFieldValue : '—'); ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
