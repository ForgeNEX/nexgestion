<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Etiqueta inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM ticket_tags WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('ticket delete_tag error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la etiqueta.'];
}

