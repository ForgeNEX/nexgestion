<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * CAPTACIÓN · endpoint público de estado (alias captacion/status).
 * Autocontenido: hace su propio bootstrap si no entra por router.php.
 * Solo GET y solo datos agregados no sensibles (ningún dato de propietarios).
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $cvBootstrap) {
        if (is_file($cvBootstrap)) { require_once $cvBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'captacion_vehiculos', 'name' => 'Captación de vehículos'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $out['tables_installed'] = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'cv\\_%'")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'cv_%'")->fetchColumn();
    $out['db'] = [
        'captaciones'  => (int)$pdo->query('SELECT COUNT(*) FROM cv_captaciones WHERE deleted_at IS NULL')->fetchColumn(),
        'archivadas'   => (int)$pdo->query('SELECT COUNT(*) FROM cv_captaciones WHERE deleted_at IS NULL AND archivado_en IS NOT NULL')->fetchColumn(),
        'contactos'    => (int)$pdo->query('SELECT COUNT(*) FROM cv_contactos')->fetchColumn(),
        'opciones'     => (int)$pdo->query('SELECT COUNT(*) FROM cv_opciones WHERE oculto = 0')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'captacion_vehiculos', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
