<?php

declare(strict_types=1);

/** Render acceptance for the treasury UIX contract and preserved domain flow. */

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

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO go_obras (id, numero, nombre, client_id) VALUES (1, 'OBR-UIX-1', 'Obra UIX', 1)");
$pdo->exec("INSERT INTO go_tesoreria (id, tipo, concepto, importe, fecha_prevista, estado, obra_id)
    VALUES (1, 'cobro', 'Cobro UIX', 125, date('now', '+7 days'), 'previsto', 1),
           (2, 'pago', 'Pago realizado UIX', 40, date('now', '-2 days'), 'realizado', 1)");
$pdo->exec("INSERT INTO go_avales (id, tipo, concepto, entidad, importe, fecha_vencimiento, estado, obra_id)
    VALUES (1, 'aval', 'Aval UIX', 'Banco UIX', 500, date('now', '+120 days'), 'activo', 1)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$render = static function (array $query) use ($module, $pdo): string {
    // Omitting `view` bypasses only the optional standalone preview permission guard.
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = isset($query['partial']) ? '1' : '';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/tesoreria.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        throw $exception;
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$html = $render([]);
$assert(str_contains($html, 'Tesorería') && str_contains($html, 'Cash-flow mensual'), 'La pantalla y el gráfico siguen renderizando.');
$assert(substr_count($html, 'data-core-kpi-card="1"') === 4, 'Las cuatro métricas se componen con CoreKpiCard.');
$assert(substr_count($html, 'data-ds-accent="neutral"') >= 3, 'Cobros, pagos y neto realizado no colorean cifras decorativamente.');
$assert(str_contains($html, 'data-ds-accent="success"') && str_contains($html, 'data-core-kpi-card-emphasis="1"'), 'El neto positivo de 30 días usa tono y énfasis semánticos.');
$assert(str_contains($html, 'Cobro UIX') && str_contains($html, '+125,00') && str_contains($html, '−40,00'), 'La tabla conserva conceptos y signo de los importes.');
$assert(str_contains($html, 'Aval UIX') && str_contains($html, 'Banco UIX'), 'La sección de avales y sus datos siguen presentes.');
$assert(substr_count($html, 'data-core-pines-modal-root="1"') === 2, 'Los formularios de movimiento y aval usan CorePines Modal.');
$assert(substr_count($html, 'data-core-pines-modal-dialog="1"') === 2
    && substr_count($html, 'data-core-pines-modal-close="1"') >= 4, 'Ambos diálogos declaran foco y cierres CorePines.');
$assert(str_contains($html, 'window.CorePines.openModal') && str_contains($html, 'window.CorePines.closeModal'), 'La interacción delega apertura/cierre a CorePines.');
$assert(str_contains($html, 'aria-label="Eliminar movimiento"') && str_contains($html, 'aria-label="Eliminar aval"'), 'Los botones icon-only de borrado tienen nombre accesible.');

$source = (string) file_get_contents($module . '/views/tesoreria.php');
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|violet|rose|emerald|red|blue|sky)-(?:\d{2,3})(?:\/\d{1,3})?\b/', $source), 'La vista no conserva utilidades Tailwind de color físico.');
$assert(str_contains($source, "ui_button_classes('danger', 'sm', true)"), 'Los botones de borrado usan variante CoreButton danger.');
$assert(str_contains($source, "goPost(URL + '&action=' + action, new FormData(form())"), 'Los dos formularios conservan el post por FormData.');
$assert(str_contains($source, "goPost(URL + '&action=tes_estado'"), 'La acción de marcar realizado se conserva.');
$assert(str_contains($source, "goPost(URL + '&action=tes_delete'"), 'La acción de borrar movimiento se conserva.');
$assert(str_contains($source, "goPost(URL + '&action=aval_delete'"), 'La acción de borrar aval se conserva.');
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_tesoreria'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva sus permisos declarados.');
foreach (['tes_save', 'tes_estado', 'tes_delete', 'aval_save', 'aval_delete', 'tes_export'] as $actionId) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_tesoreria'
    ));
    $assert(count($matches) === 1, "{$actionId} conserva una declaración en el manifest.");
    $expectedPermission = in_array($actionId, ['tes_delete', 'aval_delete'], true)
        ? 'obras_tesoreria.eliminar'
        : (in_array($actionId, ['tes_export'], true) ? 'obras_tesoreria.exportar' : 'obras_tesoreria.editar');
    $expectedMethods = $actionId === 'tes_export' ? ['GET', 'POST'] : ['POST'];
    $assert(($matches[0]['permission'] ?? null) === $expectedPermission
        && ($matches[0]['methods'] ?? null) === $expectedMethods, "{$actionId} conserva permiso y método.");
}

$pdo->exec("INSERT INTO go_tesoreria (tipo, concepto, importe, fecha_prevista, estado)
    VALUES ('pago', 'Pago que invierte el neto', 200, date('now', '+10 days'), 'previsto')");
$negativeHtml = $render([]);
$assert(str_contains($negativeHtml, 'data-ds-accent="danger"') && str_contains($negativeHtml, 'data-core-kpi-card-emphasis="1"'), 'El neto negativo de 30 días conserva el estado semántico de déficit.');

$partial = $render(['partial' => 'table', 'q' => 'Pago realizado UIX']);
$assert(str_contains($partial, 'id="go-tes-region"') && str_contains($partial, 'Pago realizado UIX'), 'El fragmento de tabla conserva búsqueda y target HTMX.');
$assert(!str_contains($partial, 'data-core-kpi-card="1"') && !str_contains($partial, 'data-core-pines-modal-root="1"'), 'El fragmento parcial no duplica cabecera ni overlays.');

fwrite(STDOUT, "crm_gestion_obras_tesoreria_uix_render_contract_test: OK (SQLite :memory:, KPI, tabla, dos formularios y manifest)\n");
