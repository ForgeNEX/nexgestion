<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_obras — endpoint público de estado (alias gob/obras/status).
 * Autocontenido; solo GET, solo agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_obras', 'name' => 'NEX Obras · Obras y proyectos'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $own = ['gob_obras', 'gob_crono_tareas', 'gob_tareas', 'gob_subcontratas', 'gob_subcontrata_hitos',
            'gob_documentos', 'gob_incidencias', 'gob_incidencia_acciones', 'gob_costes', 'gob_geocache'];
    $in  = "'" . implode("','", $own) . "'";
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($in)")->fetchColumn();
    $out['tables_installed'] = $tables . '/' . count($own);
    $out['db'] = [
        'obras'  => (int)$pdo->query('SELECT COUNT(*) FROM gob_obras')->fetchColumn(),
        'costes' => (int)$pdo->query('SELECT COUNT(*) FROM gob_costes')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_obras', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
