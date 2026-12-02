<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$name = trim((string) ($_POST['name'] ?? ''));
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.'];
}
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}

try {
    $stmt = $pdo->prepare('SELECT id FROM ticket_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $stmt->execute([':name' => $name]);
    if ((int) $stmt->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe una etiqueta con ese nombre.'];
    }

    $insert = $pdo->prepare('INSERT INTO ticket_tags (name, color) VALUES (:name, :color)');
    $insert->execute([':name' => $name, ':color' => $color]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('ticket create_tag error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la etiqueta.'];
}

