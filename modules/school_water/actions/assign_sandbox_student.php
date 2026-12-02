<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_cribado.ejecutar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Asignar alumno a bloque sandbox
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$studentId = (int)($_POST['student_id'] ?? 0);
$targetBlockId = (int)($_POST['target_block_id'] ?? 0);
$sourceBlockId = (int)($_POST['source_block_id'] ?? 0);

if ($studentId > 0 && $targetBlockId > 0) {
    try {
        $pdo->beginTransaction();
        $frozenCheck = $pdo->prepare('SELECT COUNT(*) FROM mod_water_sandbox_blocks WHERE id IN (:target_id, :source_id) AND is_frozen = 1');
        $frozenCheck->execute([':target_id' => $targetBlockId, ':source_id' => $sourceBlockId > 0 ? $sourceBlockId : $targetBlockId]);
        if ((int) $frozenCheck->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Descongela la columna antes de modificarla manualmente.'];
        }
        
        // Si venía de otro bloque del sandbox, se elimina
        if ($sourceBlockId > 0) {
            $stmt = $pdo->prepare("DELETE FROM mod_water_sandbox_assignments WHERE student_id = ? AND sandbox_block_id = ?");
            $stmt->execute([$studentId, $sourceBlockId]);
        }
        
        // Verifica si ya existe en el target
        $stmtCheck = $pdo->prepare("SELECT 1 FROM mod_water_sandbox_assignments WHERE student_id = ? AND sandbox_block_id = ?");
        $stmtCheck->execute([$studentId, $targetBlockId]);
        
        if (!$stmtCheck->fetchColumn()) {
            $stmtInsert = $pdo->prepare("INSERT INTO mod_water_sandbox_assignments (sandbox_block_id, student_id) VALUES (?, ?)");
            $stmtInsert->execute([$targetBlockId, $studentId]);
        }
        
        $pdo->commit();
        return ['ok' => true, 'message' => 'Alumno asignado a la propuesta.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('school_water assign sandbox error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo asignar el alumno a la propuesta.'];
    }
}

return ['ok' => false, 'error' => 'Asignación inválida.'];
