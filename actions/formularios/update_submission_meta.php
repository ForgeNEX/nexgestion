<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.editar', 'formularios_submissions.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? ''));
$assignedUserId = isset($_POST['assigned_user_id']) ? (int) $_POST['assigned_user_id'] : 0;
$currentUserId = (int) (($GLOBALS['current_user']['id'] ?? 0));
$currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : ($GLOBALS['current_user'] ?? null);
$permissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);

if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Respuesta no válida.', 'type' => 'error'];
}

if ($status !== '' && !$permissions['submissions_edit'] && !$permissions['submissions_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para cambiar el estado de la respuesta.', 'type' => 'error'];
}

if (isset($_POST['assigned_user_id']) && !$permissions['submissions_edit'] && !$permissions['submissions_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para asignar respuestas.', 'type' => 'error'];
}

try {
    $payload = [];
    if (array_key_exists('status', $_POST)) {
        $payload['status'] = $status;
    }
    if (array_key_exists('assigned_user_id', $_POST)) {
        $payload['assigned_user_id'] = $assignedUserId;
    }

    if (!formularios_update_submission_meta($pdo, $id, $payload, $currentUserId)) {
        return ['ok' => false, 'msg' => 'No se pudo actualizar la respuesta.', 'type' => 'error'];
    }

    return ['ok' => true, 'msg' => 'Respuesta actualizada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo actualizar la respuesta.', 'error' => $e->getMessage(), 'type' => 'error'];
}
