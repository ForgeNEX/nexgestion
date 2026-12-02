<?php
use App\UI\List\ListColumn;
use App\UI\List\ListAction;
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
$baseAdminUrl = 'admin.php?view=hospitality_ops_habitaciones';
$baseRouteUrl = 'router.php?view=hospitality_ops_habitaciones';
$openCreate = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openEditPropertyId = (int) ($_GET['open_edit_property'] ?? 0);
$openEditUnitId = (int) ($_GET['open_edit_unit'] ?? 0);
$activityFilter = trim((string) ($_GET['activity'] ?? ''));
$roomsSearch = trim((string) ($_GET['rooms_q'] ?? ''));
$roomsSortOptions = ['unit_asc' => 'Habitación', 'name_asc' => 'Nombre', 'capacity_desc' => 'Mayor capacidad'];
$roomsSort = trim((string) ($_GET['rooms_sort'] ?? 'unit_asc'));
if (!array_key_exists($roomsSort, $roomsSortOptions)) {
    $roomsSort = 'unit_asc';
}
$roomsPage = max(1, (int) ($_GET['rooms_page'] ?? 1));
$roomsPerPage = hos_core_list_size('rooms_per_page', [10, 25, 50], 10);
$primaryProperty = hos_primary_property($pdo);
$propertyId = (int) ($primaryProperty['id'] ?? 0);
$unitTypes = hos_fetch_unit_types($pdo);
$units = hos_fetch_units($pdo, $propertyId, true);
$editProperty = $openEditPropertyId > 0 ? hos_fetch_property($pdo, $openEditPropertyId) : null;
$editUnit = $openEditUnitId > 0 ? hos_fetch_unit($pdo, $openEditUnitId) : null;
$accessModeOptions = hos_access_mode_options();
$propertyFormContext = $editProperty
    ? '&open_edit_property=' . (int) $editProperty['id']
    : '&open_create=property';
$unitFormContext = $editUnit
    ? '&open_edit_unit=' . (int) $editUnit['id']
    : '&open_create=unit';
if ($activityFilter !== '') {
    $units = array_values(array_filter($units, static function (array $unit) use ($activityFilter): bool {
        return (string) ((int) ($unit['is_active'] ?? 0)) === $activityFilter;
    }));
}
$roomsList = hos_prepare_core_list_rows(
    $units,
    $roomsSearch,
    ['unit_code', 'name', 'unit_type_name', 'access_mode'],
    $roomsSort,
    [
        'unit_asc' => ['field' => 'unit_code'],
        'name_asc' => ['field' => 'name'],
        'capacity_desc' => ['field' => 'capacity_max', 'direction' => 'desc', 'numeric' => true],
    ],
    $roomsPage,
    $roomsPerPage
);
$units = $roomsList['rows'];
$roomsPage = $roomsList['page'];
$units = array_map(static function (array $unit) use ($accessModeOptions): array {
    $occupants = (int) ($unit['current_occupants'] ?? 0);
    $unit['unit_label'] = (string) ($unit['unit_code'] ?? '') . ' · ' . (string) ($unit['name'] ?? '');
    $unit['unit_type_label'] = (string) ($unit['unit_type_name'] ?? '') ?: 'Sin tipo';
    $unit['capacity_label'] = $occupants . '/' . (int) ($unit['capacity_max'] ?? 0);
    $unit['occupancy_label'] = $occupants > 0 ? 'Ocupada' : 'Libre';
    $unit['status_label'] = !empty($unit['is_active']) ? 'Activa' : 'Inactiva';
    $unit['status_color'] = !empty($unit['is_active']) ? 'emerald' : 'slate';
    $unit['comfort_labels'] = array_values(array_filter([
        !empty($unit['has_air_conditioning']) ? 'A/A' : null,
        !empty($unit['has_tv']) ? 'TV' : null,
        !empty($unit['has_heating']) ? 'Calef.' : null,
        !empty($unit['has_hot_water']) ? 'Agua caliente' : null,
    ]));
    $unit['access_label'] = $accessModeOptions[(string) ($unit['access_mode'] ?? '')] ?? (string) ($unit['access_mode'] ?? '');
    return $unit;
}, $units);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Habitaciones';
    $moduleHeroDescription = 'Gestión operativa de Habitaciones.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_habitaciones';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>


    <?php if (($openCreate === 'property' || $editProperty) && !$actionOk):
        $propertyFormRecord = $editProperty ?: $primaryProperty;
        $propertyFormView = 'hospitality_ops_habitaciones';
        $propertyFormAdminUrl = $baseAdminUrl;
        $propertyFormRouteUrl = $baseRouteUrl;
        include __DIR__ . '/partials/property_form_modal.php';
    endif; ?>

    <?php if (($openCreate === 'unit' || $editUnit) && !$actionOk): ?>
    <div id="hospitality-unit-form-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="hospitality-unit-form-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header"><div><p class="label-mono text-[9px] text-secondary">Hospedaje · Habitaciones</p><h3 id="hospitality-unit-form-title" class="text-xl font-display font-bold text-primary"><?php echo $editUnit ? 'Editar habitación' : 'Nueva habitación'; ?></h3><p class="mt-1 text-sm text-secondary">Capacidad, camas y confort de la habitación.</p></div><a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="core-pines-modal__close" aria-label="Cerrar">×</a></header>
        <form method="post" action="router.php?view=hospitality_ops_habitaciones&action=<?php echo $editUnit ? 'update_unit' : 'create_unit'; ?><?php echo s($unitFormContext); ?>" hx-post="router.php?view=hospitality_ops_habitaciones&action=<?php echo $editUnit ? 'update_unit' : 'create_unit'; ?><?php echo s($unitFormContext); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" data-core-select-engine="native" class="core-pines-modal__form">
        <div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
            <?php if ($editUnit): ?><input type="hidden" name="id" value="<?php echo (int) $editUnit['id']; ?>"><?php endif; ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/60 px-3 py-3 text-sm font-semibold text-primary md:col-span-2"><?php echo s((string) ($primaryProperty['name'] ?? 'Mi alojamiento')); ?></div>
            <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Tipo de espacio</span><select name="unit_type_id" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><option value="">Selecciona un tipo</option><?php foreach ($unitTypes as $type): ?><option value="<?php echo (int) $type['id']; ?>" <?php echo ((int) ($editUnit['unit_type_id'] ?? 0) === (int) $type['id']) ? 'selected' : ''; ?>><?php echo s((string) $type['name']); ?></option><?php endforeach; ?></select><span class="text-[11px] text-secondary">Ejemplos: Habitación, Apartamento, Suite o Estudio.</span></label>
            <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Número o código</span><input type="text" name="unit_code" required placeholder="Ej. 1, 010 o Suite A" value="<?php echo s((string) ($editUnit['unit_code'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><span class="text-[11px] text-secondary">Identificador único que usará el equipo.</span></label>
            <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Nombre visible</span><input type="text" name="name" required placeholder="Ej. Habitación 1" value="<?php echo s((string) ($editUnit['name'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><span class="text-[11px] text-secondary">Nombre para localizarla rápidamente.</span></label>
            <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Capacidad máxima</span><input type="number" name="capacity_max" min="1" max="50" required value="<?php echo (int) ($editUnit['capacity_max'] ?? 2); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><span class="text-[11px] text-secondary">Máximo de personas que puede alojar.</span></label>
            <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Número de camas</span><input type="number" name="bed_count" min="0" max="20" required value="<?php echo (int) ($editUnit['bed_count'] ?? 1); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"><span class="text-[11px] text-secondary">Camas disponibles en la estancia.</span></label>
            <fieldset class="grid gap-2 md:col-span-2"><legend class="label-mono text-[9px] text-secondary">Confort y servicios incluidos</legend><div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="has_air_conditioning" value="1" <?php echo !empty($editUnit['has_air_conditioning']) ? 'checked' : ''; ?>> Aire acondicionado</label><label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="has_tv" value="1" <?php echo !empty($editUnit['has_tv']) ? 'checked' : ''; ?>> TV</label><label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="has_heating" value="1" <?php echo !empty($editUnit['has_heating']) ? 'checked' : ''; ?>> Calefacción</label><label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="has_cold_water" value="1" <?php echo !isset($editUnit['has_cold_water']) || !empty($editUnit['has_cold_water']) ? 'checked' : ''; ?>> Agua fría</label><label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-neutral px-3 py-2 text-sm text-primary"><input type="checkbox" name="has_hot_water" value="1" <?php echo !isset($editUnit['has_hot_water']) || !empty($editUnit['has_hot_water']) ? 'checked' : ''; ?>> Agua caliente</label></div></fieldset>
            <label class="inline-flex items-center gap-2 text-sm text-primary md:col-span-2"><input type="checkbox" name="is_active" value="1" <?php echo !$editUnit || !empty($editUnit['is_active']) ? 'checked' : ''; ?>> Habitación activa y disponible para nuevas reservas</label>
        </div>
        <div class="core-pines-modal__footer"><a href="<?php echo s($baseAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</a><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white"><?php echo $editUnit ? 'Guardar cambios' : 'Guardar habitación'; ?></button></div>
        </form>
        </section>
        </div>
    </div>
    <?php endif; ?>

    <div class="flex items-center justify-between gap-3 pt-1">
        <div><p class="label-mono text-[9px] text-tertiary">Inventario</p><h2 class="mt-1 font-display text-xl font-bold text-primary">Habitaciones del alojamiento</h2></div>
        <a href="<?php echo s($baseAdminUrl . '&open_create=unit'); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_create=unit'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=unit'); ?>" class="inline-flex h-10 items-center rounded-md bg-tertiary px-4 text-sm font-semibold text-white transition-colors hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary focus-visible:ring-offset-2">Nueva habitación</a>
    </div>

    <?php ob_start(); ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Actividad</span><select name="activity" data-core-select data-core-select-search="false" data-core-select-engine="native" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 text-primary"><option value="">Activas e inactivas</option><option value="1" <?php echo $activityFilter === '1' ? 'selected' : ''; ?>>Solo activas</option><option value="0" <?php echo $activityFilter === '0' ? 'selected' : ''; ?>>Solo inactivas</option></select></label>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-units',
        'Habitaciones',
        [
            ListColumn::text('unit', 'Habitación', 'unit_label'),
            ListColumn::text('type', 'Tipo', 'unit_type_label'),
            ListColumn::meta('capacity', 'Capacidad', 'capacity_label', 'occupancy_label'),
            new ListColumn('status', 'Estado', static fn(array $row): string => ui_render_badge((string) ($row['status_label'] ?? ''), (string) ($row['status_color'] ?? 'slate'))),
            new ListColumn('comfort', 'Confort', static function (array $row): string {
                $html = '<div data-core-list-cell="badges">';
                foreach ((array) ($row['comfort_labels'] ?? []) as $comfort) {
                    $html .= ui_render_badge((string) $comfort, 'slate');
                }
                return $html . '</div>';
            }),
            ListColumn::text('access', 'Acceso', 'access_label'),
        ],
        filters: [
            new ListFilter('activity', 'Actividad', 'select', ['1' => 'Solo activas', '0' => 'Solo inactivas']),
        ],
        rowActions: [
            new ListAction(
                'edit',
                'Editar',
                attributes: static function (array $row) use ($baseAdminUrl, $baseRouteUrl): array {
                    $unitId = (int) ($row['id'] ?? 0);
                    $adminUrl = $baseAdminUrl . '&open_edit_unit=' . $unitId;
                    return [
                        'href' => $adminUrl,
                        'hx-get' => $baseRouteUrl . '&open_edit_unit=' . $unitId,
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $adminUrl,
                    ];
                }
            ),
        ],
        search: ListSearch::server('rooms_q', 'Buscar habitación, tipo o acceso', ['unit_code', 'name', 'unit_type_name', 'access_mode']),
        sort: new ListSort($roomsSortOptions, 'unit_asc', 'rooms_sort'),
        pagination: ListPagination::paged([10, 25, 50], 10, 'rooms_page', 'rooms_per_page'),
        navigation: new ListNavigation($baseRouteUrl, $baseAdminUrl),
        surface: new ListSurface('hospitality-units', 'hospitality_ops:habitaciones:units:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $roomsSearch,
        filters: ['activity' => $activityFilter],
        sort: $roomsSort,
        page: $roomsPage,
        perPage: $roomsPerPage
    );
    $coreListResult = new ListResult($units, $roomsList['total'], 'No hay habitaciones que coincidan con la vista actual.');
    $coreListRowsMode = 'columns';
    $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>

</div>
<script data-fragment-script="hospitality-room-form-modals">(function(){if(!window.CorePines)return;var roots=['hospitality-property-form-modal','hospitality-unit-form-modal'];window.CorePines.mountModals(document);roots.forEach(function(id){var root=document.getElementById(id);if(root)window.CorePines.openModal(root,{initialFocus:'[name="name"]'});});}());</script>
