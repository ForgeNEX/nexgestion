<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
/**
 * GOOGLE BUSINESS · endpoint público de estado (alias google-business/status).
 * Autocontenido: hace su propio bootstrap si no entra por router.php.
 * Solo GET, solo datos agregados no sensibles.
 */
if (!isset($GLOBALS['pdo'])) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3) . '/db.php', dirname(__DIR__, 2) . '/db.php'] as $gbBootstrap) {
        if (is_file($gbBootstrap)) { require_once $gbBootstrap; break; }
    }
}

header('Content-Type: application/json; charset=utf-8');

$out = ['ok' => true, 'module' => 'google_bussines', 'name' => 'Google Business · Fichas de Google'];
try {
    $pdo = $GLOBALS['pdo'];
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/../manifest.json'), true) ?: [];
    $out['version'] = (string)($manifest['version'] ?? '0');
    $out['views']   = count($manifest['views'] ?? []);
    $out['actions'] = count($manifest['actions'] ?? []);
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = $driver === 'mysql'
        ? (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'gb\\_%'")->fetchColumn()
        : (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'gb_%'")->fetchColumn();
    $out['tables_installed'] = $tables;
    $out['db'] = [
        'cuentas'  => (int)$pdo->query('SELECT COUNT(*) FROM gb_cuentas WHERE deleted_at IS NULL')->fetchColumn(),
        'fichas'   => (int)$pdo->query('SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL')->fetchColumn(),
        'reviews'  => (int)$pdo->query('SELECT COUNT(*) FROM gb_reviews')->fetchColumn(),
        'posts'    => (int)$pdo->query('SELECT COUNT(*) FROM gb_posts')->fetchColumn(),
        'keywords' => (int)$pdo->query('SELECT COUNT(*) FROM gb_keywords WHERE activo = 1')->fetchColumn(),
    ];
} catch (Throwable $e) {
    $out = ['ok' => false, 'module' => 'google_bussines', 'error' => 'Módulo no instalado o BD no disponible.'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
