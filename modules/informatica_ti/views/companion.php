<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$actionOk = isset($module_action_result) && is_array($module_action_result)
    ? (bool) ($module_action_result['ok'] ?? false) : null;
$actionError = isset($module_action_result) && is_array($module_action_result)
    ? (string) ($module_action_result['error'] ?? '') : '';
$assetId = (int) ($_GET['asset_id'] ?? 0);
if (isset($module_action_result['selected_asset_id'])) {
    $assetId = (int) $module_action_result['selected_asset_id'];
}
$fromDate = trim((string) ($_GET['from'] ?? ''));
$toDate = trim((string) ($_GET['to'] ?? ''));
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($fromDate !== '' && !preg_match($datePattern, $fromDate)) {
    $fromDate = '';
}
if ($toDate !== '' && !preg_match($datePattern, $toDate)) {
    $toDate = '';
}
$historyLimit = max(20, min(200, (int) ($_GET['history_limit'] ?? 40)));
$alertStatus = strtolower(trim((string) ($_GET['alert_status'] ?? 'all')));
if (!in_array($alertStatus, ['all', 'open', 'resolved'], true)) {
    $alertStatus = 'all';
}
$exportQuery = http_build_query([
    'view' => 'it_companion',
    'action' => 'export_companion_history',
    'asset_id' => $assetId,
    'from' => $fromDate,
    'to' => $toDate,
    'alert_status' => $alertStatus,
]);

$asset = null;
$clients = [];
$device = null;
$inventory = null;
$snapshots = [];
$events = [];
$alerts = [];
$error = '';

if ($assetId <= 0) {
    $error = 'Selecciona un activo técnico para ver su companion.';
} else {
    try {
        it_inventory_ensure_schema($pdo);
        it_inventory_ensure_asset_columns($pdo);
        $clientListStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200');
        $clients = $clientListStmt ? ($clientListStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $assignableUsers = it_inventory_fetch_assignable_users($pdo);
        $suppliersForSelect = it_inventory_fetch_suppliers($pdo);
        $assetStmt = $pdo->prepare(
            'SELECT a.id, a.client_id, a.asset_name, a.asset_type, a.brand_model, a.serial_number,
                    a.location_text, a.system_version, a.notes, a.status AS asset_status, c.name AS client_name,
                    a.manufacturer, a.model, a.asset_tag, a.ip_address, a.mac_address AS asset_mac_address,
                    a.purchase_date, a.purchase_cost, a.warranty_expires_at, a.assigned_user_id, a.supplier_id,
                    d.id AS device_id, d.hostname, d.device_name, d.os_name,
                    d.os_version, d.architecture, d.cpu_model, d.cpu_cores, d.ram_total_gb,
                    d.serial_number AS device_serial_number, d.mac_address, d.agent_version,
                    d.status AS device_status, d.last_seen_at, d.last_inventory_at, d.last_ip,
                    d.enrolled_at, d.revoked_at, d.rotated_at
             FROM mod_it_assets a
             INNER JOIN clients c ON c.id = a.client_id
             LEFT JOIN mod_it_companion_devices d ON d.asset_id = a.id
             WHERE a.id = :asset_id
             LIMIT 1'
        );
        $assetStmt->execute([':asset_id' => $assetId]);
        $asset = $assetStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!is_array($asset)) {
            $error = 'Activo no encontrado.';
        } elseif (!empty($asset['device_id'])) {
            $device = $asset;
            $inventoryStmt = $pdo->prepare(
                'SELECT services_json, software_json, startup_json, services_count, software_count,
                        startup_count, payload_hash, collected_at, updated_at
                 FROM mod_it_companion_inventory WHERE device_id = :device_id LIMIT 1'
            );
            $inventoryStmt->execute([':device_id' => (int) $asset['device_id']]);
            $inventory = $inventoryStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $historyWhere = ' WHERE device_id = :device_id';
            $historyParams = [':device_id' => (int) $asset['device_id']];
            if ($fromDate !== '') {
                $historyWhere .= ' AND collected_at >= :from_at';
                $historyParams[':from_at'] = $fromDate . ' 00:00:00';
            }
            if ($toDate !== '') {
                $historyWhere .= ' AND collected_at <= :to_at';
                $historyParams[':to_at'] = $toDate . ' 23:59:59';
            }

            $snapshotStmt = $pdo->prepare(
                'SELECT id, cpu_percent, memory_percent, memory_used_gb, uptime_seconds,
                        disks_json, processes_json, network_json, battery_json,
                        connections_count, local_ip, collected_at
                 FROM mod_it_companion_snapshots'
                . $historyWhere . ' ORDER BY collected_at DESC, id DESC LIMIT ' . $historyLimit
            );
            $snapshotStmt->execute($historyParams);
            $snapshots = $snapshotStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $eventStmt = $pdo->prepare(
                'SELECT event_type, severity, event_json, occurred_at
                 FROM mod_it_companion_events'
                . str_replace('collected_at', 'occurred_at', $historyWhere)
                . ' ORDER BY occurred_at DESC, id DESC LIMIT ' . $historyLimit
            );
            $eventStmt->execute($historyParams);
            $events = $eventStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $alertWhere = ' WHERE device_id = :device_id';
            $alertParams = [':device_id' => (int) $asset['device_id'], ':open' => 'open'];
            if ($alertStatus !== 'all') {
                $alertWhere .= ' AND status = :alert_status';
                $alertParams[':alert_status'] = $alertStatus;
            }
            $alertStmt = $pdo->prepare(
                'SELECT id, alert_key, incident_id, task_id, severity, status, title, details_json,
                        first_seen_at, last_seen_at, resolved_at
                 FROM mod_it_companion_alerts'
                . $alertWhere
                . ' ORDER BY CASE WHEN status = :open THEN 0 ELSE 1 END,
                    last_seen_at DESC, id DESC LIMIT 80'
            );
            $alertStmt->execute($alertParams);
            $alerts = $alertStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        $error = 'No se pudo cargar el detalle del companion.';
        error_log('Error it companion view: ' . $e->getMessage());
    }
}

$decodeList = static function (?string $value): array {
    if ($value === null || $value === '') {
        return [];
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
};
$inventoryServices = $decodeList($inventory['services_json'] ?? null);
$inventorySoftware = $decodeList($inventory['software_json'] ?? null);
$inventoryStartup = $decodeList($inventory['startup_json'] ?? null);
$latestSnapshot = $snapshots[0] ?? null;
$snapshotDisks = $decodeList($latestSnapshot['disks_json'] ?? null);
$snapshotProcesses = $decodeList($latestSnapshot['processes_json'] ?? null);
$snapshotNetwork = $decodeList($latestSnapshot['network_json'] ?? null);
$snapshotBattery = $decodeList($latestSnapshot['battery_json'] ?? null);
?>
<section class="space-y-4">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">IT Companion</p>
            <h1 class="text-2xl font-display font-bold text-primary"><?php echo s((string) ($asset['asset_name'] ?? 'Detalle de activo')); ?></h1>
            <?php if ($asset): ?><p class="text-sm text-secondary"><?php echo s((string) ($asset['client_name'] ?? '')); ?> · Activo #<?php echo (int) $asset['id']; ?></p><?php endif; ?>
        </div>
        <a href="router.php?view=it_mantenimiento<?php echo !empty($asset['client_id']) ? '&client_id=' . (int) $asset['client_id'] : ''; ?>" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Volver a mantenimiento</a>
    </header>

    <?php if ($actionOk === true): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string) ($module_action_result['message'] ?? 'Operación completada.')); ?></div><?php endif; ?>
    <?php if ($actionOk === false && $actionError !== ''): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s($error); ?></div><?php endif; ?>

    <?php if ($asset && $error === ''): ?>
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><p class="label-mono text-[10px] text-secondary">Estado companion</p><p class="text-xl font-display font-bold <?php echo ($device['device_status'] ?? '') === 'active' ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo s((string) ($device['device_status'] ?? 'No enrolado')); ?></p></div>
                <div class="flex flex-wrap gap-2">
                    <?php if (($device['device_status'] ?? '') === 'active'): ?>
                        <form method="post" action="router.php?view=it_companion&action=revoke_companion"><input type="hidden" name="client_id" value="<?php echo (int) $asset['client_id']; ?>"><input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>"><button type="submit" class="px-3 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px]" onclick="return confirm('¿Revocar el token de este companion?');">Revocar token</button></form>
                    <?php endif; ?>
                    <?php if (($device['device_status'] ?? '') !== ''): ?><form method="post" action="router.php?view=it_companion&action=rotate_companion_pairing"><input type="hidden" name="client_id" value="<?php echo (int) $asset['client_id']; ?>"><input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>"><button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Rotar y descargar pairing</button></form><?php endif; ?>
                    <?php if (($device['device_status'] ?? '') !== ''): ?><form method="post" action="router.php?view=it_companion&action=sync_asset_from_companion"><input type="hidden" name="client_id" value="<?php echo (int) $asset['client_id']; ?>"><input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>"><button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 text-primary label-mono text-[10px]">Sincronizar ficha técnica</button></form><?php endif; ?>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                <div><p class="label-mono text-[10px] text-secondary">Equipo</p><p class="text-primary"><?php echo s((string) (($device['device_name'] ?? '') ?: ($device['hostname'] ?? '') ?: '-')); ?></p><p class="text-xs text-secondary"><?php echo s((string) ($device['os_name'] ?? '')); ?> <?php echo s((string) ($device['os_version'] ?? '')); ?></p></div>
                <div><p class="label-mono text-[10px] text-secondary">Hardware</p><p class="text-primary"><?php echo s((string) ($device['cpu_model'] ?? '-')); ?></p><p class="text-xs text-secondary"><?php echo (int) ($device['cpu_cores'] ?? 0); ?> cores · <?php echo s((string) ($device['ram_total_gb'] ?? '-')); ?> GB RAM</p></div>
                <div><p class="label-mono text-[10px] text-secondary">Conexión</p><p class="text-primary">IP <?php echo s((string) ($device['last_ip'] ?? '-')); ?></p><p class="text-xs text-secondary">Último heartbeat: <?php echo s((string) ($device['last_seen_at'] ?? '-')); ?></p></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs text-secondary border-t border-secondary/10 pt-3"><p>Agente: <?php echo s((string) ($device['agent_version'] ?? '-')); ?></p><p>MAC: <?php echo s((string) ($device['mac_address'] ?? '-')); ?></p><p>Inventario: <?php echo s((string) ($device['last_inventory_at'] ?? '-')); ?></p><p>Enrolado: <?php echo s((string) ($device['enrolled_at'] ?? '-')); ?></p></div>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-3">
            <div><p class="label-mono text-[10px] text-secondary">Ficha funcional del activo</p><p class="text-xs text-secondary">La edición manual prevalece sobre los datos del agente. La reasignación de cliente se bloquea mientras exista un companion asociado.</p></div>
            <form method="post" action="router.php?view=it_companion&action=update_asset" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                <input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>">
                <label class="xl:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Cliente *</span>
                    <select name="client_id" required data-core-select class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>" <?php echo (int) $client['id'] === (int) $asset['client_id'] ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Tipo *</span>
                    <select name="asset_type" required data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php $currentAssetType = strtolower(trim((string) ($asset['asset_type'] ?? ''))); $assetTypeCatalog = it_inventory_asset_type_catalog(); if ($currentAssetType !== '' && !isset($assetTypeCatalog[$currentAssetType])) { $assetTypeCatalog[$currentAssetType] = it_inventory_asset_type_label($currentAssetType); } ?>
                        <?php foreach ($assetTypeCatalog as $typeKey => $typeLabel): ?><option value="<?php echo s($typeKey); ?>" <?php echo $currentAssetType === $typeKey ? 'selected' : ''; ?>><?php echo s($typeLabel); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Nombre *</span>
                    <input name="asset_name" required maxlength="180" value="<?php echo s((string) ($asset['asset_name'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Fabricante</span>
                    <input name="manufacturer" maxlength="120" value="<?php echo s((string) ($asset['manufacturer'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Modelo</span>
                    <input name="model" maxlength="120" value="<?php echo s((string) ($asset['model'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Etiqueta de inventario</span>
                    <input name="asset_tag" maxlength="80" value="<?php echo s((string) ($asset['asset_tag'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Número de serie</span>
                    <input name="serial_number" maxlength="180" value="<?php echo s((string) ($asset['serial_number'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Dirección IP</span>
                    <input name="ip_address" maxlength="80" value="<?php echo s((string) ($asset['ip_address'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Dirección MAC</span>
                    <input name="mac_address" maxlength="80" value="<?php echo s((string) ($asset['asset_mac_address'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Ubicación</span>
                    <input name="location_text" maxlength="200" value="<?php echo s((string) ($asset['location_text'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">SO / firmware</span>
                    <input name="system_version" maxlength="120" value="<?php echo s((string) ($asset['system_version'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assignableUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>" <?php echo (int) ($asset['assigned_user_id'] ?? 0) === (int) $u['id'] ? 'selected' : ''; ?>><?php echo s((string) $u['name']); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Proveedor de compra</span>
                    <select name="supplier_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($suppliersForSelect as $sup): ?><option value="<?php echo (int) $sup['id']; ?>" <?php echo (int) ($asset['supplier_id'] ?? 0) === (int) $sup['id'] ? 'selected' : ''; ?>><?php echo s((string) $sup['name']); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Fecha de compra</span>
                    <input type="text" name="purchase_date" value="<?php echo s((string) ($asset['purchase_date'] ?? '')); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Coste de compra (€)</span>
                    <input type="number" name="purchase_cost" step="0.01" min="0" value="<?php echo s((string) ($asset['purchase_cost'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Fin de garantía</span>
                    <input type="text" name="warranty_expires_at" value="<?php echo s((string) ($asset['warranty_expires_at'] ?? '')); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                    <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach (it_inventory_asset_status_catalog() as $statusKey => $statusLabel): ?><option value="<?php echo s($statusKey); ?>" <?php echo ($asset['asset_status'] ?? '') === $statusKey ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-2 xl:col-span-4">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($asset['notes'] ?? '')); ?></textarea>
                </label>
                <div class="md:col-span-2 xl:col-span-4 flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar ficha</button>
                </div>
            </form>
        </section>

        <section class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <?php foreach ([['Servicios', $inventoryServices], ['Software', $inventorySoftware], ['Inicio', $inventoryStartup]] as $inventoryBlock): ?>
                <article class="bg-surface border border-secondary/10 rounded-lg overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10 flex justify-between"><p class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($inventoryBlock[0]); ?></p><span class="label-mono text-[10px] text-secondary"><?php echo count($inventoryBlock[1]); ?></span></div><div class="max-h-72 overflow-auto divide-y divide-secondary/10"><?php if ($inventoryBlock[1] === []): ?><p class="p-4 text-xs text-secondary">Sin datos.</p><?php else: foreach (array_slice($inventoryBlock[1], 0, 100) as $item): ?><div class="px-4 py-2 text-xs"><p class="text-primary"><?php echo s((string) ($item['display_name'] ?? $item['name'] ?? $item['title'] ?? 'Elemento')); ?></p><p class="text-secondary"><?php echo s((string) ($item['version'] ?? $item['status'] ?? $item['command'] ?? '')); ?></p></div><?php endforeach; endif; ?></div></article>
            <?php endforeach; ?>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg p-4">
            <form method="get" action="router.php" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="view" value="it_companion">
                <input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>">
                <label class="text-xs text-secondary">Desde<input type="date" name="from" value="<?php echo s($fromDate); ?>" class="block mt-1 px-2 py-1 rounded border border-secondary/20 bg-transparent text-primary"></label>
                <label class="text-xs text-secondary">Hasta<input type="date" name="to" value="<?php echo s($toDate); ?>" class="block mt-1 px-2 py-1 rounded border border-secondary/20 bg-transparent text-primary"></label>
                <label class="text-xs text-secondary">Alertas<select name="alert_status" class="block mt-1 px-2 py-1 rounded border border-secondary/20 bg-transparent text-primary"><option value="all" <?php echo $alertStatus === 'all' ? 'selected' : ''; ?>>Todas</option><option value="open" <?php echo $alertStatus === 'open' ? 'selected' : ''; ?>>Abiertas</option><option value="resolved" <?php echo $alertStatus === 'resolved' ? 'selected' : ''; ?>>Resueltas</option></select></label>
                <label class="text-xs text-secondary">Registros<select name="history_limit" class="block mt-1 px-2 py-1 rounded border border-secondary/20 bg-transparent text-primary"><option value="20" <?php echo $historyLimit === 20 ? 'selected' : ''; ?>>20</option><option value="40" <?php echo $historyLimit === 40 ? 'selected' : ''; ?>>40</option><option value="80" <?php echo $historyLimit === 80 ? 'selected' : ''; ?>>80</option><option value="200" <?php echo $historyLimit === 200 ? 'selected' : ''; ?>>200</option></select></label>
                <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[10px]">Aplicar filtros</button>
                <a href="router.php?<?php echo s($exportQuery); ?>" class="px-3 py-2 rounded-md border border-secondary/20 text-primary label-mono text-[10px]">Exportar CSV</a>
            </form>
        </section>

        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10 flex justify-between"><p class="font-display font-bold text-primary uppercase tracking-tight">Alertas</p><span class="label-mono text-[10px] text-secondary"><?php echo count(array_filter($alerts, static fn (array $alert): bool => ($alert['status'] ?? '') === 'open')); ?> abiertas</span></div><div class="divide-y divide-secondary/10"><?php if ($alerts === []): ?><p class="p-4 text-xs text-secondary">Sin alertas registradas.</p><?php else: foreach ($alerts as $alert): ?><div class="px-4 py-3 flex flex-wrap justify-between gap-3"><div><p class="text-sm text-primary"><span class="label-mono text-[9px] <?php echo ($alert['status'] ?? '') === 'open' ? 'text-amber-700' : 'text-secondary'; ?>"><?php echo s(strtoupper((string) $alert['status'])); ?></span> <?php echo s((string) $alert['title']); ?></p><p class="text-xs text-secondary"><?php echo s((string) ($alert['alert_key'] ?? '')); ?> · Desde <?php echo s((string) ($alert['first_seen_at'] ?? '')); ?></p></div><div class="text-right text-xs text-secondary"><p><?php echo s((string) ($alert['severity'] ?? 'warning')); ?></p><p>Última: <?php echo s((string) ($alert['last_seen_at'] ?? '')); ?></p><?php if ((int) ($alert['incident_id'] ?? 0) > 0): ?><p class="text-emerald-700">Incidencia #<?php echo (int) $alert['incident_id']; ?></p><?php endif; ?><?php if ((int) ($alert['task_id'] ?? 0) > 0): ?><p class="text-emerald-700">Tarea #<?php echo (int) $alert['task_id']; ?></p><?php endif; ?><?php if (($alert['status'] ?? '') === 'open'): ?><div class="flex flex-wrap justify-end gap-1 mt-1"><?php if ((int) ($alert['incident_id'] ?? 0) <= 0): ?><form method="post" action="router.php?view=it_companion&action=create_incident_from_companion_alert"><input type="hidden" name="client_id" value="<?php echo (int) $asset['client_id']; ?>"><input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>"><input type="hidden" name="alert_key" value="<?php echo s((string) ($alert['alert_key'] ?? '')); ?>"><button type="submit" class="px-2 py-1 rounded border border-tertiary/30 text-tertiary label-mono text-[9px]">Crear incidencia</button></form><?php endif; ?><?php if ((int) ($alert['task_id'] ?? 0) <= 0): ?><form method="post" action="router.php?view=it_companion&action=create_task_from_companion_alert"><input type="hidden" name="client_id" value="<?php echo (int) $asset['client_id']; ?>"><input type="hidden" name="asset_id" value="<?php echo (int) $asset['id']; ?>"><input type="hidden" name="alert_key" value="<?php echo s((string) ($alert['alert_key'] ?? '')); ?>"><button type="submit" class="px-2 py-1 rounded border border-secondary/30 text-primary label-mono text-[9px]">Crear tarea</button></form><?php endif; ?></div><?php endif; ?></div></div><?php endforeach; endif; ?></div></section>

        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Snapshots recientes</p></div><div class="overflow-x-auto"><table class="w-full min-w-[900px]"><thead><tr class="bg-neutral/30"><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">Fecha</th><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">CPU</th><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">RAM</th><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">Uptime</th><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">Conexiones</th><th class="px-4 py-2 text-left label-mono text-[10px] text-secondary">IP local</th></tr></thead><tbody class="divide-y divide-secondary/10"><?php if ($snapshots === []): ?><tr><td colspan="6" class="px-4 py-6 text-center text-xs text-secondary">Sin snapshots.</td></tr><?php else: foreach ($snapshots as $snapshot): ?><tr><td class="px-4 py-2 text-xs text-secondary"><?php echo s((string) $snapshot['collected_at']); ?></td><td class="px-4 py-2 text-xs text-primary"><?php echo s((string) $snapshot['cpu_percent']); ?>%</td><td class="px-4 py-2 text-xs text-primary"><?php echo s((string) $snapshot['memory_percent']); ?>%</td><td class="px-4 py-2 text-xs text-primary"><?php echo (int) ($snapshot['uptime_seconds'] ?? 0); ?> s</td><td class="px-4 py-2 text-xs text-primary"><?php echo (int) ($snapshot['connections_count'] ?? 0); ?></td><td class="px-4 py-2 text-xs text-secondary"><?php echo s((string) ($snapshot['local_ip'] ?? '-')); ?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>

        <section class="grid grid-cols-1 xl:grid-cols-4 gap-4"><article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="font-display font-bold text-primary uppercase tracking-tight mb-2">Discos último snapshot</p><?php if ($snapshotDisks === []): ?><p class="text-xs text-secondary">Sin datos.</p><?php else: foreach ($snapshotDisks as $disk): ?><div class="text-xs border-b border-secondary/10 py-2"><p class="text-primary"><?php echo s((string) ($disk['mount'] ?? $disk['device'] ?? '-')); ?></p><p class="text-secondary"><?php echo s((string) ($disk['used'] ?? '-')); ?> / <?php echo s((string) ($disk['total'] ?? '-')); ?></p></div><?php endforeach; endif; ?></article><article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="font-display font-bold text-primary uppercase tracking-tight mb-2">Procesos principales</p><?php if ($snapshotProcesses === []): ?><p class="text-xs text-secondary">Sin datos.</p><?php else: foreach (array_slice($snapshotProcesses, 0, 12) as $process): ?><div class="text-xs border-b border-secondary/10 py-2 flex justify-between gap-2"><span class="text-primary"><?php echo s((string) ($process['name'] ?? '-')); ?></span><span class="text-secondary"><?php echo s((string) ($process['cpu'] ?? $process['cpu_percent'] ?? '-')); ?>%</span></div><?php endforeach; endif; ?></article><article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="font-display font-bold text-primary uppercase tracking-tight mb-2">Red</p><pre class="text-[10px] text-secondary whitespace-pre-wrap break-words"><?php echo s($snapshotNetwork === [] ? 'Sin datos.' : (string) json_encode($snapshotNetwork, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></article><article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="font-display font-bold text-primary uppercase tracking-tight mb-2">Batería</p><pre class="text-[10px] text-secondary whitespace-pre-wrap break-words"><?php echo s($snapshotBattery === [] ? 'Sin datos.' : (string) json_encode($snapshotBattery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></article></section>

        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Eventos recientes</p></div><div class="divide-y divide-secondary/10"><?php if ($events === []): ?><p class="p-4 text-xs text-secondary">Sin eventos.</p><?php else: foreach ($events as $event): ?><div class="px-4 py-3 flex flex-wrap justify-between gap-2"><div><p class="text-sm text-primary"><?php echo s((string) $event['event_type']); ?> <span class="label-mono text-[9px] text-secondary"><?php echo s((string) $event['severity']); ?></span></p><p class="text-xs text-secondary"><?php echo s((string) $event['event_json']); ?></p></div><p class="text-xs text-secondary"><?php echo s((string) $event['occurred_at']); ?></p></div><?php endforeach; endif; ?></div></section>
    <?php endif; ?>
</section>
