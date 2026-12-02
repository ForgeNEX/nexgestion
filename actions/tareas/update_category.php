<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$isActive = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;
$sortOrder = max(0, (int) ($_POST['sort_order'] ?? 0));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la categoría es obligatorio.'];
}
if (mb_strlen($name, 'UTF-8') > 80) {
    $name = mb_substr($name, 0, 80, 'UTF-8');
}

try {
    $exists = $pdo->prepare('SELECT id FROM task_categories WHERE id = :id LIMIT 1');
    $exists->execute([':id' => $id]);
    if (!(bool) $exists->fetchColumn()) {
        return ['ok' => false, 'error' => 'La categoría indicada no existe.'];
    }

    $dup = $pdo->prepare('SELECT id FROM task_categories WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $dup->execute([':name' => $name, ':id' => $id]);
    if ((int) ($dup->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe otra categoría con ese nombre.'];
    }

    $stmt = $pdo->prepare('UPDATE task_categories SET name = :name, sort_order = :sort_order, is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $id, ':name' => $name, ':sort_order' => $sortOrder, ':is_active' => $isActive]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error al actualizar categoría de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la categoría.'];
}
