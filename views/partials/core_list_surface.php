<?php
/**
 * Superficie estructural para listados CoreList.
 *
 * El dominio prepara cada region como HTML ya autorizado. Esta pieza solo fija
 * el orden comun: navegacion de modo, controles, paneles, feedback, datos y pie.
 */

$coreListSurfaceId = isset($coreListSurfaceId) ? trim((string) $coreListSurfaceId) : '';
$coreListSurfaceClass = isset($coreListSurfaceClass) ? trim((string) $coreListSurfaceClass) : 'space-y-4';
$coreListSurfaceAttributes = isset($coreListSurfaceAttributes) && is_array($coreListSurfaceAttributes)
    ? $coreListSurfaceAttributes
    : [];
$coreListSurfaceDataMode = strtolower(trim((string) ($coreListSurfaceDataMode ?? 'table')));
if (!in_array($coreListSurfaceDataMode, ['table', 'collection'], true)) {
    $coreListSurfaceDataMode = 'table';
}

$coreListSurfaceModeNavHtml = isset($coreListSurfaceModeNavHtml) ? trim((string) $coreListSurfaceModeNavHtml) : '';
$coreListSurfaceToolbarHtml = isset($coreListSurfaceToolbarHtml) ? trim((string) $coreListSurfaceToolbarHtml) : '';
$coreListSurfaceFiltersHtml = isset($coreListSurfaceFiltersHtml) ? trim((string) $coreListSurfaceFiltersHtml) : '';
$coreListSurfaceColumnsHtml = isset($coreListSurfaceColumnsHtml) ? trim((string) $coreListSurfaceColumnsHtml) : '';
$coreListSurfaceFeedbackHtml = isset($coreListSurfaceFeedbackHtml) ? trim((string) $coreListSurfaceFeedbackHtml) : '';
$coreListSurfaceDataHtml = isset($coreListSurfaceDataHtml) ? trim((string) $coreListSurfaceDataHtml) : '';
$coreListSurfaceFooterHtml = isset($coreListSurfaceFooterHtml) ? trim((string) $coreListSurfaceFooterHtml) : '';

require_once __DIR__ . '/core_list_attributes.php';
?>
<section<?php echo $coreListSurfaceId !== '' ? ' id="' . s($coreListSurfaceId) . '"' : ''; ?> data-ds-component="core-list-surface" data-core-list-surface-mode="<?php echo s($coreListSurfaceDataMode); ?>"<?php echo core_list_render_attributes($coreListSurfaceAttributes); ?> class="<?php echo s($coreListSurfaceClass); ?>">
    <?php if ($coreListSurfaceModeNavHtml !== ''): ?><div data-core-list-region="modes"><?php echo $coreListSurfaceModeNavHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceToolbarHtml !== ''): ?><div data-core-list-region="toolbar"><?php echo $coreListSurfaceToolbarHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceFiltersHtml !== ''): ?><div data-core-list-region="filters"><?php echo $coreListSurfaceFiltersHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceColumnsHtml !== ''): ?><div data-core-list-region="columns"><?php echo $coreListSurfaceColumnsHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceFeedbackHtml !== ''): ?><div data-core-list-region="feedback"><?php echo $coreListSurfaceFeedbackHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceDataHtml !== ''): ?><div data-core-list-region="data" data-core-list-data-mode="<?php echo s($coreListSurfaceDataMode); ?>"><?php echo $coreListSurfaceDataHtml; ?></div><?php endif; ?>
    <?php if ($coreListSurfaceFooterHtml !== ''): ?><div data-core-list-region="footer"><?php echo $coreListSurfaceFooterHtml; ?></div><?php endif; ?>
</section>
