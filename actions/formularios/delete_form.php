<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_manage.eliminar', 'formularios_manage.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Formulario no válido.', 'type' => 'error'];
}

try {
    $stmt = $pdo->prepare('UPDATE mod_forms SET deleted_at = CURRENT_TIMESTAMP, status = :status WHERE id = :id');
    $stmt->execute([
        ':status' => 'archived',
        ':id' => $id,
    ]);

    return ['ok' => true, 'msg' => 'Formulario archivado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo archivar el formulario.', 'error' => $e->getMessage(), 'type' => 'error'];
}
