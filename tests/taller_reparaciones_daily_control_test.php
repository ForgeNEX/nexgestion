<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/taller_reparaciones';
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("
    CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT);
    CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT, status TEXT);
    CREATE TABLE core_media (
        id INTEGER PRIMARY KEY,
        original_name TEXT,
        mime_type TEXT,
        path TEXT,
        thumbnail_path TEXT,
        entity_type TEXT,
        entity_id INTEGER,
        created_at DATETIME
    );
");
$pdo->exec((string) file_get_contents($module . '/db/install.sqlite.sql'));

$columns = $pdo->query('PRAGMA table_info(mod_tr_work_orders)')->fetchAll(PDO::FETCH_ASSOC);
$assert(in_array('priority', array_column($columns, 'name'), true), 'El esquema SQLite declara priority.');
$indexes = $pdo->query('PRAGMA index_list(mod_tr_work_orders)')->fetchAll(PDO::FETCH_ASSOC);
$assert(in_array('idx_mod_tr_work_orders_priority', array_column($indexes, 'name'), true), 'El esquema SQLite indexa priority.');

require_once $root . '/helpers.php';
require_once $module . '/lib/settings.php';

$settings = tr_settings_get($pdo);
$assert(tr_status_stale_threshold_hours($settings, 'diagnostico') === 24, 'El límite por defecto de diagnóstico es 24 h.');
$reference = new DateTimeImmutable('2026-08-02 12:00:00');
$assert(tr_elapsed_hours('2026-08-01 06:00:00', $reference) === 30, 'El tiempo en etapa se calcula en horas completas.');
$assert(tr_format_elapsed_hours(30) === '1 d 6 h', 'El tiempo en etapa se presenta en días y horas.');

$pdo->exec("
    INSERT INTO clients (id, name, email) VALUES (1, 'Cliente prueba', 'cliente@example.test');
    INSERT INTO users (id, name, email, status) VALUES (1, 'Técnico Uno', 'tecnico@example.test', 'activo');
    INSERT INTO mod_tr_vehicles (id, client_id, plate, brand, model) VALUES (1, 1, '1234ABC', 'Seat', 'León');
    INSERT INTO mod_tr_work_orders (
        id, client_id, vehicle_id, public_code, security_lastname, status, order_type,
        priority, assigned_user_id, promised_delivery_at, breakdown_reason, opened_at,
        created_at, updated_at
    ) VALUES (
        1, 1, 1, 'TRKTEST1', 'test', 'diagnostico', 'reparacion',
        'urgente', 1, datetime('now', '+1 day'), 'No arranca', datetime('now', '-30 hours'),
        datetime('now', '-30 hours'), datetime('now', '-30 hours')
    );
    INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, event_at)
    VALUES (1, 'status', 'Estado actualizado', 'Diagnóstico', datetime('now', '-30 hours'));
");

$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$render = static function (string $path, array $query = []) use ($pdo): string {
    $_GET = $query;
    ob_start();
    include $path;
    return (string) ob_get_clean();
};

$kanban = $render($module . '/views/kanban.php', ['attention' => 'stalled']);
foreach (['Sin avance', 'Urgente', '1234ABC', 'id="tr-m-update-status"', 'role="button"', 'grid-cols-1 md:grid-cols-2 xl:grid-cols-4', 'data-tr-kanban-root="1"', 'data-core-pines-tooltip="1"', 'data-core-hover-card="1"', 'router.php?view=clientes&modo=detalle', 'data-order-vehicle-id', 'id="tr-m-open-client"', 'data-core-pines-modal-root="1"', 'applyCardStatusTone'] as $needle) {
    $assert(str_contains($kanban, $needle), 'El kanban renderiza ' . $needle . '.');
}
$assert(!str_contains($kanban, 'id="tr-vehicle-modal" class="hidden fixed'), 'El detalle del kanban usa el modal CorePines y no el overlay local legacy.');

$panel = $render($module . '/views/panel.php');
foreach (['Hoy en taller', 'Alta o urgente', '1234ABC'] as $needle) {
    $assert(str_contains($panel, $needle), 'El panel renderiza ' . $needle . '.');
}

$agenda = $render($module . '/views/agenda.php');
foreach (['id="tr-agenda-root"', 'id="tr-workshop-calendar"', 'FullCalendar.Calendar', 'eventClick'] as $needle) {
    $assert(str_contains($agenda, $needle), 'La agenda renderiza ' . $needle . '.');
}
$assert(!str_contains($agenda, 'isFullscreen'), 'La agenda no depende del estado Alpine del explorador de Medios.');

$reception = $render($module . '/views/recepcion.php');
foreach (['name="color"', 'data-vehicle-color', 'Color de carrocería'] as $needle) {
    $assert(str_contains($reception, $needle), 'La recepción renderiza ' . $needle . '.');
}

$active = $render($module . '/views/activos.php');
foreach (['Actividad', 'Diagnóstico 0', 'Piezas 0', 'Mano de obra 0'] as $needle) {
    $assert(str_contains($active, $needle), 'Órdenes activas renderiza ' . $needle . '.');
}
$activeSource = (string) file_get_contents($module . '/views/activos.php');
foreach (['findings_count', 'parts_count', 'labor_count'] as $needle) {
    $assert(str_contains($activeSource, $needle), 'Órdenes activas calcula ' . $needle . '.');
}

$order = $render($module . '/views/orden.php', ['id' => 1]);
foreach (['Planificación de la orden', 'data-tr-open-planning-modal="1"', 'data-tr-planning-modal="1"', 'data-core-pines-modal-root="1"', 'data-core-pines-modal-close="1"', 'name="priority"', 'action=update_planning', 'Tiempo en etapa', 'data-tr-order-tabs', 'data-core-pines-tabs="1"', 'data-order-tab="summary"', 'data-order-tab="diagnostico"', 'tr-order-panel-piezas-1', 'Blueprint técnico del vehículo', 'Incidencias técnicas', 'data-tr-vehicle-map', 'data-vehicle-canvas', 'lg:grid-cols-2', 'data-vehicle-component-state', 'Correcta', 'data-tr-open-finding-modal="1"', 'data-tr-finding-modal="1"', 'data-vehicle-finding-zone-select="1"', 'action=save_finding', 'vehicle_3d_bundle', 'startRenderer', 'data-vehicle-fallback', 'mountOrderTabs', 'bindPlanningModal', 'bindLineItemModals', 'data-tr-open-part-modal="1"', 'data-tr-part-modal="1"', 'action=save_part', 'data-tr-open-labor-modal="1"', 'data-tr-labor-modal="1"', 'action=save_labor', 'data-tr-order-timeline="1"', 'data-tr-timeline-event="1"', 'data-tr-timeline-event-type="status"', 'data-tr-timeline-stage="diagnostico"', 'data-ds-accent="special"', 'data-tr-timeline-time="1"', 'Seguimiento de la orden'] as $needle) {
    $assert(str_contains($order, $needle), 'La orden renderiza ' . $needle . '.');
}
$assert((bool) preg_match('/<select id="tr-planning-assigned-1"[^>]*class="core-pines-modal__input ui-field [^"]*"/', $order), 'El selector de responsable combina el contrato CoreSelect y la primitiva CoreForm.');
$assert((bool) preg_match('/<select id="tr-planning-priority-1"[^>]*class="core-pines-modal__input ui-field [^"]*"/', $order), 'El selector de prioridad usa la variante CoreForm select.');
$assert((bool) preg_match('/<input id="tr-planning-delivery-1"[^>]*data-core-datepicker[^>]*class="core-pines-modal__input ui-field [^"]*"/', $order), 'La entrega prometida conserva CoreDatepicker y usa la variante CoreForm text.');
$assert(substr_count($order, 'class="ui-field-label ') >= 3, 'Los tres campos de planificación enlazan etiquetas del CoreForm.');
$corePinesCss = (string) file_get_contents($root . '/assets/css/core-pines.css');
$assert(str_contains($corePinesCss, '.core-pines-modal__field.ui-field-block') && str_contains($corePinesCss, '> label:not(.ui-field-label)'), 'CorePines desactiva su espaciado y piel heredada sólo en bloques de campo migrados.');
$pdo->exec("INSERT INTO mod_tr_work_order_findings (work_order_id, component_key, severity, status, title) VALUES (1, 'engine', 'high', 'open', 'No arranca')");
$orderWithFinding = $render($module . '/views/orden.php', ['id' => 1]);
foreach (['data-vehicle-component-state="fault"', 'Con fallo', 'Hay incidencias abiertas asociadas a zonas del vehículo.'] as $needle) {
    $assert(str_contains($orderWithFinding, $needle), 'La orden marca la incidencia abierta en ' . $needle . '.');
}
$findingDom = new DOMDocument();
$previousLibxmlState = libxml_use_internal_errors(true);
$findingDom->loadHTML($orderWithFinding);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$findingXPath = new DOMXPath($findingDom);
$findingControls = $findingXPath->query("//form[contains(@hx-post, 'action=save_finding')]//*[self::select or self::textarea or self::input[not(@type='hidden')]]");
$assert($findingControls !== false && $findingControls->length === 10, 'Alta y edición de incidencias conservan los diez controles visibles.');
if ($findingControls !== false) {
    foreach ($findingControls as $findingControl) {
        $controlId = $findingControl->getAttribute('id');
        $controlClass = preg_split('/\\s+/', trim($findingControl->getAttribute('class'))) ?: [];
        $assert(in_array('ui-field', $controlClass, true), 'Cada control de incidencia usa la primitive CoreForm.');
        $assert($controlId !== '' && $findingXPath->query('//label[@for=' . json_encode($controlId) . ']')->length === 1, 'Cada control de incidencia conserva una etiqueta asociada.');
    }
}
foreach (['component_key', 'severity', 'status', 'title', 'description'] as $findingFieldName) {
    $assert(substr_count($orderWithFinding, 'name="' . $findingFieldName . '"') === 2, 'Alta y edición mantienen el payload ' . $findingFieldName . '.');
}
$lineItemControls = $findingXPath->query("//form[contains(@hx-post, 'action=save_part') or contains(@hx-post, 'action=update_part') or contains(@hx-post, 'action=save_labor') or contains(@hx-post, 'action=update_labor')]//*[self::select or self::textarea or self::input[not(@type='hidden')]]");
$assert($lineItemControls !== false && $lineItemControls->length === 30, 'Alta y edición de piezas/mano de obra conservan sus treinta controles visibles.');
if ($lineItemControls !== false) {
    foreach ($lineItemControls as $lineItemControl) {
        $lineItemId = $lineItemControl->getAttribute('id');
        $lineItemClass = preg_split('/\\s+/', trim($lineItemControl->getAttribute('class'))) ?: [];
        $assert(in_array('ui-field', $lineItemClass, true), 'Cada control de pieza/mano de obra usa la primitive CoreForm.');
        $wrappedByLabel = $findingXPath->query('ancestor::label[1]', $lineItemControl)->length > 0;
        $hasAssociatedLabel = $wrappedByLabel || ($lineItemId !== '' && $findingXPath->query('//label[@for=' . json_encode($lineItemId) . ']')->length === 1);
        $assert($hasAssociatedLabel, 'El control ' . $lineItemControl->getAttribute('name') . ' mantiene su etiqueta accesible.');
    }
}
$assert(!str_contains($order, 'data-order-tab="cobro"') && !str_contains($order, 'data-order-tab="finanzas"') && !str_contains($order, 'data-order-tab="medios"'), 'Cobro, Presupuesto y Medios no ocupan pestañas internas de la ficha.');
$assert(str_contains($order, 'hx-swap="innerHTML"') && str_contains($order, 'hx-sync="#main-content:replace"'), 'Los CTAs superiores de la orden usan el contrato SPA del shell.');
$assert(str_contains($order, 'hx-push-url="admin.php?view=tr_pedidos'), 'Pedidos conserva la URL canónica en navegación HTMX.');
$orderSource = (string) file_get_contents($module . '/views/orden.php');
$assert(str_contains($orderSource, 'data-tr-open-part-edit="1"') && str_contains($orderSource, 'data-tr-part-edit-modal="1"') && str_contains($orderSource, 'data-tr-open-labor-edit="1"') && str_contains($orderSource, 'data-tr-labor-edit-modal="1"'), 'La orden ofrece edición modal para las tarjetas de piezas y mano de obra.');
$assert(str_contains($orderSource, 'data-core-pines-tooltip="1"') && str_contains($orderSource, 'core_icon_attrs(\'pencil\'') && str_contains($orderSource, 'core_icon_attrs(\'trash-2\''), 'Las tarjetas exponen acciones mínimas con tooltip e iconos Core.');
$assert(!str_contains($orderSource, 'Editar pieza</summary>') && !str_contains($orderSource, 'Editar mano de obra</summary>'), 'Las tarjetas no contienen formularios de edición inline.');
$assert(str_contains($orderSource, 'data-tr-part-card="1"') && str_contains($orderSource, 'data-tr-labor-card="1"'), 'La orden declara tarjetas diferenciadas para piezas y mano de obra.');
$assert(preg_match('/<script>\s*const orderRoot\b/s', $orderSource) !== 1, 'La vista de orden no declara orderRoot en el ámbito global tras un swap HTMX.');
$assert(!str_contains($orderSource, 'tr-order-panel-cobro-') && !str_contains($orderSource, 'DocumentTemplateEngine.open(\'budget\''), 'La ficha no expone gestión de cobro ni presupuesto CRM en esta fase.');
$assert(!str_contains($orderSource, 'router.php?view=propuestas_presupuestos&search='), 'La ficha delegará presupuesto y cobro al CRM en una fase posterior.');
$assert(!str_contains($orderSource, 'name="hourly_rate"') && !str_contains($orderSource, 'Tarifa / h'), 'La ficha de mano de obra solo solicita tiempo y concepto.');
$assert(!str_contains($orderSource, 'tr-export-estimate-pdf') && !str_contains($orderSource, 'action=save_estimate'), 'La ficha no conserva el formulario de presupuesto local como superficie principal.');
$activeSource = (string) file_get_contents($module . '/views/activos.php');
$assert(str_contains($activeSource, "new ListAction('view'") && str_contains($activeSource, "new ListAction('edit'"), 'Activos separa ver ficha y edición real.');
$assert(str_contains($activeSource, 'data-tr-active-order-edit="1"') && str_contains($activeSource, 'tr-active-order-edit-modal'), 'Activos declara el modal de edición contextual.');
$assert(str_contains($activeSource, 'action=update_order') && is_file($module . '/actions/update_order.php'), 'Activos conecta el modal con una acción POST declarada.');
$assert(!str_contains($activeSource, "ListAction::post('delete'"), 'Activos no ofrece borrado porque las órdenes abiertas no se pueden eliminar.');

foreach (['save_part.php', 'update_part.php', 'delete_part.php', 'save_labor.php', 'update_labor.php', 'delete_labor.php'] as $lineAction) {
    $lineActionSource = (string) file_get_contents($module . '/actions/' . $lineAction);
    $assert(!str_contains($lineActionSource, 'tr_commercial_budget_sync'), 'La acción ' . $lineAction . ' no gestiona presupuesto CRM desde el taller.');
}

$_POST = ['order_tab' => 'labor'];
$laborOrder = $render($module . '/views/orden.php', ['id' => 1]);
$_POST = [];
$assert(str_contains($laborOrder, 'data-tr-order-active-tab="labor"'), 'La orden conserva la pestaña activa recibida por la acción.');
$assert(str_contains($laborOrder, 'data-order-tab="labor" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger is-active"'), 'La pestaña de mano de obra vuelve activa tras una acción SPA.');
$assert(str_contains($laborOrder, 'tr-order-panel-labor-1" role="tabpanel" tabindex="0" aria-labelledby="tr-order-tab-labor-1" data-core-pines-tabs-panel="1"  class='), 'El panel de mano de obra vuelve visible tras una acción SPA.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$planningActions = array_values(array_filter(
    (array) ($manifest['actions'] ?? []),
    static fn(array $action): bool => ($action['view'] ?? '') === 'tr_orden' && ($action['id'] ?? '') === 'update_planning'
));
$assert(count($planningActions) === 1, 'El manifiesto registra update_planning una sola vez.');
$assert(($planningActions[0]['permission'] ?? '') === 'tr_orden.editar', 'update_planning exige permiso de edición.');
$assert(($planningActions[0]['methods'] ?? []) === ['POST'], 'update_planning solo admite POST.');
$orderEditActions = array_values(array_filter(
    (array) ($manifest['actions'] ?? []),
    static fn(array $action): bool => ($action['view'] ?? '') === 'tr_activos' && ($action['id'] ?? '') === 'update_order'
));
$assert(count($orderEditActions) === 1, 'El manifiesto registra update_order una sola vez.');
$assert(($orderEditActions[0]['permission'] ?? '') === 'tr_activos.editar', 'update_order exige permiso de edición de activas.');
$assert(($orderEditActions[0]['methods'] ?? []) === ['POST'], 'update_order solo admite POST.');

$statusAction = (string) file_get_contents($module . '/actions/update_status.php');
$assert(str_contains($statusAction, "if (\$currentStatus === 'entregado')"), 'El backend bloquea la reapertura de órdenes entregadas.');
$assert(str_contains($statusAction, '$pdo->beginTransaction()') && str_contains($statusAction, '$pdo->commit()'), 'El estado y el timeline se actualizan en una transacción.');

echo "Taller daily control tests passed\n";
