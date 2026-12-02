<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_cribado.ejecutar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Desasignar alumno (Mover a excedentes)
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$studentId = (int)($_POST['student_id'] ?? 0);
$sourceBlockId = (int)($_POST['source_block_id'] ?? 0);

if ($studentId > 0 && $sourceBlockId > 0) {
    try {
        $frozen = $pdo->prepare('SELECT is_frozen FROM mod_water_sandbox_blocks WHERE id = :id');
        $frozen->execute([':id' => $sourceBlockId]);
        if ((int) $frozen->fetchColumn() === 1) return ['ok' => false, 'error' => 'Descongela la columna antes de modificarla.'];
        $stmt = $pdo->prepare("DELETE FROM mod_water_sandbox_assignments WHERE student_id = ? AND sandbox_block_id = ?");
        $stmt->execute([$studentId, $sourceBlockId]);
        return ['ok' => true, 'message' => 'Alumno retirado de la propuesta.'];
    } catch (Throwable $e) {
        error_log('school_water unassign sandbox error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo retirar el alumno de la propuesta.'];
    }
}

return ['ok' => false, 'error' => 'Desasignación inválida.'];
