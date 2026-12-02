<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$name = trim((string) ($_POST['name'] ?? ''));
$slugRaw = trim((string) ($_POST['slug'] ?? ''));
$slug = strtolower(preg_replace('/[^a-z0-9_]+/', '_', $slugRaw));
$slug = trim($slug, '_');

if ($name === '' || $slug === '') {
    return ['ok' => false, 'error' => 'Nombre y slug del paso son obligatorios.'];
}
if (mb_strlen($name, 'UTF-8') > 80) {
    $name = mb_substr($name, 0, 80, 'UTF-8');
}

try {
    $dupName = $pdo->prepare('SELECT id FROM task_steps WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $dupName->execute([':name' => $name]);
    if ((int) ($dupName->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe un paso con ese nombre.'];
    }

    $dupSlug = $pdo->prepare('SELECT id FROM task_steps WHERE slug = :slug LIMIT 1');
    $dupSlug->execute([':slug' => $slug]);
    if ((int) ($dupSlug->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe un paso con ese slug.'];
    }

    $nextOrder = (int) ($pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM task_steps')->fetchColumn() ?: 1);
    $stmt = $pdo->prepare('INSERT INTO task_steps (slug, name, sort_order, is_active, created_at, updated_at) VALUES (:slug, :name, :sort_order, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([':slug' => $slug, ':name' => $name, ':sort_order' => $nextOrder]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error al crear paso de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el paso.'];
}
