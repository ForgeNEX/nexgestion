<?php

declare(strict_types=1);

/** Render contract for certification states, actions, accessible progress and CorePines form. */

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
$pdo->exec("INSERT INTO go_obras (id, numero, nombre, client_id, estado) VALUES (1, 'OBR-TEST-01', 'Obra contrato', 1, 'ejecucion')");
$pdo->exec("INSERT INTO go_facturas (id, numero, direccion, obra_id, fecha) VALUES (1, 'FAC-TEST-01', 'emitida', 1, '2026-09-01')");
$pdo->exec("INSERT INTO go_certificaciones (id, numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha) VALUES
    (1, 'CERT-TEST-EMITIDA', 1, 'Cimentación', 45, 1200, 'Acta firmada', 'emitida', '2026-08-10'),
    (2, 'CERT-TEST-FACTURADA', 1, 'Estructura', 120, 800, NULL, 'facturada', '2026-08-20')");
$pdo->exec('UPDATE go_certificaciones SET factura_id = 1 WHERE id = 2');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};
$render = static function (array $query = []) use ($module, $assert, $pdo): string {
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = isset($query['partial']) ? '1' : '';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/certificaciones.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        $assert(false, (string)$exception);
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$full = $render();
$emitida = $render(['partial' => 'table', 'est' => 'emitida']);
$facturada = $render(['partial' => 'table', 'est' => 'facturada']);
$assert(str_contains($full, 'CERT-TEST-EMITIDA') && str_contains($full, 'CERT-TEST-FACTURADA')
    && str_contains($full, 'FAC-TEST-01'), 'Se conservan las dos ramas de estado y el vínculo a factura.');
$assert(substr_count($full, 'data-ds-component="kpi-card"') >= 3
    && str_contains($full, 'Pendiente de facturar') && str_contains($full, 'Facturadas'), 'Se renderizan los tres KPI Core con sus estados semánticos.');
$assert(str_contains($full, 'data-ds-component="progress"') && str_contains($full, 'aria-valuenow="45.00"')
    && str_contains($full, 'aria-valuenow="100.00"') && str_contains($full, 'width:100.00%'), 'El progreso expone rango accesible y limita el valor visual al rango contractual.');
$assert(str_contains($full, 'Emitir factura parcial') && str_contains($full, 'Editar certificación')
    && str_contains($full, 'Eliminar certificación') && str_contains($full, 'target="_blank"'), 'La certificación emitida conserva factura, edición, borrado y PDF en pestaña nueva.');
$assert(substr_count($full, 'aria-label="Editar certificación"') === 1
    && substr_count($full, 'aria-label="Eliminar certificación"') === 1
    && substr_count($full, 'aria-label="Emitir factura parcial"') === 1, 'La certificación facturada no expone acciones mutables.');
$assert(str_contains($emitida, 'CERT-TEST-EMITIDA') && !str_contains($emitida, 'CERT-TEST-FACTURADA')
    && str_contains($facturada, 'CERT-TEST-FACTURADA') && !str_contains($facturada, 'CERT-TEST-EMITIDA'), 'Los chips de estado siguen filtrando la rama correcta.');
$assert(str_contains($full, 'id="go-cert-modal" data-core-pines-modal-root="1"')
    && str_contains($full, 'role="dialog" aria-modal="true"') && str_contains($full, 'data-core-pines-modal-close="1"')
    && str_contains($full, 'name="obra_id"') && str_contains($full, 'name="pct_completado"')
    && str_contains($full, 'name="importe"') && str_contains($full, 'name="fecha"')
    && str_contains($full, 'data-err="fecha" data-ds-accent="danger"'), 'El formulario mantiene payload y contrato CorePines/feedback semántico.');
$assert(str_contains($full, "goPost(URL + '&action=cert_save', new FormData(form())")
    && str_contains($full, "goPost(URL + '&action=cert_facturar', { id: id }")
    && str_contains($full, "goPost(URL + '&action=cert_delete', { id: id }")
    && str_contains($full, 'hx-target="#go-cert-region" hx-swap="outerHTML"'), 'Se preservan acciones y recarga de fragmento HTMX.');
$assert(str_contains($emitida, 'id="go-cert-region"') && !str_contains($emitida, 'data-core-pines-modal-root="1"'), 'La respuesta parcial no duplica el modal.');

$source = (string) file_get_contents($module . '/views/certificaciones.php');
$assert(str_contains($source, 'window.CorePines.openModal(modal(), { initialFocus: \'[name="obra_id"]\' })')
    && str_contains($source, 'window.CorePines.closeModal(modal())'), 'La apertura y cierre delegan en CorePines.');
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn(array $candidate): bool =>
    ($candidate['id'] ?? '') === 'obras_certificaciones'
))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'crear', 'editar', 'eliminar', 'exportar', 'bulk'], 'La vista conserva sus permisos.');
foreach (['cert_save' => ['obras_certificaciones.editar', ['POST']], 'cert_facturar' => ['obras_certificaciones.editar', ['POST']], 'cert_delete' => ['obras_certificaciones.eliminar', ['POST']], 'cert_pdf' => ['obras_certificaciones.exportar', ['GET', 'POST']]] as $actionId => [$permission, $methods]) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_certificaciones'
    ));
    $assert(count($matches) === 1 && ($matches[0]['permission'] ?? null) === $permission
        && ($matches[0]['methods'] ?? null) === $methods, "{$actionId} conserva permiso y método.");
}

fwrite(STDOUT, "UIX certificaciones: OK\n");
