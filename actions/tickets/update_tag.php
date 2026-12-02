<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Etiqueta inválida.'];
}
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
}
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}

try {
    $stmt = $pdo->prepare('SELECT id FROM ticket_tags WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $stmt->execute([':name' => $name, ':id' => $id]);
    if ((int) $stmt->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe otra etiqueta con ese nombre.'];
    }

    $update = $pdo->prepare('UPDATE ticket_tags SET name = :name, color = :color WHERE id = :id');
    $update->execute([':name' => $name, ':color' => $color, ':id' => $id]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('ticket update_tag error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la etiqueta.'];
}

