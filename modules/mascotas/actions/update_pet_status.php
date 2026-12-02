<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
ob_start();
error_reporting(0);

$result = ['ok' => false, 'error' => null, 'message' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    $petId     = (int) ($_POST['pet_id'] ?? 0);
    $newStatus = trim((string) ($_POST['status'] ?? ''));

    if ($petId <= 0) {
        throw new Exception('Pet ID inválido.');
    }
    if ($newStatus === '') {
        throw new Exception('Estado inválido.');
    }

    $nowExpr = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "datetime('now')" : 'NOW()';
    $stmt = $pdo->prepare("UPDATE mod_clientes_peludos_pets SET status = :status, updated_at = $nowExpr WHERE id = :id");
    $success = $stmt->execute([':status' => $newStatus, ':id' => $petId]);

    if (!$success) {
        $errorInfo = $stmt->errorInfo();
        throw new Exception('Error al actualizar: [' . $errorInfo[0] . '] ' . $errorInfo[2]);
    }

    $result['ok']      = true;
    $result['message'] = 'Estado actualizado correctamente.';

} catch (PDOException $e) {
    error_log('clientes_peludos update_pet_status database error: ' . $e->getMessage());
    $result['error'] = 'Error de base de datos: ' . $e->getMessage();
} catch (Throwable $e) {
    error_log('clientes_peludos update_pet_status error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
