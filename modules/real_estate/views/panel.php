<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$filters = re_normalize_filters($_GET);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 25);
$perPageOptions = [25, 50, 100];
if (!in_array($perPage, $perPageOptions, true)) {
    $perPage = 25;
}
$offset = ($page - 1) * $perPage;

$properties = [];
$total = 0;
$stats = ['total' => 0, 'available' => 0, 'sale' => 0, 'rent' => 0, 'demand' => 0, 'new_matches' => 0, 'offers' => 0, 'reservations' => 0];
$complianceStats = ['properties' => 0, 'ready' => 0, 'blocked' => 0, 'expired' => 0, 'overdue' => 0];
$filterOptions = ['cities' => [], 'agents' => []];

try {
    $properties = re_fetch_properties($pdo, $filters, [
        'limit' => $perPage,
        'offset' => $offset,
        'order_by' => 'p.is_featured DESC, p.updated_at DESC, p.id DESC',
    ]);
    $total = re_count_properties($pdo, $filters, false);
    $filterOptions = re_fetch_filter_options($pdo);

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available_total,
            SUM(CASE WHEN transaction_type = 'sale' THEN 1 ELSE 0 END) AS sale_total,
            SUM(CASE WHEN transaction_type = 'rent' THEN 1 ELSE 0 END) AS rent_total
        FROM mod_re_properties
    ");
    $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : [];
    $stats['total'] = (int) ($row['total'] ?? 0);
    $stats['available'] = (int) ($row['available_total'] ?? 0);
    $stats['sale'] = (int) ($row['sale_total'] ?? 0);
    $stats['rent'] = (int) ($row['rent_total'] ?? 0);
    if (re_table_exists($pdo, 'mod_re_demand_profiles')) {
        $demandStmt = $pdo->query("SELECT COUNT(*) FROM mod_re_demand_profiles WHERE status = 'active'");
        $stats['demand'] = (int) ($demandStmt ? $demandStmt->fetchColumn() : 0);
    }
    if (re_table_exists($pdo, 'mod_re_property_matches')) {
        $matchStmt = $pdo->query("SELECT COUNT(*) FROM mod_re_property_matches WHERE status = 'new'");
        $stats['new_matches'] = (int) ($matchStmt ? $matchStmt->fetchColumn() : 0);
    }
    if (re_table_exists($pdo, 'mod_re_property_offers')) {
        $offerStmt = $pdo->query("SELECT COUNT(*) FROM mod_re_property_offers WHERE status IN ('submitted', 'countered', 'accepted')");
        $stats['offers'] = (int) ($offerStmt ? $offerStmt->fetchColumn() : 0);
    }
    if (re_table_exists($pdo, 'mod_re_property_reservations')) {
        $reservationStmt = $pdo->query("SELECT COUNT(*) FROM mod_re_property_reservations WHERE status IN ('pending', 'active')");
        $stats['reservations'] = (int) ($reservationStmt ? $reservationStmt->fetchColumn() : 0);
    }
    $complianceStats = re_get_portfolio_compliance_stats($pdo);
} catch (Throwable $e) {
    $actionError = 'Error al cargar la cartera inmobiliaria.';
}

$publicUrl = app_public_url('inmuebles');
$workflowStatusOptions = re_get_followup_status_options($pdo);
$totalPages = max(1, (int) ceil($total / $perPage));
$page = min($page, $totalPages);

$baseQuery = $_GET;
unset($baseQuery['page']);

$buildPanelUrl = static function (array $extra = []) use ($baseQuery): string {
    $query = array_merge($baseQuery, $extra);
    $query = array_filter($query, static fn($value) => $value !== '' && $value !== null && $value !== false);
    $query['view'] = 're_panel';
    return 'router.php?' . http_build_query($query);
};

$buildMapUrl = static function (array $extra = []) use ($baseQuery): string {
    $query = array_merge($baseQuery, $extra);
    $query = array_filter($query, static fn($value) => $value !== '' && $value !== null && $value !== false);
    $query['view'] = 're_map';
    return 'router.php?' . http_build_query($query);
};

ob_start();
?>
<form method="get" action="router.php" hx-get="router.php" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-4 gap-3">
    <input type="hidden" name="view" value="re_panel">
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Buscar</span>
        <input type="text" name="q" value="<?php echo s($filters['q']); ?>" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden" placeholder="Título, ref, ciudad, zona...">
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Operación</span>
        <select name="transaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Operación" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="">Todas</option>
            <?php foreach (re_get_transaction_type_options() as $key => $label): ?>
                <option value="<?php echo s($key); ?>" <?php echo $filters['transaction_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Estado</span>
        <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="">Todos</option>
            <?php foreach ($workflowStatusOptions as $key => $label): ?>
                <option value="<?php echo s($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Tipo</span>
        <select name="property_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="">Todos</option>
            <?php foreach (re_get_property_type_options() as $key => $label): ?>
                <option value="<?php echo s($key); ?>" <?php echo $filters['property_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Visibilidad</span>
        <select name="visibility_state" data-core-select data-core-select-search="false" data-core-select-placeholder="Visibilidad" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="">Todas</option>
            <?php foreach (re_get_visibility_options() as $key => $label): ?>
                <option value="<?php echo s($key); ?>" <?php echo $filters['visibility_state'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Ciudad</span>
        <select name="city" data-core-select data-core-select-placeholder="Ciudad" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="">Todas</option>
            <?php foreach ($filterOptions['cities'] as $city): ?>
                <option value="<?php echo s((string) $city); ?>" <?php echo $filters['city'] === (string) $city ? 'selected' : ''; ?>><?php echo s((string) $city); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-1">
        <span class="label-mono text-[9px] text-secondary">Agente</span>
        <select name="agent_user_id" data-core-select data-core-select-placeholder="Agente" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <option value="0">Todos</option>
            <?php foreach ($filterOptions['agents'] as $agent): ?>
                <option value="<?php echo (int) $agent['id']; ?>" <?php echo $filters['agent_user_id'] === (int) $agent['id'] ? 'selected' : ''; ?>><?php echo s((string) $agent['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="flex flex-col justify-end gap-2">
        <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="featured_only" value="1" <?php echo $filters['featured_only'] ? 'checked' : ''; ?> class="rounded border-secondary/30">
            Solo destacadas
        </label>
        <label class="inline-flex items-center gap-2 text-sm text-primary">
            <input type="checkbox" name="exclusive_only" value="1" <?php echo $filters['exclusive_only'] ? 'checked' : ''; ?> class="rounded border-secondary/30">
            Solo exclusivas
        </label>
    </div>
    <div class="md:col-span-4 flex flex-wrap justify-end gap-2 pt-2">
        <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-bold text-sm">Aplicar filtros</button>
    </div>
</form>
<?php
$tableFiltersId = 're-table-filters';
$tableFiltersContentHtml = ob_get_clean();

ob_start();
?>
<div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="ref" checked> Referencia</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="owner" checked> Propietario</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="agent" checked> Agente</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="location" checked> Ubicación</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="features" checked> Características</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="visibility" checked> Visibilidad</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="capture" checked> Captación</label>
    <label class="inline-flex items-center gap-2"><input type="checkbox" data-core-list-column-toggle="updated" checked> Actualizado</label>
</div>
<?php
$tableColumnsId = 're-table-columns';
$tableColumnsContentHtml = ob_get_clean();

$tableFiltersClass = 'hidden w-full min-w-0 overflow-x-hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
$tableFiltersAttributes = [
    'data-core-list-panel' => 'filters',
    'data-core-list-panel-preferences' => 're_properties_filters_expanded_v1',
];
ob_start();
require __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
$coreListSurfaceFiltersHtml = trim((string) ob_get_clean());

$tableColumnsClass = 'hidden mb-4 bg-surface border border-secondary/10 rounded-md p-3';
$tableColumnsAttributes = ['data-core-list-panel' => 'columns'];
ob_start();
require __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
$coreListSurfaceColumnsHtml = trim((string) ob_get_clean());

ob_start();
?>
<button type="button" data-core-list-toggle="filters" aria-expanded="false" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">
    Filtros
</button>
<button type="button" data-core-list-toggle="columns" aria-expanded="false" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">
    Columnas
</button>
<button type="button" data-core-list-reset data-core-list-reset-url="<?php echo s($buildPanelUrl(['q' => null, 'transaction_type' => null, 'status' => null, 'property_type' => null, 'visibility_state' => null, 'city' => null, 'agent_user_id' => null, 'featured_only' => null, 'exclusive_only' => null, 'per_page' => $perPage, 'page' => null])); ?>" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">
    Restablecer vista
</button>
<?php
$tableToolbarContentHtml = trim((string) ob_get_clean());
$tableToolbarId = 're-properties-table-toolbar';
$tableToolbarClass = 'min-w-0';
$tableToolbarAttributes = ['data-core-list-toolbar' => 're_properties'];
ob_start();
require __DIR__ . '/../../../views/partials/core_table_toolbar.php';
$coreListSurfaceToolbarHtml = trim((string) ob_get_clean());
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php
    ob_start();
    ?>
    <a href="<?php echo s($publicUrl); ?>" target="_blank" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Portal público</a>
    <a href="<?php echo s($buildMapUrl()); ?>" hx-get="<?php echo s($buildMapUrl()); ?>" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Mapa</a>
    <a href="router.php?view=re_followup" hx-get="router.php?view=re_followup" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Seguimiento</a>
    <a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/15 text-secondary hover:text-primary hover:border-secondary/40 transition-all text-sm">Demanda / matching</a>
    <button hx-get="router.php?view=re_form&id=0" hx-target="#main-content" class="px-3 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight hover:brightness-110 transition-all">Añadir inmueble</button>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'real_estate';
    $moduleHeroTitle = 'Cartera de inmuebles';
    $moduleHeroDescription = 'Stock, visibilidad, geolocalización y operación comercial en una sola superficie.';
    require __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-9 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Total Cartera</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['total']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Disponibles</p>
            <p class="text-3xl font-display font-bold text-emerald-600"><?php echo $stats['available']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">En Venta</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['sale']; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">En Alquiler</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['rent']; ?></p>
        </article>
        <a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/50 transition-colors">
            <p class="label-mono text-[10px] text-secondary mb-1">Demandas activas</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['demand']; ?></p>
        </a>
        <a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/50 transition-colors">
            <p class="label-mono text-[10px] text-secondary mb-1">Oportunidades nuevas</p>
            <p class="text-3xl font-display font-bold text-tertiary"><?php echo $stats['new_matches']; ?></p>
        </a>
        <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/50 transition-colors">
            <p class="label-mono text-[10px] text-secondary mb-1">Ofertas activas</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo $stats['offers']; ?></p>
        </a>
        <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/50 transition-colors">
            <p class="label-mono text-[10px] text-secondary mb-1">Reservas abiertas</p>
            <p class="text-3xl font-display font-bold text-amber-600"><?php echo $stats['reservations']; ?></p>
        </a>
        <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" class="bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/50 transition-colors">
            <p class="label-mono text-[10px] text-secondary mb-1">Bloqueos documentales</p>
            <p class="text-3xl font-display font-bold <?php echo $complianceStats['blocked'] > 0 ? 'text-red-700' : 'text-emerald-600'; ?>"><?php echo (int) $complianceStats['blocked']; ?></p>
            <p class="text-[10px] text-secondary mt-1"><?php echo (int) $complianceStats['ready']; ?> listos · <?php echo (int) $complianceStats['expired']; ?> con caducidad</p>
        </a>
    </div>

    <?php ob_start(); ?>
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1200px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-4 py-4 w-20">Foto</th>
                        <th class="px-4 py-4 label-mono text-secondary">Inmueble</th>
                        <th data-core-list-column="ref" class="px-4 py-4 label-mono text-secondary">Referencia</th>
                        <th data-core-list-column="owner" class="px-4 py-4 label-mono text-secondary">Propietario</th>
                        <th data-core-list-column="agent" class="px-4 py-4 label-mono text-secondary">Agente</th>
                        <th data-core-list-column="location" class="px-4 py-4 label-mono text-secondary">Ubicación</th>
                        <th data-core-list-column="features" class="px-4 py-4 label-mono text-secondary">Características</th>
                        <th class="px-4 py-4 label-mono text-secondary text-right">Precio</th>
                        <th class="px-4 py-4 label-mono text-secondary">Estado</th>
                        <th data-core-list-column="visibility" class="px-4 py-4 label-mono text-secondary">Visibilidad</th>
                        <th data-core-list-column="capture" class="px-4 py-4 label-mono text-secondary">Captación</th>
                        <th data-core-list-column="updated" class="px-4 py-4 label-mono text-secondary">Actualizado</th>
                        <th class="px-4 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($properties)): ?>
                        <tr><td colspan="13" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay inmuebles para los filtros actuales.</td></tr>
                    <?php else: ?>
                        <?php foreach ($properties as $p): ?>
                            <?php
                            $status = (string) ($p['status'] ?? 'available');
                            $statusClass = 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30';
                            if (in_array($status, ['draft', 'captured'], true)) {
                                $statusClass = 'bg-sky-500/10 text-sky-700 border-sky-500/30';
                            } elseif ($status === 'reserved') {
                                $statusClass = 'bg-amber-500/10 text-amber-700 border-amber-500/30';
                            } elseif (in_array($status, ['sold', 'rented'], true)) {
                                $statusClass = 'bg-indigo-500/10 text-indigo-700 border-indigo-500/30';
                            } elseif (in_array($status, ['inactive', 'retired'], true)) {
                                $statusClass = 'bg-slate-500/10 text-slate-500 border-slate-500/30';
                            }
                            $locationBits = array_filter([
                                (string) ($p['city'] ?? ''),
                                (string) ($p['zone_label'] ?? ''),
                                (string) ($p['neighborhood'] ?? ''),
                            ]);
                            ?>
                            <tr class="hover:bg-neutral/20 transition-colors">
                                <td class="px-4 py-3">
                                    <?php if (!empty($p['main_image'])): ?>
                                        <div class="w-12 h-12 rounded bg-cover bg-center shadow-xs" style="background-image: url('<?php echo s((string) $p['main_image']); ?>');"></div>
                                    <?php else: ?>
                                        <div class="w-12 h-12 rounded bg-neutral flex items-center justify-center border border-secondary/20 text-secondary">
                                            <i data-core-icon="camera" class="w-4 h-4"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-bold text-sm text-primary max-w-[260px] truncate" title="<?php echo s((string) $p['title']); ?>"><?php echo s((string) $p['title']); ?></p>
                                    <p class="label-mono text-[9px] text-secondary uppercase"><?php echo s(re_get_property_type_label((string) ($p['property_type'] ?? ''))); ?> · <?php echo s(re_get_transaction_type_label((string) ($p['transaction_type'] ?? ''))); ?></p>
                                </td>
                                <td data-core-list-column="ref" class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($p['ref_code'] ?: 'S/N')); ?></td>
                                <td data-core-list-column="owner" class="px-4 py-3 text-sm text-secondary max-w-[180px] truncate"><?php echo s((string) ($p['client_name'] ?? 'Sin asignar')); ?></td>
                                <td data-core-list-column="agent" class="px-4 py-3 text-sm text-secondary max-w-[180px] truncate"><?php echo s((string) ($p['agent_name'] ?? 'Sin asignar')); ?></td>
                                <td data-core-list-column="location" class="px-4 py-3 text-sm text-secondary">
                                    <div><?php echo s($locationBits ? implode(' · ', $locationBits) : 'Sin ubicación'); ?></div>
                                    <?php if (!empty($p['latitude']) && !empty($p['longitude'])): ?>
                                        <p class="label-mono text-[9px] text-emerald-700">GPS listo</p>
                                    <?php endif; ?>
                                </td>
                                <td data-core-list-column="features" class="px-4 py-3 text-sm text-secondary">
                                    <div class="flex flex-wrap gap-1.5">
                                        <?php if ((int) ($p['surface_area'] ?? 0) > 0): ?><span class="px-2 py-0.5 rounded bg-neutral text-[11px]"><?php echo (int) $p['surface_area']; ?> m²</span><?php endif; ?>
                                        <?php if ((int) ($p['bedrooms'] ?? 0) > 0): ?><span class="px-2 py-0.5 rounded bg-neutral text-[11px]"><?php echo (int) $p['bedrooms']; ?> hab.</span><?php endif; ?>
                                        <?php if ((int) ($p['bathrooms'] ?? 0) > 0): ?><span class="px-2 py-0.5 rounded bg-neutral text-[11px]"><?php echo (int) $p['bathrooms']; ?> baños</span><?php endif; ?>
                                        <?php if (!empty($p['has_parking'])): ?><span class="px-2 py-0.5 rounded bg-neutral text-[11px]">Parking</span><?php endif; ?>
                                        <?php if (!empty($p['has_terrace'])): ?><span class="px-2 py-0.5 rounded bg-neutral text-[11px]">Terraza</span><?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <p class="font-bold text-sm text-tertiary"><?php echo s(re_get_price_label($p)); ?></p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-0.5 rounded-xs border label-mono text-[9px] <?php echo s($statusClass); ?>">
                                        <?php echo s($workflowStatusOptions[$status] ?? re_get_status_label($status)); ?>
                                    </span>
                                </td>
                                <td data-core-list-column="visibility" class="px-4 py-3 text-sm text-secondary"><?php echo s(re_get_visibility_label((string) ($p['visibility_state'] ?? 'public'))); ?></td>
                                <td data-core-list-column="capture" class="px-4 py-3 text-sm text-secondary"><?php echo s((string) (!empty($p['captured_at']) ? date('d/m/Y', strtotime((string) $p['captured_at'])) : 'Sin fecha')); ?></td>
                                <td data-core-list-column="updated" class="px-4 py-3 text-sm text-secondary"><?php echo s((string) (!empty($p['updated_at']) ? date('d/m/Y', strtotime((string) $p['updated_at'])) : '-')); ?></td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="<?php echo s(app_public_url('inmuebles', ['slug' => (string) ($p['slug'] ?? '')])); ?>" target="_blank" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all">Portal</a>
                                        <button hx-get="router.php?view=re_form&id=<?php echo (int) $p['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all">Editar</button>
                                        <form hx-post="router.php?view=re_panel&action=delete_property" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar definitivamente este inmueble y sus fotos?">
                                            <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                            <button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px] hover:bg-red-500/10 transition-all">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $coreListSurfaceDataHtml = trim((string) ob_get_clean());
    $tableFooterSummary = $total > 0
        ? 'Mostrando ' . ($offset + 1) . '-' . min($offset + $perPage, $total) . ' de ' . $total . ' inmuebles'
        : 'Sin resultados';
    ob_start();
    ?>
    <select name="per_page" class="bg-neutral px-2 py-1 rounded border border-secondary/20 text-sm" onchange="const url = new URL(window.location.href); url.searchParams.set('view', 're_panel'); url.searchParams.set('per_page', this.value); url.searchParams.set('page', '1'); htmx.ajax('GET', 'router.php?' + url.searchParams.toString(), { target: '#main-content' });">
        <?php foreach ($perPageOptions as $option): ?>
            <option value="<?php echo $option; ?>" <?php echo $perPage === $option ? 'selected' : ''; ?>><?php echo $option; ?></option>
        <?php endforeach; ?>
    </select>
    <?php
    $tableFooterPerPageControl = ob_get_clean();
    ob_start();
    ?>
    <?php if ($page > 1): ?>
        <a href="<?php echo s($buildPanelUrl(['page' => $page - 1, 'per_page' => $perPage])); ?>" hx-get="<?php echo s($buildPanelUrl(['page' => $page - 1, 'per_page' => $perPage])); ?>" hx-target="#main-content" class="px-3 py-1.5 rounded border border-secondary/20 text-sm text-secondary hover:text-primary hover:border-secondary/40">Anterior</a>
    <?php endif; ?>
    <span class="label-mono text-[10px] text-secondary px-2 py-1.5">Página <?php echo $page; ?> / <?php echo $totalPages; ?></span>
    <?php if ($page < $totalPages): ?>
        <a href="<?php echo s($buildPanelUrl(['page' => $page + 1, 'per_page' => $perPage])); ?>" hx-get="<?php echo s($buildPanelUrl(['page' => $page + 1, 'per_page' => $perPage])); ?>" hx-target="#main-content" class="px-3 py-1.5 rounded border border-secondary/20 text-sm text-secondary hover:text-primary hover:border-secondary/40">Siguiente</a>
    <?php endif; ?>
    <?php
    $tableFooterNav = ob_get_clean();
    ob_start();
    require __DIR__ . '/../../../views/partials/core_table_footer.php';
    $coreListSurfaceFooterHtml = trim((string) ob_get_clean());
    $coreListSurfaceId = 're-properties-core-list-surface';
    $coreListSurfaceAttributes = [
        'data-core-list' => 're_properties',
        'data-core-list-contract' => 'v1',
        'data-core-list-preferences' => 're_properties_grid_view_v1',
    ];
    $coreListSurfaceDataMode = 'table';
    require __DIR__ . '/../../../views/partials/core_list_surface.php';
    ?>
</div>

<script data-fragment-script="re-panel-enhancements">
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
})();
</script>
