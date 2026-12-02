<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$slugRaw = trim((string) ($_POST['slug'] ?? ''));
$slug = strtolower(preg_replace('/[^a-z0-9_]+/', '_', $slugRaw));
$slug = trim($slug, '_');
$isActive = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;
$sortOrder = max(0, (int) ($_POST['sort_order'] ?? 0));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Paso no válido.'];
}
if ($name === '' || $slug === '') {
    return ['ok' => false, 'error' => 'Nombre y slug del paso son obligatorios.'];
}
if (mb_strlen($name, 'UTF-8') > 80) {
    $name = mb_substr($name, 0, 80, 'UTF-8');
}

try {
    $exists = $pdo->prepare('SELECT id FROM task_steps WHERE id = :id LIMIT 1');
    $exists->execute([':id' => $id]);
    if (!(bool) $exists->fetchColumn()) {
        return ['ok' => false, 'error' => 'El paso indicado no existe.'];
    }

    $dupName = $pdo->prepare('SELECT id FROM task_steps WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $dupName->execute([':name' => $name, ':id' => $id]);
    if ((int) ($dupName->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe otro paso con ese nombre.'];
    }

    $dupSlug = $pdo->prepare('SELECT id FROM task_steps WHERE slug = :slug AND id <> :id LIMIT 1');
    $dupSlug->execute([':slug' => $slug, ':id' => $id]);
    if ((int) ($dupSlug->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe otro paso con ese slug.'];
    }

    $stmt = $pdo->prepare('UPDATE task_steps SET slug = :slug, name = :name, sort_order = :sort_order, is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $id, ':slug' => $slug, ':name' => $name, ':sort_order' => $sortOrder, ':is_active' => $isActive]);

    if ($isActive === 1) {
        $sync = $pdo->prepare('UPDATE tasks SET status = :slug WHERE step_id = :step_id');
        $sync->execute([':slug' => $slug, ':step_id' => $id]);
    }

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error al actualizar paso de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el paso.'];
}
