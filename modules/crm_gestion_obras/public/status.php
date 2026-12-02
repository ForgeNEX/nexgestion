<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * CORECONS · endpoint público de estado (alias obras/status).
 * Autocontenido: hace su propio bootstrap si no entra por router.php.
 * Solo GET, solo datos agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $goBootstrap) {
        if (is_file($goBootstrap)) { require_once $goBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'crm_gestion_obras', 'name' => 'CORECONS · CRM Construcción y Reformas'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'go\\_%'")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'go_%'")->fetchColumn();
    $out['tables_installed'] = $tables;
    $out['db'] = [
        'obras'        => (int)$pdo->query('SELECT COUNT(*) FROM go_obras')->fetchColumn(),
        'presupuestos' => (int)$pdo->query('SELECT COUNT(*) FROM go_presupuestos')->fetchColumn(),
        'leads'        => (int)$pdo->query('SELECT COUNT(*) FROM go_leads')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'crm_gestion_obras', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
