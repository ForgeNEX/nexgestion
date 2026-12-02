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
$baseAdminUrl = 'admin.php?view=hospitality_ops_limpieza';
$baseRouteUrl = 'router.php?view=hospitality_ops_limpieza';
$today = trim((string) ($_GET['date'] ?? date('Y-m-d')));
$cleaningSearch = trim((string) ($_GET['cleaning_q'] ?? ''));
$cleaningSortOptions = ['unit_asc' => 'Habitación', 'status_asc' => 'Estado', 'guest_asc' => 'Huésped'];
$cleaningSort = trim((string) ($_GET['cleaning_sort'] ?? 'unit_asc'));
if (!array_key_exists($cleaningSort, $cleaningSortOptions)) {
    $cleaningSort = 'unit_asc';
}
$cleaningPage = max(1, (int) ($_GET['cleaning_page'] ?? 1));
$cleaningPerPage = hos_core_list_size('cleaning_per_page', [10, 25, 50], 10);
$propertyId = hos_primary_property_id($pdo);
$queue = hos_fetch_cleaning_queue($pdo, $today, $propertyId);
$cleaningList = hos_prepare_core_list_rows(
    $queue,
    $cleaningSearch,
    ['property_name', 'unit_code', 'name', 'clean_status', 'departing_guest_name'],
    $cleaningSort,
    [
        'unit_asc' => ['field' => 'unit_code'],
        'status_asc' => ['field' => 'clean_status'],
        'guest_asc' => ['field' => 'departing_guest_name'],
    ],
    $cleaningPage,
    $cleaningPerPage
);
$queue = $cleaningList['rows'];
$cleaningPage = $cleaningList['page'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Limpieza';
    $moduleHeroDescription = 'Gestión operativa de Limpieza.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_limpieza';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>

    <?php ob_start(); ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Fecha</span><input type="text" name="date" value="<?php echo s($today); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 text-primary"></label>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php ob_start(); ?>
        <?php foreach ($queue as $row): ?>
            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($row['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                <td data-core-list-column="property" class="px-3 py-3 text-primary"><?php echo s((string) $row['property_name']); ?></td>
                <td data-core-list-column="unit" class="px-3 py-3 text-primary"><?php echo s((string) $row['unit_code'] . ' · ' . $row['name']); ?></td>
                <td data-core-list-column="clean-status" class="px-3 py-3 text-primary"><?php echo s(hos_clean_status_options()[(string) $row['clean_status']] ?? (string) $row['clean_status']); ?></td>
                <td data-core-list-column="departing-guest" class="px-3 py-3 text-primary"><?php echo s((string) ($row['departing_guest_name'] ?: '—')); ?></td>
                <td data-core-list-column="unit-status" class="px-3 py-3 text-primary"><?php echo s(hos_unit_status_options()[(string) $row['status']] ?? (string) $row['status']); ?></td>
                <td data-core-list-column="actions" class="px-3 py-3"><div class="flex flex-wrap gap-2"><?php foreach (['pending' => 'Pendiente', 'in_progress' => 'En proceso', 'done' => 'Completada', 'reviewed' => 'Revisada'] as $value => $label): ?><form method="post" action="router.php?view=hospitality_ops_limpieza&action=update_clean_status" hx-post="router.php?view=hospitality_ops_limpieza&action=update_clean_status" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>"><input type="hidden" name="clean_status" value="<?php echo s($value); ?>"><input type="hidden" name="return_date" value="<?php echo s($today); ?>"><button type="submit" class="rounded-md border border-secondary/20 px-2 py-1 text-xs text-primary"><?php echo s($label); ?></button></form><?php endforeach; ?></div></td>
            </tr>
        <?php endforeach; ?>
    <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-cleaning-queue',
        'Cola de limpieza',
        [
            new ListColumn('property', 'Propiedad', static fn(array $row): string => ''),
            new ListColumn('unit', 'Unidad', static fn(array $row): string => ''),
            new ListColumn('clean-status', 'Estado limpieza', static fn(array $row): string => ''),
            new ListColumn('departing-guest', 'Salida del día', static fn(array $row): string => ''),
            new ListColumn('unit-status', 'Estado unidad', static fn(array $row): string => ''),
            new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        filters: [
            new ListFilter('date', 'Fecha', 'date'),
        ],
        search: ListSearch::server('cleaning_q', 'Buscar habitación o huésped', ['property_name', 'unit_code', 'name', 'clean_status', 'departing_guest_name']),
        sort: new ListSort($cleaningSortOptions, 'unit_asc', 'cleaning_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'cleaning_page', 'cleaning_per_page'),
        navigation: new ListNavigation($baseRouteUrl, $baseAdminUrl),
        surface: new ListSurface('hospitality-cleaning-queue', 'hospitality_ops:limpieza:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $cleaningSearch,
        filters: ['date' => $today],
        sort: $cleaningSort,
        page: $cleaningPage,
        perPage: $cleaningPerPage
    );
    $coreListResult = new ListResult($queue, $cleaningList['total'], 'No hay tareas de limpieza para la vista actual.');
    $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
