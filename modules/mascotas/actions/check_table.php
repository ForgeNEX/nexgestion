<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_admin.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');

$result = ['ok' => false, 'table_exists' => false, 'row_count' => 0, 'error' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    $tableExists = false;
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    try {
        if ($driver === 'sqlite') {
            $chk = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='mod_clientes_peludos_pets'");
            $tableExists = (bool) $chk->fetch();
        } else {
            $chk = $pdo->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mod_clientes_peludos_pets'");
            $tableExists = (bool) $chk->fetch();
        }
    } catch (Throwable $_e) {
        $tableExists = false;
    }

    $result['table_exists'] = $tableExists;

    if ($tableExists) {
        $stmt = $pdo->query('SELECT COUNT(*) FROM mod_clientes_peludos_pets');
        $result['row_count'] = (int) $stmt->fetchColumn();
        $result['ok'] = true;
    } else {
        $result['error'] = 'Tabla no existe. El módulo no ha sido instalado correctamente.';
    }
} catch (Throwable $e) {
    $result['error'] = 'Error al verificar tabla: ' . $e->getMessage();
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
