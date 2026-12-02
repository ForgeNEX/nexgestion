<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}
$mantenimientoTab = strtolower(trim((string) ($_POST['tab'] ?? $_GET['tab'] ?? 'activos')));
if (!in_array($mantenimientoTab, ['activos', 'incidencias', 'planes', 'intervenciones'], true)) {
    $mantenimientoTab = 'activos';
}
$assetSearch = trim((string) ($_GET['asset_search'] ?? ''));
$selectedAssetType = strtolower(trim((string) ($_GET['asset_type'] ?? '')));
$selectedAssetStatus = strtolower(trim((string) ($_GET['asset_status'] ?? '')));
$selectedCompanionStatus = strtolower(trim((string) ($_GET['companion_status'] ?? '')));

$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$clients = [];
$assets = [];
$plans = [];
$logs = [];
$incidents = [];
$assetMediaCountMap = [];
$incidentMediaCountMap = [];
$assetsByClient = [];
$plansByClient = [];
$assetTypes = [];
$companionOfflineCutoff = (new DateTimeImmutable('-180 seconds'))->format('Y-m-d H:i:s');

try {
    it_maintenance_ensure_schema($pdo);
    it_inventory_ensure_schema($pdo);
    it_inventory_ensure_asset_columns($pdo);

    $cs = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200');
    $clients = $cs ? ($cs->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    $assignableUsers = it_inventory_fetch_assignable_users($pdo);
    $suppliersForSelect = it_inventory_fetch_suppliers($pdo);

    $typeStmt = $pdo->query("SELECT DISTINCT LOWER(TRIM(asset_type)) AS asset_type FROM mod_it_assets WHERE TRIM(asset_type) <> '' ORDER BY asset_type ASC LIMIT 120");
    foreach (($typeStmt ? $typeStmt->fetchAll(PDO::FETCH_COLUMN) : []) ?: [] as $type) {
        $type = trim((string) $type);
        if ($type !== '') {
            $assetTypes[] = $type;
        }
    }

    $assetFilters = ['1 = 1'];
    $params = [];
    if ($selectedClientId > 0) {
        $assetFilters[] = 'a.client_id = :client_id';
        $params[':client_id'] = $selectedClientId;
    }
    if ($selectedAssetType !== '') {
        $assetFilters[] = 'LOWER(TRIM(a.asset_type)) = :asset_type';
        $params[':asset_type'] = $selectedAssetType;
    }
    if ($selectedAssetStatus !== '' && in_array($selectedAssetStatus, ['activo', 'en_reparacion', 'baja'], true)) {
        $assetFilters[] = 'LOWER(TRIM(a.status)) = :asset_status';
        $params[':asset_status'] = $selectedAssetStatus;
    }
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $assetSearchExpression = $driver === 'sqlite'
        ? "LOWER(COALESCE(a.asset_name, '') || ' ' || COALESCE(a.brand_model, '') || ' ' || COALESCE(a.serial_number, '') || ' ' || COALESCE(d.hostname, '') || ' ' || COALESCE(d.device_name, '') || ' ' || COALESCE(d.os_name, ''))"
        : "LOWER(CONCAT_WS(' ', a.asset_name, a.brand_model, a.serial_number, d.hostname, d.device_name, d.os_name))";
    if ($assetSearch !== '') {
        $assetFilters[] = $assetSearchExpression . ' LIKE :asset_search';
        $params[':asset_search'] = '%' . strtolower($assetSearch) . '%';
    }
    if ($selectedCompanionStatus === 'not_enrolled') {
        $assetFilters[] = 'd.id IS NULL';
    } elseif ($selectedCompanionStatus === 'offline') {
        $assetFilters[] = "d.status = 'active' AND (d.last_seen_at IS NULL OR d.last_seen_at < :companion_cutoff)";
        $params[':companion_cutoff'] = $companionOfflineCutoff;
    } elseif ($selectedCompanionStatus === 'online') {
        $assetFilters[] = 'd.status = :companion_active AND d.last_seen_at IS NOT NULL AND d.last_seen_at >= :companion_cutoff';
        $params[':companion_active'] = 'active';
        $params[':companion_cutoff'] = $companionOfflineCutoff;
    } elseif (in_array($selectedCompanionStatus, ['active', 'revoked'], true)) {
        $assetFilters[] = 'd.status = :companion_status';
        $params[':companion_status'] = $selectedCompanionStatus;
    }
    $filterWhere = ' WHERE ' . implode(' AND ', $assetFilters);

    $aSql = '
        SELECT a.id, a.client_id, c.name AS client_name, a.asset_type, a.asset_name, a.brand_model, a.serial_number, a.location_text, a.status,
               a.manufacturer, a.model, a.asset_tag, a.ip_address, a.mac_address, a.warranty_expires_at,
               u.name AS assigned_user_name, sup.name AS supplier_name,
               d.id AS companion_device_id, d.status AS companion_status, d.last_seen_at AS companion_last_seen_at,
               d.last_inventory_at AS companion_last_inventory_at, d.hostname AS companion_hostname,
               d.device_name AS companion_device_name, d.os_name AS companion_os_name,
               d.os_version AS companion_os_version, d.agent_version AS companion_agent_version
        FROM mod_it_assets a
        INNER JOIN clients c ON c.id = a.client_id
        LEFT JOIN users u ON u.id = a.assigned_user_id
        LEFT JOIN mod_it_suppliers sup ON sup.id = a.supplier_id
        LEFT JOIN mod_it_companion_devices d ON d.asset_id = a.id
    ' . $filterWhere . ' ORDER BY a.id DESC LIMIT 500';
    $aStmt = $pdo->prepare($aSql);
    $aStmt->execute($params);
    $assets = $aStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $pFilter = '';
    $pParams = [];
    if ($selectedClientId > 0) {
        $pFilter = ' WHERE p.client_id = :client_id ';
        $pParams[':client_id'] = $selectedClientId;
    }
    $pSql = '
        SELECT p.id, p.client_id, c.name AS client_name, p.asset_id, a.asset_name, p.plan_title, p.frequency_unit, p.frequency_interval, p.next_run_at, p.status
        FROM mod_it_maintenance_plans p
        INNER JOIN clients c ON c.id = p.client_id
        LEFT JOIN mod_it_assets a ON a.id = p.asset_id
    ' . $pFilter . ' ORDER BY p.next_run_at ASC, p.id DESC LIMIT 300';
    $pStmt = $pdo->prepare($pSql);
    $pStmt->execute($pParams);
    $plans = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $lFilter = '';
    $lParams = [];
    if ($selectedClientId > 0) {
        $lFilter = ' WHERE l.client_id = :client_id ';
        $lParams[':client_id'] = $selectedClientId;
    }
    $lSql = '
        SELECT l.id, l.client_id, c.name AS client_name, a.asset_name, l.executed_at, l.spent_minutes, l.result_status, l.summary
        FROM mod_it_maintenance_logs l
        INNER JOIN clients c ON c.id = l.client_id
        LEFT JOIN mod_it_assets a ON a.id = l.asset_id
    ' . $lFilter . ' ORDER BY l.executed_at DESC, l.id DESC LIMIT 200';
    $lStmt = $pdo->prepare($lSql);
    $lStmt->execute($lParams);
    $logs = $lStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $iFilter = '';
    $iParams = [];
    if ($selectedClientId > 0) {
        $iFilter = ' WHERE i.client_id = :client_id ';
        $iParams[':client_id'] = $selectedClientId;
    }
    $iSql = '
        SELECT i.id, i.client_id, c.name AS client_name, a.asset_name, i.title, i.priority, i.status, i.sla_target_at, i.opened_at
        FROM mod_it_incidents i
        INNER JOIN clients c ON c.id = i.client_id
        LEFT JOIN mod_it_assets a ON a.id = i.asset_id
    ' . $iFilter . ' ORDER BY i.opened_at DESC, i.id DESC LIMIT 300';
    $iStmt = $pdo->prepare($iSql);
    $iStmt->execute($iParams);
    $incidents = $iStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($assets !== []) {
        $assetIds = [];
        foreach ($assets as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $assetIds[] = $id;
            }
        }
        if ($assetIds !== []) {
            $ph = implode(',', array_fill(0, count($assetIds), '?'));
            $mStmt = $pdo->prepare("SELECT entity_id, COUNT(*) AS total FROM core_media WHERE entity_type = 'it_asset' AND entity_id IN ($ph) GROUP BY entity_id");
            $mStmt->execute($assetIds);
            foreach (($mStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mRow) {
                $assetMediaCountMap[(int) ($mRow['entity_id'] ?? 0)] = (int) ($mRow['total'] ?? 0);
            }
        }
    }

    if ($incidents !== []) {
        $incidentIds = [];
        foreach ($incidents as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $incidentIds[] = $id;
            }
        }
        if ($incidentIds !== []) {
            $ph = implode(',', array_fill(0, count($incidentIds), '?'));
            $mStmt = $pdo->prepare("SELECT entity_id, COUNT(*) AS total FROM core_media WHERE entity_type = 'it_incident' AND entity_id IN ($ph) GROUP BY entity_id");
            $mStmt->execute($incidentIds);
            foreach (($mStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mRow) {
                $incidentMediaCountMap[(int) ($mRow['entity_id'] ?? 0)] = (int) ($mRow['total'] ?? 0);
            }
        }
    }

    foreach ($assets as $row) {
        $cid = (int) ($row['client_id'] ?? 0);
        if ($cid <= 0) {
            continue;
        }
        if (!isset($assetsByClient[$cid])) {
            $assetsByClient[$cid] = [];
        }
        $assetsByClient[$cid][] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => trim((string) ($row['asset_name'] ?? '')),
        ];
    }

    foreach ($plans as $row) {
        $cid = (int) ($row['client_id'] ?? 0);
        if ($cid <= 0) {
            continue;
        }
        if (!isset($plansByClient[$cid])) {
            $plansByClient[$cid] = [];
        }
        $plansByClient[$cid][] = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => trim((string) ($row['plan_title'] ?? '')),
        ];
    }
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar IT Mantenimiento.';
    error_log('Error it mantenimiento: ' . $e->getMessage());
}

$kpi = [
    'assets' => count($assets),
    'plans_due' => 0,
    'incidents_open' => 0,
    'logs_7d' => 0,
];
$weekAgo = (new DateTimeImmutable('today -7 day'))->format('Y-m-d');
foreach ($plans as $p) {
    $next = trim((string) ($p['next_run_at'] ?? ''));
    $st = strtolower(trim((string) ($p['status'] ?? '')));
    if ($st === 'activa' && $next !== '' && $next <= $today) {
        $kpi['plans_due']++;
    }
}
foreach ($incidents as $i) {
    $st = strtolower(trim((string) ($i['status'] ?? '')));
    if (in_array($st, ['abierta', 'en_progreso'], true)) {
        $kpi['incidents_open']++;
    }
}
foreach ($logs as $l) {
    $d = substr((string) ($l['executed_at'] ?? ''), 0, 10);
    if ($d !== '' && $d >= $weekAgo) {
        $kpi['logs_7d']++;
    }
}
$allAssetsForSelect = [];
foreach ($assets as $row) {
    $aid = (int) ($row['id'] ?? 0);
    if ($aid <= 0) {
        continue;
    }
    $allAssetsForSelect[] = [
        'id' => $aid,
        'name' => trim((string) ($row['asset_name'] ?? 'Activo')) !== '' ? trim((string) ($row['asset_name'] ?? 'Activo')) : ('Activo #' . $aid),
        'client' => trim((string) ($row['client_name'] ?? 'Cliente')),
        'client_id' => (int) ($row['client_id'] ?? 0),
    ];
}
$allPlansForSelect = [];
foreach ($plans as $row) {
    $pid = (int) ($row['id'] ?? 0);
    if ($pid <= 0) {
        continue;
    }
    $allPlansForSelect[] = [
        'id' => $pid,
        'name' => trim((string) ($row['plan_title'] ?? 'Plan')) !== '' ? trim((string) ($row['plan_title'] ?? 'Plan')) : ('Plan #' . $pid),
        'client' => trim((string) ($row['client_name'] ?? 'Cliente')),
        'client_id' => (int) ($row['client_id'] ?? 0),
    ];
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Mantenimiento';
    $moduleHeroDescription = 'Gestión operativa de IT Mantenimiento.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4" x-data="{ mantTab: '<?php echo s($mantenimientoTab); ?>' }">
    <header>
        <p class="label-mono text-[10px] text-secondary">Area TI</p>
        <p class="text-sm text-secondary mt-1">Inventario técnico, planes preventivos, intervenciones e incidencias por cliente.</p>
    </header>

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p></div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        <article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="label-mono text-[10px] text-secondary">Activos registrados</p><p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpi['assets']; ?></p></article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="label-mono text-[10px] text-secondary">Planes vencidos</p><p class="text-3xl font-display font-bold text-amber-700"><?php echo (int) $kpi['plans_due']; ?></p></article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="label-mono text-[10px] text-secondary">Incidencias abiertas</p><p class="text-3xl font-display font-bold text-red-700"><?php echo (int) $kpi['incidents_open']; ?></p></article>
        <article class="bg-surface border border-secondary/10 rounded-lg p-4"><p class="label-mono text-[10px] text-secondary">Intervenciones (7 días)</p><p class="text-3xl font-display font-bold text-primary"><?php echo (int) $kpi['logs_7d']; ?></p></article>
    </div>

    <section class="bg-surface border border-secondary/10 rounded-lg p-4 space-y-3">
        <p class="label-mono text-[10px] text-secondary">Este filtro de cliente se aplica a las cuatro pestañas de abajo.</p>
        <form hx-get="router.php?view=it_mantenimiento" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" :value="mantTab">
            <label><span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span><select name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 min-w-[240px]"><option value="0">Todos</option><?php foreach ($clients as $c): $cid=(int)($c['id']??0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string)($c['name']??'Cliente')); ?></option><?php endforeach; ?></select></label>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Aplicar</button>
        </form>
        <?php if ($selectedClientId > 0): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2 flex items-center justify-between gap-2">
                <p class="label-mono text-[10px] text-secondary">Contexto activo: cliente #<?php echo (int) $selectedClientId; ?></p>
                <button
                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $selectedClientId; ?>&tab=it_services"
                    hx-target="#main-content"
                    class="px-3 py-1 rounded-xs border border-secondary/20 text-primary label-mono text-[9px] hover:text-tertiary hover:border-tertiary/30 transition-all"
                >Abrir Espacio TI del cliente</button>
            </div>
        <?php endif; ?>
    </section>

    <div class="flex flex-wrap gap-6 border-b border-secondary/10 overflow-x-auto">
        <button type="button" @click="mantTab = 'activos'" role="tab" :aria-selected="mantTab === 'activos'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Activos <span class="label-mono text-[9px] text-secondary">(<?php echo count($assets); ?>)</span></button>
        <button type="button" @click="mantTab = 'incidencias'" role="tab" :aria-selected="mantTab === 'incidencias'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Incidencias <span class="label-mono text-[9px] text-secondary">(<?php echo count($incidents); ?>)</span></button>
        <button type="button" @click="mantTab = 'planes'" role="tab" :aria-selected="mantTab === 'planes'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Planes <span class="label-mono text-[9px] text-secondary">(<?php echo count($plans); ?>)</span></button>
        <button type="button" @click="mantTab = 'intervenciones'" role="tab" :aria-selected="mantTab === 'intervenciones'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase tracking-tight transition-all whitespace-nowrap">Intervenciones <span class="label-mono text-[9px] text-secondary">(<?php echo count($logs); ?>)</span></button>
    </div>

    <section x-show="mantTab === 'activos'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
            <form hx-get="router.php?view=it_mantenimiento" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" :value="mantTab">
            <?php if ($selectedClientId > 0): ?><input type="hidden" name="client_id" value="<?php echo (int) $selectedClientId; ?>"><?php endif; ?>
            <label><span class="label-mono text-[10px] text-secondary block mb-1">Buscar equipo</span><input type="search" name="asset_search" value="<?php echo s($assetSearch); ?>" placeholder="nombre, hostname, serie..." class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 min-w-[220px]"></label>
            <label><span class="label-mono text-[10px] text-secondary block mb-1">Tipo</span><select name="asset_type" data-core-select data-core-select-search="false" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><?php foreach ($assetTypes as $type): ?><option value="<?php echo s($type); ?>" <?php echo $selectedAssetType === $type ? 'selected' : ''; ?>><?php echo s(it_inventory_asset_type_label($type)); ?></option><?php endforeach; ?></select></label>
            <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado activo</span><select name="asset_status" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><option value="activo" <?php echo $selectedAssetStatus === 'activo' ? 'selected' : ''; ?>>Activo</option><option value="en_reparacion" <?php echo $selectedAssetStatus === 'en_reparacion' ? 'selected' : ''; ?>>En reparación</option><option value="baja" <?php echo $selectedAssetStatus === 'baja' ? 'selected' : ''; ?>>Baja</option></select></label>
            <label><span class="label-mono text-[10px] text-secondary block mb-1">Companion</span><select name="companion_status" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><option value="online" <?php echo $selectedCompanionStatus === 'online' ? 'selected' : ''; ?>>Online</option><option value="offline" <?php echo $selectedCompanionStatus === 'offline' ? 'selected' : ''; ?>>Offline</option><option value="not_enrolled" <?php echo $selectedCompanionStatus === 'not_enrolled' ? 'selected' : ''; ?>>Sin enrolar</option><option value="revoked" <?php echo $selectedCompanionStatus === 'revoked' ? 'selected' : ''; ?>>Revocado</option></select></label>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Aplicar filtros</button>
        </form>
            <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="<?php echo ui_button_classes('primary', 'md'); ?> w-full cursor-pointer list-none">Nuevo activo</summary>
                <form hx-post="router.php?view=it_mantenimiento&action=create_asset" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3">
<input type="hidden" name="tab" :value="mantTab">
                    <label class="md:col-span-2">
                        <span class="<?php echo ui_field_label_classes(); ?>">Cliente *</span>
                        <select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="">Seleccionar cliente</option>
                            <?php foreach ($clients as $c): $cid=(int)($c['id']??0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string)($c['name']??'Cliente')); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Tipo *</span>
                        <select name="asset_type" required data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (it_inventory_asset_type_catalog() as $typeKey => $typeLabel): ?><option value="<?php echo s($typeKey); ?>" <?php echo $typeKey === 'ordenador' ? 'selected' : ''; ?>><?php echo s($typeLabel); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Nombre del activo *</span>
                        <input type="text" name="asset_name" required maxlength="180" placeholder="Ej. PC-Recepción" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Fabricante</span>
                        <input type="text" name="manufacturer" maxlength="120" placeholder="Ej. Dell" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Modelo</span>
                        <input type="text" name="model" maxlength="120" placeholder="Ej. OptiPlex 7010" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Etiqueta de inventario</span>
                        <input type="text" name="asset_tag" maxlength="80" placeholder="Ej. AST-0001" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Número de serie</span>
                        <input type="text" name="serial_number" maxlength="180" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Dirección IP</span>
                        <input type="text" name="ip_address" maxlength="80" placeholder="192.168.1.50" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Dirección MAC</span>
                        <input type="text" name="mac_address" maxlength="80" placeholder="AA:BB:CC:DD:EE:FF" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Ubicación</span>
                        <input type="text" name="location_text" maxlength="200" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">SO / firmware</span>
                        <input type="text" name="system_version" maxlength="120" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                        <select name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="0">Sin asignar</option>
                            <?php foreach ($assignableUsers as $u): ?><option value="<?php echo (int) $u['id']; ?>"><?php echo s((string) $u['name']); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Proveedor de compra</span>
                        <select name="supplier_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="0">Sin asignar</option>
                            <?php foreach ($suppliersForSelect as $sup): ?><option value="<?php echo (int) $sup['id']; ?>"><?php echo s((string) $sup['name']); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Fecha de compra</span>
                        <input type="text" name="purchase_date" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Sin registrar" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Coste de compra (€)</span>
                        <input type="number" name="purchase_cost" step="0.01" min="0" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Fin de garantía</span>
                        <input type="text" name="warranty_expires_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Sin registrar" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (it_inventory_asset_status_catalog() as $statusKey => $statusLabel): ?><option value="<?php echo s($statusKey); ?>"><?php echo s($statusLabel); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="md:col-span-2">
                        <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                        <textarea name="notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </label>
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar activo</button>
                    </div>
                </form>
            </details>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Activos técnicos</p></div>
        <div class="px-5 py-3 border-b border-secondary/10"><form hx-get="router.php?view=it_companion" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-2"><input type="hidden" name="view" value="it_companion"><label><span class="label-mono text-[10px] text-secondary block mb-1">Ver detalle de companion</span><select name="asset_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Seleccionar activo</option><?php foreach ($allAssetsForSelect as $assetOpt): ?><option value="<?php echo (int) $assetOpt['id']; ?>"><?php echo s((string) $assetOpt['name'] . ' - ' . $assetOpt['client']); ?></option><?php endforeach; ?></select></label><button type="submit" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Abrir detalle</button></form></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1480px]"><thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Equipo agente</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Tipo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Modelo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Serie</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Responsable</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Companion</th><th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th></tr></thead><tbody class="divide-y divide-secondary/10">
            <?php if ($assets === []): ?><tr><td colspan="10" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin equipos que coincidan con los filtros.</td></tr><?php else: foreach ($assets as $a): $assetId=(int)($a['id']??0); $companionStatus=strtolower(trim((string)($a['companion_status']??''))); $companionSeen=trim((string)($a['companion_last_seen_at']??'')); $companionName=trim((string)($a['companion_device_name']??'')) ?: trim((string)($a['companion_hostname']??'')); $companionOs=trim((string)($a['companion_os_name']??'')); $companionOsVersion=trim((string)($a['companion_os_version']??'')); $companionOsLabel=trim($companionOs . ' ' . $companionOsVersion); $companionOnline=$companionStatus === 'active' && $companionSeen !== '' && $companionSeen >= $companionOfflineCutoff; ?>
                <tr><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($a['client_name']??'')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($a['asset_name']??'')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo s($companionName !== '' ? $companionName : '-'); ?><?php if ($companionOsLabel !== ''): ?><br><span class="text-xs text-secondary"><?php echo s($companionOsLabel); ?></span><?php endif; ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(it_inventory_asset_type_label((string)($a['asset_type']??''))); ?><?php if (!empty($a['asset_tag'])): ?><br><span class="text-secondary/70"><?php echo s((string) $a['asset_tag']); ?></span><?php endif; ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($a['brand_model']??'')); ?><?php if (!empty($a['ip_address'])): ?><br><span class="text-secondary/70"><?php echo s((string) $a['ip_address']); ?></span><?php endif; ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($a['serial_number']??'')); ?></td><td class="px-4 py-3"><span class="<?php echo ui_badge_classes(it_inventory_status_tone((string)($a['status']??'')), 'soft', 'sm'); ?>"><?php echo s(it_inventory_asset_status_catalog()[(string)($a['status']??'')] ?? (string)($a['status']??'')); ?></span></td><td class="px-4 py-3 text-xs text-secondary"><?php echo s((string)($a['assigned_user_name']??'-')); ?><?php if (!empty($a['supplier_name'])): ?><br><span class="text-secondary/70">Prov.: <?php echo s((string) $a['supplier_name']); ?></span><?php endif; ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php if ($companionStatus === 'active'): ?><span class="<?php echo $companionOnline ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $companionOnline ? 'Online' : 'Offline'; ?></span><br><span class="text-secondary">Último: <?php echo s($companionSeen !== '' ? $companionSeen : 'pendiente'); ?></span><?php elseif ($companionStatus !== ''): ?><span class="text-amber-700"><?php echo s($companionStatus); ?></span><?php else: ?><span class="text-secondary">No enrolado</span><?php endif; ?></td><td class="px-4 py-3 text-right whitespace-nowrap"><a href="router.php?view=it_companion&asset_id=<?php echo $assetId; ?>" class="inline-block px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary">Ver equipo</a><button type="button" class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary it-open-asset-media ml-1" data-asset-id="<?php echo $assetId; ?>">Medios (<?php echo (int)($assetMediaCountMap[$assetId] ?? 0); ?>)</button><?php if ($companionStatus === ''): ?><form method="post" action="router.php?view=it_mantenimiento&action=create_companion_pairing" class="inline-block ml-1"><input type="hidden" name="client_id" value="<?php echo (int)($a['client_id']??0); ?>"><input type="hidden" name="asset_id" value="<?php echo $assetId; ?>"><button type="submit" class="px-2 py-1 rounded-xs bg-tertiary text-white label-mono text-[9px]" title="Descarga un settings.ini temporal de un solo uso">Descargar pairing</button></form><?php endif; ?></td></tr>
            <?php endforeach; endif; ?></tbody></table></div>
    </section>
    </section>

    <section x-show="mantTab === 'incidencias'" class="space-y-4">
        <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="list-none inline-flex w-full justify-center px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Nueva incidencia</summary>
                <form hx-post="router.php?view=it_mantenimiento&action=create_incident" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3 js-it-related-form">
<input type="hidden" name="tab" :value="mantTab">
                    <label class="md:col-span-2"><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Cliente</span><select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" data-core-select-options-count="<?php echo count($clients) + 1; ?>" class="<?php echo s(ui_field_classes('select') . ' js-it-client-select'); ?>"><option value="">Seleccionar cliente</option><?php foreach ($clients as $c): $cid=(int)($c['id']??0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string)($c['name']??'Cliente')); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Activo relacionado (opcional)</span>
                        <select name="asset_id" data-core-select data-core-select-placeholder="Sin activo" data-core-select-options-count="<?php echo count($allAssetsForSelect) + 1; ?>" class="<?php echo s(ui_field_classes('select') . ' js-it-asset-select'); ?>">
                            <option value="">Selecciona un cliente primero</option>
                            <?php foreach ($allAssetsForSelect as $assetOpt): ?>
                                <option value="<?php echo (int) $assetOpt['id']; ?>" data-client-id="<?php echo (int) $assetOpt['client_id']; ?>"><?php echo s((string) $assetOpt['name'] . ' - ' . $assetOpt['client']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Título incidencia</span><input type="text" name="title" required class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Prioridad</span><select name="priority" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="baja">Baja</option><option value="media">Media</option><option value="alta">Alta</option><option value="critica">Crítica</option></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="abierta">Abierta</option><option value="en_progreso">En progreso</option><option value="resuelta">Resuelta</option><option value="cerrada">Cerrada</option></select></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">SLA objetivo</span><input type="text" name="sla_target_at" data-core-datepicker data-core-datepicker-placeholder="SLA objetivo" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Causa raíz</span><textarea name="root_cause" rows="2" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"></textarea></label>
                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Resolución</span><textarea name="resolution_notes" rows="2" class="w-full bg-surface px-3 py-2 rounded-md text-sm border border-secondary/20"></textarea></label>
                    <div class="md:col-span-2 flex justify-end"><button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Guardar incidencia</button></div>
                </form>
            </details>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Incidencias</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1060px]"><thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Incidencia</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Prioridad</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">SLA</th><th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th></tr></thead><tbody class="divide-y divide-secondary/10"><?php if ($incidents===[]): ?><tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin incidencias.</td></tr><?php else: foreach ($incidents as $i): $incidentId=(int)($i['id']??0); ?><tr><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($i['client_name']??'')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($i['title']??'')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($i['asset_name']??'-')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($i['priority']??'')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($i['status']??'')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(substr((string)($i['sla_target_at']??''),0,10) ?: '-'); ?></td><td class="px-4 py-3 text-right"><button type="button" class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary it-open-incident-media" data-incident-id="<?php echo $incidentId; ?>">Medios (<?php echo (int)($incidentMediaCountMap[$incidentId] ?? 0); ?>)</button></td></tr><?php endforeach; endif; ?></tbody></table></div>
    </section>
    </section>

    <section x-show="mantTab === 'planes'" class="space-y-4">
        <details class="bg-neutral/20 border border-secondary/10 rounded-lg p-3">
                <summary class="<?php echo ui_button_classes('primary', 'md'); ?> w-full cursor-pointer list-none">Nuevo plan preventivo</summary>
                <form hx-post="router.php?view=it_mantenimiento&action=create_maintenance_plan" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3 js-it-related-form">
                    <input type="hidden" name="tab" :value="mantTab">
                    <label class="md:col-span-2">
                        <span class="<?php echo ui_field_label_classes(); ?>">Cliente *</span>
                        <select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" data-core-select-options-count="<?php echo count($clients) + 1; ?>" class="<?php echo ui_field_classes('select'); ?> js-it-client-select">
                            <option value="">Seleccionar cliente</option>
                            <?php foreach ($clients as $c): $cid=(int)($c['id']??0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string)($c['name']??'Cliente')); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Activo relacionado (opcional)</span>
                        <select name="asset_id" data-core-select data-core-select-placeholder="Sin activo" data-core-select-options-count="<?php echo count($allAssetsForSelect) + 1; ?>" class="<?php echo ui_field_classes('select'); ?> js-it-asset-select">
                            <option value="">Selecciona un cliente primero</option>
                            <?php foreach ($allAssetsForSelect as $assetOpt): ?>
                                <option value="<?php echo (int) $assetOpt['id']; ?>" data-client-id="<?php echo (int) $assetOpt['client_id']; ?>"><?php echo s((string) $assetOpt['name'] . ' - ' . $assetOpt['client']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="md:col-span-2">
                        <span class="<?php echo ui_field_label_classes(); ?>">Título del plan *</span>
                        <input type="text" name="plan_title" required maxlength="220" placeholder="Ej. Revisión trimestral servidores" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Cada</span>
                        <input type="number" name="frequency_interval" min="1" value="1" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Unidad</span>
                        <select name="frequency_unit" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="day">Día(s)</option>
                            <option value="week">Semana(s)</option>
                            <option value="month" selected>Mes(es)</option>
                            <option value="year">Año(s)</option>
                        </select>
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Próxima ejecución</span>
                        <input type="text" name="next_run_at" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Hoy" class="<?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="activa">Activa</option>
                            <option value="pausa">En pausa</option>
                            <option value="cerrada">Cerrada</option>
                        </select>
                    </label>
                    <label class="md:col-span-2">
                        <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                        <textarea name="notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </label>
                    <div class="md:col-span-2 flex justify-end">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar plan</button>
                    </div>
                </form>
            </details>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Planes preventivos</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[1050px]"><thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Plan</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Frecuencia</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Próxima</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th></tr></thead><tbody class="divide-y divide-secondary/10"><?php if ($plans===[]): ?><tr><td colspan="6" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin planes.</td></tr><?php else: foreach ($plans as $p): $n=(string)($p['next_run_at']??''); $over=(strtolower((string)($p['status']??''))==='activa' && $n!=='' && $n<=$today); ?><tr><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($p['client_name']??'')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($p['plan_title']??'')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($p['asset_name']??'-')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int)($p['frequency_interval']??1).' '.s((string)($p['frequency_unit']??'month')); ?></td><td class="px-4 py-3 label-mono text-[10px] <?php echo $over ? 'text-amber-700':'text-secondary'; ?>"><?php echo s($n!==''?$n:'-'); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($p['status']??'')); ?></td></tr><?php endforeach; endif; ?></tbody></table></div>
    </section>
    </section>

    <section x-show="mantTab === 'intervenciones'" class="space-y-4">
        <section class="bg-surface border border-secondary/10 rounded-lg p-4">
            <h3 class="font-display font-bold text-primary uppercase tracking-tight mb-3">Registro rápido de intervención</h3>
            <form hx-post="router.php?view=it_mantenimiento&action=create_maintenance_log" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 gap-3 js-it-related-form">
<input type="hidden" name="tab" :value="mantTab">
        <label class="md:col-span-2"><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Cliente</span><select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" data-core-select-options-count="<?php echo count($clients) + 1; ?>" class="<?php echo s(ui_field_classes('select') . ' js-it-client-select'); ?>"><option value="">Seleccionar cliente</option><?php foreach ($clients as $c): $cid=(int)($c['id']??0); ?><option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string)($c['name']??'Cliente')); ?></option><?php endforeach; ?></select></label>
        <label><span class="label-mono text-[10px] text-secondary block mb-1">Activo relacionado (opcional)</span>
            <select name="asset_id" data-core-select data-core-select-placeholder="Sin activo" data-core-select-options-count="<?php echo count($allAssetsForSelect) + 1; ?>" class="<?php echo s(ui_field_classes('select') . ' js-it-asset-select'); ?>">
                <option value="">Selecciona un cliente primero</option>
                <?php foreach ($allAssetsForSelect as $assetOpt): ?>
                    <option value="<?php echo (int) $assetOpt['id']; ?>" data-client-id="<?php echo (int) $assetOpt['client_id']; ?>"><?php echo s((string) $assetOpt['name'] . ' - ' . $assetOpt['client']); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span class="label-mono text-[10px] text-secondary block mb-1">Plan relacionado (opcional)</span>
            <select name="plan_id" data-core-select data-core-select-placeholder="Sin plan" data-core-select-options-count="<?php echo count($allPlansForSelect) + 1; ?>" class="<?php echo s(ui_field_classes('select') . ' js-it-plan-select'); ?>">
                <option value="">Selecciona un cliente primero</option>
                <?php foreach ($allPlansForSelect as $planOpt): ?>
                    <option value="<?php echo (int) $planOpt['id']; ?>" data-client-id="<?php echo (int) $planOpt['client_id']; ?>"><?php echo s((string) $planOpt['name'] . ' - ' . $planOpt['client']); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Fecha ejecución</span><input type="text" name="executed_at" required data-core-datepicker data-core-datepicker-placeholder="Fecha ejecución" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text')); ?>"></label>
        <label><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Tiempo (min)</span><input type="number" name="spent_minutes" min="0" value="0" class="<?php echo s(ui_field_classes('text')); ?>"></label>
        <label><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Resultado</span><select name="result_status" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><option value="completada">Completada</option><option value="bloqueada">Bloqueada</option><option value="pendiente">Pendiente</option></select></label>
        <label class="md:col-span-2"><span class="<?php echo s(ui_field_label_classes('sm')); ?>">Resumen</span><textarea name="summary" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea></label>
        <div class="md:col-span-2 flex justify-end"><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar intervención</button></div>
    </form>
        </section>
        <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10"><p class="font-display font-bold text-primary uppercase tracking-tight">Intervenciones</p></div>
        <div class="overflow-x-auto"><table class="w-full min-w-[980px]"><thead><tr class="bg-neutral/30 border-b border-secondary/10"><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Fecha</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Min</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Resultado</th><th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Resumen</th></tr></thead><tbody class="divide-y divide-secondary/10"><?php if ($logs===[]): ?><tr><td colspan="6" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin intervenciones.</td></tr><?php else: foreach ($logs as $l): ?><tr><td class="px-4 py-3 text-sm text-primary"><?php echo s((string)($l['client_name']??'')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($l['asset_name']??'-')); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(substr((string)($l['executed_at']??''),0,10)); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int)($l['spent_minutes']??0); ?></td><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string)($l['result_status']??'')); ?></td><td class="px-4 py-3 text-xs text-secondary"><?php echo s((string)($l['summary']??'')); ?></td></tr><?php endforeach; endif; ?></tbody></table></div>
    </section>
    </section>
</section>
<script>
(() => {
    const root = document.getElementById('main-content') || document;

    const filterSelectByClient = (selectEl, clientId, emptyLabel) => {
        if (!selectEl) return;
        if (!(selectEl.__itOptionClientIds instanceof Map)) {
            selectEl.__itOptionClientIds = new Map(Array.from(selectEl.options).map((option) => [
                String(option.value),
                parseInt(String(option.getAttribute('data-client-id') || '0'), 10) || 0
            ]));
        }

        const clientIds = selectEl.__itOptionClientIds;
        const catalog = window.CoreSelect.getOptions(selectEl);
        const disabled = clientId <= 0;
        selectEl.disabled = disabled;
        const options = catalog.filter((option, index) => (
            index === 0 || disabled || clientIds.get(String(option.value)) === clientId
        ));
        if (options.length > 0) {
            options[0] = Object.assign({}, options[0], {
                label: disabled ? String(catalog[0]?.label || 'Selecciona un cliente primero') : emptyLabel
            });
        }

        const currentValue = String(window.CoreSelect.getValue(selectEl) || '');
        const selectedValue = options.some((option) => String(option.value) === currentValue)
            ? currentValue
            : '';
        window.CoreSelect.setOptions(selectEl, options, selectedValue);
    };

    const syncRelatedForm = (form) => {
        const clientSelect = form.querySelector('.js-it-client-select');
        const clientId = parseInt(String(window.CoreSelect.getValue(clientSelect) || '0'), 10) || 0;
        filterSelectByClient(form.querySelector('.js-it-asset-select'), clientId, 'Sin activo');
        filterSelectByClient(form.querySelector('.js-it-plan-select'), clientId, 'Sin plan');
    };

    if (!root.__itMaintenanceUiBound) {
        root.__itMaintenanceUiBound = true;
        root.addEventListener('change', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const clientSelect = target?.closest('.js-it-client-select');
            const form = clientSelect?.closest('.js-it-related-form');
            if (form) syncRelatedForm(form);
        });

        root.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            const assetButton = target?.closest('.it-open-asset-media[data-asset-id]');
            const incidentButton = target?.closest('.it-open-incident-media[data-incident-id]');
            const button = assetButton || incidentButton;
            if (!button) return;

            const entityId = parseInt(String(button.getAttribute(assetButton ? 'data-asset-id' : 'data-incident-id') || '0'), 10) || 0;
            if (entityId <= 0) return;
            if (typeof window.coreOpenMediaPicker !== 'function') {
                window.alert('No se pudo abrir Medios en este momento.');
                return;
            }

            const entityType = assetButton ? 'it_asset' : 'it_incident';
            const label = assetButton ? 'Activo TI #' : 'Incidencia TI #';
            window.coreOpenMediaPicker({
                entityType,
                entityId,
                contextTitle: label + entityId,
                targetInputId: '',
                targetLabelId: ''
            });
        });
    }

    root.querySelectorAll('.js-it-related-form').forEach(syncRelatedForm);
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
