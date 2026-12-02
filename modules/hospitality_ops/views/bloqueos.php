<?php
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);
$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$actionError = (string) ($result['error'] ?? '');
$actionMessage = (string) ($result['message'] ?? '');
$baseAdminUrl = 'admin.php?view=hospitality_ops_bloqueos';
$baseRouteUrl = 'router.php?view=hospitality_ops_bloqueos';
$propertyId = hos_primary_property_id($pdo);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$blocksSearch = trim((string) ($_GET['blocks_q'] ?? ''));
$blocksSortOptions = ['start_desc' => 'Más recientes', 'start_asc' => 'Más antiguos', 'unit_asc' => 'Habitación'];
$blocksSort = trim((string) ($_GET['blocks_sort'] ?? 'start_desc'));
if (!array_key_exists($blocksSort, $blocksSortOptions)) {
    $blocksSort = 'start_desc';
}
$blocksPage = max(1, (int) ($_GET['blocks_page'] ?? 1));
$blocksPerPage = hos_core_list_size('blocks_per_page', [10, 25, 50], 10);
$openCreate = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openEditId = (int) ($_GET['open_edit'] ?? 0);
$units = hos_fetch_units($pdo, $propertyId);
$blocks = hos_fetch_blocks($pdo, ['property_id' => $propertyId, 'status' => $statusFilter]);
$editBlock = $openEditId > 0 ? hos_fetch_block($pdo, $openEditId) : null;
$blockStatusOptions = ['scheduled' => 'Programado', 'active' => 'Activo', 'done' => 'Cerrado', 'cancelled' => 'Cancelado'];
$blocksList = hos_prepare_core_list_rows(
    $blocks,
    $blocksSearch,
    ['property_name', 'unit_code', 'unit_name', 'title', 'block_type'],
    $blocksSort,
    [
        'start_desc' => ['field' => 'start_date', 'direction' => 'desc'],
        'start_asc' => ['field' => 'start_date'],
        'unit_asc' => ['field' => 'unit_code'],
    ],
    $blocksPage,
    $blocksPerPage
);
$blocks = $blocksList['rows'];
$blocksPage = $blocksList['page'];
$showBlockForm = !$actionOk && ($openCreate === 'block' || $editBlock);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Bloqueos';
    $moduleHeroDescription = 'Gestión operativa de Bloqueos.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_bloqueos';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>
    <?php if ($showBlockForm): ?>
    <div id="hospitality-block-form-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="hospitality-block-form-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Hospedaje · Bloqueos</p><h3 id="hospitality-block-form-title" class="text-xl font-display font-bold text-primary"><?php echo $editBlock ? 'Editar bloqueo' : 'Nuevo bloqueo'; ?></h3><p class="mt-1 text-sm text-secondary">Reserva una unidad por mantenimiento, operación o incidencia.</p></div><a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="core-pines-modal__close" aria-label="Cerrar">×</a></header>
        <form method="post" action="router.php?view=hospitality_ops_bloqueos&action=<?php echo $editBlock ? 'update_block' : 'create_block'; ?>" hx-post="router.php?view=hospitality_ops_bloqueos&action=<?php echo $editBlock ? 'update_block' : 'create_block'; ?>" hx-target="#main-content" hx-push-url="<?php echo s($baseAdminUrl); ?>" data-core-select-engine="native" class="core-pines-modal__form">
        <div class="core-pines-modal__body grid gap-3 md:grid-cols-3">
            <?php if ($editBlock): ?><input type="hidden" name="id" value="<?php echo (int) $editBlock['id']; ?>"><?php endif; ?>
            <div class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary">Alojamiento operativo</div>
            <select name="unit_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <option value="">Unidad</option>
                <?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo ((int) ($editBlock['unit_id'] ?? 0) === (int) $unit['id']) ? 'selected' : ''; ?>><?php echo s((string) $unit['property_name'] . ' · ' . $unit['unit_code']); ?></option><?php endforeach; ?>
            </select>
            <select name="block_type" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <?php foreach (hos_block_type_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editBlock['block_type'] ?? 'maintenance') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="title" required placeholder="Título" value="<?php echo s((string) ($editBlock['title'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="text" name="start_date" required value="<?php echo s((string) ($editBlock['start_date'] ?? '')); ?>" data-core-datepicker data-core-datepicker-placeholder="Inicio" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="text" name="end_date" required value="<?php echo s((string) ($editBlock['end_date'] ?? '')); ?>" data-core-datepicker data-core-datepicker-placeholder="Fin" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <?php if ($editBlock): ?><select name="status" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><?php foreach (['scheduled'=>'Programado','active'=>'Activo','done'=>'Cerrado','cancelled'=>'Cancelado'] as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editBlock['status'] ?? 'active') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select><?php endif; ?>
            <textarea name="reason" rows="3" placeholder="Motivo" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-3"><?php echo s((string) ($editBlock['reason'] ?? '')); ?></textarea>
        </div>
        <div class="core-pines-modal__footer"><a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</a><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white"><?php echo $editBlock ? 'Guardar cambios' : 'Guardar bloqueo'; ?></button></div>
        </form>
        </section>
        </div>
    </div>
    <?php endif; ?>

    <div class="flex justify-end">
        <a href="<?php echo s($baseAdminUrl . '&open_create=block'); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_create=block'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=block'); ?>" class="inline-flex items-center bg-tertiary px-4 h-10 rounded-md text-white label-mono text-[10px]">Nuevo bloqueo</a>
    </div>
    <?php ob_start(); ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 text-primary"><option value="">Todos los estados</option><?php foreach ($blockStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($blocks as $row): ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($row['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $row['property_name'] . ' · ' . $row['unit_code']); ?></td>
                <td data-core-list-column="type" class="px-3 py-3 text-primary"><?php echo s(hos_block_type_options()[(string) $row['block_type']] ?? (string) $row['block_type']); ?></td>
                <td data-core-list-column="start" class="px-3 py-3 text-primary"><?php echo s((string) $row['start_date']); ?></td>
                <td data-core-list-column="end" class="px-3 py-3 text-primary"><?php echo s((string) $row['end_date']); ?></td>
                <td data-core-list-column="status" class="px-3 py-3 text-primary"><?php echo s($blockStatusOptions[(string) $row['status']] ?? (string) $row['status']); ?></td>
                <td data-core-list-column="reason" class="px-3 py-3 text-primary"><?php echo s((string) $row['title']); ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><div class="flex flex-wrap justify-end gap-2"><a href="<?php echo s($baseAdminUrl . '&open_edit=' . (int) $row['id']); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_edit=' . (int) $row['id']); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_edit=' . (int) $row['id']); ?>" class="rounded-md border border-secondary/20 px-2 py-1 text-xs text-primary">Editar</a><form method="post" action="<?php echo s($baseRouteUrl . '&action=delete_block'); ?>" hx-post="router.php?view=hospitality_ops_bloqueos&action=delete_block" hx-target="#main-content" hx-confirm="¿Eliminar este bloqueo? La habitación volverá a estar disponible en esas fechas." onsubmit="return confirm('¿Eliminar este bloqueo? La habitación volverá a estar disponible en esas fechas.');" class="inline"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>"><button type="submit" class="rounded-md border border-red-500/30 px-2 py-1 text-xs text-red-700">Eliminar</button></form></div></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-blocks',
        'Listado de bloqueos',
        [
            new ListColumn('unit', 'Unidad', static fn(array $row): string => ''),
            new ListColumn('type', 'Tipo', static fn(array $row): string => ''),
            new ListColumn('start', 'Inicio', static fn(array $row): string => ''),
            new ListColumn('end', 'Fin', static fn(array $row): string => ''),
            new ListColumn('status', 'Estado', static fn(array $row): string => ''),
            new ListColumn('reason', 'Motivo', static fn(array $row): string => ''),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('status', 'Estado', 'select', $blockStatusOptions),
        ],
        search: ListSearch::server('blocks_q', 'Buscar habitación o motivo', ['property_name', 'unit_code', 'unit_name', 'title', 'block_type']),
        sort: new ListSort($blocksSortOptions, 'start_desc', 'blocks_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'blocks_page', 'blocks_per_page'),
        navigation: new ListNavigation($baseRouteUrl, $baseAdminUrl),
        surface: new ListSurface('hospitality-blocks', 'hospitality_ops:bloqueos:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $blocksSearch,
        filters: ['status' => $statusFilter],
        sort: $blocksSort,
        page: $blocksPage,
        perPage: $blocksPerPage
    );
    $coreListResult = new ListResult($blocks, $blocksList['total'], 'No hay bloqueos que coincidan con la vista actual.');
    $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
<?php if ($showBlockForm): ?><script data-fragment-script="hospitality-block-form-modal">(function(){var root=document.getElementById('hospitality-block-form-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(document);window.CorePines.openModal(root,{initialFocus:'[name="unit_id"]'});}());</script><?php endif; ?>
