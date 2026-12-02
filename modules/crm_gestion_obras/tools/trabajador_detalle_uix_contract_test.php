<?php

declare(strict_types=1);

/** Render acceptance for the employee-detail UIX contracts. */

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);
require_once $root . '/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';

$schema = (string) file_get_contents($module . '/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT OR IGNORE INTO go_categorias (nombre, label) VALUES ('oficial_1a', 'Oficial de primera')");
$pdo->exec("INSERT INTO go_trabajadores (id, nombre, categoria, coste_hora, telefono, estado, es_jefe_obra)
    VALUES (1, 'Trabajador UIX', 'oficial_1a', 24.5, '+34 600 123 456', 'activo', 1)");
$pdo->exec("INSERT INTO go_fichajes (trabajador_id, obra_id, fecha, horas, tipo)
    VALUES (1, 1, date('now'), 7.5, 'normal')");
$pdo->exec("INSERT INTO go_ausencias (trabajador_id, tipo, fecha_inicio, fecha_fin, turno, notas)
    VALUES (1, 'vacaciones', date('now'), date('now'), 'Completo', 'Fixture de ausencia')");
$pdo->exec("INSERT INTO go_epis (trabajador_id, epi, fecha_entrega, notas)
    VALUES (1, 'Casco UIX', date('now'), 'Fixture de EPI')");
$pdo->exec("INSERT INTO go_prl (trabajador_id, formacion, estado, fecha, fecha_caducidad)
    VALUES (1, 'PRL 20 horas', 'vigente', date('now'), date('now', '+180 days'))");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$render = static function (string $tab) use ($module, $pdo): string {
    // Keep `view` unset so the optional standalone preview guard is bypassed.
    $_GET = ['id' => '1', 'tab' => $tab];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HX_REQUEST'] = '1';
    $module_action_result = null;
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    ob_start();
    try {
        include $module . '/views/trabajador_detalle.php';
    } catch (Throwable $exception) {
        ob_end_clean();
        restore_error_handler();
        throw $exception;
    }
    restore_error_handler();
    return (string) ob_get_clean();
};

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = null;
foreach (($manifest['views'] ?? []) as $candidate) {
    if (($candidate['id'] ?? '') === 'obras_trabajador_detalle') $view = $candidate;
}
$assert(($view['permissions'] ?? []) === ['ver', 'editar'], 'La vista conserva los permisos declarados.');

$rendered = [];
foreach (['resumen', 'ausencias', 'epis', 'prl'] as $tab) {
    $rendered[$tab] = $render($tab);
    $assert($rendered[$tab] !== '', "La pestaña {$tab} renderiza.");
    $assert(str_contains($rendered[$tab], 'Trabajador UIX'), "La ficha conserva el trabajador en {$tab}.");
}
$assert(str_contains($rendered['resumen'], 'Horas por obra') && str_contains($rendered['resumen'], '7,5 h'), 'El resumen conserva horas por obra y el formato local.');
$assert(str_contains($rendered['ausencias'], 'Ausencias registradas') && str_contains($rendered['ausencias'], 'Fixture de ausencia'), 'La pestaña conserva el historial de ausencias.');
$assert(str_contains($rendered['epis'], 'EPIs entregados') && str_contains($rendered['epis'], 'Casco UIX'), 'La pestaña conserva el historial de EPIs.');
$assert(str_contains($rendered['prl'], 'Formación PRL') && str_contains($rendered['prl'], 'PRL 20 horas'), 'La pestaña conserva formación y caducidad PRL.');

$summary = $rendered['resumen'];
$assert(substr_count($summary, 'data-core-kpi-card="1"') === 4, 'Las cuatro métricas consumen CoreKpiCard.');
$assert(substr_count($summary, 'data-ds-accent="neutral"') >= 4, 'Las métricas decorativas conservan cifras neutrales.');
$assert(str_contains($summary, '+34 600 123 456'), 'El teléfono de contacto se conserva como dato de la ficha.');
$assert(str_contains($summary, 'Horas imputadas (total)') && str_contains($summary, 'Coste imputado'), 'CoreKpiCard conserva labels y valores de negocio.');
$assert(str_contains($rendered['epis'], 'aria-label="Eliminar entrega de EPI"')
    && str_contains($rendered['prl'], 'aria-label="Eliminar formación PRL"'), 'Las acciones de borrado mantienen nombre accesible.');

$source = (string) file_get_contents($module . '/views/trabajador_detalle.php');
$assert(!preg_match('/\b(?:bg|text|border|hover:bg|hover:text|hover:border)-(?:slate|gray|indigo|blue|emerald|red)-\d{2,3}\b/', $source), 'La vista no fija colores físicos de la paleta.');
$assert(str_contains($source, "ui_button_classes('danger', 'sm', true)"), 'Las acciones destructivas consumen CoreButton.');
$assert(str_contains($source, 'data-ds-accent="danger" data-ds-accent-role="text"'), 'Los errores de validación usan acento semántico.');
$assert(str_contains($source, "'&action=epi_save'") && str_contains($source, "'&action=epi_delete'"), 'Se conserva el flujo de alta/borrado EPI.');
$assert(str_contains($source, "'&action=prl_save'") && str_contains($source, "'&action=prl_delete'"), 'Se conserva el flujo de alta/borrado PRL.');
foreach (['epi_save', 'epi_delete', 'prl_save', 'prl_delete'] as $actionId) {
    $matches = array_values(array_filter($manifest['actions'] ?? [], static fn(array $action): bool =>
        ($action['id'] ?? '') === $actionId && ($action['view'] ?? '') === 'obras_trabajador_detalle'
    ));
    $assert(count($matches) === 1, "{$actionId} conserva una declaración única en el manifest.");
    $assert(($matches[0]['permission'] ?? null) === 'obras_trabajador_detalle.editar'
        && ($matches[0]['methods'] ?? null) === ['POST'], "{$actionId} conserva permiso/método.");
}

fwrite(STDOUT, "crm_gestion_obras_trabajador_detalle_uix_contract_test: OK (SQLite :memory:, cuatro pestañas, KPI y acciones)\n");
