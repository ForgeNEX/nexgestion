<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

tr_workshop_ensure_operational_schema($pdo);

$orderId = (int) ($_GET['id'] ?? 0);
if ($orderId <= 0) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">Orden inválida.</p></div>';
    return;
}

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
                                  COALESCE((SELECT MAX(se.event_at) FROM mod_tr_work_order_events se WHERE se.work_order_id = o.id AND se.event_type = 'status'), o.opened_at, o.created_at) AS status_since
                           FROM mod_tr_work_orders o
                           INNER JOIN clients c ON c.id=o.client_id
                           INNER JOIN mod_tr_vehicles v ON v.id=o.vehicle_id
                           LEFT JOIN users u ON u.id=o.assigned_user_id
                           WHERE o.id=? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    try {
        $findingsStmt = $pdo->prepare('SELECT * FROM mod_tr_work_order_findings WHERE work_order_id = ? ORDER BY CASE status WHEN \'open\' THEN 1 WHEN \'in_progress\' THEN 2 WHEN \'resolved\' THEN 3 ELSE 4 END, id DESC');
        $findingsStmt->execute([$orderId]);
        $findings = $findingsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $findings = [];
    }

    $ev = $pdo->prepare('SELECT * FROM mod_tr_work_order_events WHERE work_order_id=? ORDER BY event_at DESC, id DESC');
    $ev->execute([$orderId]);
    $events = $ev->fetchAll(PDO::FETCH_ASSOC);

    $partsStmt = $pdo->prepare('SELECT * FROM mod_tr_parts_used WHERE work_order_id=? ORDER BY created_at DESC, id DESC');
    $partsStmt->execute([$orderId]);
    $parts = $partsStmt->fetchAll(PDO::FETCH_ASSOC);

    $laborStmt = $pdo->prepare('SELECT * FROM mod_tr_labor_entries WHERE work_order_id=? ORDER BY created_at DESC, id DESC');
    $laborStmt->execute([$orderId]);
    $labor = $laborStmt->fetchAll(PDO::FETCH_ASSOC);

    $isSqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    $pdo->exec($isSqlite
        ? 'CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_order_id INTEGER NOT NULL,
            media_id INTEGER NOT NULL,
            uploaded_by_user_id INTEGER NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (work_order_id, media_id),
            FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
        )'
        : 'CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT UNSIGNED NOT NULL,
            media_id INT UNSIGNED NOT NULL,
            uploaded_by_user_id INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mod_tr_order_media (work_order_id, media_id),
            KEY idx_mod_tr_order_media_order (work_order_id),
            KEY idx_mod_tr_order_media_media (media_id),
            CONSTRAINT fk_mod_tr_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $mediaStmt = $pdo->prepare("
        SELECT m.id, m.original_name, m.mime_type, m.path, m.thumbnail_path, m.created_at
        FROM core_media m
        WHERE (m.entity_type = 'work_order' AND m.entity_id = :order_id)
           OR (m.entity_type = 'tr_work_order' AND m.entity_id = :order_id)
           OR m.id IN (
                SELECT l.media_id
                FROM mod_tr_work_order_media l
                WHERE l.work_order_id = :order_id
           )
        ORDER BY m.created_at DESC, m.id DESC
    ");
    $mediaStmt->execute([':order_id' => $orderId]);
    $mediaItems = $mediaStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $erpProducts = tr_fetch_erp_product_options($pdo, 500);
    $erpProductIds = [];
    foreach ($parts as $partRow) {
        $erpId = (int) ($partRow['erp_product_id'] ?? 0);
        if ($erpId > 0) {
            $erpProductIds[] = $erpId;
        }
    }
    $erpStockIndex = tr_fetch_erp_stock_totals_index($pdo, $erpProductIds);
} catch (Throwable $e) {
}

if (!$order) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la orden.</p></div>';
    return;
}
$settings = tr_settings_get($pdo);
$vehicleComponents = tr_vehicle_component_catalog();
$findingSeverityOptions = tr_vehicle_finding_severity_options();
$findingStatusOptions = tr_vehicle_finding_status_options();
$isDelivered = ((string) ($order['status'] ?? '')) === 'entregado';
$staffUsers = tr_fetch_active_users_basic($pdo, 400);
$priorityOptions = tr_priority_options();
$priority = array_key_exists((string) ($order['priority'] ?? ''), $priorityOptions) ? (string) $order['priority'] : 'media';
$stageElapsedHours = tr_elapsed_hours((string) ($order['status_since'] ?? ''));
$stageThresholdHours = tr_status_stale_threshold_hours($settings, (string) ($order['status'] ?? ''));
$isStageStalled = !$isDelivered && $stageThresholdHours > 0 && $stageElapsedHours >= $stageThresholdHours;
$orderTypeOptions = tr_order_type_options();
$fuelLevelOptions = tr_fuel_level_options();
$intakeChecklistOptions = tr_intake_checklist_options();
$vehicleBodyColor = tr_vehicle_normalize_color((string) ($order['color'] ?? ''));
$orderTypeLabel = $orderTypeOptions[(string) ($order['order_type'] ?? 'reparacion')] ?? ucfirst((string) ($order['order_type'] ?? 'reparacion'));
$fuelLevelLabel = $fuelLevelOptions[(string) ($order['intake_fuel_level'] ?? '')] ?? 'No indicado';
$paymentStatusLabel = $paymentStatusOptions[(string) ($order['payment_status'] ?? 'pending')] ?? 'Pendiente';
$paymentMethodLabel = $paymentMethodOptions[(string) ($order['payment_method'] ?? '')] ?? ((string) ($order['payment_method'] ?? '') !== '' ? (string) ($order['payment_method'] ?? '') : 'Sin método');
$partSupplyStatusOptions = tr_part_supply_status_options();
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
    $timelineStageByLabel[mb_strtolower(trim(tr_status_label($settings, $timelineStageKey)), 'UTF-8')] = $timelineStageKey;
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
$ordersAdminUrl = 'admin.php?view=tr_pedidos&q=' . rawurlencode((string) ($order['public_code'] ?? ''));
$ordersRouterUrl = 'router.php?view=tr_pedidos&q=' . rawurlencode((string) ($order['public_code'] ?? ''));
$orderBackAdminUrl = $isDelivered ? 'admin.php?view=tr_historial' : 'admin.php?view=tr_activos';
$orderBackRouterUrl = $isDelivered ? 'router.php?view=tr_historial' : 'router.php?view=tr_activos';
$suppliers = tr_fetch_suppliers_basic($pdo, true, 400);
$hasErpCatalog = tr_erp_bridge_catalog_available();
$hasErpPurchases = tr_erp_bridge_purchases_available();
$erpSuppliers = tr_fetch_erp_suppliers_basic($pdo, true, 500);
$erpWarehouses = tr_fetch_erp_warehouse_options($pdo);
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

?>
<div class="space-y-6" data-tr-order-root="1" data-tr-order-id="<?php echo (int) $orderId; ?>" data-tr-order-active-tab="<?php echo s($orderActiveTab); ?>" data-core-pines-tabs="1" hx-sync="#main-content:replace">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operación completada.'); ?></p></div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" id="tr-open-media" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Medios (<?php echo count($mediaItems); ?>)</button><button type="button" hx-get="<?php echo s($ordersRouterUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="<?php echo s($ordersAdminUrl); ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Pedidos</button><?php if ($isDelivered): ?><form hx-post="router.php?view=tr_historial&action=delete_order" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="admin.php?view=tr_historial" hx-confirm="¿Eliminar definitivamente esta orden entregada? Esta acción no se puede deshacer." class="inline"><input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><button type="submit" class="px-4 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px] uppercase hover:bg-red-500/10">Eliminar</button></form><?php endif; ?><button type="button" hx-get="<?php echo s($orderBackRouterUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-sync="#main-content:replace" hx-push-url="<?php echo s($orderBackAdminUrl); ?>" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = trim((string) $order['plate']) . ' · ' . trim((string) $order['client_name']); $moduleHeroDescription = (string) ($settings['texts']['order_title_prefix'] ?? 'Orden') . ' #' . (int) $order['id'] . ' · ' . tr_status_label($settings, (string) $order['status']); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
    <?php if ($isDelivered): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-amber-700">Orden entregada: edición bloqueada. Solo se permite consulta y borrado.</p>
        </div>
    <?php endif; ?>

    <nav id="tr-order-tabs-<?php echo (int) $orderId; ?>" data-tr-order-tabs="1" data-core-pines-tabs-variant="buttons" class="core-pines-tabs rounded-lg border border-secondary/10 bg-surface p-2" aria-label="Secciones de la orden">
        <div class="core-pines-tabs__list flex-wrap overflow-x-auto" role="tablist" aria-label="Información de la orden">
            <button id="tr-order-tab-summary-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-summary-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'summary' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'summary' ? '0' : '-1'; ?>" data-order-tab="summary" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'summary' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('layout-dashboard', 'h-4 w-4'); ?>></i><span>Resumen</span></button>
            <button id="tr-order-tab-operativa-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-operativa-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'operativa' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'operativa' ? '0' : '-1'; ?>" data-order-tab="operativa" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'operativa' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('workflow', 'h-4 w-4'); ?>></i><span>Operativa</span></button>
            <button id="tr-order-tab-diagnostico-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-diagnostico-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'diagnostico' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'diagnostico' ? '0' : '-1'; ?>" data-order-tab="diagnostico" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'diagnostico' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('scan-search', 'h-4 w-4'); ?>></i><span>Diagnóstico</span><?php if ($findings !== []): ?><span class="label-mono text-[9px]"><?php echo count($findings); ?></span><?php endif; ?></button>
            <button id="tr-order-tab-piezas-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-piezas-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'piezas' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'piezas' ? '0' : '-1'; ?>" data-order-tab="piezas" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'piezas' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('package', 'h-4 w-4'); ?>></i><span>Piezas</span><?php if ($parts !== []): ?><span class="label-mono text-[9px]"><?php echo count($parts); ?></span><?php endif; ?></button>
            <button id="tr-order-tab-labor-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-labor-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'labor' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'labor' ? '0' : '-1'; ?>" data-order-tab="labor" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'labor' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('wrench', 'h-4 w-4'); ?>></i><span>Mano de obra</span><?php if ($labor !== []): ?><span class="label-mono text-[9px]"><?php echo count($labor); ?></span><?php endif; ?></button>
            <button id="tr-order-tab-historial-<?php echo (int) $orderId; ?>" type="button" role="tab" aria-controls="tr-order-panel-historial-<?php echo (int) $orderId; ?>" aria-selected="<?php echo $orderActiveTab === 'historial' ? 'true' : 'false'; ?>" tabindex="<?php echo $orderActiveTab === 'historial' ? '0' : '-1'; ?>" data-order-tab="historial" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger<?php echo $orderActiveTab === 'historial' ? ' is-active' : ''; ?>"><i <?php echo core_icon_attrs('history', 'h-4 w-4'); ?>></i><span>Historial</span><?php if ($events !== []): ?><span class="label-mono text-[9px]"><?php echo count($events); ?></span><?php endif; ?></button>
        </div>
    </nav>

    <section id="tr-order-panel-summary-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-summary-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'summary' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><p class="label-mono text-[10px] text-secondary">Código seguimiento</p><p class="font-bold text-primary"><?php echo s((string) $order['public_code']); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Estado</p><p class="font-bold text-primary"><?php echo s(tr_status_label($settings, (string) $order['status'])); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Prioridad</p><span data-ds-component="badge" data-ds-accent="<?php echo s(tr_priority_accent($priority)); ?>" class="inline-flex mt-1 rounded-md border border-secondary/20 bg-neutral px-2 py-1 label-mono text-[9px] text-primary"><?php echo s(tr_priority_label($priority)); ?></span></div>
        <div><p class="label-mono text-[10px] text-secondary">Tiempo en etapa</p><div class="flex flex-wrap items-center gap-2 mt-1"><span class="text-sm text-primary"><?php echo s(tr_format_elapsed_hours($stageElapsedHours)); ?></span><?php if ($isStageStalled): ?><span data-ds-component="badge" data-ds-accent="danger" class="inline-flex rounded-md border border-red-500/30 bg-red-500/10 px-2 py-1 label-mono text-[9px] text-red-700">Sin avance</span><?php endif; ?></div></div>
        <div><p class="label-mono text-[10px] text-secondary">Tipo de orden</p><p class="text-sm text-primary"><?php echo s($orderTypeLabel); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Responsable</p><p class="text-sm text-primary"><?php echo s((string) (($order['assigned_user_name'] ?? '') !== '' ? $order['assigned_user_name'] : 'Sin asignar')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Vehículo</p><p class="text-sm text-primary"><?php echo s(trim((string) $order['brand'] . ' ' . (string) $order['model'] . ' ' . (string) $order['model_year'])); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">KM</p><p class="text-sm text-primary"><?php echo s((string) ($order['mileage'] ?? '')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Entrega prometida</p><p class="text-sm text-primary"><?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? $order['promised_delivery_at'] : 'Sin compromiso')); ?></p></div>
        <div><p class="label-mono text-[10px] text-secondary">Combustible entrada</p><p class="text-sm text-primary"><?php echo s($fuelLevelLabel); ?></p></div>
        <div class="md:col-span-2"><p class="label-mono text-[10px] text-secondary">Motivo avería</p><p class="text-sm text-primary"><?php echo s((string) $order['breakdown_reason']); ?></p></div>
    </section>

    <section id="tr-order-panel-operativa-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-operativa-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'operativa' ? '' : 'hidden'; ?> class="space-y-6">
    <?php if (!$isDelivered): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Control operativo</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Planificación de la orden</h3>
                    <p class="text-xs text-secondary mt-1">Actualiza responsable, prioridad y compromiso sin alterar el historial técnico.</p>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <?php if ($stageThresholdHours > 0): ?><span class="label-mono text-[9px] text-secondary">Límite de etapa: <?php echo (int) $stageThresholdHours; ?> h</span><?php endif; ?>
                    <button type="button" data-tr-open-planning-modal="1" aria-haspopup="dialog" aria-controls="tr-planning-modal-<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-[10px] uppercase tracking-tight hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Editar planificación</button>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Responsable técnico</p>
                    <p class="text-sm text-primary mt-1"><?php echo s((string) (($order['assigned_user_name'] ?? '') !== '' ? $order['assigned_user_name'] : 'Sin asignar')); ?></p>
                </div>
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Prioridad</p>
                    <p class="text-sm text-primary mt-1"><?php echo s(tr_priority_label($priority)); ?></p>
                </div>
                <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-3">
                    <p class="label-mono text-[9px] text-secondary">Entrega prometida</p>
                    <p class="text-sm text-primary mt-1"><?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? $order['promised_delivery_at'] : 'Sin compromiso')); ?></p>
                </div>
            </div>
        </section>

        <div id="tr-planning-modal-<?php echo (int) $orderId; ?>" data-tr-planning-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="tr-planning-modal-title-<?php echo (int) $orderId; ?>" aria-describedby="tr-planning-modal-description-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Control operativo</p>
                            <h3 id="tr-planning-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Editar planificación</h3>
                            <p id="tr-planning-modal-description-<?php echo (int) $orderId; ?>" class="core-pines-modal__description">Actualiza responsable, prioridad y compromiso sin alterar el historial técnico.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar planificación" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form id="tr-planning-form-<?php echo (int) $orderId; ?>" hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=update_planning" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4 p-5">
                            <div class="core-pines-modal__field ui-field-block">
                                <label for="tr-planning-assigned-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Responsable técnico</label>
                                <select id="tr-planning-assigned-<?php echo (int) $orderId; ?>" name="assigned_user_id" data-core-select data-core-select-placeholder="Asignar responsable" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>">
                                    <option value="">Sin asignar</option>
                                    <?php foreach ($staffUsers as $staff): ?>
                                        <option value="<?php echo (int) ($staff['id'] ?? 0); ?>" <?php echo (int) ($order['assigned_user_id'] ?? 0) === (int) ($staff['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($staff['name'] ?? 'Usuario')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field ui-field-block">
                                <label for="tr-planning-priority-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Prioridad</label>
                                <select id="tr-planning-priority-<?php echo (int) $orderId; ?>" name="priority" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>">
                                    <?php foreach ($priorityOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $priority === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                <label for="tr-planning-delivery-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Entrega prometida</label>
                                <input id="tr-planning-delivery-<?php echo (int) $orderId; ?>" type="text" name="promised_delivery_at" value="<?php echo s((string) (($order['promised_delivery_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $order['promised_delivery_at'], 0, 16)) : '')); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>">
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

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Recepción</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Ficha de entrada</h3>
            </div>
            <span class="label-mono text-[9px] text-secondary">Capturada en recepción</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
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
    <section id="tr-order-panel-diagnostico-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-diagnostico-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'diagnostico' ? '' : 'hidden'; ?> data-tr-vehicle-map data-vehicle-order-id="<?php echo (int) $orderId; ?>" data-vehicle-body-color="<?php echo s($vehicleBodyColor); ?>" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-5">
        <script type="application/json" data-vehicle-findings><?php echo json_encode($findings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="label-mono text-[10px] text-secondary">Diagnóstico visual</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Blueprint técnico del vehículo</h3>
                <p class="text-xs text-secondary mt-1">Vista superior del turismo: usa la leyenda para activar una zona y revisar sus incidencias.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 rounded-md border <?php echo $activeFindings !== [] ? 'border-red-500/30 bg-red-500/10 text-red-700' : 'border-secondary/20 bg-neutral text-secondary'; ?> px-3 py-1 label-mono text-[10px]"><span class="inline-flex h-2 w-2 rounded-full <?php echo $activeFindings !== [] ? 'bg-red-500' : 'bg-secondary/40'; ?>"></span><?php echo count($activeFindings); ?> abiertas</span>
                <span class="inline-flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-1 label-mono text-[10px] text-secondary"><span class="h-3 w-3 rounded-full border border-secondary/30" style="background-color: <?php echo s($vehicleBodyColor); ?>" aria-hidden="true"></span>Carrocería <?php echo s(strtoupper($vehicleBodyColor)); ?></span>
                <button type="button" data-vehicle-reset class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase hover:text-primary">Restablecer vista</button>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-3">
                <div class="flex items-center justify-between gap-2 px-2 pb-2">
                    <p class="label-mono text-[10px] text-secondary">Mapa visual</p>
                    <span class="label-mono text-[9px] text-secondary">Vista superior · frontal ↑</span>
                </div>
                <div data-vehicle-canvas-stage class="relative w-full h-[48rem]">
                    <canvas data-vehicle-canvas style="width: 100%;" class="absolute inset-0 block w-full h-full rounded-md bg-surface" aria-label="Blueprint 2D superior del turismo"></canvas>
                </div>
                <div data-vehicle-fallback hidden class="min-h-[48rem] rounded-md border border-dashed border-secondary/20 bg-surface px-4 py-6 flex-col items-center justify-center text-center">
                    <p class="font-display font-bold text-primary uppercase tracking-tight">Blueprint no disponible</p>
                    <p class="label-mono text-[10px] text-secondary mt-2">Usa la leyenda de zonas para consultar las incidencias técnicas.</p>
                </div>
                <p class="label-mono text-[9px] text-secondary px-2 pt-2">Verde: zona sin incidencias abiertas · Rojo: zona con fallo · Selecciona una zona desde la leyenda</p>
            </div>
            <aside class="rounded-lg border border-secondary/15 bg-neutral/20 p-4" aria-label="Leyenda de zonas técnicas del vehículo">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <p class="label-mono text-[10px] text-secondary">Leyenda · zonas técnicas</p>
                    <span data-vehicle-selection-label class="label-mono text-[9px] text-secondary">Todas</span>
                </div>
                <div class="grid grid-cols-1 gap-1.5" role="list">
                    <?php foreach ($vehicleComponents as $componentKey => $component): ?>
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
                    <?php if (!$isDelivered): ?><button type="button" data-tr-open-finding-modal="1" aria-haspopup="dialog" aria-controls="tr-finding-modal-<?php echo (int) $orderId; ?>" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-[10px] uppercase tracking-tight hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Registrar incidencia</button><?php endif; ?>
                </div>
            </div>

            <?php if (!$isDelivered): ?>
                <div id="tr-finding-modal-<?php echo (int) $orderId; ?>" data-tr-finding-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
                    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
                    <div class="core-pines-modal__viewport">
                        <section role="dialog" aria-modal="true" aria-labelledby="tr-finding-modal-title-<?php echo (int) $orderId; ?>" aria-describedby="tr-finding-modal-description-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                            <header class="core-pines-modal__header">
                                <div>
                                    <p class="core-pines-modal__eyebrow">Diagnóstico técnico</p>
                                    <h3 id="tr-finding-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Registrar incidencia</h3>
                                    <p id="tr-finding-modal-description-<?php echo (int) $orderId; ?>" class="core-pines-modal__description">Relaciona el síntoma con una zona concreta del blueprint del vehículo.</p>
                                </div>
                                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar registro de incidencia" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                            </header>
                            <form id="tr-finding-form-<?php echo (int) $orderId; ?>" data-tr-finding-form="1" hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=save_finding" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                                <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                                <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-4 p-5">
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="tr-finding-component-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Zona técnica</label>
                                        <select id="tr-finding-component-<?php echo (int) $orderId; ?>" name="component_key" data-vehicle-finding-zone-select="1" data-core-select data-core-select-search="true" data-core-select-placeholder="Selecciona una zona" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <option value="" selected disabled>Selecciona una zona</option>
                                            <?php foreach ($vehicleComponents as $componentKey => $component): ?><option value="<?php echo s($componentKey); ?>"><?php echo s((string) $component['label']); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block">
                                        <label for="tr-finding-severity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Severidad</label>
                                        <select id="tr-finding-severity-<?php echo (int) $orderId; ?>" name="severity" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <?php foreach ($findingSeverityOptions as $severityKey => $severityLabel): ?><option value="<?php echo s($severityKey); ?>" <?php echo $severityKey === 'medium' ? 'selected' : ''; ?>><?php echo s($severityLabel); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block">
                                        <label for="tr-finding-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
                                        <select id="tr-finding-status-<?php echo (int) $orderId; ?>" name="status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>" required>
                                            <?php foreach ($findingStatusOptions as $statusKey => $statusLabel): ?><option value="<?php echo s($statusKey); ?>"><?php echo s($statusLabel); ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="tr-finding-title-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Título</label>
                                        <input id="tr-finding-title-<?php echo (int) $orderId; ?>" type="text" name="title" maxlength="180" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>" placeholder="Ej. Vibración al frenar">
                                    </div>
                                    <div class="core-pines-modal__field ui-field-block md:col-span-2">
                                        <label for="tr-finding-description-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Descripción técnica</label>
                                        <textarea id="tr-finding-description-<?php echo (int) $orderId; ?>" name="description" maxlength="10000" rows="4" class="core-pines-modal__input <?php echo s(ui_field_classes('textarea')); ?>" placeholder="Síntoma, comprobación o recomendación..."></textarea>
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

            <div data-vehicle-findings-list class="space-y-3">
                <?php if ($findings === []): ?><p data-vehicle-empty-findings class="label-mono text-[10px] text-secondary rounded-md border border-dashed border-secondary/15 bg-neutral/20 px-4 py-6 text-center">Todavía no hay incidencias técnicas asociadas.</p><?php endif; ?>
                <?php foreach ($findings as $finding): ?>
                    <?php
                        $findingId = (int) ($finding['id'] ?? 0);
                        $componentKey = (string) ($finding['component_key'] ?? '');
                        $componentLabel = (string) ($vehicleComponents[$componentKey]['label'] ?? $componentKey);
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
                            <?php if (!$isDelivered): ?><form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=delete_finding" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar esta incidencia técnica?" class="shrink-0"><input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><input type="hidden" name="finding_id" value="<?php echo $findingId; ?>"><button type="submit" class="px-2.5 py-1.5 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px] uppercase hover:bg-red-500/10">Eliminar</button></form><?php endif; ?>
                        </div>
                        <?php if ((string) ($finding['description'] ?? '') !== ''): ?><p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) $finding['description']); ?></p><?php endif; ?>
                        <?php if (!$isDelivered): ?>
                            <details class="border-t border-secondary/10 pt-3"><summary class="cursor-pointer label-mono text-[9px] text-tertiary uppercase">Editar incidencia</summary>
                                <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=save_finding" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 items-end mt-3">
                                    <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>"><input type="hidden" name="finding_id" value="<?php echo $findingId; ?>">
                                    <div><label for="tr-finding-edit-component-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Zona</label><select id="tr-finding-edit-component-<?php echo $findingId; ?>" name="component_key" data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($vehicleComponents as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $componentKey ? 'selected' : ''; ?>><?php echo s((string) $option['label']); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="tr-finding-edit-severity-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Severidad</label><select id="tr-finding-edit-severity-<?php echo $findingId; ?>" name="severity" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($findingSeverityOptions as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $findingSeverity ? 'selected' : ''; ?>><?php echo s($option); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="tr-finding-edit-status-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Estado</label><select id="tr-finding-edit-status-<?php echo $findingId; ?>" name="status" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select', 'sm')); ?>"><?php foreach ($findingStatusOptions as $optionKey => $option): ?><option value="<?php echo s($optionKey); ?>" <?php echo $optionKey === $findingStatus ? 'selected' : ''; ?>><?php echo s($option); ?></option><?php endforeach; ?></select></div>
                                    <div><label for="tr-finding-edit-title-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Título</label><input id="tr-finding-edit-title-<?php echo $findingId; ?>" type="text" name="title" maxlength="180" required value="<?php echo s((string) ($finding['title'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?>"></div>
                                    <div class="md:col-span-2 xl:col-span-3"><label for="tr-finding-edit-description-<?php echo $findingId; ?>" class="<?php echo s(ui_field_label_classes('sm')); ?>">Descripción</label><textarea id="tr-finding-edit-description-<?php echo $findingId; ?>" name="description" maxlength="10000" rows="2" class="<?php echo s(ui_field_classes('textarea', 'sm')); ?>"><?php echo s((string) ($finding['description'] ?? '')); ?></textarea></div>
                                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Guardar cambios</button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section id="tr-order-panel-piezas-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-piezas-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'piezas' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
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
                <?php if ($hasErpPurchases): ?>
                    <span class="inline-flex items-center gap-2 rounded-md border px-3 py-1 text-[10px] label-mono <?php echo $erpPurchasablePartsCount > 0 ? 'border-sky-500/30 bg-sky-500/10 text-sky-700' : 'border-secondary/20 bg-neutral text-secondary'; ?>">
                        <span class="inline-flex h-2 w-2 rounded-full <?php echo $erpPurchasablePartsCount > 0 ? 'bg-sky-500' : 'bg-secondary/40'; ?>"></span>
                        Comprables ERP: <?php echo (int) $erpPurchasablePartsCount; ?>
                    </span>
                <?php endif; ?>
                <?php if (!$isDelivered): ?><button type="button" data-tr-open-part-modal="1" aria-haspopup="dialog" aria-controls="tr-part-modal-<?php echo (int) $orderId; ?>" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[9px] uppercase transition-colors hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Añadir pieza</button><?php endif; ?>
            </div>
        </div>
        <?php if (!$isDelivered && $hasErpPurchases && $erpWarehouses !== []): ?>
            <div class="rounded-lg border border-sky-500/20 bg-sky-500/5 p-4 mb-4">
                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Puente ERP</p>
                        <h4 class="font-display font-bold text-primary uppercase tracking-tight">Enviar piezas pendientes a Compras ERP</h4>
                        <p class="text-sm text-secondary mt-1">Genera pedidos ERP agrupados por proveedor para piezas en `Pendiente de pedir` que ya tengan producto ERP y proveedor ERP.</p>
                    </div>
                    <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=create_erp_purchase_orders" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-[minmax(0,260px)_auto] gap-3 items-end">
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
        <div id="tr-part-modal-<?php echo (int) $orderId; ?>" data-tr-part-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="tr-part-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Aprovisionamiento</p>
                            <h3 id="tr-part-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Añadir pieza</h3>
                            <p class="core-pines-modal__description">Registra la línea, su proveedor y el seguimiento de llegada sin ocupar la lista.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar alta de pieza" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=save_part" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-product-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Producto ERP</label><select id="tr-part-product-<?php echo (int) $orderId; ?>" name="erp_product_id" data-core-select data-core-select-placeholder="Producto ERP (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Producto ERP (opcional)</option><?php foreach ($erpProducts as $erpProduct): ?><option value="<?php echo (int) ($erpProduct['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($erpProduct['name'] ?? '')); ?>" data-cost="<?php echo s((string) ($erpProduct['price_cost'] ?? '0')); ?>" data-price="<?php echo s((string) ($erpProduct['price_sale'] ?? '0')); ?>" data-sku="<?php echo s((string) ($erpProduct['sku'] ?? '')); ?>"><?php echo s((string) ($erpProduct['name'] ?? '') . ' · ' . (string) ($erpProduct['sku'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-name-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza</label><input id="tr-part-name-<?php echo (int) $orderId; ?>" type="text" name="part_name" required placeholder="Nombre de la pieza" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-quantity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Cantidad</label><input id="tr-part-quantity-<?php echo (int) $orderId; ?>" type="number" name="quantity" min="0.01" step="0.01" required placeholder="1" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-cost-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Coste unitario</label><input id="tr-part-cost-<?php echo (int) $orderId; ?>" type="number" name="unit_cost" min="0" step="0.01" placeholder="0,00" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-price-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Precio unitario</label><input id="tr-part-price-<?php echo (int) $orderId; ?>" type="number" name="unit_price" min="0" step="0.01" placeholder="0,00" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor</label><select id="tr-part-supplier-<?php echo (int) $orderId; ?>" name="supplier_id" data-core-select data-core-select-placeholder="Proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor libre</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) ($supplier['id'] ?? 0); ?>"><?php echo s((string) ($supplier['name'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-erp-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor ERP</label><select id="tr-part-erp-supplier-<?php echo (int) $orderId; ?>" name="erp_supplier_id" data-core-select data-core-select-placeholder="Proveedor ERP" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor ERP (opcional)</option><?php foreach ($erpSuppliers as $erpSupplier): ?><option value="<?php echo (int) ($erpSupplier['id'] ?? 0); ?>"><?php echo s((string) ($erpSupplier['name'] ?? '') . ' · ' . (string) ($erpSupplier['supplier_code'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-reference-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Referencia</label><input id="tr-part-reference-<?php echo (int) $orderId; ?>" type="text" name="supplier_reference" placeholder="Referencia del proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado de suministro</label><select id="tr-part-status-<?php echo (int) $orderId; ?>" name="supply_status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($partSupplyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-expected-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Llegada prevista</label><input id="tr-part-expected-<?php echo (int) $orderId; ?>" type="text" name="expected_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Llegada prevista" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-notes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Notas de aprovisionamiento</label><input id="tr-part-notes-<?php echo (int) $orderId; ?>" type="text" name="supply_notes" placeholder="Notas de aprovisionamiento" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 self-end" data-core-form-choice-compat="compact"><input type="checkbox" name="is_public" value="1" checked class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Público</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Añadir pieza</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$isDelivered): ?>
        <div id="tr-part-edit-modal-<?php echo (int) $orderId; ?>" data-tr-part-edit-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="tr-part-edit-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Aprovisionamiento</p>
                            <h3 id="tr-part-edit-modal-title-<?php echo (int) $orderId; ?>" data-tr-part-edit-title="1" class="core-pines-modal__title">Editar pieza</h3>
                            <p class="core-pines-modal__description">Actualiza esta línea sin abrir formularios dentro de la tarjeta.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de pieza" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=update_part" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <input type="hidden" name="part_id" id="tr-part-edit-id-<?php echo (int) $orderId; ?>" value="0">
                        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-edit-product-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Producto ERP</label><select id="tr-part-edit-product-<?php echo (int) $orderId; ?>" name="erp_product_id" data-core-select data-core-select-placeholder="Producto ERP (opcional)" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin vínculo ERP</option><?php foreach ($erpProducts as $erpProduct): ?><option value="<?php echo (int) ($erpProduct['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($erpProduct['name'] ?? '')); ?>" data-cost="<?php echo s((string) ($erpProduct['price_cost'] ?? '0')); ?>" data-price="<?php echo s((string) ($erpProduct['price_sale'] ?? '0')); ?>" data-sku="<?php echo s((string) ($erpProduct['sku'] ?? '')); ?>"><?php echo s((string) ($erpProduct['name'] ?? '') . ' · ' . (string) ($erpProduct['sku'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-edit-name-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Pieza</label><input id="tr-part-edit-name-<?php echo (int) $orderId; ?>" type="text" name="part_name" required placeholder="Nombre de la pieza" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-quantity-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Cantidad</label><input id="tr-part-edit-quantity-<?php echo (int) $orderId; ?>" type="number" name="quantity" min="0.01" step="0.01" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-cost-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Coste unitario</label><input id="tr-part-edit-cost-<?php echo (int) $orderId; ?>" type="number" name="unit_cost" min="0" step="0.01" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-price-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Precio unitario</label><input id="tr-part-edit-price-<?php echo (int) $orderId; ?>" type="number" name="unit_price" min="0" step="0.01" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor</label><select id="tr-part-edit-supplier-<?php echo (int) $orderId; ?>" name="supplier_id" data-core-select data-core-select-placeholder="Proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Proveedor libre</option><?php foreach ($suppliers as $supplier): ?><option value="<?php echo (int) ($supplier['id'] ?? 0); ?>"><?php echo s((string) ($supplier['name'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-erp-supplier-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Proveedor ERP</label><select id="tr-part-edit-erp-supplier-<?php echo (int) $orderId; ?>" name="erp_supplier_id" data-core-select data-core-select-placeholder="Proveedor ERP" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><option value="0">Sin proveedor ERP</option><?php foreach ($erpSuppliers as $erpSupplier): ?><option value="<?php echo (int) ($erpSupplier['id'] ?? 0); ?>"><?php echo s((string) ($erpSupplier['name'] ?? '') . ' · ' . (string) ($erpSupplier['supplier_code'] ?? '')); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-reference-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Referencia</label><input id="tr-part-edit-reference-<?php echo (int) $orderId; ?>" type="text" name="supplier_reference" placeholder="Referencia del proveedor" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-status-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Estado de suministro</label><select id="tr-part-edit-status-<?php echo (int) $orderId; ?>" name="supply_status" data-core-select data-core-select-search="false" class="core-pines-modal__input <?php echo s(ui_field_classes('select')); ?>"><?php foreach ($partSupplyStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-part-edit-expected-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Llegada prevista</label><input id="tr-part-edit-expected-<?php echo (int) $orderId; ?>" type="text" name="expected_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Llegada prevista" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block md:col-span-2"><label for="tr-part-edit-notes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Notas de aprovisionamiento</label><input id="tr-part-edit-notes-<?php echo (int) $orderId; ?>" type="text" name="supply_notes" placeholder="Notas de aprovisionamiento" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 self-end" data-core-form-choice-compat="compact"><input id="tr-part-edit-public-<?php echo (int) $orderId; ?>" type="checkbox" name="is_public" value="1" class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Público</span></label>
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
                <article data-tr-part-card="1" class="rounded-md border border-secondary/10 bg-neutral/30 p-3 space-y-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold text-primary"><?php echo s((string) $p['part_name']); ?></p>
                            <p class="label-mono text-[9px] text-secondary">
                                Cant: <?php echo number_format((float) ($p['quantity'] ?? 0), 2); ?>
                                · Coste: <?php echo number_format((float) ($p['unit_cost'] ?? 0), 2); ?>
                                · PVP: <?php echo number_format((float) ($p['unit_price'] ?? 0), 2); ?>
                                · <?php echo (int) ($p['is_public'] ?? 0) === 1 ? 'PUBLICO' : 'INTERNO'; ?>
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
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
                                <button type="button" data-tr-open-part-edit="1" data-part-id="<?php echo (int) ($p['id'] ?? 0); ?>" data-part-name="<?php echo s((string) ($p['part_name'] ?? '')); ?>" data-quantity="<?php echo s((string) ($p['quantity'] ?? '1')); ?>" data-unit-cost="<?php echo s((string) ($p['unit_cost'] ?? '0')); ?>" data-unit-price="<?php echo s((string) ($p['unit_price'] ?? '0')); ?>" data-erp-product-id="<?php echo (int) ($p['erp_product_id'] ?? 0); ?>" data-supplier-id="<?php echo (int) ($p['supplier_id'] ?? 0); ?>" data-erp-supplier-id="<?php echo (int) ($p['erp_supplier_id'] ?? 0); ?>" data-supplier-reference="<?php echo s((string) ($p['supplier_reference'] ?? '')); ?>" data-supply-status="<?php echo s($partSupplyStatus); ?>" data-expected-at="<?php echo s((string) ($p['expected_at'] ?? '') !== '' ? str_replace(' ', 'T', substr((string) $p['expected_at'], 0, 16)) : ''); ?>" data-supply-notes="<?php echo s((string) ($p['supply_notes'] ?? '')); ?>" data-is-public="<?php echo (int) ($p['is_public'] ?? 0) === 1 ? '1' : '0'; ?>" aria-haspopup="dialog" aria-controls="tr-part-edit-modal-<?php echo (int) $orderId; ?>" data-core-pines-tooltip="1" data-tooltip-content="Editar pieza" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-tertiary/10 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><i <?php echo core_icon_attrs('pencil', 'h-4 w-4'); ?>></i><span class="sr-only">Editar pieza</span></button>
                                <button type="button" hx-post="router.php?view=tr_orden&amp;id=<?php echo (int) $orderId; ?>&amp;action=delete_part" hx-target="#main-content" hx-swap="innerHTML" hx-vals='{"work_order_id":"<?php echo (int) $orderId; ?>","part_id":"<?php echo (int) ($p['id'] ?? 0); ?>"}' hx-confirm="¿Eliminar esta pieza de la orden?" data-core-pines-tooltip="1" data-tooltip-content="Eliminar pieza" aria-label="Eliminar pieza" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-red-500/10 hover:text-red-700 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500/40"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i><span class="sr-only">Eliminar pieza</span></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="tr-order-panel-labor-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-labor-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'labor' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Mano de obra</h3>
                <p class="label-mono text-[9px] text-secondary mt-1">Registra únicamente el tiempo dedicado y la visibilidad de cada trabajo.</p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo count($labor); ?> <?php echo count($labor) === 1 ? 'línea' : 'líneas'; ?></span>
                <?php if (!$isDelivered): ?><button type="button" data-tr-open-labor-modal="1" aria-haspopup="dialog" aria-controls="tr-labor-modal-<?php echo (int) $orderId; ?>" class="px-3 py-2 rounded-md bg-tertiary text-white label-mono text-[9px] uppercase transition-colors hover:bg-tertiary/90 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Añadir mano de obra</button><?php endif; ?>
            </div>
        </div>
        <?php if (!$isDelivered): ?>
        <div id="tr-labor-modal-<?php echo (int) $orderId; ?>" data-tr-labor-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="tr-labor-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Operativa</p>
                            <h3 id="tr-labor-modal-title-<?php echo (int) $orderId; ?>" class="core-pines-modal__title">Añadir mano de obra</h3>
                            <p class="core-pines-modal__description">Registra el tiempo dedicado a esta tarea para el seguimiento interno del taller.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar alta de mano de obra" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=save_labor" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <div class="core-pines-modal__body grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="core-pines-modal__field ui-field-block sm:col-span-2"><label for="tr-labor-concept-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Concepto</label><input id="tr-labor-concept-<?php echo (int) $orderId; ?>" type="text" name="concept" required placeholder="Ej. Revisión de arranque" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-labor-minutes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Minutos</label><input id="tr-labor-minutes-<?php echo (int) $orderId; ?>" type="number" name="minutes" min="1" required placeholder="60" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2 sm:col-span-2" data-core-form-choice-compat="compact"><input type="checkbox" name="is_public" value="1" checked class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Visible para el cliente</span></label>
                        </div>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action">Cancelar</button><button type="submit" class="core-pines-modal__primary-action">Añadir mano de obra</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$isDelivered): ?>
        <div id="tr-labor-edit-modal-<?php echo (int) $orderId; ?>" data-tr-labor-edit-modal="1" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="tr-labor-edit-modal-title-<?php echo (int) $orderId; ?>" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Orden #<?php echo (int) $orderId; ?> · Operativa</p>
                            <h3 id="tr-labor-edit-modal-title-<?php echo (int) $orderId; ?>" data-tr-labor-edit-title="1" class="core-pines-modal__title">Editar mano de obra</h3>
                            <p class="core-pines-modal__description">Actualiza la tarea sin convertir la tarjeta en un formulario inline.</p>
                        </div>
                        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de mano de obra" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
                    </header>
                    <form hx-post="router.php?view=tr_orden&id=<?php echo (int) $orderId; ?>&action=update_labor" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="work_order_id" value="<?php echo (int) $orderId; ?>">
                        <input type="hidden" name="labor_id" id="tr-labor-edit-id-<?php echo (int) $orderId; ?>" value="0">
                        <div class="core-pines-modal__body grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="core-pines-modal__field ui-field-block sm:col-span-2"><label for="tr-labor-edit-concept-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Concepto</label><input id="tr-labor-edit-concept-<?php echo (int) $orderId; ?>" type="text" name="concept" required placeholder="Ej. Revisión de arranque" class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <div class="core-pines-modal__field ui-field-block"><label for="tr-labor-edit-minutes-<?php echo (int) $orderId; ?>" class="<?php echo s(ui_field_label_classes()); ?>">Minutos</label><input id="tr-labor-edit-minutes-<?php echo (int) $orderId; ?>" type="number" name="minutes" min="1" required class="core-pines-modal__input <?php echo s(ui_field_classes('text')); ?>"></div>
                            <label class="core-pines-modal__field inline-flex items-center gap-2" data-core-form-choice-compat="compact"><input id="tr-labor-edit-public-<?php echo (int) $orderId; ?>" type="checkbox" name="is_public" value="1" class="m-0 <?php echo s(ui_field_classes('choice')); ?>"> <span>Visible para el cliente</span></label>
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
                <article data-tr-labor-card="1" class="rounded-md border border-secondary/10 bg-neutral/30 p-3 space-y-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold text-primary"><?php echo s((string) $l['concept']); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo (int) ($l['minutes'] ?? 0); ?> min · <?php echo (int) ($l['is_public'] ?? 0) === 1 ? 'PUBLICO' : 'INTERNO'; ?></p>
                        </div>
                        <div class="flex shrink-0 items-start gap-2">
                            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] whitespace-nowrap"><?php echo (int) ($l['minutes'] ?? 0); ?> min</span>
                            <?php if (!$isDelivered): ?>
                                <button type="button" data-tr-open-labor-edit="1" data-labor-id="<?php echo (int) ($l['id'] ?? 0); ?>" data-concept="<?php echo s((string) ($l['concept'] ?? '')); ?>" data-minutes="<?php echo (int) ($l['minutes'] ?? 0); ?>" data-is-public="<?php echo (int) ($l['is_public'] ?? 0) === 1 ? '1' : '0'; ?>" aria-haspopup="dialog" aria-controls="tr-labor-edit-modal-<?php echo (int) $orderId; ?>" data-core-pines-tooltip="1" data-tooltip-content="Editar mano de obra" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-tertiary/10 hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><i <?php echo core_icon_attrs('pencil', 'h-4 w-4'); ?>></i><span class="sr-only">Editar mano de obra</span></button>
                                <button type="button" hx-post="router.php?view=tr_orden&amp;id=<?php echo (int) $orderId; ?>&amp;action=delete_labor" hx-target="#main-content" hx-swap="innerHTML" hx-vals='{"work_order_id":"<?php echo (int) $orderId; ?>","labor_id":"<?php echo (int) ($l['id'] ?? 0); ?>"}' hx-confirm="¿Eliminar esta línea de mano de obra?" data-core-pines-tooltip="1" data-tooltip-content="Eliminar mano de obra" aria-label="Eliminar mano de obra" class="inline-flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-red-500/10 hover:text-red-700 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-red-500/40"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i><span class="sr-only">Eliminar mano de obra</span></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="tr-order-panel-historial-<?php echo (int) $orderId; ?>" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-historial-<?php echo (int) $orderId; ?>" data-core-pines-tabs-panel="1" <?php echo $orderActiveTab === 'historial' ? '' : 'hidden'; ?> class="bg-surface rounded-lg border border-secondary/10 p-5">
        <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
            <div>
                <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Seguimiento de la orden</p>
                <h3 class="font-display font-bold text-primary uppercase tracking-tight">Timeline</h3>
            </div>
            <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="label-mono text-[9px] uppercase"><?php echo count($events); ?> <?php echo count($events) === 1 ? 'evento' : 'eventos'; ?></span>
        </div>
        <div class="relative space-y-3" data-tr-order-timeline="1">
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
                    $timelineStyle['label'] = tr_status_label($settings, $timelineStageKey);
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
                <article data-tr-timeline-event="1" data-tr-timeline-event-type="<?php echo s($timelineEventType !== '' ? $timelineEventType : 'activity'); ?>" data-tr-timeline-stage="<?php echo s($timelineStageKey !== '' ? $timelineStageKey : ''); ?>" data-ds-accent="<?php echo s($timelineTone); ?>" class="relative overflow-hidden rounded-lg border border-secondary/10 bg-surface p-4 shadow-xs transition-shadow hover:shadow-md">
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
                        <time data-tr-timeline-time="1" datetime="<?php echo s((string) ($e['event_at'] ?? '')); ?>" class="label-mono shrink-0 text-[9px] text-secondary sm:text-right"><?php echo s((string) ($e['event_at'] ?? '')); ?></time>
                    </div>
                    <?php if ($timelineDescription !== ''): ?><div class="mt-3 rounded-md border border-secondary/10 bg-surface/70 px-3 py-2"><p class="text-sm text-primary"><?php echo s($timelineDescription); ?></p></div><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<script>
(() => {
    const root = document.querySelector('[data-tr-vehicle-map]');
    if (!root || root.dataset.trVehicleUiBound === '1') return;
    root.dataset.trVehicleUiBound = '1';
    const filterStatus = root.querySelector('[data-vehicle-filter-status]');
    const selectionLabel = root.querySelector('[data-vehicle-selection-label]');
    const findingItems = Array.from(root.querySelectorAll('[data-vehicle-finding]'));
    const componentButtons = Array.from(root.querySelectorAll('[data-vehicle-component]'));
    const componentLabels = new Map(componentButtons.map((button) => [button.dataset.vehicleComponent || '', button.dataset.vehicleComponentLabel || button.textContent.trim()]));
    const canvas = root.querySelector('[data-vehicle-canvas]');
    const fallback = root.querySelector('[data-vehicle-fallback]');
    const findingModal = root.querySelector('[data-tr-finding-modal="1"]');
    const findingTrigger = root.querySelector('[data-tr-open-finding-modal="1"]');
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
        if (window.TallerVehiculo3D?.mountAll) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const bundleScript = document.createElement('script');
            bundleScript.src = 'router.php?view=tr_orden&action=vehicle_3d_bundle';
            bundleScript.addEventListener('load', resolve, { once: true });
            bundleScript.addEventListener('error', reject, { once: true });
            document.head.appendChild(bundleScript);
        });
    };
    const startRenderer = () => {
        if (!root.isConnected) return Promise.resolve([]);
        if (rendererPromise) return rendererPromise;
        rendererPromise = loadRendererBundle().then(() => {
            if (!window.TallerVehiculo3D?.mountAll) throw new Error('El blueprint del vehículo no está disponible.');
            return Promise.resolve(window.TallerVehiculo3D.mountAll(root));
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
        window.CorePines.openModal(findingModal, { initialFocus: '#tr-finding-title-<?php echo (int) $orderId; ?>' });
    });

    const diagnosisTab = document.querySelector('[data-order-tab="diagnostico"]');
    diagnosisTab?.addEventListener('click', () => window.requestAnimationFrame(() => { startRenderer(); }), { once: true });
    if (diagnosisTab?.getAttribute('aria-selected') === 'true') startRenderer();
})();
</script>
<script>
(() => {
    const root = document.querySelector('[data-tr-order-root="1"]');
    if (!root) return;
    const readActiveOrderTab = () => {
        const selectedTrigger = root.querySelector('[data-order-tab][aria-selected="true"]');
        return String(selectedTrigger?.getAttribute('data-order-tab') || root.dataset.trOrderActiveTab || 'summary');
    };
    if (root.dataset.trOrderSpaBound !== '1') {
        root.dataset.trOrderSpaBound = '1';
        root.addEventListener('click', (event) => {
            const trigger = event.target instanceof Element ? event.target.closest('[data-order-tab]') : null;
            if (trigger && root.contains(trigger)) {
                root.dataset.trOrderActiveTab = String(trigger.getAttribute('data-order-tab') || 'summary');
            }
        });
        root.addEventListener('htmx:configRequest', (event) => {
            const source = event.target instanceof Element ? event.target : null;
            if (!source || !root.contains(source)) return;
            const requestPath = String(event.detail?.requestConfig?.path || event.detail?.pathInfo?.requestPath || '');
            if (!requestPath.includes('view=tr_orden')) return;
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
        const trigger = root.querySelector('[data-tr-open-planning-modal="1"]');
        const modal = root.querySelector('[data-tr-planning-modal="1"]');
        if (!trigger || !modal || trigger.dataset.trPlanningModalBound === '1') return;
        trigger.dataset.trPlanningModalBound = '1';
        trigger.addEventListener('click', () => {
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal(modal, { initialFocus: '#tr-planning-assigned-<?php echo (int) $orderId; ?>' });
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
                trigger: '[data-tr-open-part-modal="1"]',
                modal: '[data-tr-part-modal="1"]',
                focus: '#tr-part-name-<?php echo (int) $orderId; ?>',
                message: 'No se pudo abrir el alta de pieza en este momento.',
            },
            {
                trigger: '[data-tr-open-labor-modal="1"]',
                modal: '[data-tr-labor-modal="1"]',
                focus: '#tr-labor-concept-<?php echo (int) $orderId; ?>',
                message: 'No se pudo abrir el alta de mano de obra en este momento.',
            },
        ];
        bindings.forEach(({ trigger: triggerSelector, modal: modalSelector, focus, message }) => {
            const trigger = root.querySelector(triggerSelector);
            const modal = root.querySelector(modalSelector);
            if (!trigger || !modal || trigger.dataset.trLineItemModalBound === '1') return;
            trigger.dataset.trLineItemModalBound = '1';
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
        const partModal = root.querySelector('[data-tr-part-edit-modal="1"]');
        const laborModal = root.querySelector('[data-tr-labor-edit-modal="1"]');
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
        root.querySelectorAll('[data-tr-open-part-edit="1"]').forEach((trigger) => {
            if (!partModal || trigger.dataset.trLineItemEditBound === '1') return;
            trigger.dataset.trLineItemEditBound = '1';
            trigger.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.mountAll === 'function') window.CorePines.mountAll(partModal);
                setField(partModal, '#tr-part-edit-id-<?php echo (int) $orderId; ?>', trigger.dataset.partId);
                setField(partModal, '#tr-part-edit-product-<?php echo (int) $orderId; ?>', trigger.dataset.erpProductId || '0');
                setField(partModal, '#tr-part-edit-name-<?php echo (int) $orderId; ?>', trigger.dataset.partName);
                setField(partModal, '#tr-part-edit-quantity-<?php echo (int) $orderId; ?>', trigger.dataset.quantity || '1');
                setField(partModal, '#tr-part-edit-cost-<?php echo (int) $orderId; ?>', trigger.dataset.unitCost || '0');
                setField(partModal, '#tr-part-edit-price-<?php echo (int) $orderId; ?>', trigger.dataset.unitPrice || '0');
                setField(partModal, '#tr-part-edit-supplier-<?php echo (int) $orderId; ?>', trigger.dataset.supplierId || '0');
                setField(partModal, '#tr-part-edit-erp-supplier-<?php echo (int) $orderId; ?>', trigger.dataset.erpSupplierId || '0');
                setField(partModal, '#tr-part-edit-reference-<?php echo (int) $orderId; ?>', trigger.dataset.supplierReference);
                setField(partModal, '#tr-part-edit-status-<?php echo (int) $orderId; ?>', trigger.dataset.supplyStatus || 'stock');
                setField(partModal, '#tr-part-edit-expected-<?php echo (int) $orderId; ?>', trigger.dataset.expectedAt || '');
                setField(partModal, '#tr-part-edit-notes-<?php echo (int) $orderId; ?>', trigger.dataset.supplyNotes);
                const publicField = partModal.querySelector('#tr-part-edit-public-<?php echo (int) $orderId; ?>');
                if (publicField) publicField.checked = trigger.dataset.isPublic === '1';
                const title = partModal.querySelector('[data-tr-part-edit-title="1"]');
                if (title) title.textContent = `Editar pieza · ${trigger.dataset.partName || 'línea'}`;
                openModalOrToast(partModal, '#tr-part-edit-name-<?php echo (int) $orderId; ?>', 'No se pudo abrir la edición de pieza en este momento.');
            });
        });
        root.querySelectorAll('[data-tr-open-labor-edit="1"]').forEach((trigger) => {
            if (!laborModal || trigger.dataset.trLineItemEditBound === '1') return;
            trigger.dataset.trLineItemEditBound = '1';
            trigger.addEventListener('click', () => {
                if (window.CorePines && typeof window.CorePines.mountAll === 'function') window.CorePines.mountAll(laborModal);
                setField(laborModal, '#tr-labor-edit-id-<?php echo (int) $orderId; ?>', trigger.dataset.laborId);
                setField(laborModal, '#tr-labor-edit-concept-<?php echo (int) $orderId; ?>', trigger.dataset.concept);
                setField(laborModal, '#tr-labor-edit-minutes-<?php echo (int) $orderId; ?>', trigger.dataset.minutes || '1');
                const publicField = laborModal.querySelector('#tr-labor-edit-public-<?php echo (int) $orderId; ?>');
                if (publicField) publicField.checked = trigger.dataset.isPublic === '1';
                const title = laborModal.querySelector('[data-tr-labor-edit-title="1"]');
                if (title) title.textContent = `Editar mano de obra · ${trigger.dataset.concept || 'tarea'}`;
                openModalOrToast(laborModal, '#tr-labor-edit-concept-<?php echo (int) $orderId; ?>', 'No se pudo abrir la edición de mano de obra en este momento.');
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
})();
</script>
<script>
(() => {
    const openMediaBtn = document.getElementById('tr-open-media');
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
