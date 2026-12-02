<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.eliminar', 'formularios_submissions.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Respuesta no válida.', 'type' => 'error'];
}

try {
    $stmt = $pdo->prepare('UPDATE mod_form_submissions SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $id]);

    return ['ok' => true, 'msg' => 'Respuesta archivada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo archivar la respuesta.', 'error' => $e->getMessage(), 'type' => 'error'];
}
