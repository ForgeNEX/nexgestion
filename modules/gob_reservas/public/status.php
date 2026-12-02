<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * NEX Obras · gob_reservas — endpoint público de estado (alias gobr/status).
 * Patrón de gob_base/public/status.php: autocontenido (bootstrap propio si no
 * entra por router.php), solo GET, solo datos agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gobBootstrap) {
        if (is_file($gobBootstrap)) { require_once $gobBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'gob_reservas', 'name' => 'NEX Obras · Reservas y preventas'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $own = ['gob_preventas'];
    $in  = "'" . implode("','", $own) . "'";
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ($in)")->fetchColumn();
    $out['tables_installed'] = $tables . '/' . count($own);
    $out['db'] = [
        'preventas'         => (int)$pdo->query('SELECT COUNT(*) FROM gob_preventas')->fetchColumn(),
        'pendientes'        => (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE estado = 'pendiente'")->fetchColumn(),
        'confirmadas'       => (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE estado = 'confirmada'")->fetchColumn(),
        'senal_acumulada'   => (float)$pdo->query("SELECT COALESCE(SUM(importe_senal),0) FROM gob_preventas WHERE estado != 'cancelada'")->fetchColumn(),
        'sin_contrato'      => (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE contrato_generado = 0 AND estado != 'cancelada'")->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'gob_reservas', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
