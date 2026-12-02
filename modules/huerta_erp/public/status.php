<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * Grupo Huerta · endpoint público de estado (alias huerta/status).
 * Autocontenido: hace su propio bootstrap si no entra por router.php.
 * Solo GET, solo datos agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $hueBootstrap) {
        if (is_file($hueBootstrap)) { require_once $hueBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'huerta_erp', 'name' => 'Grupo Huerta ERP'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND (table_name LIKE 'hue\\_%' OR table_name LIKE 'tec\\_%')")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND (name LIKE 'hue\_%' ESCAPE '\\' OR name LIKE 'tec\_%' ESCAPE '\\')")->fetchColumn();
    $out['tables_installed'] = $tables;
    $out['db'] = [
        'obras'        => (int)$pdo->query('SELECT COUNT(*) FROM hue_obras')->fetchColumn(),
        'presupuestos' => (int)$pdo->query('SELECT COUNT(*) FROM hue_presupuestos')->fetchColumn(),
        'certificaciones' => (int)$pdo->query('SELECT COUNT(*) FROM hue_certificaciones')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'huerta_erp', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
