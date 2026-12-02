<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}

try {
    $stmt = $pdo->prepare('UPDATE tasks SET category_id = NULL WHERE category_id = :id');
    $stmt->execute([':id' => $id]);

    $del = $pdo->prepare('DELETE FROM task_categories WHERE id = :id');
    $del->execute([':id' => $id]);
    if ((int) $del->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'La categoría indicada no existe.'];
    }

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error al eliminar categoría de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la categoría.'];
}
