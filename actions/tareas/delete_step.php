<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Paso no válido.'];
}

try {
    $count = (int) ($pdo->query('SELECT COUNT(*) FROM task_steps WHERE is_active = 1')->fetchColumn() ?: 0);
    $current = $pdo->prepare('SELECT is_active FROM task_steps WHERE id = :id LIMIT 1');
    $current->execute([':id' => $id]);
    $isActive = (int) ($current->fetchColumn() ?: -1);
    if ($isActive < 0) {
        return ['ok' => false, 'error' => 'El paso indicado no existe.'];
    }
    if ($isActive === 1 && $count <= 1) {
        return ['ok' => false, 'error' => 'Debe existir al menos un paso activo.'];
    }

    $fallbackStmt = $pdo->prepare('SELECT id, slug FROM task_steps WHERE id <> :id AND is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 1');
    $fallbackStmt->execute([':id' => $id]);
    $fallback = $fallbackStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($fallback) {
        $stmtTasks = $pdo->prepare('UPDATE tasks SET step_id = :fallback_id, status = :fallback_slug WHERE step_id = :step_id');
        $stmtTasks->execute([
            ':fallback_id' => (int) ($fallback['id'] ?? 0),
            ':fallback_slug' => (string) ($fallback['slug'] ?? 'por_hacer'),
            ':step_id' => $id,
        ]);
    }

    $del = $pdo->prepare('DELETE FROM task_steps WHERE id = :id');
    $del->execute([':id' => $id]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error al eliminar paso de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el paso.'];
}
