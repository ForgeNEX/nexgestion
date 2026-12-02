<?php
require_once __DIR__ . '/_guard.php';
$guard = elearning_action_bootstrap(__FILE__, ['elearning_panel.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_elearning_courses WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true, 'message' => 'Curso eliminado correctamente.'];
} catch (Throwable $e) {
    error_log('elearning delete_course error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el curso.'];
}