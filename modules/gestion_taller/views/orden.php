<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

gt_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_GET['id'] ?? 0);
if ($orderId <= 0) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">Orden inválida.</p></div>';
    return;
}

// Ficha única (1.7.0): la orden se trabaja en «Orden de trabajo» (gtot_orden), que
// incrusta aquí sus paneles de diagnóstico, piezas, mano de obra y entrada fijando
// $GLOBALS['GT_ORDEN_EMBED'] = ['panel' => …, 'tab' => …]. Abierta directamente
// (enlaces guardados, la app, notificaciones) lleva a la ficha única.
$gtEmbed = is_array($GLOBALS['GT_ORDEN_EMBED'] ?? null) ? $GLOBALS['GT_ORDEN_EMBED'] : null;
if ($gtEmbed === null && is_file(__DIR__ . '/gtot_orden.php')) {
    require_once __DIR__ . '/../lib/orden_flujo.php';
    $_GET['view'] = 'gtot_orden';
    $_GET['tab'] = gtot_tab_desde_clasica((string) ($_POST['order_tab'] ?? $_GET['order_tab'] ?? ''), (string) ($_GET['tab'] ?? ''));
    include __DIR__ . '/gtot_orden.php';
    return;
}
$gtEmbedPanel = $gtEmbed !== null ? (string) ($gtEmbed['panel'] ?? '') : '';
$gtEmbedShow = static fn (string $panel): bool => $gtEmbed === null || $gtEmbedPanel === $panel;
// Base de las acciones: en la ficha única vuelven a su pestaña (par gtot_orden/acción del manifest).
$gtOrdenView = $gtEmbed !== null ? 'gtot_orden' : 'gt_orden';
$gtOrdenAct = 'router.php?view=' . $gtOrdenView . '&id=' . $orderId . ($gtEmbed !== null && (string) ($gtEmbed['tab'] ?? '') !== '' ? '&tab=' . rawurlencode((string) $gtEmbed['tab']) : '') . '&action=';

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

$order = null;
$events = [];
$parts = [];
$labor = [];
$mediaItems = [];
$findings = [];
$erpProducts = [];
$erpStockIndex = [];

try {
    $stmt = $pdo->prepare("SELECT o.*, c.name AS client_name, v.plate, v.brand, v.model, v.model_year, v.mileage, v.color, u.name AS assigned_user_name,
                                  COALESCE((SELECT MAX(se.event_at) FROM mod_gt_work_order_events se WHERE se.work_order_id = o.id AND se.event_type = 'status'), o.opened_at, o.created_at) AS status_since
                           FROM mod_gt_work_orders o
                           INNER JOIN clients c ON c.id=o.client_id
                           INNER JOIN mod_gt_vehicles v ON v.id=o.vehicle_id
                           LEFT JOIN users u ON u.id=o.assigned_user_id
                           WHERE o.id=? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    try {
        $findingsStmt = $pdo->prepare('SELECT * FROM mod_gt_work_order_findings WHERE work_order_id = ? ORDER BY CASE status WHEN \'open\' THEN 1 WHEN \'in_progress\' THEN 2 WHEN \'resolved\' THEN 3 ELSE 4 END, id DESC');
        $findingsStmt->execute([$orderId]);
        $findings = $findingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $findings = [];
    }

    $ev = $pdo->prepare('SELECT * FROM mod_gt_work_order_events WHERE work_order_id=? ORDER BY event_at DESC, id DESC');
    $ev->execute([$orderId]);
    $events = $ev->fetchAll(PDO::FETCH_ASSOC);

    $partsStmt = $pdo->prepare('SELECT * FROM mod_gt_parts_used WHERE work_order_id=? ORDER BY created_at DESC, id DESC');
    $partsStmt->execute([$orderId]);
    $parts = $partsStmt->fetchAll(PDO::FETCH_ASSOC);

    $laborStmt = $pdo->prepare('SELECT * FROM mod_gt_labor_entries WHERE work_order_id=? ORDER BY created_at DESC, id DESC');
    $laborStmt->execute([$orderId]);
    $labor = $laborStmt->fetchAll(PDO::FETCH_ASSOC);

    $isSqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    $pdo->exec($isSqlite
        ? 'CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_order_id INTEGER NOT NULL,
            media_id INTEGER NOT NULL,
            uploaded_by_user_id INTEGER NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (work_order_id, media_id),
            FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
        )'
        : 'CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT UNSIGNED NOT NULL,
            media_id INT UNSIGNED NOT NULL,
            uploaded_by_user_id INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mod_gt_order_media (work_order_id, media_id),
            KEY idx_mod_gt_order_media_order (work_order_id),
            KEY idx_mod_gt_order_media_media (media_id),
            CONSTRAINT fk_mod_gt_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $mediaStmt = $pdo->prepare("
        SELECT m.id, m.original_name, m.mime_type, m.path, m.thumbnail_path, m.created_at
        FROM core_media m
        WHERE (m.entity_type = 'work_order' AND m.entity_id = :order_id_a)
           OR (m.entity_type = 'gt_work_order' AND m.entity_id = :order_id_b)
           OR m.id IN (
                SELECT l.media_id
                FROM mod_gt_work_order_media l
                WHERE l.work_order_id = :order_id_c
           )
        ORDER BY m.created_at DESC, m.id DESC
    ");
    $mediaStmt->execute([':order_id_a' => $orderId, ':order_id_b' => $orderId, ':order_id_c' => $orderId]);
    $mediaItems = $mediaStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $erpProducts = gt_fetch_erp_product_options($pdo, 500);
    $erpProductIds = [];
    foreach ($parts as $partRow) {
        $erpId = (int) ($partRow['erp_product_id'] ?? 0);
        if ($erpId > 0) {
            $erpProductIds[] = $erpId;
        }
    }
    $erpStockIndex = gt_fetch_erp_stock_totals_index($pdo, $erpProductIds);
} catch (Throwable $e) {
}

if (!$order) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la orden.</p></div>';
    return;
}
// Permisos por rol del taller (solo si la capa existe; con las restricciones
// apagadas todo queda como siempre).
$gtpCostes = true;
$gtpPrecios = true;
$gtpEliminar = true;
$gtpReabrir = false;
$gtpHook = __DIR__ . '/../lib/permisos.php';
if (is_file($gtpHook)) {
    require_once $gtpHook;
    if (function_exists('gt_perm_puede_orden') && !gt_perm_puede_orden($pdo, (int) $orderId)) {
        echo gt_perm_aviso_orden();
        return;
    }
    $gtpCostes = gt_puede($pdo, 'gt_orden.ver_costes');
    $gtpPrecios = gt_puede($pdo, 'gt_orden.cambiar_precios');
    $gtpEliminar = gt_puede($pdo, 'gt_orden.eliminar');
    $gtpReabrir = gt_perm_tiene($pdo, 'gt_orden.reabrir');
}
$settings = gt_settings_get($pdo);
// Zonas del diagnóstico según el tipo de vehículo (coche, moto, bici, patinete, tractor…).
$vehicleTipo = gt_vehicle_tipo_de_orden($pdo, (int) $orderId);
$vehicleFamily = gt_vehicle_family($vehicleTipo);
$vehicleComponents = gt_vehicle_component_catalog($vehicleTipo);
// Zonas con incidencias guardadas que ya no existen para este tipo: se muestran como heredadas.
$vehicleLegacyZones = [];
foreach ($findings as $gtFindingRow) {
    $gtZone = (string) ($gtFindingRow['component_key'] ?? '');
    if ($gtZone !== '' && !isset($vehicleComponents[$gtZone])) {
        $vehicleLegacyZones[$gtZone] = ['label' => gt_vehicle_component_label_any($gtZone) . ' (zona heredada)', 'group' => 'legacy', 'mesh' => '', 'accent' => 'neutral'];
    }
}
$vehicleLegendZones = $vehicleComponents + $vehicleLegacyZones;
$findingSeverityOptions = gt_vehicle_finding_severity_options();
$findingStatusOptions = gt_vehicle_finding_status_options();
$isDelivered = ((string) ($order['status'] ?? '')) === 'entregado';
$staffUsers = gt_fetch_active_users_basic($pdo, 400);
$priorityOptions = gt_priority_options();
$priority = array_key_exists((string) ($order['priority'] ?? ''), $priorityOptions) ? (string) $order['priority'] : 'media';
$stageElapsedHours = gt_elapsed_hours((string) ($order['status_since'] ?? ''));
$stageThresholdHours = gt_status_stale_threshold_hours($settings, (string) ($order['status'] ?? ''));
$isStageStalled = !$isDelivered && $stageThresholdHours > 0 && $stageElapsedHours >= $stageThresholdHours;
$orderTypeOptions = gt_order_type_options();
$fuelLevelOptions = gt_fuel_level_options();
require_once __DIR__ . '/../lib/tipos_taller.php';
$intakeChecklistOptions = gt_checklist_para($pdo, $vehicleTipo, (array) (json_decode((string) ($order['intake_checklist_json'] ?? ''), true) ?: []));
$intakePerfil = gt_recepcion_perfil($vehicleTipo);
$gtLaborTarifa = gt_tarifa_hora($pdo, (string) ($order['order_type'] ?? ''));
$vehicleBodyColor = gt_vehicle_normalize_color((string) ($order['color'] ?? ''));
$orderTypeLabel = $orderTypeOptions[(string) ($order['order_type'] ?? 'reparacion')] ?? ucfirst((string) ($order['order_type'] ?? 'reparacion'));
$fuelLevelLabel = $fuelLevelOptions[(string) ($order['intake_fuel_level'] ?? '')] ?? 'No indicado';
$paymentStatusLabel = $paymentStatusOptions[(string) ($order['payment_status'] ?? 'pending')] ?? 'Pendiente';
$paymentMethodLabel = $paymentMethodOptions[(string) ($order['payment_method'] ?? '')] ?? ((string) ($order['payment_method'] ?? '') !== '' ? (string) ($order['payment_method'] ?? '') : 'Sin método');
$partSupplyStatusOptions = gt_part_supply_status_options();
$timelineStageTones = [
    'recibido' => 'info',
    'diagnostico' => 'special',
    'esperando_aprobacion' => 'warning',
    'esperando_piezas' => 'attention',
    'reparando' => 'special',
    'control_calidad' => 'special',
    'listo_entrega' => 'success',
    'entregado' => 'neutral',
];
$timelineStageByLabel = [];
foreach (array_keys($timelineStageTones) as $timelineStageKey) {
    $timelineStageByLabel[mb_strtolower(trim(gt_status_label($settings, $timelineStageKey)), 'UTF-8')] = $timelineStageKey;
}
$timelineEventStyles = [
    'status' => ['tone' => 'info', 'label' => 'Etapa', 'icon' => 'workflow'],
    'planning' => ['tone' => 'warning', 'label' => 'Planificación', 'icon' => 'clipboard-pen'],
    'order_edit' => ['tone' => 'info', 'label' => 'Orden', 'icon' => 'file-pen-line'],
    'parts' => ['tone' => 'attention', 'label' => 'Piezas', 'icon' => 'package'],
    'payment' => ['tone' => 'success', 'label' => 'Cobro', 'icon' => 'wallet-cards'],
    'note' => ['tone' => 'neutral', 'label' => 'Nota', 'icon' => 'message-square'],
];
$timelineEventDefault = ['tone' => 'neutral', 'label' => 'Actividad', 'icon' => 'activity'];
$orderTabOptions = [
    'summary' => true,
    'operativa' => true,
    'diagnostico' => true,
    'piezas' => true,
    'labor' => true,
    'historial' => true,
];
$orderActiveTab = trim((string) ($_POST['order_tab'] ?? $_GET['order_tab'] ?? 'summary'));
$orderActiveTab = match ($orderActiveTab) {
    'finanzas', 'cobro' => 'summary',
    'medios' => 'summary',
    default => $orderActiveTab,
};
if (!isset($orderTabOptions[$orderActiveTab])) {
    $orderActiveTab = 'summary';
}
if ($gtEmbed !== null) {
    $orderActiveTab = $gtEmbedPanel;
}
$ordersAdminUrl = 'admin.php?view=gt_pedidos&q=' . rawurlencode((string) ($order['public_code'] ?? ''));
$ordersRouterUrl = 'router.php?view=gt_pedidos&q=' . rawurlencode((string) ($order['public_code'] ?? ''));
$orderBackAdminUrl = $isDelivered ? 'admin.php?view=gt_historial' : 'admin.php?view=gt_activos';
$orderBackRouterUrl = $isDelivered ? 'router.php?view=gt_historial' : 'router.php?view=gt_activos';
$suppliers = gt_fetch_suppliers_basic($pdo, true, 400);
$hasErpCatalog = gt_erp_bridge_catalog_available($pdo);
$hasErpPurchases = gt_erp_bridge_purchases_available($pdo);
require_once __DIR__ . '/../lib/almacen.php';
require_once __DIR__ . '/../lib/compras.php';
// Pedido de compra (PROV-…) de cada pieza, enlazado a su ficha en Compras.
$gtcmpPedidosOrden = gtcmp_pedidos_de_piezas($pdo, array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $parts ?? []));
// El puente a «Compras ERP» no es el camino principal: el módulo tiene compras propias
// (Pedidos de piezas → pedido de compra en Compras). Se oculta.
$gtMostrarPuenteErp = false;
$gtCatPiezas = [];
$gtCatIndex = [];
try {
    gtinv_ensure_schema($pdo);
    $gtCatPiezas = gtcat_opciones($pdo);
    foreach ($gtCatPiezas as $gtCatRow) {
        $gtCatIndex[(int) $gtCatRow['id']] = $gtCatRow;
    }
    // Solo las piezas compatibles con el tipo de vehículo (y las ya usadas en la orden).
    $gtCatUsadas = array_map('intval', array_column($parts, 'cat_pieza_id'));
    $gtCatPiezas = array_values(array_filter($gtCatPiezas, static fn (array $pz): bool => gtcat_compatible($pz, $vehicleTipo) || in_array((int) $pz['id'], $gtCatUsadas, true)));
} catch (Throwable $e) {
    error_log('[gestion_taller] orden catálogo: ' . $e->getMessage());
}
$erpSuppliers = gt_fetch_erp_suppliers_basic($pdo, true, 500);
$erpWarehouses = gt_fetch_erp_warehouse_options($pdo);
$erpSuppliersById = [];
foreach ($erpSuppliers as $erpSupplierRow) {
    $erpSuppliersById[(int) ($erpSupplierRow['id'] ?? 0)] = $erpSupplierRow;
}
$intakeChecklist = [];
try {
    $decodedChecklist = json_decode((string) ($order['intake_checklist_json'] ?? ''), true);
    if (is_array($decodedChecklist)) {
        foreach ($intakeChecklistOptions as $checkKey => $checkLabel) {
            $intakeChecklist[$checkKey] = !empty($decodedChecklist[$checkKey]);
        }
    }
} catch (Throwable $e) {
    $intakeChecklist = [];
}

// Nº de orden correlativo (sección de facturación, si existe).
$gtfNumeroOrden = '';
if (is_file(__DIR__ . '/../lib/facturacion.php')) {
    require_once __DIR__ . '/../lib/facturacion.php';
    $gtfNumeroOrden = function_exists('gtf_numero') ? gtf_numero($pdo, (int) $orderId) : '';
}
// Enlace con «Orden de trabajo y flujo operativo» (solo si el taller usa esa sección).
$gtotFicha = null;
$gtotFichaFase = '';
$gtotHook = __DIR__ . '/../lib/orden_flujo.php';
if (is_file($gtotHook)) {
    require_once $gtotHook;
    if (function_exists('gtot_taller_usa_flujo') && gtot_taller_usa_flujo($pdo)) {
        try {
            $gtotFicha = gtot_en_uso($pdo, $orderId) ?? [];
            $gtotFichaFase = isset($gtotFicha['fase']) ? gtot_fase_label($pdo, (string) $gtotFicha['fase']) : '';
        } catch (Throwable $e) {
            $gtotFicha = null;
        }
    }
}
?>
<div class="space-y-6" data-gt-order-root="1" data-gt-order-id="<?php echo (int) $orderId; ?>" data-gt-order-active-tab="<?php echo s($orderActiveTab); ?>" data-core-pines-tabs="1" hx-sync="#main-content:replace">
    <?php if ($gtEmbed === null): ?>
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?></p></div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><?php if (is_file(__DIR__ . '/gtf_orden.php') && in_array((string) $order['status'], ['listo_entrega', 'entregado'], true)): ?><a href="admin.php?view=gtf_orden&amp;id=<?php echo (int) $orderId; ?>" hx-get="router.php?view=gtf_orden&amp;id=<?php echo (int) $orderId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtf_orden&amp;id=<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Facturar</a><?php endif; ?><?php if (is_file(__DIR__ . '/gtv_ficha.php')): ?><a href="admin.php?view=gtv_ficha&amp;id=<?php echo (int) $order['vehicle_id']; ?>&amp;tab=historial" hx-get="router.php?view=gtv_ficha&amp;id=<?php echo (int) $order['vehicle_id']; ?>&amp;tab=historial" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_ficha&amp;id=<?php echo (int) $order['vehicle_id']; ?>&amp;tab=historial" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Ficha del vehículo</a><?php endif; ?><?php if ($gtotFicha !== null): ?><a href="admin.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>" hx-get="router.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md bg-tertiary text-white label-mono text-[10px] uppercase">Orden de trabajo<?php echo $gtotFichaFase !== '' ? ' · ' . s($gtotFichaFase) : ''; ?></a><?php endif; ?><button type="button" id="gt-open-media" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Medios (<?php echo count($mediaItems); ?>)</button><button type="button" hx-get="<?php echo s($ordersRouterUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="<?php echo s($ordersAdminUrl); ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Pedidos</button><?php if ($isDelivered && $gtpEliminar): ?><form hx-post="router.php?view=gt_historial&action=delete_order" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="admin.php?view=gt_historial" hx-confirm="¿Eliminar definitivamente esta orden entregada? Esta acción no se puede deshacer." class="inline"><input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><button type="submit" class="px-4 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px] uppercase hover:bg-red-500/10">Eliminar</button></form><?php endif; ?><button type="button" hx-get="<?php echo s($orderBackRouterUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="<?php echo s($orderBackAdminUrl); ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = trim((string) $order['plate']) . ' · ' . trim((string) $order['client_name']); $moduleHeroDescription = (string) ($settings['texts']['order_title_prefix'] ?? 'Orden') . ' ' . ($gtfNumeroOrden !== '' ? $gtfNumeroOrden : '#' . (int) $order['id']) . ' · ' . gt_status_label($settings, (string) $order['status']); require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gt_orden'); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <?php if ($isDelivered): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-amber-700">Orden entregada: edición bloqueada. Solo se permite consulta y borrado.</p>
            <?php if ($gtpReabrir): ?>
                <details class="mt-2">
                    <summary class="cursor-pointer label-mono text-[10px] text-amber-700 underline">Reabrir la orden</summary>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>reopen_order" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Reabrir esta orden entregada? Quedará registrado quién y por qué." class="mt-2 grid grid-cols-1 md:grid-cols-4 gap-2 items-end">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="md:col-span-2"><label for="gt-reopen-motivo" class="<?php echo s(ui_field_label_classes('sm')); ?>">Motivo</label><input id="gt-reopen-motivo" name="motivo" required placeholder="Garantía, reclamación del cliente, error de cierre…" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                        <div><label for="gt-reopen-estado" class="<?php echo s(ui_field_label_classes('sm')); ?>">Vuelve a</label><select id="gt-reopen-estado" name="status" class="<?php echo s(ui_field_classes('select')); ?>"><?php foreach (['listo_entrega', 'control_calidad', 'reparando', 'diagnostico', 'recibido'] as $gtpEst): ?><option value="<?php echo s($gtpEst); ?>"><?php echo s(gt_status_label($settings, $gtpEst)); ?></option><?php endforeach; ?></select></div>
                        <div><button type="submit" class="px-4 py-2 rounded-md border border-amber-500/40 text-amber-700 label-mono text-[10px] uppercase">Reabrir</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <nav id="gt-order-tabs-<?php echo (int) $orderId; ?>" data-gt-order-tabs="1" data-core-pines-tabs-variant="buttons" class="core-pines-tabs rounded-lg border border-secondary/10 bg-surface p-2" aria-label="Secciones de la orden">
        <div class="core-pines-tabs__list flex-wrap overflow-x-auto" role="tablist" aria-label="Información de la orden">
            <button id="gt-order-tab-summary-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-summary-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'summary' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'summary' ? '0' : '-1'; ?>" data-order-tab="summary" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'summary' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('layout-dashboard', 'h-4 w-4'); ?>></i><span>Resumen</span></button>
            <button id="gt-order-tab-operativa-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-operativa-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'operativa' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'operativa' ? '0' : '-1'; ?>" data-order-tab="operativa" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'operativa' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('workflow', 'h-4 w-4'); ?>></i><span>Operativa</span></button>
            <button id="gt-order-tab-diagnostico-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-diagnostico-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'diagnostico' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'diagnostico' ? '0' : '-1'; ?>" data-order-tab="diagnostico" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'diagnostico' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('scan-search', 'h-4 w-4'); ?>></i><span>Diagnóstico</span><?php if ($findings !== []): ?><span class="label-mono text-[9px]"><?php echo count($findings); ?></span><?php endif; ?></button>
            <button id="gt-order-tab-piezas-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-piezas-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'piezas' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'piezas' ? '0' : '-1'; ?>" data-order-tab="piezas" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'piezas' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('package', 'h-4 w-4'); ?>></i><span>Piezas</span><?php if ($parts !== []): ?><span class="label-mono text-[9px]"><?php echo count($parts); ?></span><?php endif; ?></button>
            <button id="gt-order-tab-labor-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-labor-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'labor' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'labor' ? '0' : '-1'; ?>" data-order-tab="labor" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'labor' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('wrench', 'h-4 w-4'); ?>></i><span>Mano de obra</span><?php if ($labor !== []): ?><span class="label-mono text-[9px]"><?php echo count($labor); ?></span><?php endif; ?></button>
            <button id="gt-order-tab-historial-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="gt-order-panel-historial-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'historial' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'historial' ? '0' : '-1'; ?>" data-order-tab="historial" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'historial' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('history', 'h-4 w-4'); ?>></i><span>Historial</span><?php if ($events !== []): ?><span class="label-mono text-[9px]"><?php echo count($events); ?></span><?php endif; ?></button>
        </div>
    </nav>
    <?php endif; ?>

    <?php if ($gtEmbedShow('summary')): ?>
    <section id="gt-order-panel-summary-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-summary-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'summary' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><p class="label-mono text-[10px] text-secondary">Código seguimiento</p><p class="font-bold text-primary"><?php echo s((string) $order['public_code']); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Estado</p><p class="font-bold text-primary"><?php echo s(gt_status_label($settings, (string) $order['status'])); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Prioridad</p><span data-ds-component="badge" data-ds-accent="<?php echo s(gt_priority_accent($priority)); ?>" class="inline-flex mt-1 rounded-md border border-secondary/20 bg-neutral px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(gt_priority_label($priority)); ?></span></div>
        <div><p class="label-mono text-[10px] text-secondary">Tiempo en etapa</p><div class="flex flex-wrap items-center gap-2 mt-1"><span class="text-sm text-primary"><?php echo s(gt_format_elapsed_hours($stageElapsedHours)); ?></span><?php if ($isStageStalled): ?><span data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-1 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?></div></div>
        <div><p class="label-mono text-[10px] text-secondary">Tipo de orden</p><p class="text-sm text-primary"><?php echo s($orderTypeLabel); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Responsable</p><p class="text-sm text-primary"><?php echo s((string) (($order['assigned_user_name'] ?? '') !== '' ? $order['assigned_user_name'] : 'Sin asignar')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Vehículo</p><p class="text-sm text-primary"><?php echo s(trim((string) $order['brand'] . ' ' . (string) $order['model'] . ' ' . (string) $order['model_year'])); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">KM</p><p class="text-sm text-primary"><?php echo s((string) ($order['mileage'] ?? '')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Entrega prometida</p><p class="text-sm text-primary"><?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? $order['promised_delivery_at'] : 'Sin compromiso')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Combustible entrada</p><p class="text-sm text-primary"><?php echo s($fuelLevelLabel); ?></p></div>
        <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Motivo avería</p><p class="text-sm text-primary"><?php echo s((string) $order['breakdown_reason']); ?></p></div>
    </section>
    <?php endif; ?>

    <?php if ($gtEmbedShow('operativa')): ?>
    <section id="gt-order-panel-operativa-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-operativa-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'operativa' ? '' : 'hidden'; ?> class="space-y-6">
    <?php if (!$isDelivered && $gtEmbed === null): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Control operativo</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Planificación de la orden</h3>
                    <p class="text-xs text-secondary mt-1">Actualiza responsable, prioridad y compromiso sin alterar el historial técnico.</p>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <?php if ($stageThresholdHours > 0): ?><span class="label-mono text-[9px] text-secondary">Límite de etapa: <?php echo (int) $stageThresholdHours; ?> h</span><?php endif; ?>
                    <button type="button" data-gt-open-planning-modal="1" aria-haspopup="dialog" aria-controls="gt-planning-modal-<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-[10px] uppercase tracking-tight hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Editar planificación</button>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Responsable técnico</p>
                    <p class="text-sm text-primary mt-1"><?php echo s((string) (($order['assigned_user_name'] ?? '') !== '' ? $order['assigned_user_name'] : 'Sin asignar')); ?></p>
                </div>
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Prioridad</p>
                    <p class="text-sm text-primary mt-1"><?php echo s(gt_priority_label($priority)); ?></p>
                </div>
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Entrega prometida</p>
                    <p class="text-sm text-primary mt-1"><?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? $order['promised_delivery_at'] : 'Sin compromiso')); ?></p>
                </div>
            </div>
        </section>

        <div id="gt-planning-modal-<?php echo (int) $orderId; ?>" data-gt-planning-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="gt-planning-modal-title-<?php echo (int) $orderId; ?>" aria-describedby="gt-planning-modal-description-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Control operativo</p>
                            <h3 id="gt-planning-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Editar planificación</h3>
                            <p id="gt-planning-modal-description-<?php echo (int) $orderId; ?>" class="core-pines-modal__description">Actualiza responsable, prioridad y compromiso sin alterar el historial técnico.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar planificación" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form id="gt-planning-form-<?php echo (int) $orderId; ?>" hx-post="<?php echo s($gtOrdenAct); ?>update_planning" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4 p-5">
                            <div class="core-pines-modal__field ui-field-block">
                                <label for="gt-planning-assigned-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Responsable técnico</label>
                                <select id="gt-planning-assigned-<?php echo (int) $orderId; ?>" name="assigned_user_id" data-core-select data-core-select-placeholder="Asignar responsable" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>">
                                    <option value="">Sin asignar</option>
                                    <?php foreach ($staffUsers as $staff): ?>
                                        <option value="<?php echo (int) ($staff['id'] ?? 0); ?>" <?php echo (int) ($order['assigned_user_id'] ?? 0) === (int) ($staff['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($staff['name'] ?? 'Usuario')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field ui-field-block">
                                <label for="gt-planning-priority-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Prioridad</label>
                                <select id="gt-planning-priority-<?php echo (int) $orderId; ?>" name="priority" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>">
                                    <?php foreach ($priorityOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $priority === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                <label for="gt-planning-delivery-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Entrega prometida</label>
                                <input id="gt-planning-delivery-<?php echo (int) $orderId; ?>" type="text" name="promised_delivery_at" value="<?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $order['promised_delivery_at'], 0, 16)) : '')); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>">
                            </div>
                        </div>
                        <footer class="core-pines-modal__footer">
                            <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                            <button type="submit" class="core-pines-modal__primary-action">Guardar planificación</button>
                        </footer>
                    </form>
                </section>
            </div>
        </div>
    <?php endif; ?>

    <section data-guia="ot-entrada" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Recepción</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Ficha de entrada</h3>
            </div>
            <span class="label-mono text-[9px] text-secondary">Capturada en recepción</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            <div><p class="label-mono text-[10px] text-secondary"><?php echo s($intakePerfil['energia'] ? $intakePerfil['energia_label'] : 'Energía'); ?></p><p class="text-sm text-primary"><?php echo s($intakePerfil['energia'] ? $fuelLevelLabel : 'No aplica'); ?></p></div>
            <div><p class="label-mono text-[10px] text-secondary">Nº de llaves</p><p class="text-sm text-primary"><?php echo s((string) (($order['intake_key_count'] ?? null) !== null ? $order['intake_key_count'] : 'No indicado')); ?></p></div>
            <div class="md:col-span-3"><p class="label-mono text-[10px] text-secondary">Testigos / avisos</p><p class="text-sm text-primary"><?php echo s((string) (($order['intake_warning_lights'] ?? '') !== '' ? $order['intake_warning_lights'] : 'Sin observaciones')); ?></p></div>
            <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Accesorios entregados</p><p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) (($order['intake_accessories'] ?? '') !== '' ? $order['intake_accessories'] : 'No indicados')); ?></p></div>
            <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Daños visibles / observaciones</p><p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) (($order['intake_visible_damage'] ?? '') !== '' ? $order['intake_visible_damage'] : 'Sin observaciones')); ?></p></div>
        </div>

        <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4">
            <p class="label-mono text-[10px] text-secondary mb-3">Checklist de entrada</p>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-2">
                <?php foreach ($intakeChecklistOptions as $checkKey => $checkLabel): ?>
                    <?php $isChecked = !empty($intakeChecklist[$checkKey]); ?>
                    <div class="inline-flex items-center gap-2 rounded-md border px-3 py-2 text-sm <?php echo $isChecked ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700' : 'border-secondary/10 bg-surface text-secondary'; ?>">
                        <span class="inline-flex h-2.5 w-2.5 rounded-full <?php echo $isChecked ? 'bg-emerald-500' : 'bg-secondary/30'; ?>"></span>
                        <span><?php echo s($checkLabel); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ((string) ($order['intake_signature_data'] ?? '') !== ''): ?>
            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Firma de recepción</p>
                <div class="rounded-lg border border-secondary/15 bg-white p-3 inline-flex">
                    <img src="<?php echo s((string) $order['intake_signature_data']); ?>" alt="Firma recepción" class="max-h-40 w-auto object-contain">
                </div>
            </div>
        <?php endif; ?>
    </section>

    </section>
    <?php endif; ?>

    <?php
        $activeFindings = array_values(array_filter($findings, static fn(array $finding): bool => !in_array((string) ($finding['status'] ?? 'open'), ['resolved', 'not_reproducible'], true)));
        $severityToneClasses = [
            'info' => 'border-slate-400/30 bg-slate-500/10 text-slate-700',
            'low' => 'border-blue-500/30 bg-blue-500/10 text-blue-700',
            'medium' => 'border-yellow-500/30 bg-yellow-500/10 text-yellow-700',
            'high' => 'border-orange-500/30 bg-orange-500/10 text-orange-700',
            'critical' => 'border-red-500/30 bg-red-500/10 text-red-700',
        ];
        $statusToneClasses = [
            'open' => 'border-red-500/30 bg-red-500/10 text-red-700',
            'in_progress' => 'border-amber-500/30 bg-amber-500/10 text-amber-700',
            'resolved' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700',
            'not_reproducible' => 'border-secondary/20 bg-neutral text-secondary',
        ];
    ?>
    <?php if ($gtEmbedShow('diagnostico')): ?>
    <section id="gt-order-panel-diagnostico-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-diagnostico-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'diagnostico' ? '' : 'hidden'; ?> data-gt-vehicle-map data-vehicle-family="<?php echo s($vehicleFamily); ?>" data-vehicle-order-id="<?php echo (int) $orderId; ?>" data-vehicle-body-color="<?php echo s($vehicleBodyColor); ?>" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-5">
        <?php
        $gtotDiagCampos = ['diag_codigos' => 'Códigos de avería', 'diag_pruebas' => 'Pruebas', 'diag_mediciones' => 'Mediciones', 'diag_hipotesis' => 'Hipótesis', 'diag_causa' => 'Causa confirmada'];
        $gtotDiagCon = is_array($gtotFicha) ? array_filter($gtotDiagCampos, static fn ($k) => trim((string) ($gtotFicha[$k] ?? '')) !== '', ARRAY_FILTER_USE_KEY) : [];
        ?>
        <?php if ($gtotDiagCon !== [] && $gtEmbed === null): ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 space-y-1">
                <div class="flex items-center justify-between gap-2"><p class="label-mono text-[10px] text-secondary">Diagnosis técnica (orden de trabajo)</p><a href="admin.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>&amp;tab=diagnosis" hx-get="router.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>&amp;tab=diagnosis" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=<?php echo (int) $orderId; ?>&amp;tab=diagnosis" class="label-mono text-[10px] text-tertiary hover:underline">Editar</a></div>
                <?php foreach ($gtotDiagCon as $gtotK => $gtotL): ?><p class="text-xs text-primary"><span class="text-secondary"><?php echo s($gtotL); ?>:</span> <?php echo s((string) $gtotFicha[$gtotK]); ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <script type="application/json" data-vehicle-findings><?php echo json_encode($findings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Diagnóstico visual</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Blueprint técnico del vehículo</h3>
                <p class="text-xs text-secondary mt-1"><?php echo s(gt_vehicle_family_label($vehicleFamily)); ?> · zonas propias de este tipo de vehículo: usa la leyenda para activar una zona y revisar sus incidencias.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 rounded-md border <?php echo $activeFindings !== [] ? 'border-red-500/30 bg-red-500/10 text-red-700' : 'border-secondary/20 bg-neutral text-secondary'; ?> px-3 py-1 label-mono text-[10px]"><span class="inline-flex h-2 w-2 rounded-full <?php echo $activeFindings !== [] ? 'bg-red-500' : 'bg-secondary/40'; ?>"></span><?php echo count($activeFindings); ?> abiertas</span>
                <span class="inline-flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-1 label-mono text-[10px] text-secondary"><span class="h-3 w-3 rounded-full border border-secondary/30" style="background-color: <?php echo s($vehicleBodyColor); ?>" aria-hidden="true"></span>Carrocería <?php echo s(strtoupper($vehicleBodyColor)); ?></span>
                <button type="button" data-vehicle-reset class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Restablecer vista</button>
            </div>
        </div>

        <div data-guia="ot-diag-mapa" class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-3">
                <div class="flex items-center justify-between gap-2 px-2 pb-2">
                    <p class="label-mono text-[10px] text-secondary">Mapa visual</p>
                    <span class="label-mono text-[9px] text-secondary"><?php echo s(in_array($vehicleFamily, ['coche', 'remolque', 'otro'], true) ? gt_vehicle_family_label($vehicleFamily) . ' · frontal ↑' : gt_vehicle_family_label($vehicleFamily) . ' · frontal →'); ?></span>
                </div>
                <div data-vehicle-canvas-stage class="relative w-full h-[48rem]">
                    <canvas data-vehicle-canvas style="width: 100%;" class="absolute inset-0 block w-full h-full rounded-md bg-surface" aria-label="Blueprint 2D del vehículo · <?php echo s(gt_vehicle_family_label($vehicleFamily)); ?>"></canvas>
                </div>
                <div data-vehicle-fallback hidden class="min-h-[48rem] rounded-md border border-dashed border-secondary/20 bg-surface px-4 py-6 flex-col items-center justify-center text-center">
                    <p class="font-display font-bold text-primary uppercase tracking-tight">Blueprint no disponible</p>
                    <p class="label-mono text-[10px] text-secondary mt-2">Usa la leyenda de zonas para consultar las incidencias técnicas.</p>
                </div>
                <p class="label-mono text-[9px] text-secondary px-2 pt-2">Verde: zona sin incidencias abiertas · Rojo: zona con fallo · Selecciona una zona desde la leyenda</p>
            </div>
            <aside data-guia="ot-diag-leyenda" class="rounded-lg border border-secondary/15 bg-neutral/20 p-4" aria-label="Leyenda de zonas técnicas del vehículo">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <p class="label-mono text-[10px] text-secondary">Leyenda · zonas técnicas</p>
                    <span data-vehicle-selection-label class="label-mono text-[9px] text-secondary">Todas</span>
                </div>
                <div class="grid grid-cols-1 gap-1.5" role="list">
                    <?php foreach ($vehicleLegendZones as $componentKey => $component): ?>
                        <?php $componentFindings = array_values(array_filter($findings, static fn(array $finding): bool => (string) ($finding['component_key'] ?? '') === $componentKey)); ?>
                        <?php $componentHasOpenFinding = (bool) array_filter($componentFindings, static fn(array $finding): bool => !in_array((string) ($finding['status'] ?? 'open'), ['resolved', 'not_reproducible'], true)); ?>
                        <button type="button" data-vehicle-component="<?php echo s($componentKey); ?>" data-vehicle-component-label="<?php echo s((string) $component['label']); ?>" data-vehicle-component-state="<?php echo $componentHasOpenFinding ? 'fault' : 'healthy'; ?>" class="flex items-center justify-between gap-2 rounded-md border border-transparent px-2.5 py-2 text-left text-xs text-primary hover:border-secondary/20 hover:bg-surface focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/30" aria-pressed="false">
                            <span class="flex items-center gap-2 min-w-0"><span data-vehicle-component-status class="inline-flex h-2 w-2 shrink-0 rounded-full <?php echo $componentHasOpenFinding ? 'bg-red-500' : 'bg-emerald-500'; ?>"></span><span class="truncate"><?php echo s((string) $component['label']); ?></span></span>
                            <span class="label-mono text-[9px] <?php echo $componentHasOpenFinding ? 'text-red-700' : 'text-emerald-700'; ?>"><?php echo $componentHasOpenFinding ? 'Con fallo' : 'Correcta'; ?></span>
                            <?php if ($componentFindings !== []): ?><span class="label-mono text-[9px] text-secondary"><?php echo count($componentFindings); ?></span><?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </aside>
        </div>

        <div class="border-t border-secondary/10 pt-5 space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Detalle asociado a la orden</p>
                    <h4 class="font-display font-bold text-primary uppercase tracking-tight">Incidencias técnicas</h4>
                    <p class="text-xs text-secondary mt-1"><?php echo $activeFindings !== [] ? 'Hay incidencias abiertas asociadas a zonas del vehículo.' : 'No hay incidencias abiertas en el vehículo.'; ?></p>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <span data-vehicle-filter-status class="label-mono text-[9px] text-secondary" aria-live="polite">Mostrando todas las zonas</span>
                    <?php if (!$isDelivered): ?><button type="button" data-guia="ot-diag-incidencia" data-gt-open-finding-modal="1" aria-haspopup="dialog" aria-controls="gt-finding-modal-<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-[10px] uppercase tracking-tight hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Registrar incidencia</button><?php endif; ?>
                </div>
            </div>

            <?php if (!$isDelivered): ?>
                <div id="gt-finding-modal-<?php echo (int) $orderId; ?>" data-gt-finding-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
                    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
                    <div class="core-pines-modal__viewport">
                        <section role="dialog" aria-modal="true" aria-labelledby="gt-finding-modal-title-<?php echo (int) $orderId; ?>" aria-describedby="gt-finding-modal-description-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                            <header class="core-pines-modal__header">
                                <div>
                                    <p class="core-pines-modal__eyebrow">Diagnóstico técnico</p>
                                    <h3 id="gt-finding-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Registrar incidencia</h3>
                                    <p id="gt-finding-modal-description-<?php echo (int) $orderId; ?>" class="core-pines-modal__description">Relaciona el síntoma con una zona concreta del blueprint del vehículo.</p>
                                </div>
                                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar registro de incidencia" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                            </header>
                            <form id="gt-finding-form-<?php echo (int) $orderId; ?>" data-gt-finding-form="1" hx-post="<?php echo s($gtOrdenAct); ?>save_finding" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                                <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                                <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4 p-5">
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="gt-finding-component-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Zona técnica</label>
                                        <select id="gt-finding-component-<?php echo (int) $orderId; ?>" name="component_key" data-vehicle-finding-zone-select="1" data-core-select data-core-select-search="true" data-core-select-placeholder="Selecciona una zona" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <option value="" selected></option>
                                            <?php foreach ($vehicleComponents as $componentKey => $component): ?><option value="<?php echo s($componentKey); ?>"><?php echo s((string) $component['label']); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block">
                                        <label for="gt-finding-severity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Severidad</label>
                                        <select id="gt-finding-severity-<?php echo (int) $orderId; ?>" name="severity" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <?php foreach ($findingSeverityOptions as $severityKey => $severityLabel): ?><option value="<?php echo s($severityKey); ?>" <?php echo $severityKey === 'medium' ? 'selected' : ''; ?>><?php echo s($severityLabel); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block">
                                        <label for="gt-finding-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
                                        <select id="gt-finding-status-<?php echo (int) $orderId; ?>" name="status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <?php foreach ($findingStatusOptions as $statusKey => $statusLabel): ?><option value="<?php echo s($statusKey); ?>"><?php echo s($statusLabel); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="gt-finding-title-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Título</label>
                                        <input id="gt-finding-title-<?php echo (int) $orderId; ?>" type="text" name="title" maxlength="180" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Vibración al frenar">
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="gt-finding-description-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Descripción técnica</label>
                                        <textarea id="gt-finding-description-<?php echo (int) $orderId; ?>" name="description" maxlength="10000" rows="4" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Síntoma, comprobación o recomendación..."></textarea>
                                    </div>
                                </div>
                                <footer class="core-pines-modal__footer">
                                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button>
                                    <button type="submit" class="core-pines-modal__primary-action">Guardar incidencia</button>
                                </footer>
                            </form>
                        </section>
                    </div>
                </div>
            <?php endif; ?>

            <div data-guia="ot-diag-lista" data-vehicle-findings-list class="space-y-3">
                <?php if ($findings === []): ?><p data-vehicle-empty-findings class="label-mono text-[10px] text-secondary rounded-md border border-dashed border-secondary/15 bg-neutral/20 px-4 py-6 text-center">Todavía no hay incidencias técnicas asociadas.</p><?php endif; ?>
                <?php foreach ($findings as $finding): ?>
                    <?php
                        $findingId = (int) ($finding['id'] ?? 0);
                        $componentKey = (string) ($finding['component_key'] ?? '');
                        $componentLabel = (string) ($vehicleLegendZones[$componentKey]['label'] ?? gt_vehicle_component_label_any($componentKey));
                        $findingSeverity = (string) ($finding['severity'] ?? 'medium');
                        $findingStatus = (string) ($finding['status'] ?? 'open');
                        $severityClass = $severityToneClasses[$findingSeverity] ?? $severityToneClasses['medium'];
                        $statusClass = $statusToneClasses[$findingStatus] ?? $statusToneClasses['open'];
                    ?>
                    <article data-vehicle-finding data-finding-component="<?php echo s($componentKey); ?>" class="rounded-lg border border-secondary/10 bg-neutral/20 p-4 space-y-3">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2"><p class="text-sm font-bold text-primary"><?php echo s((string) ($finding['title'] ?? 'Incidencia')); ?></p><span class="label-mono text-[9px] rounded border px-2 py-1 <?php echo $severityClass; ?>"><?php echo s($findingSeverityOptions[$findingSeverity] ?? $findingSeverity); ?></span><span class="label-mono text-[9px] rounded border px-2 py-1 <?php echo $statusClass; ?>"><?php echo s($findingStatusOptions[$findingStatus] ?? $findingStatus); ?></span></div>
                                <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($componentLabel); ?> · #<?php echo $findingId; ?><?php if (!empty($finding['updated_at'])): ?> · <?php echo s((string) $finding['updated_at']); ?><?php endif; ?></p>
                            </div>
                            <?php if (!$isDelivered): ?><form hx-post="<?php echo s($gtOrdenAct); ?>delete_finding" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar esta incidencia técnica?" class="shrink-0"><input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><input type="hidden" name="finding_id" value="<?php echo $findingId; ?>"><button type="submit" class="px-2.5 py-1.5 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px] uppercase hover:bg-red-500/10">Eliminar</button></form><?php endif; ?>
                        </div>
                        <?php if ((string) ($finding['description'] ?? '') !== ''): ?><p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) $finding['description']); ?></p><?php endif; ?>
                        <?php if (!$isDelivered): ?>
                            <details class="border-t border-secondary/10 pt-3"><summary class="cursor-pointer label-mono text-[9px] text-tertiary uppercase">Editar incidencia</summary>
                                <form hx-post="<?php echo s($gtOrdenAct); ?>save_finding" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 items-end mt-3">
                                    <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><input type="hidden" name="finding_id" value="<?php echo $findingId; ?>">
                                    <div><label for="gt-finding-edit-component-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Zona</label><select id="gt-finding-edit-component-<?php echo $findingId; ?>" name="component_key" data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($vehicleComponents + ($vehicleLegacyZones[$componentKey] ?? null ? [$componentKey => $vehicleLegacyZones[$componentKey]] : []) as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $componentKey ? 'selected' : ''; ?>><?php echo s((string) $option['label']); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="gt-finding-edit-severity-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Severidad</label><select id="gt-finding-edit-severity-<?php echo $findingId; ?>" name="severity" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($findingSeverityOptions as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $findingSeverity ? 'selected' : ''; ?>><?php echo s($option); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="gt-finding-edit-status-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Estado</label><select id="gt-finding-edit-status-<?php echo $findingId; ?>" name="status" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($findingStatusOptions as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $findingStatus ? 'selected' : ''; ?>><?php echo s($option); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="gt-finding-edit-title-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Título</label><input id="gt-finding-edit-title-<?php echo $findingId; ?>" type="text" name="title" maxlength="180" required value="<?php echo s((string) ($finding['title'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>"></div>
                                    <div class="md:col-span-2 xl:col-span-3"><label for="gt-finding-edit-description-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Descripción</label><textarea id="gt-finding-edit-description-<?php echo $findingId; ?>" name="description" maxlength="10000" rows="2" class="<?php echo s(ui_field_classes('textarea', 'sm')); ?>"><?php echo s((string) ($finding['description'] ?? '')); ?></textarea></div>
                                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Guardar cambios</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($gtEmbedShow('piezas')): ?>
    <section id="gt-order-panel-piezas-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-piezas-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'piezas' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
        <div class="flex items-center justify-between gap-3 mb-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Piezas y aprovisionamiento</h3>
                <p class="label-mono text-[9px] text-secondary mt-1">Registra coste, estado de compra, proveedor y seguimiento de cada pieza.</p>
            </div>
            <?php
            $pendingPartsCount = 0;
            $erpPurchasablePartsCount = 0;
            foreach ($parts as $partRow) {
                $supplyStatus = (string) ($partRow['supply_status'] ?? 'stock');
                if (in_array($supplyStatus, ['to_order', 'ordered'], true)) {
                    $pendingPartsCount++;
                }
                if ($supplyStatus === 'to_order'
                    && (int) ($partRow['erp_product_id'] ?? 0) > 0
                    && (int) ($partRow['erp_supplier_id'] ?? 0) > 0
                    && (int) ($partRow['erp_purchase_order_line_id'] ?? 0) <= 0
                ) {
                    $erpPurchasablePartsCount++;
                }
            }
            ?>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo count($parts); ?> <?php echo count($parts) === 1 ? 'pieza' : 'piezas'; ?></span>
                <span class="inline-flex items-center gap-2 rounded-md border px-3 py-1 text-[10px] label-mono <?php echo $pendingPartsCount > 0 ? 'border-amber-500/30 bg-amber-500/10 text-amber-700' : 'border-secondary/20 bg-neutral text-secondary'; ?>">
                    <span class="inline-flex h-2 w-2 rounded-full <?php echo $pendingPartsCount > 0 ? 'bg-amber-500' : 'bg-secondary/40'; ?>"></span>
                    Pendientes: <?php echo (int) $pendingPartsCount; ?>
                </span>
                <?php if ($gtMostrarPuenteErp && $hasErpPurchases): ?>
                    <span class="inline-flex items-center gap-2 rounded-md border px-3 py-1 text-[10px] label-mono <?php echo $erpPurchasablePartsCount > 0 ? 'border-sky-500/30 bg-sky-500/10 text-sky-700' : 'border-secondary/20 bg-neutral text-secondary'; ?>">
                        <span class="inline-flex h-2 w-2 rounded-full <?php echo $erpPurchasablePartsCount > 0 ? 'bg-sky-500' : 'bg-secondary/40'; ?>"></span>
                        Comprables ERP: <?php echo (int) $erpPurchasablePartsCount; ?>
                    </span>
                <?php endif; ?>
                <?php if (!$isDelivered): ?><button type="button" data-guia="ot-piezas-anadir" data-gt-open-part-modal="1" aria-haspopup="dialog" aria-controls="gt-part-modal-<?php echo (int) $orderId; ?>" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[9px] uppercase transition-colors hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Añadir pieza</button><?php endif; ?>
            </div>
        </div>
        <?php if ($gtMostrarPuenteErp && !$isDelivered && $hasErpPurchases && $erpWarehouses !== []): ?>
            <div class="rounded-lg border border-sky-500/20 bg-sky-500/5 p-4 mb-4">
                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Puente ERP</p>
                        <h4 class="font-display font-bold text-primary uppercase tracking-tight">Enviar piezas pendientes a Compras ERP</h4>
                        <p class="text-sm text-secondary mt-1">Genera pedidos ERP agrupados por proveedor para piezas Pendiente de pedir que ya tengan producto ERP y proveedor ERP.</p>
                    </div>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>create_erp_purchase_orders" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[minmax(0,260px)_auto] gap-3 items-end">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <label class="core-form-field ui-field-block">
                            <span class="<?php echo s(ui_field_label_classes()); ?>">Almacén ERP destino *</span>
                            <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén ERP" class="<?php echo s(ui_field_classes('select')); ?>">
                                <option value="">Selecciona almacén ERP</option>
                                <?php foreach ($erpWarehouses as $warehouseRow): ?>
                                    <option value="<?php echo (int) ($warehouseRow['id'] ?? 0); ?>"><?php echo s((string) ($warehouseRow['name'] ?? '') . ' · ' . (string) ($warehouseRow['code'] ?? '')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="px-4 py-2 rounded-md bg-primary text-white font-display font-bold text-sm uppercase tracking-tight <?php echo $erpPurchasablePartsCount <= 0 ? 'opacity-50 pointer-events-none' : ''; ?>">
                            Crear pedidos ERP
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        <?php if (!$isDelivered): ?>
        <div id="gt-part-modal-<?php echo (int) $orderId; ?>" data-gt-part-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="gt-part-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Aprovisionamiento</p>
                            <h3 id="gt-part-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Añadir pieza</h3>
                            <p class="core-pines-modal__description">Registra la línea, su proveedor y el seguimiento de llegada sin ocupar la lista.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar alta de pieza" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>save_part" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-cat-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza del catálogo</label><select id="gt-part-cat-<?php echo (int) $orderId; ?>" name="cat_pieza_id" data-core-select data-core-select-placeholder="Buscar por referencia o nombre (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin catálogo (pieza libre)</option><?php foreach ($gtCatPiezas as $gtCat): ?><option value="<?php echo (int) $gtCat['id']; ?>" data-part-name="<?php echo s((string) $gtCat['nombre']); ?>" data-cost="<?php echo $gtpCostes ? s((string) gtcat_coste_referencia($pdo, $gtCat)) : ''; ?>" data-price="<?php echo s((string) $gtCat['pvp']); ?>" data-ref="<?php echo s((string) ($gtCat['ref_proveedor'] ?? '')); ?>" data-supplier="<?php echo (int) ($gtCat['proveedor_id'] ?? 0); ?>"><?php echo s((string) $gtCat['referencia'] . ' · ' . (string) $gtCat['nombre'] . ((int) $gtCat['es_servicio'] === 1 ? ' · servicio' : ' · stock ' . gtinv_cant($gtCat['stock_actual']))); ?></option><?php endforeach; ?></select></div>
                            <?php if ($hasErpCatalog): ?>                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-product-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Producto ERP</label><select id="gt-part-product-<?php echo (int) $orderId; ?>" name="erp_product_id" data-core-select data-core-select-placeholder="Producto ERP (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Producto ERP (opcional)</option><?php foreach ($erpProducts as $erpProduct): ?><option value="<?php echo (int) ($erpProduct['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($erpProduct['name'] ?? '')); ?>" data-cost="<?php echo $gtpCostes ? s((string) ($erpProduct['price_cost'] ?? '0')) : ''; ?>" data-price="<?php echo s((string) ($erpProduct['price_sale'] ?? '0')); ?>" data-sku="<?php echo s((string) ($erpProduct['sku'] ?? '')); ?>"><?php echo s((string) ($erpProduct['name'] ?? '') . ' · ' . (string) ($erpProduct['sku'] ?? '')); ?></option><?php endforeach; ?></select></div><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-name-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza</label><input id="gt-part-name-<?php echo (int) $orderId; ?>" type="text" name="part_name" required placeholder="Nombre de la pieza" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-quantity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Cantidad</label><input id="gt-part-quantity-<?php echo (int) $orderId; ?>" type="number" name="quantity" min="0.01" step="0.01" required placeholder="1" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <?php if ($gtpCostes): ?><div class="core-pines-modal__field ui-field-block"><label for="gt-part-cost-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Coste unitario</label><input id="gt-part-cost-<?php echo (int) $orderId; ?>" type="number" name="unit_cost" min="0" step="0.01" placeholder="0,00" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><?php else: ?><input id="gt-part-cost-<?php echo (int) $orderId; ?>" type="hidden" name="unit_cost" value=""><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-price-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Precio unitario</label><input id="gt-part-price-<?php echo (int) $orderId; ?>" type="number" name="unit_price" min="0" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="0,00" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-part-dto-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Dto. %</label><input id="gt-part-dto-<?php echo (int) $orderId; ?>" type="number" name="descuento_pct" min="0" max="100" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="0" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor</label><select id="gt-part-supplier-<?php echo (int) $orderId; ?>" name="supplier_id" data-core-select data-core-select-placeholder="Proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor libre</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) ($supplier['id'] ?? 0); ?>"><?php echo s((string) ($supplier['name'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <?php if ($hasErpPurchases): ?><div class="core-pines-modal__field ui-field-block"><label for="gt-part-erp-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor ERP</label><select id="gt-part-erp-supplier-<?php echo (int) $orderId; ?>" name="erp_supplier_id" data-core-select data-core-select-placeholder="Proveedor ERP" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor ERP (opcional)</option><?php foreach ($erpSuppliers as $erpSupplier): ?><option value="<?php echo (int) ($erpSupplier['id'] ?? 0); ?>"><?php echo s((string) ($erpSupplier['name'] ?? '') . ' · ' . (string) ($erpSupplier['supplier_code'] ?? '')); ?></option><?php endforeach; ?></select></div><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-reference-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Referencia</label><input id="gt-part-reference-<?php echo (int) $orderId; ?>" type="text" name="supplier_reference" placeholder="Referencia del proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado de suministro</label><select id="gt-part-status-<?php echo (int) $orderId; ?>" name="supply_status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($partSupplyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-expected-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Llegada prevista</label><input id="gt-part-expected-<?php echo (int) $orderId; ?>" type="text" name="expected_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Llegada prevista" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-notes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Notas de aprovisionamiento</label><input id="gt-part-notes-<?php echo (int) $orderId; ?>" type="text" name="supply_notes" placeholder="Notas de aprovisionamiento" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 self-end" data-core-form-choice-compat="compact"><input type="checkbox" name="is_public" value="1" checked class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Público</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Añadir pieza</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$isDelivered): ?>
        <div id="gt-part-edit-modal-<?php echo (int) $orderId; ?>" data-gt-part-edit-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="gt-part-edit-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Aprovisionamiento</p>
                            <h3 id="gt-part-edit-modal-title-<?php echo (int) $orderId; ?>" data-gt-part-edit-title="1" class="core-pines-modal__title">Editar pieza</h3>
                            <p class="core-pines-modal__description">Actualiza esta línea sin abrir formularios dentro de la tarjeta.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de pieza" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>update_part" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <input type="hidden" name="part_id" id="gt-part-edit-id-<?php echo (int) $orderId; ?>" value="0">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-edit-cat-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza del catálogo</label><select id="gt-part-edit-cat-<?php echo (int) $orderId; ?>" name="cat_pieza_id" data-core-select data-core-select-placeholder="Buscar por referencia o nombre (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin catálogo (pieza libre)</option><?php foreach ($gtCatPiezas as $gtCat): ?><option value="<?php echo (int) $gtCat['id']; ?>" data-part-name="<?php echo s((string) $gtCat['nombre']); ?>" data-cost="<?php echo $gtpCostes ? s((string) gtcat_coste_referencia($pdo, $gtCat)) : ''; ?>" data-price="<?php echo s((string) $gtCat['pvp']); ?>" data-ref="<?php echo s((string) ($gtCat['ref_proveedor'] ?? '')); ?>" data-supplier="<?php echo (int) ($gtCat['proveedor_id'] ?? 0); ?>"><?php echo s((string) $gtCat['referencia'] . ' · ' . (string) $gtCat['nombre'] . ((int) $gtCat['es_servicio'] === 1 ? ' · servicio' : ' · stock ' . gtinv_cant($gtCat['stock_actual']))); ?></option><?php endforeach; ?></select></div>
                            <?php if ($hasErpCatalog): ?>                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-edit-product-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Producto ERP</label><select id="gt-part-edit-product-<?php echo (int) $orderId; ?>" name="erp_product_id" data-core-select data-core-select-placeholder="Producto ERP (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin vínculo ERP</option><?php foreach ($erpProducts as $erpProduct): ?><option value="<?php echo (int) ($erpProduct['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($erpProduct['name'] ?? '')); ?>" data-cost="<?php echo $gtpCostes ? s((string) ($erpProduct['price_cost'] ?? '0')) : ''; ?>" data-price="<?php echo s((string) ($erpProduct['price_sale'] ?? '0')); ?>" data-sku="<?php echo s((string) ($erpProduct['sku'] ?? '')); ?>"><?php echo s((string) ($erpProduct['name'] ?? '') . ' · ' . (string) ($erpProduct['sku'] ?? '')); ?></option><?php endforeach; ?></select></div><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-edit-name-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza</label><input id="gt-part-edit-name-<?php echo (int) $orderId; ?>" type="text" name="part_name" required placeholder="Nombre de la pieza" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-quantity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Cantidad</label><input id="gt-part-edit-quantity-<?php echo (int) $orderId; ?>" type="number" name="quantity" min="0.01" step="0.01" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <?php if ($gtpCostes): ?><div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-cost-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Coste unitario</label><input id="gt-part-edit-cost-<?php echo (int) $orderId; ?>" type="number" name="unit_cost" min="0" step="0.01" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><?php else: ?><input id="gt-part-edit-cost-<?php echo (int) $orderId; ?>" type="hidden" name="unit_cost" value=""><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-price-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Precio unitario</label><input id="gt-part-edit-price-<?php echo (int) $orderId; ?>" type="number" name="unit_price" min="0" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-dto-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Dto. %</label><input id="gt-part-edit-dto-<?php echo (int) $orderId; ?>" type="number" name="descuento_pct" min="0" max="100" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="0" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor</label><select id="gt-part-edit-supplier-<?php echo (int) $orderId; ?>" name="supplier_id" data-core-select data-core-select-placeholder="Proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor libre</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) ($supplier['id'] ?? 0); ?>"><?php echo s((string) ($supplier['name'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <?php if ($hasErpPurchases): ?><div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-erp-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor ERP</label><select id="gt-part-edit-erp-supplier-<?php echo (int) $orderId; ?>" name="erp_supplier_id" data-core-select data-core-select-placeholder="Proveedor ERP" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin proveedor ERP</option><?php foreach ($erpSuppliers as $erpSupplier): ?><option value="<?php echo (int) ($erpSupplier['id'] ?? 0); ?>"><?php echo s((string) ($erpSupplier['name'] ?? '') . ' · ' . (string) ($erpSupplier['supplier_code'] ?? '')); ?></option><?php endforeach; ?></select></div><?php endif; ?>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-reference-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Referencia</label><input id="gt-part-edit-reference-<?php echo (int) $orderId; ?>" type="text" name="supplier_reference" placeholder="Referencia del proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado de suministro</label><select id="gt-part-edit-status-<?php echo (int) $orderId; ?>" name="supply_status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($partSupplyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-part-edit-expected-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Llegada prevista</label><input id="gt-part-edit-expected-<?php echo (int) $orderId; ?>" type="text" name="expected_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Llegada prevista" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="gt-part-edit-notes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Notas de aprovisionamiento</label><input id="gt-part-edit-notes-<?php echo (int) $orderId; ?>" type="text" name="supply_notes" placeholder="Notas de aprovisionamiento" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 self-end" data-core-form-choice-compat="compact"><input id="gt-part-edit-public-<?php echo (int) $orderId; ?>" type="checkbox" name="is_public" value="1" class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Público</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Guardar cambios</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <div class="space-y-2">
            <?php if (empty($parts)): ?><p class="label-mono text-[10px] text-secondary">Sin piezas registradas.</p><?php endif; ?>
            <?php foreach ($parts as $p): ?>
                <?php $line = ((float) ($p['quantity'] ?? 0)) * ((float) ($p['unit_price'] ?? 0)); ?>
                <?php $partSupplyStatus = (string) ($p['supply_status'] ?? 'stock'); ?>
                <?php $partSupplyLabel = $partSupplyStatusOptions[$partSupplyStatus] ?? 'En stock'; ?>
                <article data-gt-part-card="1" class="rounded-md border border-secondary/10 bg-neutral/30 p-3 space-y-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold text-primary"><?php echo s((string) $p['part_name']); ?></p>
                            <p class="label-mono text-[9px] text-secondary">
                                Cant: <?php echo number_format((float) ($p['quantity'] ?? 0), 2); ?>
                                <?php if ($gtpCostes): ?>· Coste: <?php echo number_format((float) ($p['unit_cost'] ?? 0), 2); ?><?php endif; ?>
                                · PVP: <?php echo number_format((float) ($p['unit_price'] ?? 0), 2); ?><?php if ((float) ($p['descuento_pct'] ?? 0) > 0): ?> · Dto. <?php echo s(rtrim(rtrim(number_format((float) $p['descuento_pct'], 2, ',', ''), '0'), ',')); ?> %<?php endif; ?>
                                · <?php echo (int) ($p['is_public'] ?? 0) === 1 ? 'PUBLICO' : 'INTERNO'; ?>
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <?php $gtCatP = $gtCatIndex[(int) ($p['cat_pieza_id'] ?? 0)] ?? null; if ($gtCatP !== null): ?>
                                    <a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $gtCatP['id']]); ?> class="label-mono text-[10px] text-tertiary hover:underline">Catálogo: <?php echo s((string) $gtCatP['referencia']); ?></a>
                                    <?php if ((int) $gtCatP['es_servicio'] === 0): ?><span class="label-mono text-[10px] text-secondary">Stock: <?php echo s(gtinv_cant($gtCatP['stock_actual'])); ?></span><?php endif; ?>
                                    <?php if ((float) ($p['alm_descontado'] ?? 0) > 0): ?><span class="label-mono text-[10px] text-emerald-700">Descontado del almacén: <?php echo s(gtinv_cant($p['alm_descontado'])); ?></span><?php elseif (($p['alm_origen'] ?? '') === 'pedido'): ?><span class="label-mono text-[10px] text-secondary">Bajo pedido</span><?php endif; ?>
                                <?php endif; ?>
                                <?php if ((int) ($p['erp_product_id'] ?? 0) > 0): ?>
                                    <span class="label-mono text-[10px] text-secondary">ERP: <?php echo s((string) (($p['erp_product_sku'] ?? '') !== '' ? $p['erp_product_sku'] : ('#' . (int) ($p['erp_product_id'] ?? 0)))); ?></span>
                                    <span class="label-mono text-[10px] text-secondary">Stock ERP: <?php echo number_format((float) ($erpStockIndex[(int) ($p['erp_product_id'] ?? 0)] ?? 0), 2); ?></span>
                                <?php endif; ?>
                                <?php if ((int) ($p['erp_supplier_id'] ?? 0) > 0): ?>
                                    <span class="label-mono text-[10px] text-secondary">Prov. ERP: <?php echo s((string) (($erpSuppliersById[(int) ($p['erp_supplier_id'] ?? 0)]['name'] ?? '') !== '' ? $erpSuppliersById[(int) ($p['erp_supplier_id'] ?? 0)]['name'] : ('#' . (int) ($p['erp_supplier_id'] ?? 0)))); ?></span>
                                <?php endif; ?>
                                <?php if ((int) ($p['erp_purchase_order_id'] ?? 0) > 0): ?>
                                    <span class="label-mono text-[10px] text-secondary">Pedido ERP: #<?php echo (int) ($p['erp_purchase_order_id'] ?? 0); ?></span>
                                <?php endif; ?>
                                <span class="inline-flex items-center gap-2 rounded-md border px-2 py-1 text-[10px] label-mono <?php
                                    echo match ($partSupplyStatus) {
                                        'to_order' => 'border-red-500/30 bg-red-500/10 text-red-700',
                                        'ordered' => 'border-amber-500/30 bg-amber-500/10 text-amber-700',
                                        'received' => 'border-sky-500/30 bg-sky-500/10 text-sky-700',
                                        'installed' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700',
                                        'cancelled' => 'border-secondary/20 bg-neutral text-secondary',
                                        default => 'border-secondary/20 bg-neutral text-secondary',
                                    };
                                ?>">
                                    <span class="inline-flex h-2 w-2 rounded-full <?php
                                        echo match ($partSupplyStatus) {
                                            'to_order' => 'bg-red-500',
                                            'ordered' => 'bg-amber-500',
                                            'received' => 'bg-sky-500',
                                            'installed' => 'bg-emerald-500',
                                            default => 'bg-secondary/40',
                                        };
                                    ?>"></span>
                                    <?php echo s($partSupplyLabel); ?>
                                </span>
                                <?php if ((string) ($p['supplier_name'] ?? '') !== ''): ?>
                                    <span class="label-mono text-[10px] text-secondary">Proveedor: <?php echo s((string) $p['supplier_name']); ?></span>
                                <?php endif; ?>
                                <?php $gtcmpPedidoPieza = $gtcmpPedidosOrden[(int) ($p['id'] ?? 0)] ?? null; if ($gtcmpPedidoPieza !== null): ?>
                                    <span class="label-mono text-[10px] text-secondary">Nº de pedido: <?php echo gtcmp_enlace_pedido($gtcmpPedidoPieza); ?> · <?php echo s(gtcmp_estado($gtcmpPedidoPieza['status'])[0]); ?></span>
                                <?php elseif (in_array($partSupplyStatus, ['to_order', 'ordered'], true)): ?>
                                    <a href="admin.php?view=gt_pedidos&amp;q=<?php echo s(rawurlencode((string) ($order['public_code'] ?? ''))); ?>" hx-get="router.php?view=gt_pedidos&amp;q=<?php echo s(rawurlencode((string) ($order['public_code'] ?? ''))); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gt_pedidos&amp;q=<?php echo s(rawurlencode((string) ($order['public_code'] ?? ''))); ?>" class="label-mono text-[10px] text-tertiary hover:underline">Pedidos de piezas</a>
                                <?php endif; ?>
                                <?php if ((string) ($p['expected_at'] ?? '') !== ''): ?>
                                    <span class="label-mono text-[10px] text-secondary">Prevista: <?php echo s((string) $p['expected_at']); ?></span>
                                <?php endif; ?>
                                <?php if ((string) ($p['ordered_at'] ?? '') !== ''): ?>
                                    <span class="label-mono text-[10px] text-secondary">Pedida: <?php echo s((string) $p['ordered_at']); ?></span>
                                <?php endif; ?>
                                <?php if ((string) ($p['received_at'] ?? '') !== ''): ?>
                                    <span class="label-mono text-[10px] text-secondary">Recibida: <?php echo s((string) $p['received_at']); ?></span>
                                <?php endif; ?>
                                <?php if ((string) ($p['installed_at'] ?? '') !== ''): ?>
                                    <span class="label-mono text-[10px] text-secondary">Montada: <?php echo s((string) $p['installed_at']); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ((string) ($p['supply_notes'] ?? '') !== ''): ?>
                                <p class="label-mono text-[9px] text-secondary mt-2"><?php echo s((string) $p['supply_notes']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="flex shrink-0 items-start gap-2">
                            <p class="text-sm font-bold text-primary whitespace-nowrap"><?php echo number_format($line, 2); ?> EUR</p>
                            <?php if (!$isDelivered): ?>
                                <button type="button" data-gt-open-part-edit="1" data-part-id="<?php echo (int) ($p['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($p['part_name'] ?? '')); ?>" data-quantity="<?php echo s((string) ($p['quantity'] ?? '1')); ?>" data-unit-cost="<?php echo $gtpCostes ? s((string) ($p['unit_cost'] ?? '0')) : ''; ?>" data-unit-price="<?php echo s((string) ($p['unit_price'] ?? '0')); ?>" data-descuento="<?php echo s((string) (float) ($p['descuento_pct'] ?? 0)); ?>" data-erp-product-id="<?php echo (int) ($p['erp_product_id'] ?? 0); ?>" data-cat-pieza-id="<?php echo (int) ($p['cat_pieza_id'] ?? 0); ?>" data-supplier-id="<?php echo (int) ($p['supplier_id'] ?? 0); ?>" data-erp-supplier-id="<?php echo (int) ($p['erp_supplier_id'] ?? 0); ?>" data-supplier-reference="<?php echo s((string) ($p['supplier_reference'] ?? '')); ?>" data-supply-status="<?php echo s($partSupplyStatus); ?>" data-expected-at="<?php echo s((string) ($p['expected_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $p['expected_at'], 0, 16)) : ''); ?>" data-supply-notes="<?php echo s((string) ($p['supply_notes'] ?? '')); ?>" data-is-public="<?php echo (int) ($p['is_public'] ?? 0) === 1 ? '1' : '0'; ?>" aria-haspopup="dialog" aria-controls="gt-part-edit-modal-<?php echo (int) $orderId; ?>" data-core-pines-tooltip="1" data-tooltip-content="Editar pieza" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-tertiary/10 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><i <?php echo core_icon_attrs('pencil', 'h-4 w-4'); ?>></i><span class="sr-only">Editar pieza</span></button>
                                <button type="button" hx-post="<?php echo s($gtOrdenAct); ?>delete_part" hx-target="#main-content" hx-swap="innerHTML" hx-vals='{"work_order_id":"<?php echo (int) $orderId; ?>","part_id":"<?php echo (int) ($p['id'] ?? 0); ?>"}' hx-confirm="¿Eliminar esta pieza de la orden?" data-core-pines-tooltip="1" data-tooltip-content="Eliminar pieza" aria-label="Eliminar pieza" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-red-500/10 hover:text-red-700 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500/40"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i><span class="sr-only">Eliminar pieza</span></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($gtEmbedShow('labor')): ?>
    <section id="gt-order-panel-labor-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-labor-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'labor' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Mano de obra</h3>
                <p class="label-mono text-[9px] text-secondary mt-1">Registra únicamente el tiempo dedicado y la visibilidad de cada trabajo.</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo count($labor); ?> <?php echo count($labor) === 1 ? 'línea' : 'líneas'; ?></span>
                <?php if (!$isDelivered): ?><button type="button" data-guia="ot-mo-anadir" data-gt-open-labor-modal="1" aria-haspopup="dialog" aria-controls="gt-labor-modal-<?php echo (int) $orderId; ?>" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[9px] uppercase transition-colors hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Añadir mano de obra</button><?php endif; ?>
            </div>
        </div>
        <?php if (!$isDelivered): ?>
        <div id="gt-labor-modal-<?php echo (int) $orderId; ?>" data-gt-labor-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="gt-labor-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Operativa</p>
                            <h3 id="gt-labor-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Añadir mano de obra</h3>
                            <p class="core-pines-modal__description">Registra el tiempo dedicado a esta tarea para el seguimiento interno del taller.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar alta de mano de obra" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>save_labor" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="core-pines-modal__field ui-field-block sm:col-span-2"><label for="gt-labor-concept-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Concepto</label><input id="gt-labor-concept-<?php echo (int) $orderId; ?>" type="text" name="concept" required placeholder="Ej. Revisión de arranque" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-labor-minutes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Minutos</label><input id="gt-labor-minutes-<?php echo (int) $orderId; ?>" type="number" name="minutes" min="1" required placeholder="60" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-labor-rate-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Tarifa €/h</label><input id="gt-labor-rate-<?php echo (int) $orderId; ?>" type="number" name="hourly_rate" min="0" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="<?php echo s(number_format($gtLaborTarifa, 2, ',', '')); ?> (del taller)" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-labor-dto-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Dto. %</label><input id="gt-labor-dto-<?php echo (int) $orderId; ?>" type="number" name="descuento_pct" min="0" max="100" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="0" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 sm:col-span-2" data-core-form-choice-compat="compact"><input type="checkbox" name="is_public" value="1" checked class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Visible para el cliente</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Añadir mano de obra</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$isDelivered): ?>
        <div id="gt-labor-edit-modal-<?php echo (int) $orderId; ?>" data-gt-labor-edit-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="gt-labor-edit-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Operativa</p>
                            <h3 id="gt-labor-edit-modal-title-<?php echo (int) $orderId; ?>" data-gt-labor-edit-title="1" class="core-pines-modal__title">Editar mano de obra</h3>
                            <p class="core-pines-modal__description">Actualiza la tarea sin convertir la tarjeta en un formulario inline.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de mano de obra" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="<?php echo s($gtOrdenAct); ?>update_labor" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <input type="hidden" name="labor_id" id="gt-labor-edit-id-<?php echo (int) $orderId; ?>" value="0">
                        <div class="core-pines-modal__body grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="core-pines-modal__field ui-field-block sm:col-span-2"><label for="gt-labor-edit-concept-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Concepto</label><input id="gt-labor-edit-concept-<?php echo (int) $orderId; ?>" type="text" name="concept" required placeholder="Ej. Revisión de arranque" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="gt-labor-edit-minutes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Minutos</label><input id="gt-labor-edit-minutes-<?php echo (int) $orderId; ?>" type="number" name="minutes" min="1" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-labor-edit-rate-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Tarifa €/h</label><input id="gt-labor-edit-rate-<?php echo (int) $orderId; ?>" type="number" name="hourly_rate" min="0" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div><div class="core-pines-modal__field ui-field-block"><label for="gt-labor-edit-dto-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Dto. %</label><input id="gt-labor-edit-dto-<?php echo (int) $orderId; ?>" type="number" name="descuento_pct" min="0" max="100" step="0.01" <?php echo $gtpPrecios ? '' : 'readonly title="Lo valora administración" tabindex="-1"'; ?> placeholder="0" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2" data-core-form-choice-compat="compact"><input id="gt-labor-edit-public-<?php echo (int) $orderId; ?>" type="checkbox" name="is_public" value="1" class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Visible para el cliente</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Guardar cambios</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <div class="space-y-2">
            <?php if (empty($labor)): ?><p class="label-mono text-[10px] text-secondary">Sin mano de obra registrada.</p><?php endif; ?>
            <?php foreach ($labor as $l): ?>
                <article data-gt-labor-card="1" class="rounded-md border border-secondary/10 bg-neutral/30 p-3 space-y-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold text-primary"><?php echo s((string) $l['concept']); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo (int) ($l['minutes'] ?? 0); ?> min · <?php echo number_format((float) ($l['hourly_rate'] ?? 0), 2, ',', '.'); ?> €/h<?php if ((float) ($l['descuento_pct'] ?? 0) > 0): ?> · Dto. <?php echo s(rtrim(rtrim(number_format((float) $l['descuento_pct'], 2, ',', ''), '0'), ',')); ?> %<?php endif; ?> · <?php echo number_format((int) ($l['minutes'] ?? 0) / 60 * (float) ($l['hourly_rate'] ?? 0) * (1 - (float) ($l['descuento_pct'] ?? 0) / 100), 2, ',', '.'); ?> € · <?php echo (int) ($l['is_public'] ?? 0) === 1 ? 'PUBLICO' : 'INTERNO'; ?></p>
                        </div>
                        <div class="flex shrink-0 items-start gap-2">
                            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] whitespace-nowrap"><?php echo (int) ($l['minutes'] ?? 0); ?> min</span>
                            <?php if (!$isDelivered): ?>
                                <button type="button" data-gt-open-labor-edit="1" data-labor-id="<?php echo (int) ($l['id'] ?? 0); ?>" data-hourly-rate="<?php echo s((string) (float) ($l['hourly_rate'] ?? 0)); ?>" data-descuento="<?php echo s((string) (float) ($l['descuento_pct'] ?? 0)); ?>" data-concept="<?php echo s((string) ($l['concept'] ?? '')); ?>" data-minutes="<?php echo (int) ($l['minutes'] ?? 0); ?>" data-is-public="<?php echo (int) ($l['is_public'] ?? 0) === 1 ? '1' : '0'; ?>" aria-haspopup="dialog" aria-controls="gt-labor-edit-modal-<?php echo (int) $orderId; ?>" data-core-pines-tooltip="1" data-tooltip-content="Editar mano de obra" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-tertiary/10 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><i <?php echo core_icon_attrs('pencil', 'h-4 w-4'); ?>></i><span class="sr-only">Editar mano de obra</span></button>
                                <button type="button" hx-post="<?php echo s($gtOrdenAct); ?>delete_labor" hx-target="#main-content" hx-swap="innerHTML" hx-vals='{"work_order_id":"<?php echo (int) $orderId; ?>","labor_id":"<?php echo (int) ($l['id'] ?? 0); ?>"}' hx-confirm="¿Eliminar esta línea de mano de obra?" data-core-pines-tooltip="1" data-tooltip-content="Eliminar mano de obra" aria-label="Eliminar mano de obra" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-red-500/10 hover:text-red-700 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500/40"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i><span class="sr-only">Eliminar mano de obra</span></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($gtEmbedShow('historial')): ?>
    <section id="gt-order-panel-historial-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="gt-order-tab-historial-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'historial' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Seguimiento de la orden</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Timeline</h3>
            </div>
            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo count($events); ?> <?php echo count($events) === 1 ? 'evento' : 'eventos'; ?></span>
        </div>
        <div class="relative space-y-3" data-gt-order-timeline="1">
            <?php if (empty($events)): ?><p class="label-mono text-[10px] text-secondary">Sin eventos aún.</p><?php endif; ?>
            <?php foreach ($events as $e): ?>
                <?php
                $timelineEventType = strtolower(trim((string) ($e['event_type'] ?? '')));
                $timelineDescription = trim((string) ($e['description'] ?? ''));
                $timelineEventTitle = trim((string) ($e['title'] ?? ''));
                $timelineStageKey = '';
                if ($timelineEventType === 'status') {
                    $timelineStageKey = (string) ($timelineStageByLabel[mb_strtolower($timelineDescription, 'UTF-8')] ?? '');
                    if ($timelineStageKey === '' && mb_stripos($timelineEventTitle, 'recibido', 0, 'UTF-8') !== false) {
                        $timelineStageKey = 'recibido';
                    }
                }
                $timelineStyle = $timelineEventStyles[$timelineEventType] ?? $timelineEventDefault;
                if ($timelineStageKey !== '') {
                    $timelineStyle['tone'] = $timelineStageTones[$timelineStageKey] ?? $timelineStyle['tone'];
                    $timelineStyle['label'] = gt_status_label($settings, $timelineStageKey);
                }
                $timelineTone = (string) $timelineStyle['tone'];
                $timelineLabel = (string) $timelineStyle['label'];
                $timelineIcon = (string) $timelineStyle['icon'];
                $timelineVisibility = (int) ($e['is_public'] ?? 0) === 1 ? 'Público' : 'Interno';
                ?>
                <?php
                // Piloto "color donde importa mirar" (2026-09): la tarjeta de
                // evento declaraba `data-ds-tone`, que rellena la superficie
                // entera con !important y le ganaba a `bg-surface`. Con seis
                // tipos de evento, la cronologia era una lista de bandas de
                // color por CATEGORIA -Etapa, Piezas, Cobro, Nota- y ninguna
                // señalaba. El mismo tono ya viaja a las dos marcas mas
                // pequeñas de la tarjeta -el icono y la insignia, ambos
                // `data-ds-accent`-, que es donde se lee sin teñir el texto.
                ?>
                <article data-gt-timeline-event="1" data-gt-timeline-event-type="<?php echo s($timelineEventType !== '' ? $timelineEventType : 'activity'); ?>" data-gt-timeline-stage="<?php echo s($timelineStageKey !== '' ? $timelineStageKey : ''); ?>" data-ds-accent="<?php echo s($timelineTone); ?>" class="relative overflow-hidden rounded-lg border border-secondary/10 bg-surface p-4 shadow-xs transition-shadow hover:shadow-md">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span data-ds-component="icon-tile" data-ds-accent="<?php echo s($timelineTone); ?>" data-ds-accent-role="icon" class="shrink-0" aria-hidden="true"><i <?php echo core_icon_attrs($timelineIcon, 'h-4 w-4'); ?>></i></span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-primary"><?php echo s($timelineEventTitle !== '' ? $timelineEventTitle : 'Actividad de la orden'); ?></p>
                                <div class="mt-1 flex flex-wrap items-center gap-2">
                                    <span data-ds-component="badge" data-ds-accent="<?php echo s($timelineTone); ?>" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo s($timelineLabel); ?></span>
                                    <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo s($timelineVisibility); ?></span>
                                </div>
                            </div>
                        </div>
                        <time data-gt-timeline-time="1" datetime="<?php echo s((string) ($e['event_at'] ?? '')); ?>" class="label-mono shrink-0 text-[9px] text-secondary sm:text-right"><?php echo s((string) ($e['event_at'] ?? '')); ?></time>
                    </div>
                    <?php if ($timelineDescription !== ''): ?><div class="mt-3 rounded-md border border-secondary/10 bg-surface/70 px-3 py-2"><p class="text-sm text-primary"><?php echo s($timelineDescription); ?></p></div><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>
<script>
(() => {
    const root = document.querySelector('[data-gt-vehicle-map]');
    if (!root || root.dataset.gtVehicleUiBound === '1') return;
    root.dataset.gtVehicleUiBound = '1';
    const filterStatus = root.querySelector('[data-vehicle-filter-status]');
    const selectionLabel = root.querySelector('[data-vehicle-selection-label]');
    const findingItems = Array.from(root.querySelectorAll('[data-vehicle-finding]'));
    const componentButtons = Array.from(root.querySelectorAll('[data-vehicle-component]'));
    const componentLabels = new Map(componentButtons.map((button) => [button.dataset.vehicleComponent || '', button.dataset.vehicleComponentLabel || button.textContent.trim()]));
    const canvas = root.querySelector('[data-vehicle-canvas]');
    const fallback = root.querySelector('[data-vehicle-fallback]');
    const findingModal = root.querySelector('[data-gt-finding-modal="1"]');
    const findingTrigger = root.querySelector('[data-gt-open-finding-modal="1"]');
    const findingZoneSelect = root.querySelector('[data-vehicle-finding-zone-select="1"]');

    const applyFilter = (componentKey) => {
        const key = String(componentKey || '');
        findingItems.forEach((item) => {
            item.hidden = Boolean(key) && item.dataset.findingComponent !== key;
        });
        componentButtons.forEach((button) => {
            const active = (button.dataset.vehicleComponent || '') === key;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('border-tertiary/40', active);
            button.classList.toggle('bg-tertiary/10', active);
            button.classList.toggle('text-tertiary', active);
            button.classList.toggle('shadow-xs', active);
        });
        const label = key ? (componentLabels.get(key) || key) : 'Todas';
        if (filterStatus) filterStatus.textContent = key ? `Filtrando: ${label}` : 'Mostrando todas las zonas';
        if (selectionLabel) selectionLabel.textContent = label;
    };

    const selectFindingZone = (componentKey) => {
        const key = String(componentKey || '');
        if (!findingZoneSelect || !key) return;
        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
            window.CoreSelect.setValue(findingZoneSelect, key);
        } else {
            findingZoneSelect.value = key;
        }
        findingZoneSelect.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const showFallback = () => {
        canvas?.setAttribute('hidden', 'hidden');
        fallback?.classList.remove('hidden');
        fallback?.classList.add('flex');
        fallback?.removeAttribute('hidden');
    };
    let rendererPromise = null;
    const loadRendererBundle = () => {
        if (window.GestionTallerVehiculo3D?.mountAll) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const bundleScript = document.createElement('script');
            bundleScript.src = <?php echo json_encode('router.php?view=' . $gtOrdenView . '&action=vehicle_3d_bundle&v=2', JSON_UNESCAPED_SLASHES); ?>;
            bundleScript.addEventListener('load', resolve, { once: true });
            bundleScript.addEventListener('error', reject, { once: true });
            document.head.appendChild(bundleScript);
        });
    };
    const startRenderer = () => {
        if (!root.isConnected) return Promise.resolve([]);
        if (rendererPromise) return rendererPromise;
        rendererPromise = loadRendererBundle().then(() => {
            if (!window.GestionTallerVehiculo3D?.mountAll) throw new Error('El blueprint del vehículo no está disponible.');
            return Promise.resolve(window.GestionTallerVehiculo3D.mountAll(root));
        }).then((instances) => {
            const pendingComponent = root.dataset.vehiclePendingComponent || '';
            if (pendingComponent && Array.isArray(instances)) {
                instances.forEach((instance) => instance?.selectComponent?.(pendingComponent));
            }
            return instances;
        }).catch((error) => {
            showFallback();
            if (window.CorePines?.toast) window.CorePines.toast({ type: 'error', message: 'No se pudo cargar el blueprint del vehículo.' });
            console.error(error);
            return [];
        });
        return rendererPromise;
    };

    const selectComponent = (componentKey) => {
        const key = String(componentKey || '');
        root.dataset.vehiclePendingComponent = key;
        applyFilter(key);
        return startRenderer().then((instances) => {
            if (!Array.isArray(instances)) return instances;
            instances.forEach((instance) => instance?.selectComponent?.(key));
            return instances;
        });
    };

    componentButtons.forEach((button) => {
        button.addEventListener('click', () => {
            selectComponent(button.dataset.vehicleComponent || '');
        });
    });
    root.addEventListener('tr:vehicle-component-selected', (event) => applyFilter(event.detail?.componentKey || ''));

    findingTrigger?.addEventListener('click', () => {
        if (!findingModal || !window.CorePines?.openModal) return;
        const selected = root.dataset.vehicleActiveComponent || root.dataset.vehiclePendingComponent || '';
        selectFindingZone(selected);
        window.CorePines.openModal(findingModal, { initialFocus: '#gt-finding-title-<?php echo (int) $orderId; ?>' });
    });

    const diagnosisTab = document.querySelector('[data-order-tab="diagnostico"]');
    diagnosisTab?.addEventListener('click', () => window.requestAnimationFrame(() => { startRenderer(); }), { once: true });
    if (diagnosisTab?.getAttribute('aria-selected') === 'true') startRenderer();
})();
</script>
<script>
(() => {
    const root = document.querySelector('[data-gt-order-root="1"]');
    if (!root) return;
    const readActiveOrderTab = () => {
        const selectedTrigger = root.querySelector('[data-order-tab][aria-selected="true"]');
        return String(selectedTrigger?.getAttribute('data-order-tab') || root.dataset.gtOrderActiveTab || 'summary');
    };
    if (root.dataset.gtOrderSpaBound !== '1') {
        root.dataset.gtOrderSpaBound = '1';
        root.addEventListener('click', (event) => {
            const trigger = event.target instanceof Element ? event.target.closest('[data-order-tab]') : null;
            if (trigger && root.contains(trigger)) {
                root.dataset.gtOrderActiveTab = String(trigger.getAttribute('data-order-tab') || 'summary');
            }
        });
        root.addEventListener('htmx:configRequest', (event) => {
            const source = event.target instanceof Element ? event.target : null;
            if (!source || !root.contains(source)) return;
            const requestPath = String(event.detail?.requestConfig?.path || event.detail?.pathInfo?.requestPath || '');
            if (!requestPath.includes('view=gt_orden')) return;
            const parameters = event.detail?.parameters;
            if (!parameters) return;
            const activeTab = readActiveOrderTab();
            if (typeof parameters.set === 'function') {
                parameters.set('order_tab', activeTab);
            } else {
                parameters.order_tab = activeTab;
            }
        });
    }
    const mountOrderTabs = () => {
        if (window.CorePines && typeof window.CorePines.mountAll === 'function') {
            window.CorePines.mountAll(root);
        } else if (window.CorePines && typeof window.CorePines.mountTabs === 'function') {
            window.CorePines.mountTabs(root);
        }
    };
    const bindPlanningModal = () => {
        const trigger = root.querySelector('[data-gt-open-planning-modal="1"]');
        const modal = root.querySelector('[data-gt-planning-modal="1"]');
        if (!trigger || !modal || trigger.dataset.gtPlanningModalBound === '1') return;
        trigger.dataset.gtPlanningModalBound = '1';
        trigger.addEventListener('click', () => {
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal(modal, { initialFocus: '#gt-planning-assigned-<?php echo (int) $orderId; ?>' });
                return;
            }
            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                window.CorePines.toast({ type: 'error', message: 'No se pudo abrir la planificación en este momento.' });
            }
        });
    };
    const bindLineItemModals = () => {
        const bindings = [
            {
                trigger: '[data-gt-open-part-modal="1"]',
                modal: '[data-gt-part-modal="1"]',
                focus: '#gt-part-name-<?php echo (int) $orderId; ?>',
                message: 'No se pudo abrir el alta de pieza en este momento.',
            },
            {
                trigger: '[data-gt-open-labor-modal="1"]',
                modal: '[data-gt-labor-modal="1"]',
                focus: '#gt-labor-concept-<?php echo (int) $orderId; ?>',
                message: 'No se pudo abrir el alta de mano de obra en este momento.',
            },
        ];
        bindings.forEach(({ trigger: triggerSelector, modal: modalSelector, focus, message }) => {
            const trigger = root.querySelector(triggerSelector);
            const modal = root.querySelector(modalSelector);
            if (!trigger || !modal || trigger.dataset.gtLineItemModalBound === '1') return;
            trigger.dataset.gtLineItemModalBound = '1';
            trigger.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                    window.CorePines.openModal(modal, { initialFocus: focus });
                    return;
                }
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({ type: 'error', message });
                }
            });
        });
    };
    const bindLineItemEditors = () => {
        const partModal = root.querySelector('[data-gt-part-edit-modal="1"]');
        const laborModal = root.querySelector('[data-gt-labor-edit-modal="1"]');
        const openModalOrToast = (modal, focus, message) => {
            if (modal && window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal(modal, { initialFocus: focus });
                return true;
            }
            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                window.CorePines.toast({ type: 'error', message });
            }
            return false;
        };
        const setField = (modal, selector, value) => {
            const field = modal?.querySelector(selector);
            if (!field) return;
            if (field.matches('[data-core-datepicker]') && window.CoreDatepicker && typeof window.CoreDatepicker.setValue === 'function') {
                window.CoreDatepicker.setValue(field, value ?? '');
            } else if (field.tagName === 'SELECT' && window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
                window.CoreSelect.setValue(field, value ?? '');
            } else {
                field.value = value ?? '';
            }
        };
        root.querySelectorAll('[data-gt-open-part-edit="1"]').forEach((trigger) => {
            if (!partModal || trigger.dataset.gtLineItemEditBound === '1') return;
            trigger.dataset.gtLineItemEditBound = '1';
            trigger.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.mountAll === 'function') window.CorePines.mountAll(partModal);
                setField(partModal, '#gt-part-edit-id-<?php echo (int) $orderId; ?>', trigger.dataset.partId);
                setField(partModal, '#gt-part-edit-product-<?php echo (int) $orderId; ?>', trigger.dataset.erpProductId || '0');
                setField(partModal, '#gt-part-edit-cat-<?php echo (int) $orderId; ?>', trigger.dataset.catPiezaId || '0');
                setField(partModal, '#gt-part-edit-name-<?php echo (int) $orderId; ?>', trigger.dataset.partName);
                setField(partModal, '#gt-part-edit-quantity-<?php echo (int) $orderId; ?>', trigger.dataset.quantity || '1');
                setField(partModal, '#gt-part-edit-cost-<?php echo (int) $orderId; ?>', trigger.dataset.unitCost || '0');
                setField(partModal, '#gt-part-edit-price-<?php echo (int) $orderId; ?>', trigger.dataset.unitPrice || '0');
                setField(partModal, '#gt-part-edit-dto-<?php echo (int) $orderId; ?>', trigger.dataset.descuento && trigger.dataset.descuento !== '0' ? trigger.dataset.descuento : '');
                setField(partModal, '#gt-part-edit-supplier-<?php echo (int) $orderId; ?>', trigger.dataset.supplierId || '0');
                setField(partModal, '#gt-part-edit-erp-supplier-<?php echo (int) $orderId; ?>', trigger.dataset.erpSupplierId || '0');
                setField(partModal, '#gt-part-edit-reference-<?php echo (int) $orderId; ?>', trigger.dataset.supplierReference);
                setField(partModal, '#gt-part-edit-status-<?php echo (int) $orderId; ?>', trigger.dataset.supplyStatus || 'stock');
                setField(partModal, '#gt-part-edit-expected-<?php echo (int) $orderId; ?>', trigger.dataset.expectedAt || '');
                setField(partModal, '#gt-part-edit-notes-<?php echo (int) $orderId; ?>', trigger.dataset.supplyNotes);
                const publicField = partModal.querySelector('#gt-part-edit-public-<?php echo (int) $orderId; ?>');
                if (publicField) publicField.checked = trigger.dataset.isPublic === '1';
                const title = partModal.querySelector('[data-gt-part-edit-title="1"]');
                if (title) title.textContent = `Editar pieza · ${trigger.dataset.partName || 'línea'}`;
                openModalOrToast(partModal, '#gt-part-edit-name-<?php echo (int) $orderId; ?>', 'No se pudo abrir la edición de pieza en este momento.');
            });
        });
        root.querySelectorAll('[data-gt-open-labor-edit="1"]').forEach((trigger) => {
            if (!laborModal || trigger.dataset.gtLineItemEditBound === '1') return;
            trigger.dataset.gtLineItemEditBound = '1';
            trigger.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.mountAll === 'function') window.CorePines.mountAll(laborModal);
                setField(laborModal, '#gt-labor-edit-id-<?php echo (int) $orderId; ?>', trigger.dataset.laborId);
                setField(laborModal, '#gt-labor-edit-concept-<?php echo (int) $orderId; ?>', trigger.dataset.concept);
                setField(laborModal, '#gt-labor-edit-minutes-<?php echo (int) $orderId; ?>', trigger.dataset.minutes || '1');
                setField(laborModal, '#gt-labor-edit-rate-<?php echo (int) $orderId; ?>', trigger.dataset.hourlyRate || '0');
                setField(laborModal, '#gt-labor-edit-dto-<?php echo (int) $orderId; ?>', trigger.dataset.descuento && trigger.dataset.descuento !== '0' ? trigger.dataset.descuento : '');
                const publicField = laborModal.querySelector('#gt-labor-edit-public-<?php echo (int) $orderId; ?>');
                if (publicField) publicField.checked = trigger.dataset.isPublic === '1';
                const title = laborModal.querySelector('[data-gt-labor-edit-title="1"]');
                if (title) title.textContent = `Editar mano de obra · ${trigger.dataset.concept || 'tarea'}`;
                openModalOrToast(laborModal, '#gt-labor-edit-concept-<?php echo (int) $orderId; ?>', 'No se pudo abrir la edición de mano de obra en este momento.');
            });
        });
    };
    mountOrderTabs();
    bindPlanningModal();
    bindLineItemModals();
    bindLineItemEditors();
    window.requestAnimationFrame?.(mountOrderTabs);
    if (window.htmx && document.body) {
        const settleOrderTabs = () => {
            if (!root.isConnected) return;
            mountOrderTabs();
        };
        document.body.addEventListener('htmx:afterSettle', settleOrderTabs, { once: true });
    }
    const hydratePartForm = (form) => {
        if (!form) return;
        const select = form.querySelector('select[name="erp_product_id"]');
        const nameInput = form.querySelector('input[name="part_name"]');
        const costInput = form.querySelector('input[name="unit_cost"]');
        const priceInput = form.querySelector('input[name="unit_price"]');
        if (!select || !nameInput || !costInput || !priceInput) return;
        select.addEventListener('change', () => {
            const opt = select.options[select.selectedIndex];
            if (!opt || !opt.value || opt.value === '0') return;
            const nextName = opt.getAttribute('data-part-name') || '';
            const nextCost = opt.getAttribute('data-cost') || '';
            const nextPrice = opt.getAttribute('data-price') || '';
            if (nameInput.value.trim() === '') nameInput.value = nextName;
            if ((costInput.value || '').trim() === '') costInput.value = nextCost;
            if ((priceInput.value || '').trim() === '') priceInput.value = nextPrice;
        });
    };
    root.querySelectorAll('form[hx-post*="save_part"], form[hx-post*="update_part"]').forEach(hydratePartForm);
    const hydrateCatalogPart = (form) => {
        const select = form ? form.querySelector('select[name="cat_pieza_id"]') : null;
        if (!select) return;
        select.addEventListener('change', () => {
            const opt = select.options[select.selectedIndex];
            if (!opt || !opt.value || opt.value === '0') return;
            const fill = (name, value) => {
                const field = form.querySelector(`[name="${name}"]`);
                if (!field || value === null || value === '' || (field.value || '').trim() !== '' && field.value !== '0') return;
                if (field.tagName === 'SELECT' && window.CoreSelect && typeof window.CoreSelect.setValue === 'function') window.CoreSelect.setValue(field, value);
                else field.value = value;
            };
            const name = form.querySelector('input[name="part_name"]');
            if (name) name.value = opt.getAttribute('data-part-name') || name.value;
            fill('unit_cost', opt.getAttribute('data-cost'));
            fill('unit_price', opt.getAttribute('data-price'));
            fill('supplier_reference', opt.getAttribute('data-ref'));
            if ((opt.getAttribute('data-supplier') || '0') !== '0') fill('supplier_id', opt.getAttribute('data-supplier'));
        });
    };
    root.querySelectorAll('form[hx-post*="save_part"], form[hx-post*="update_part"]').forEach(hydrateCatalogPart);
})();
</script>
<?php if ($gtEmbed === null): ?>
<script>
(() => {
    const openMediaBtn = document.getElementById('gt-open-media');
    if (!openMediaBtn) return;
    openMediaBtn.addEventListener('click', () => {
        if (typeof window.coreOpenMediaPicker === 'function') {
            window.coreOpenMediaPicker({
                entityType: 'work_order',
                entityId: <?php echo (int) $orderId; ?>,
                contextTitle: 'Orden de taller #<?php echo (int) $orderId; ?>',
                targetInputId: '',
                targetLabelId: ''
            });
            return;
        }
        if (window.CorePines?.toast) {
            window.CorePines.toast({ type: 'error', message: 'No se pudo abrir Medios en este momento.' });
        } else {
            console.error('No se pudo abrir Medios en este momento.');
        }
    });
})();

</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
<?php endif; ?>
