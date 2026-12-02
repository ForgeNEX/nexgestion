<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_finanzas.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Actualizar estado de pago del alumno
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$studentId = (int)($_POST['student_id'] ?? 0);
$status = trim($_POST['payment_status'] ?? '');

$validStatuses = ['pagado', 'pendiente', 'fallido'];

if ($studentId > 0 && in_array($status, $validStatuses, true)) {
    try {
        $stmt = $pdo->prepare("UPDATE mod_water_students SET payment_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $studentId]);
        
        $module_action_result = [
            'ok' => true,
            'message' => 'Estado de pago actualizado correctamente.'
        ];
    } catch (Throwable $e) {
        $module_action_result = [
            'ok' => false,
            'error' => 'Error al actualizar: ' . $e->getMessage()
        ];
    }
} else {
    $module_action_result = ['ok' => false, 'error' => 'Datos inválidos.'];
}

return $module_action_result;
