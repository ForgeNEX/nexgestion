<?php
/**
 * Tabla estructural CoreList para vistas nuevas.
 *
 * Variables:
 * - $tableId (opcional)
 * - $tableColumns: lista de ['id' => string, 'label' => string, 'align' => left|center|right, 'class' => string, 'attributes' => array]
 * - $tableRowsHtml: filas preparadas y autorizadas por el dominio
 * - $tableEmptyMessage (opcional)
 * - $tableAttributes / $tableWrapperAttributes / $tableBodyAttributes (opcionales)
 * - $tableClass / $tableWrapperClass / $tableScrollClass (opcionales)
 */

$tableId = isset($tableId) ? trim((string) $tableId) : '';
$tableColumns = isset($tableColumns) && is_array($tableColumns) ? $tableColumns : [];
$tableRowsHtml = isset($tableRowsHtml) ? trim((string) $tableRowsHtml) : '';
$tableEmptyMessage = isset($tableEmptyMessage) ? trim((string) $tableEmptyMessage) : 'No hay resultados.';
$tableAttributes = isset($tableAttributes) && is_array($tableAttributes) ? $tableAttributes : [];
$tableWrapperAttributes = isset($tableWrapperAttributes) && is_array($tableWrapperAttributes) ? $tableWrapperAttributes : [];
$tableBodyAttributes = isset($tableBodyAttributes) && is_array($tableBodyAttributes) ? $tableBodyAttributes : [];
$tableClass = isset($tableClass) ? trim((string) $tableClass) : 'w-full text-left border-collapse';
$tableWrapperClass = isset($tableWrapperClass) ? trim((string) $tableWrapperClass) : 'overflow-hidden rounded-xl border border-secondary/10 bg-surface';
$tableScrollClass = isset($tableScrollClass) ? trim((string) $tableScrollClass) : 'overflow-x-auto';

$normalizedColumns = [];
foreach ($tableColumns as $column) {
    if (!is_array($column)) {
        continue;
    }
    $id = trim((string) ($column['id'] ?? ''));
    $label = trim((string) ($column['label'] ?? ''));
    if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id) || $label === '') {
        continue;
    }
    $align = strtolower(trim((string) ($column['align'] ?? 'left')));
    if (!in_array($align, ['left', 'center', 'right'], true)) {
        $align = 'left';
    }
    $normalizedColumns[] = [
        'id' => $id,
        'label' => $label,
        'align' => $align,
        'class' => trim((string) ($column['class'] ?? '')),
        'attributes' => isset($column['attributes']) && is_array($column['attributes']) ? $column['attributes'] : [],
    ];
}

if ($normalizedColumns === []) {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<section<?php echo $tableId !== '' ? ' id="' . s($tableId) . '"' : ''; ?> data-ds-component="core-table"<?php echo core_list_render_attributes($tableWrapperAttributes); ?> class="<?php echo s($tableWrapperClass); ?>">
    <div class="<?php echo s($tableScrollClass); ?>">
        <table data-ds-component="table"<?php echo core_list_render_attributes($tableAttributes); ?> class="<?php echo s($tableClass); ?>">
            <thead>
                <tr>
                    <?php foreach ($normalizedColumns as $column): ?>
                        <?php $sortable = isset($column['attributes']['data-core-list-sort-column']); ?>
                        <?php
                        $currentSort = (string) ($column['attributes']['data-core-list-sort-current'] ?? '');
                        $sortDirection = $currentSort !== '' && $currentSort === (string) ($column['attributes']['data-core-list-sort-asc-value'] ?? '')
                            ? 'asc'
                            : ($currentSort !== '' && $currentSort === (string) ($column['attributes']['data-core-list-sort-desc-value'] ?? '') ? 'desc' : '');
                        $sortIndicator = $sortDirection === 'asc' ? '↑' : ($sortDirection === 'desc' ? '↓' : '↕');
                        $ariaSort = $sortDirection === 'asc' ? 'ascending' : ($sortDirection === 'desc' ? 'descending' : 'none');
                        ?>
                        <th data-core-list-column="<?php echo s($column['id']); ?>"<?php echo core_list_render_attributes($column['attributes']); ?><?php echo $sortable ? ' aria-sort="' . $ariaSort . '"' : ''; ?> class="<?php echo s($column['class']); ?> text-<?php echo s($column['align']); ?>">
                            <?php if ($sortable): ?>
                                <button type="button" data-core-list-sort-trigger="1" class="inline-flex items-center gap-1.5 text-inherit transition-colors hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-label="Ordenar por <?php echo s($column['label']); ?>">
                                    <span><?php echo s($column['label']); ?></span><span aria-hidden="true" data-core-list-sort-indicator><?php echo $sortIndicator; ?></span>
                                </button>
                            <?php else: ?><?php echo s($column['label']); ?><?php endif; ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody<?php echo core_list_render_attributes($tableBodyAttributes); ?>>
                <?php if ($tableRowsHtml !== ''): ?>
                    <?php echo $tableRowsHtml; ?>
                <?php else: ?>
                    <?php
                        $tableEmptyColspan = count($normalizedColumns);
                        $tableEmptyAttributes = ['data-core-list-empty-for' => $tableId !== '' ? $tableId : 'table'];
                        include __DIR__ . '/core_table_empty_state.php';
                    ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
