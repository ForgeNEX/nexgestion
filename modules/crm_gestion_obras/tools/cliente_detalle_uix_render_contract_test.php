<?php

declare(strict_types=1);

/** Render contract for the CRM customer 360 UIX adoption. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
require_once $root . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$_SESSION = [];
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, email TEXT, address TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec("INSERT INTO clients (id, name, phone, email, address, created_at)
    VALUES (1, 'Cliente UIX', '+34 600 111 222', 'cliente@example.test', 'Calle UIX 1', datetime('now'))");
$pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Agente UIX')");

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, user_id, created_at)
    VALUES ('cliente', 1, 1, 'llamada', 'Seguimiento UIX', 'Detalle de prueba', 1, datetime('now', '-200 days'))");
$pdo->exec("INSERT INTO go_obras (id, numero, nombre, client_id, progreso_pct, importe_contratado, fecha_inicio, fecha_fin_prevista)
    VALUES (1, 'OBR-UIX-1', 'Obra UIX', 1, 65, 12000, date('now', '-30 days'), date('now', '+60 days'))");
$pdo->exec("INSERT INTO go_presupuestos (id, numero, client_id, pec, estado, valido_hasta)
    VALUES (1, 'PRE-UIX-1', 1, 15000, 'aceptado', date('now', '+30 days'))");
$pdo->exec("INSERT INTO go_incidencias (id, numero, ambito, client_id, tipo, titulo, estado, fecha_limite)
    VALUES (1, 'INC-UIX-1', 'postventa', 1, 'acabados', 'Incidencia UIX', 'abierta', date('now', '+20 days'))");
$pdo->exec("INSERT INTO go_facturas (id, numero, client_id, concepto, base, iva_pct, iva, total, estado, fecha, vencimiento)
    VALUES (1, 'FAC-UIX-1', 1, 'Factura UIX', 1000, 21, 210, 1210, 'emitida', date('now'), date('now', '+15 days'))");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$render = static function (string $tab) use ($module, $pdo): string {
    // Keep route `view` unset so the optional standalone preview guard is bypassed.
    $_GET = ['id' => '1', 'tab' => $tab];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/cliente_detalle.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        throw $exception;
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$tabs = ['interacciones', 'obras', 'presupuestos', 'incidencias', 'facturas'];
$rendered = [];
foreach ($tabs as $tab) {
    $rendered[$tab] = $render($tab);
    $assert(str_contains($rendered[$tab], 'Cliente UIX'), "La ficha conserva el encabezado en {$tab}.");
    $assert(substr_count($rendered[$tab], 'data-core-kpi-card="1"') === 4, "La pestaña {$tab} conserva las cuatro métricas.");
    $assert(str_contains($rendered[$tab], 'data-ds-tone="warning"'), "La alerta de inactividad conserva semántica en {$tab}.");
}
$assert(str_contains($rendered['interacciones'], 'Seguimiento UIX') && str_contains($rendered['interacciones'], 'Registrar interacción manual'), 'Timeline y formulario de interacción siguen disponibles.');
$assert(str_contains($rendered['obras'], 'OBR-UIX-1') && str_contains($rendered['obras'], 'role="progressbar"'), 'Obras conservan detalle y progreso accesible.');
$assert(str_contains($rendered['presupuestos'], 'PRE-UIX-1'), 'La pestaña lista presupuestos.');
$assert(str_contains($rendered['incidencias'], 'INC-UIX-1'), 'La pestaña lista incidencias postventa.');
$assert(str_contains($rendered['facturas'], 'FAC-UIX-1'), 'La pestaña lista facturas emitidas.');

$inactive = $rendered['interacciones'];
$assert(str_contains($inactive, 'Cliente inactivo:') && str_contains($inactive, 'successMessage'), 'Cliente inactivo ofrece alerta semántica y copia mediante CorePines.');
$assert(substr_count($inactive, 'hx-get="router.php?view=obras_cliente_detalle') >= 4
    && substr_count($inactive, 'hx-push-url="true"') >= 4, 'Los KPI conservan destinos, navegación HTMX y push URL.');
$assert(str_contains($inactive, 'name="client_id"') && str_contains($inactive, 'name="titulo"')
    && str_contains($inactive, 'name="detalle"') && str_contains($inactive, 'name="fecha"'), 'El formulario mantiene sus nombres de payload.');

$source = (string) file_get_contents($module . '/views/cliente_detalle.php');
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky|amber|teal|fuchsia)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista ya no fija utilidades Tailwind de color físico.');
$assert(str_contains($source, 'include __DIR__ . \'/../../../views/partials/core_kpi_card.php\';'), 'Las métricas consumen el partial CoreKpiCard oficial.');
$assert(str_contains($source, 'window.CorePines.copyText(') && !str_contains($source, 'go_color_classes('), 'Copia y acentos del timeline usan primitives/token semántico, no piel local.');
$assert(str_contains($source, "goPost(detUrl('interacciones') + '&action=cliente_interaccion_save'")
    && str_contains($source, "'router.php?view=obras_cliente_detalle&id=' + id + '&action=cliente_reactivar'"), 'Los flujos de interacción y reactivación conservan sus rutas/acciones.');

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_cliente_detalle'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'editar'], 'La vista mantiene sus permisos.');
foreach (['cliente_interaccion_save', 'cliente_reactivar'] as $actionId) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_cliente_detalle'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === 'obras_cliente_detalle.editar'
        && ($matches[0]['methods'] ?? null) === ['POST'], "{$actionId} conserva permiso/método.");
}

$pdo->exec("UPDATE go_interacciones SET created_at = datetime('now') WHERE client_id = 1");
$active = $render('interacciones');
$assert(!str_contains($active, 'Cliente inactivo:') && str_contains($active, 'Cliente activo'), 'El estado de actividad se mantiene según la última interacción.');

fwrite(STDOUT, "crm_gestion_obras_cliente_detalle_uix_render_contract_test: OK (SQLite :memory:, cinco tabs, KPI, inactividad, copy y payload)\n");
