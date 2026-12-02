<?php
/**
 * CORECONS · DIAGNÓSTICO — Recorre el mismo circuito que opp_save paso a paso
 * y emite JSON con el resultado de cada uno. Autocontenido a propósito: no
 * carga nada del módulo fuera de un try/catch para poder informar del punto
 * EXACTO donde revienta. Abrir en el navegador:
 *   router.php?view=obras_pipeline&action=go_diag
 */

// El guard va PRIMERO y es VINCULANTE, igual que en las otras 180 acciones.
// Antes se invocaba más abajo dentro de un paso del diagnóstico y su veredicto
// solo se REPORTABA: el endpoint se ejecutaba igual sin sesión, sin permiso y
// con el módulo deshabilitado, publicando la ruta del servidor y los ficheros
// del core, y ejecutando su INSERT de prueba. Pide permiso de edición porque
// escribe (paso «insert_prueba»), no solo de lectura.
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}

$__diag = ['ok' => true, 'steps' => []];
$__step = function (string $name, callable $fn) use (&$__diag) {
    try {
        $__diag['steps'][$name] = ['ok' => true, 'info' => $fn()];
    } catch (Throwable $e) {
        $__diag['ok'] = false;
        $__diag['steps'][$name] = ['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()
            . ' — ' . basename((string)$e->getFile()) . ':' . $e->getLine()];
    }
};

// Si algo revienta con un FATAL (no capturable), emitir lo recopilado + el error.
$GLOBALS['__go_diag_ref'] = &$__diag;
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    if (empty($GLOBALS['__go_diag_emitted'])) {
        echo "\n" . json_encode([
            'ok' => false,
            'FATAL' => $e['message'] . ' — ' . basename((string)$e['file']) . ':' . $e['line'],
            'steps' => $GLOBALS['__go_diag_ref']['steps'] ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
});

// ── 1 · Entorno PHP ──────────────────────────────────────────────────────────
$__step('php', function () {
    return ['version' => PHP_VERSION, 'sapi' => PHP_SAPI,
            'opcache' => function_exists('opcache_get_status') && is_array(@opcache_get_status(false)) ? 'activo' : 'no'];
});

// ── 2 · Ficheros del core en la raíz ────────────────────────────────────────
$__step('core_files', function () {
    $base = realpath(__DIR__ . '/../../../') ?: '(sin resolver)';
    $out = ['basePath' => $base];
    foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php', '/router.php', '/admin.php'] as $f) {
        $out[$f] = is_file($base . $f) ? 'existe' : 'NO EXISTE';
    }
    return $out;
});

// ── 3 · Conexión BD ──────────────────────────────────────────────────────────
$__step('pdo', function () {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        global $pdo;
    }
    if (!$pdo instanceof PDO) return 'NO HAY $pdo — el core no la ha inyectado en este contexto';
    return ['driver' => $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
            'version' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION)];
});

// ── 4 · Guard del módulo (ya ejecutado arriba; aquí solo se informa) ────────
$__step('guard', function () use ($__guard) {
    return $__guard;
});

// ── 5 · Carga de helpers del módulo (incluye deps del core) ─────────────────
$__step('helpers', function () {
    require_once __DIR__ . '/../includes/helpers.php';
    return 'helpers.php cargado; go_sql_now=' . (function_exists('go_sql_now') ? 'OK' : 'FALTA');
});

// ── 6 · Catálogos que usa opp_save ───────────────────────────────────────────
$__step('catalogos', function () {
    return ['tipos_obra' => count(go_tipos_obra()), 'etapas' => array_keys(go_etapas_pipeline())];
});

// ── 7 · Tablas y columnas ────────────────────────────────────────────────────
$__step('tablas', function () {
    $pdo = $GLOBALS['pdo'];
    $out = [];
    foreach (['go_oportunidades', 'go_etapas', 'go_auditoria', 'clients'] as $t) {
        try { $pdo->query("SELECT 1 FROM {$t} LIMIT 1"); $out[$t] = 'OK'; }
        catch (Throwable $e) { $out[$t] = 'ERROR: ' . $e->getMessage(); }
    }
    try {
        $cols = go_is_mysql($pdo)
            ? array_column($pdo->query("DESCRIBE go_oportunidades")->fetchAll(PDO::FETCH_ASSOC), 'Field')
            : array_column($pdo->query("PRAGMA table_info(go_oportunidades)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        $out['columnas_go_oportunidades'] = implode(', ', $cols);
    } catch (Throwable $e) { $out['columnas_go_oportunidades'] = 'ERROR: ' . $e->getMessage(); }
    return $out;
});

// ── 8 · INSERT real de prueba (se borra al momento) ──────────────────────────
$__step('insert_prueba', function () {
    $pdo = $GLOBALS['pdo'];
    $pdo->prepare("INSERT INTO go_oportunidades (nombre, client_id, lead_id, tipo_obra, importe_estimado, etapa, etapa_desde, estado, prob_cierre, agente_id)
                   VALUES (?,?,?,?,?,?, " . go_sql_now($pdo) . ", 'abierta', ?, ?)")
        ->execute(['[DIAG] borrar', null, null, 'reforma_integral', 1.0, 'contacto', 0, null]);
    $id = (int)$pdo->lastInsertId();
    go_audit('crm', 'go_oportunidades', $id, 'crear');
    $pdo->prepare("DELETE FROM go_oportunidades WHERE id = ?")->execute([$id]);
    return "INSERT+AUDIT+DELETE OK (id de prueba {$id}) — opp_save deberia funcionar";
});

// ── Emitir y cortar ──────────────────────────────────────────────────────────
$GLOBALS['__go_diag_emitted'] = true;
while (ob_get_level() > 0) { @ob_end_clean(); }
if (!headers_sent()) {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
}
echo json_encode($__diag, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;
