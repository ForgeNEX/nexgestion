<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_postventa — endpoint público de estado (alias gob/postventa/status).
 * Autocontenido; solo GET, solo agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_postventa', 'name' => 'NEX Obras · Postventa y garantías'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'gob_garantias'")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'gob_garantias'")->fetchColumn();
    $out['tables_installed'] = $tables . '/1';
    $out['db'] = ['garantias' => (int)$pdo->query('SELECT COUNT(*) FROM gob_garantias')->fetchColumn()];
    // Incidencias de postventa viven en gob_incidencias (gob_obras, depends_on duro)
    require_once __DIR__ . '/../../gob_base/lib.php';
    if (gob_table_exists($pdo, 'gob_incidencias')) {
        $out['db']['incidencias_postventa'] = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE ambito = 'postventa'")->fetchColumn();
    }
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_postventa', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
