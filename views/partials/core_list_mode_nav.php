<?php
/** Compact action strip between a module hero and its CoreList surface. */
$coreListModeNavHtml = isset($coreListModeNavHtml) ? trim((string) $coreListModeNavHtml) : '';
$coreListModeNavId = isset($coreListModeNavId) ? trim((string) $coreListModeNavId) : '';
$coreListModeNavClass = isset($coreListModeNavClass) ? trim((string) $coreListModeNavClass) : 'mt-6 rounded-lg border border-secondary/10 bg-surface p-3';
$coreListModeNavAttributes = isset($coreListModeNavAttributes) && is_array($coreListModeNavAttributes) ? $coreListModeNavAttributes : [];
if ($coreListModeNavHtml === '') return;
require_once __DIR__ . '/core_list_attributes.php';
?>
<section<?php echo $coreListModeNavId !== '' ? ' id="' . s($coreListModeNavId) . '"' : ''; ?> data-ds-component="core-list-mode-nav"<?php echo core_list_render_attributes($coreListModeNavAttributes); ?> class="<?php echo s($coreListModeNavClass); ?>">
    <div data-core-list-mode-nav="actions" class="flex flex-wrap items-center gap-2 min-w-0"><?php echo $coreListModeNavHtml; ?></div>
</section>
