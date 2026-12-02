<?php
/**
 * Toolbar reusable para tablas del core.
 *
 * Variables esperadas:
 * - $tableToolbarContentHtml
 * - $tableToolbarClass (opcional)
 * - $tableToolbarId (opcional)
 * - $tableToolbarAttributes (opcional; atributos semanticos del contrato)
 * - $tableToolbarLeadingHtml / $tableToolbarTrailingHtml (opcionales)
 */

$tableToolbarContentHtml = isset($tableToolbarContentHtml) ? trim((string) $tableToolbarContentHtml) : '';
$tableToolbarClass = isset($tableToolbarClass) ? trim((string) $tableToolbarClass) : 'mb-3';
$tableToolbarId = isset($tableToolbarId) ? trim((string) $tableToolbarId) : '';
$tableToolbarAttributes = isset($tableToolbarAttributes) && is_array($tableToolbarAttributes) ? $tableToolbarAttributes : [];
$tableToolbarLeadingHtml = isset($tableToolbarLeadingHtml) ? trim((string) $tableToolbarLeadingHtml) : '';
$tableToolbarTrailingHtml = isset($tableToolbarTrailingHtml) ? trim((string) $tableToolbarTrailingHtml) : '';
if ($tableToolbarContentHtml === '' && $tableToolbarLeadingHtml === '' && $tableToolbarTrailingHtml === '') {
    return;
}
require_once __DIR__ . '/core_list_attributes.php';
?>
<div<?php echo $tableToolbarId !== '' ? ' id="' . s($tableToolbarId) . '"' : ''; ?> data-ds-component="table-toolbar"<?php echo core_list_render_attributes($tableToolbarAttributes); ?> class="<?php echo s($tableToolbarClass); ?> flex flex-wrap items-center gap-2<?php echo $tableToolbarLeadingHtml !== '' ? ' justify-between' : ' justify-end'; ?>">
    <?php if ($tableToolbarLeadingHtml !== ''): ?><div data-core-list-toolbar-region="leading" class="flex flex-wrap items-center gap-2"><?php echo $tableToolbarLeadingHtml; ?></div><?php endif; ?>
    <?php if ($tableToolbarContentHtml !== '' || $tableToolbarTrailingHtml !== ''): ?>
        <div data-core-list-toolbar-region="actions" class="flex flex-wrap items-center gap-2<?php echo $tableToolbarLeadingHtml !== '' ? ' justify-end' : ''; ?>">
            <?php echo $tableToolbarContentHtml; ?>
            <?php echo $tableToolbarTrailingHtml; ?>
        </div>
    <?php endif; ?>
</div>
