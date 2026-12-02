<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_base — endpoint público de estado (alias gob/status).
 * Autocontenido: hace su propio bootstrap si no entra por router.php.
 * Solo GET, solo datos agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_base', 'name' => 'NEX Obras · Base y Configuración'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $own = ['gob_settings', 'gob_numeracion', 'gob_notificaciones', 'gob_auditoria', 'gob_categorias'];
    $in  = "'" . implode("','", $own) . "'";
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($in)")->fetchColumn();
    $out['tables_installed'] = $tables . '/' . count($own);
    $out['db'] = [
        'settings'   => (int)$pdo->query('SELECT COUNT(*) FROM gob_settings')->fetchColumn(),
        'categorias' => (int)$pdo->query('SELECT COUNT(*) FROM gob_categorias')->fetchColumn(),
    ];
    // Módulos hermanos detectados (probe por tabla centinela)
    require_once __DIR__ . '/../lib.php';
    $out['suite'] = [];
    foreach (gob_suite_sentinels() as $slug => $tbl) {
        if ($slug === 'gob_base') continue;
        $out['suite'][$slug] = gob_table_exists($pdo, $tbl);
    }
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_base', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
