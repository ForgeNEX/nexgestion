<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'GET') {
    http_response_code(405);
    exit('Method Not Allowed');
}
// public gestor-rrss/status — salud del módulo. Autocontenido: bootstrap propio
// si no entra por router.php. Token opcional en gr_ajustes clave status_token.

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Bootstrap autocontenido: primero el db.php del core real (<raiz>/db.php); modules/db.php es solo un harness de preview.
    foreach ([dirname(__DIR__, 3), dirname(__DIR__, 2)] as $grBase) {
        if (is_file($grBase . '/db.php')) { require_once $grBase . '/db.php'; break; }
    }
}
header('Content-Type: application/json; charset=utf-8');
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Sin conexión de base de datos']);
    return;
}

try {
    $tk = null;
    try {
        $st = $pdo->prepare('SELECT valor FROM gr_ajustes WHERE clave = ?');
        $st->execute(['status_token']);
        $tk = $st->fetchColumn() ?: null;
    } catch (Throwable $e) { $tk = null; }
    if ($tk !== null && !hash_equals((string) $tk, (string) ($_GET['token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token inválido']);
        return;
    }

    // recuento de tablas portable (information_schema en MySQL, sqlite_master en SQLite)
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables
                                WHERE table_schema = DATABASE() AND table_name LIKE 'gr\\_%'")->fetchColumn();
    } else {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'gr_%'")->fetchColumn();
    }
    $counts = [];
    foreach (['gr_marcas', 'gr_cuentas', 'gr_posts', 'gr_interacciones', 'gr_webhooks'] as $t) {
        try { $counts[$t] = (int) $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn(); }
        catch (Throwable $e) { $counts[$t] = null; }
    }
    echo json_encode([
        'ok' => true,
        'module' => 'gestor_rrss',
        'installed' => $n >= 18,
        'tables' => $n,
        'counts' => $counts,
        'time' => date('c'),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error interno']);
}
