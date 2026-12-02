<?php
/**
 * Footer reusable para tablas del core.
 *
 * Variables esperadas:
 * - $tableFooterSummary
 * - $tableFooterPerPageLabel
 * - $tableFooterPerPageControl
 * - $tableFooterNav
 * - $tableFooterClass (opcional)
 * - $tableFooterId (opcional)
 * - $tableFooterAttributes (opcional; atributos semanticos del contrato)
 * - $tableFooterSummaryAttributes (opcional)
 */

$tableFooterSummary = isset($tableFooterSummary) ? trim((string) $tableFooterSummary) : '';
$tableFooterPerPageLabel = isset($tableFooterPerPageLabel) ? trim((string) $tableFooterPerPageLabel) : 'Por página';
$tableFooterPerPageControl = isset($tableFooterPerPageControl) ? trim((string) $tableFooterPerPageControl) : '';
$tableFooterNav = isset($tableFooterNav) ? trim((string) $tableFooterNav) : '';
$tableFooterClass = isset($tableFooterClass) ? trim((string) $tableFooterClass) : 'mt-3';
$tableFooterId = isset($tableFooterId) ? trim((string) $tableFooterId) : '';
$tableFooterAttributes = isset($tableFooterAttributes) && is_array($tableFooterAttributes) ? $tableFooterAttributes : [];
$tableFooterSummaryAttributes = isset($tableFooterSummaryAttributes) && is_array($tableFooterSummaryAttributes) ? $tableFooterSummaryAttributes : [];
require_once __DIR__ . '/core_list_attributes.php';
?>
<div<?php echo $tableFooterId !== '' ? ' id="' . s($tableFooterId) . '"' : ''; ?> data-ds-component="table-footer"<?php echo core_list_render_attributes($tableFooterAttributes); ?> class="<?php echo s($tableFooterClass); ?> flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <p data-core-list-footer="summary"<?php echo core_list_render_attributes($tableFooterSummaryAttributes); ?> class="text-xs font-semibold uppercase tracking-wide text-secondary"><?php echo s($tableFooterSummary); ?></p>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end">
        <?php if ($tableFooterPerPageControl !== ''): ?>
            <div data-core-list-footer="per-page" class="flex items-center gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-secondary"><?php echo s($tableFooterPerPageLabel); ?></span>
                <?php echo $tableFooterPerPageControl; ?>
            </div>
        <?php endif; ?>
        <?php if ($tableFooterNav !== ''): ?>
            <div data-core-list-footer="pagination" class="flex flex-wrap items-center gap-2">
                <?php echo $tableFooterNav; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
