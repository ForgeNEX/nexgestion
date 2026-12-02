<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/views/panel.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../helpers.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
}

$warningDays = 30;
$categories = [];
$clients = [];
$services = [];
$editService = null;
$historyByService = [];
$recentHistory = [];
$filters = [
    'status' => strtolower(trim((string) ($_GET['status'] ?? 'all'))),
    'category_id' => (int) ($_GET['category_id'] ?? 0),
    'client_id' => (int) ($_GET['client_id'] ?? 0),
    'q' => trim((string) ($_GET['q'] ?? '')),
];
if (!in_array($filters['status'], ['all', 'activo', 'por_vencer', 'vence_hoy', 'esta_semana', 'este_mes', 'vencido', 'cancelado'], true)) {
    $filters['status'] = 'all';
}
$openForm = (int) ($_GET['open_form'] ?? 0) === 1;
$editId = (int) ($_GET['edit_id'] ?? 0);

try {
    $warningStmt = $pdo->query('SELECT warning_days FROM recurrent_service_settings ORDER BY id ASC LIMIT 1');
    $warningDays = (int) ($warningStmt ? $warningStmt->fetchColumn() : 30);
    if ($warningDays <= 0) {
        $warningDays = 30;
    }

    $catStmt = $pdo->query('
        SELECT id, name, renewal_days, is_active, sort_order
        FROM recurrent_service_categories
        ORDER BY sort_order ASC, name ASC
    ');
    $categories = $catStmt ? $catStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $clientStmt = $pdo->query('
        SELECT id, name
        FROM clients
        ORDER BY name ASC
        LIMIT 1000
    ');
    $clients = $clientStmt ? $clientStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $sql = '
        SELECT s.id, s.client_id, s.category_id, s.service_name, s.purchased_at, s.expires_at, s.renewal_days, s.price_amount, s.status, s.notes,
               c.name AS client_name,
               cat.name AS category_name
        FROM recurrent_services s
        INNER JOIN clients c ON c.id = s.client_id
        INNER JOIN recurrent_service_categories cat ON cat.id = s.category_id
        WHERE 1 = 1
    ';
    $params = [];
    if ($filters['category_id'] > 0) {
        $sql .= ' AND s.category_id = :category_id';
        $params[':category_id'] = $filters['category_id'];
    }
    if ($filters['client_id'] > 0) {
        $sql .= ' AND s.client_id = :client_id';
        $params[':client_id'] = $filters['client_id'];
    }
    if ($filters['q'] !== '') {
        $sql .= ' AND (s.service_name LIKE :q OR c.name LIKE :q OR cat.name LIKE :q)';
        $params[':q'] = '%' . $filters['q'] . '%';
    }
    $sql .= ' ORDER BY s.expires_at ASC, s.id ASC LIMIT 600';
    $serviceStmt = $pdo->prepare($sql);
    $serviceStmt->execute($params);
    $services = $serviceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($editId > 0) {
        $editStmt = $pdo->prepare('
            SELECT id, client_id, category_id, service_name, purchased_at, expires_at, renewal_days, price_amount, status, notes
            FROM recurrent_services
            WHERE id = :id
            LIMIT 1
        ');
        $editStmt->execute([':id' => $editId]);
        $editService = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar el panel de servicios.';
    error_log('Error servicios panel: ' . $e->getMessage());
}

$kpiTotal = count($services);
$kpiDueSoon = 0;
$kpiExpired = 0;
$kpiCancelled = 0;
$filteredServices = [];
foreach ($services as $service) {
    $statusData = servicios_recurrentes_visual_status($service, $warningDays);
    $progress = servicios_recurrentes_progress_data((string) ($service['purchased_at'] ?? ''), (string) ($service['expires_at'] ?? ''));
    $service['days_left'] = $statusData['days_left'];
    $service['visual_status'] = $statusData;
    $service['progress'] = $progress;
    if ($statusData['code'] === 'cancelado') {
        $kpiCancelled++;
    } elseif ($statusData['code'] === 'vencido') {
        $kpiExpired++;
    } elseif ($statusData['code'] === 'por_vencer') {
        $kpiDueSoon++;
    }

    if ($filters['status'] !== 'all') {
        $matchesFilter = $statusData['code'] === $filters['status'];
        $daysLeft = $statusData['days_left'];
        if ($filters['status'] === 'vence_hoy') {
            $matchesFilter = $daysLeft === 0 && $statusData['code'] !== 'cancelado';
        } elseif ($filters['status'] === 'esta_semana') {
            $matchesFilter = $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 7 && $statusData['code'] !== 'cancelado';
        } elseif ($filters['status'] === 'este_mes') {
            $matchesFilter = $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 30 && $statusData['code'] !== 'cancelado';
        }
        if (!$matchesFilter) {
            continue;
        }
    }
    $filteredServices[] = $service;
}
$services = $filteredServices;

if ($services !== []) {
    try {
        $serviceIds = array_values(array_unique(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $services)));
        $serviceIds = array_values(array_filter($serviceIds, static fn (int $id): bool => $id > 0));
        if ($serviceIds !== []) {
            $historyPlaceholders = [];
            $historyParams = [];
            foreach ($serviceIds as $index => $serviceId) {
                $placeholder = ':history_service_' . $index;
                $historyPlaceholders[] = $placeholder;
                $historyParams[$placeholder] = $serviceId;
            }

            $historySql = '
                SELECT h.id, h.service_id, h.event_type, h.payload_json, h.changed_by, h.created_at,
                       s.service_name, c.name AS client_name, u.name AS actor_name, u.username AS actor_username
                FROM recurrent_service_history h
                INNER JOIN recurrent_services s ON s.id = h.service_id
                INNER JOIN clients c ON c.id = s.client_id
                LEFT JOIN users u ON u.id = h.changed_by
                WHERE h.service_id IN (' . implode(', ', $historyPlaceholders) . ')
                ORDER BY h.created_at DESC, h.id DESC
                LIMIT 120
            ';
            $historyStmt = $pdo->prepare($historySql);
            $historyStmt->execute($historyParams);
            $recentHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($recentHistory as $historyRow) {
                $historyServiceId = (int) ($historyRow['service_id'] ?? 0);
                if ($historyServiceId <= 0) {
                    continue;
                }
                $historyByService[$historyServiceId] ??= [];
                $historyByService[$historyServiceId][] = $historyRow;
            }
        }
    } catch (Throwable $e) {
        error_log('Error servicios history panel: ' . $e->getMessage());
        $historyByService = [];
        $recentHistory = [];
    }
}

$isFormVisible = $editService !== null || $openForm || (bool) $actionError;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Servicios';
    $moduleHeroDescription = 'Gestión operativa de Servicios.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div class="flex items-center gap-2 flex-wrap">
            <button
                hx-get="router.php?view=servicios_panel&open_form=1"
                hx-target="#main-content"
                class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] hover:brightness-110 transition-all"
            >+ Nuevo servicio</button>
            <button
                hx-get="router.php?view=servicios_admin"
                hx-target="#main-content"
                class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"
            >Ajustes módulo</button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Total servicios</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpiTotal; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Próximos a vencer (<?php echo (int) $warningDays; ?> días)</p>
            <p class="text-3xl font-display font-bold text-amber-700"><?php echo (int) $kpiDueSoon; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Vencidos</p>
            <p class="text-3xl font-display font-bold text-red-700"><?php echo (int) $kpiExpired; ?></p>
        </article>
        <article class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary mb-1">Cancelados</p>
            <p class="text-3xl font-display font-bold text-slate-600"><?php echo (int) $kpiCancelled; ?></p>
        </article>
    </div>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Filtro operativo</h3>
            <?php if ($filters['status'] !== 'all' || $filters['category_id'] > 0 || $filters['client_id'] > 0 || $filters['q'] !== '' || $editService || $openForm): ?>
                <button hx-get="router.php?view=servicios_panel" hx-target="#main-content" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all">Restablecer vista</button>
            <?php endif; ?>
        </div>
        <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input type="hidden" name="view" value="servicios_panel">
            <select name="status" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="all" <?php echo $filters['status'] === 'all' ? 'selected' : ''; ?>>Todos los estados</option>
                <option value="activo" <?php echo $filters['status'] === 'activo' ? 'selected' : ''; ?>>Activos</option>
                <option value="por_vencer" <?php echo $filters['status'] === 'por_vencer' ? 'selected' : ''; ?>>Por vencer</option>
                <option value="vence_hoy" <?php echo $filters['status'] === 'vence_hoy' ? 'selected' : ''; ?>>Vencen hoy</option>
                <option value="esta_semana" <?php echo $filters['status'] === 'esta_semana' ? 'selected' : ''; ?>>Esta semana</option>
                <option value="este_mes" <?php echo $filters['status'] === 'este_mes' ? 'selected' : ''; ?>>Este mes</option>
                <option value="vencido" <?php echo $filters['status'] === 'vencido' ? 'selected' : ''; ?>>Vencidos</option>
                <option value="cancelado" <?php echo $filters['status'] === 'cancelado' ? 'selected' : ''; ?>>Cancelados</option>
            </select>
            <select name="category_id" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Todas las categorías</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo (int) ($category['id'] ?? 0); ?>" <?php echo $filters['category_id'] === (int) ($category['id'] ?? 0) ? 'selected' : ''; ?>>
                        <?php echo s((string) ($category['name'] ?? 'Categoría')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="client_id" data-core-select class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <option value="0">Todos los clientes</option>
                <?php foreach ($clients as $client): ?>
                    <option value="<?php echo (int) ($client['id'] ?? 0); ?>" <?php echo $filters['client_id'] === (int) ($client['id'] ?? 0) ? 'selected' : ''; ?>>
                        <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="q" value="<?php echo s($filters['q']); ?>" placeholder="Buscar cliente, servicio o categoría" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
            <div class="md:col-span-4 flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all">Aplicar filtros</button>
            </div>
        </form>
    </section>

    <?php if ($isFormVisible): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary"><?php echo $editService ? 'Edición rápida del registro seleccionado' : 'Alta de servicios'; ?></p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo $editService ? 'Editar servicio' : 'Nuevo servicio'; ?></h3>
            </div>
            <button hx-get="router.php?view=servicios_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] hover:text-primary transition-all"><?php echo $editService ? 'Cerrar edición' : 'Ocultar formulario'; ?></button>
        </div>

            <form hx-post="router.php?view=servicios_panel&action=<?php echo $editService ? 'update_service' : 'create_service'; ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <?php if ($editService): ?>
                    <input type="hidden" name="service_id" value="<?php echo (int) ($editService['id'] ?? 0); ?>">
                <?php endif; ?>
                <select name="client_id" data-core-select required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="">Seleccionar cliente</option>
                    <?php foreach ($clients as $client): ?>
                        <option value="<?php echo (int) ($client['id'] ?? 0); ?>" <?php echo $editService && (int) ($editService['client_id'] ?? 0) === (int) ($client['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="category_id" data-core-select required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                    <option value="">Categoría</option>
                    <?php foreach ($categories as $category): ?>
                        <?php if ((int) ($category['is_active'] ?? 0) !== 1) { continue; } ?>
                        <option value="<?php echo (int) ($category['id'] ?? 0); ?>" data-renewal-days="<?php echo (int) ($category['renewal_days'] ?? 365); ?>" <?php echo $editService && (int) ($editService['category_id'] ?? 0) === (int) ($category['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s((string) ($category['name'] ?? 'Categoría')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="service_name" value="<?php echo s((string) ($editService['service_name'] ?? '')); ?>" required placeholder="Nombre del servicio" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="purchased_at" value="<?php echo s((string) ($editService['purchased_at'] ?? '')); ?>" required data-core-datepicker data-core-datepicker-placeholder="Fecha compra" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="expires_at" value="<?php echo s((string) ($editService['expires_at'] ?? '')); ?>" required data-core-datepicker data-core-datepicker-placeholder="Vencimiento" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="number" name="renewal_days" min="1" max="3650" value="<?php echo (int) ($editService['renewal_days'] ?? 365); ?>" required class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <input type="text" name="price_amount" value="<?php echo $editService && $editService['price_amount'] !== null ? s((string) $editService['price_amount']) : ''; ?>" placeholder="Precio (opcional)" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                <textarea name="notes" rows="2" placeholder="Notas (opcional)" class="md:col-span-2 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"><?php echo s((string) ($editService['notes'] ?? '')); ?></textarea>
                <div class="md:col-span-3 flex justify-end gap-2">
                    <button type="button" hx-get="router.php?view=servicios_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary font-display font-bold text-sm uppercase tracking-tight"><?php echo $editService ? 'Cancelar edición' : 'Ocultar'; ?></button>
                    <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight"><?php echo $editService ? 'Actualizar servicio' : 'Guardar servicio'; ?></button>
                </div>
            </form>
    </section>
    <?php endif; ?>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <div class="px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <p class="label-mono text-[10px] text-secondary">Listado global de servicios asociados a clientes · <?php echo count($services); ?> visibles</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1160px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-6 py-4 label-mono text-secondary">Cliente</th>
                        <th class="px-6 py-4 label-mono text-secondary">Servicio</th>
                        <th class="px-6 py-4 label-mono text-secondary">Categoría</th>
                        <th class="px-6 py-4 label-mono text-secondary">Compra</th>
                        <th class="px-6 py-4 label-mono text-secondary">Vence</th>
                        <th class="px-6 py-4 label-mono text-secondary">Progreso</th>
                        <th class="px-6 py-4 label-mono text-secondary">Precio</th>
                        <th class="px-6 py-4 label-mono text-secondary">Estado</th>
                        <th class="px-6 py-4 label-mono text-secondary text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($services)): ?>
                        <tr><td colspan="9" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay servicios que coincidan con el filtro actual.</td></tr>
                    <?php else: ?>
                        <?php foreach ($services as $service): ?>
                            <tr>
                                <td class="px-6 py-4 text-sm text-primary"><?php echo s((string) ($service['client_name'] ?? 'Cliente')); ?></td>
                                <td class="px-6 py-4 text-sm text-primary">
                                    <div class="space-y-1">
                                        <p><?php echo s((string) ($service['service_name'] ?? 'Servicio')); ?></p>
                                        <?php $lastHistory = $historyByService[(int) ($service['id'] ?? 0)][0] ?? null; ?>
                                        <?php if (is_array($lastHistory)): ?>
                                            <?php $lastHistoryMeta = servicios_recurrentes_history_meta($lastHistory); ?>
                                            <p class="label-mono text-[9px] text-secondary">
                                                Último movimiento: <?php echo s((string) ($lastHistoryMeta['title'] ?? 'Movimiento')); ?>
                                                · <?php echo s((string) ($lastHistory['created_at'] ?? '')); ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s((string) ($service['category_name'] ?? 'Categoría')); ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s((string) ($service['purchased_at'] ?? '')); ?></td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary"><?php echo s((string) ($service['expires_at'] ?? '')); ?></td>
                                <td class="px-6 py-4 min-w-[220px]">
                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="label-mono text-[9px] text-secondary">Ciclo</span>
                                            <span class="label-mono text-[9px] text-secondary"><?php echo s((string) (($service['progress']['caption'] ?? '0%'))); ?></span>
                                        </div>
                                        <div class="relative h-2.5 rounded-full <?php echo s((string) (($service['progress']['track'] ?? 'bg-slate-100'))); ?> overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) (($service['progress']['percent'] ?? 0)); ?>">
                                            <div class="h-full rounded-full <?php echo s((string) (($service['progress']['tone'] ?? 'bg-slate-400'))); ?> transition-all duration-500" style="width: <?php echo (int) (($service['progress']['display_percent'] ?? 0)); ?>%;"></div>
                                            <?php if ((int) (($service['progress']['display_percent'] ?? 0)) > 0): ?>
                                                <span class="absolute top-1/2 -translate-y-1/2 h-3.5 w-3.5 rounded-full border-2 border-white shadow-xs <?php echo s((string) (($service['progress']['dot'] ?? 'bg-slate-400'))); ?>" style="left: calc(<?php echo (int) (($service['progress']['display_percent'] ?? 0)); ?>% - 0.4375rem);"></span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string) (($service['progress']['label'] ?? ''))); ?></p>
                                    </div>
                                </td>
                                <td class="px-6 py-4 label-mono text-[10px] text-secondary">
                                    <?php echo $service['price_amount'] !== null && $service['price_amount'] !== '' ? s(number_format((float) $service['price_amount'], 2, ',', '.') . ' €') : '—'; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s((string) (($service['visual_status']['class'] ?? ''))); ?>">
                                        <?php echo s((string) (($service['visual_status']['text'] ?? ''))); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-2 flex-wrap">
                                        <button hx-get="router.php?view=servicios_panel&edit_id=<?php echo (int) ($service['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary">Editar</button>
                                        <?php if ((string) (($service['visual_status']['code'] ?? '')) !== 'cancelado'): ?>
                                            <form hx-post="router.php?view=servicios_panel&action=renew_service" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                                <input type="hidden" name="service_id" value="<?php echo (int) ($service['id'] ?? 0); ?>">
                                                <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-secondary/20 text-secondary hover:text-primary">Renovar</button>
                                            </form>
                                            <form hx-post="router.php?view=servicios_panel&action=toggle_service_status" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                                <input type="hidden" name="service_id" value="<?php echo (int) ($service['id'] ?? 0); ?>">
                                                <input type="hidden" name="target_status" value="cancelado">
                                                <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-red-500/30 text-red-700">Cancelar</button>
                                            </form>
                                        <?php else: ?>
                                            <form hx-post="router.php?view=servicios_panel&action=toggle_service_status" hx-target="#main-content" hx-swap="innerHTML" class="inline">
                                                <input type="hidden" name="service_id" value="<?php echo (int) ($service['id'] ?? 0); ?>">
                                                <input type="hidden" name="target_status" value="activo">
                                                <button type="submit" class="px-3 py-1 rounded-xs label-mono text-[9px] border border-emerald-500/30 text-emerald-700">Reactivar</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Trazabilidad operativa del módulo</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Últimos movimientos</h3>
            </div>
        </div>
        <?php if ($recentHistory === []): ?>
            <p class="label-mono text-[10px] text-secondary">Todavía no hay historial registrado para los servicios visibles.</p>
        <?php else: ?>
            <div class="space-y-3">
                <?php foreach (array_slice($recentHistory, 0, 12) as $historyRow): ?>
                    <?php $historyMeta = servicios_recurrentes_history_meta($historyRow); ?>
                    <?php $actorName = trim((string) (($historyRow['actor_name'] ?? '') !== '' ? $historyRow['actor_name'] : ($historyRow['actor_username'] ?? ''))); ?>
                    <?php if ($actorName === '' && (int) ($historyRow['changed_by'] ?? 0) > 0) { $actorName = 'Usuario #' . (int) $historyRow['changed_by']; } ?>
                    <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 space-y-2">
                        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s((string) ($historyMeta['class'] ?? '')); ?>">
                                        <?php echo s((string) ($historyMeta['title'] ?? 'Movimiento')); ?>
                                    </span>
                                    <p class="text-sm font-semibold text-primary"><?php echo s((string) ($historyRow['service_name'] ?? 'Servicio')); ?></p>
                                </div>
                                <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($historyRow['client_name'] ?? 'Cliente')); ?></p>
                                <?php if (trim((string) ($historyMeta['detail'] ?? '')) !== ''): ?>
                                    <p class="text-xs text-secondary mt-2"><?php echo s((string) $historyMeta['detail']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="text-left md:text-right">
                                <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($historyRow['created_at'] ?? '')); ?></p>
                                <?php if ($actorName !== ''): ?>
                                    <p class="label-mono text-[10px] text-secondary">Por <?php echo s($actorName); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
