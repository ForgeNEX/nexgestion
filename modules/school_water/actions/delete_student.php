<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_alumnos.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Alumno inválido.'];
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM mod_water_student_contacts WHERE student_id = :id')->execute([':id' => $id]);
    $pdo->prepare('DELETE FROM mod_water_student_links WHERE student_id = :id OR linked_student_id = :id')->execute([':id' => $id]);
    $pdo->prepare('DELETE FROM mod_water_students WHERE id = :id')->execute([':id' => $id]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Alumno eliminado correctamente.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('school_water delete_student error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el alumno.'];
}
