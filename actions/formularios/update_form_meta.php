<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_manage.editar', 'formularios_manage.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? ''));
$ownerUserId = isset($_POST['owner_user_id']) ? (int) $_POST['owner_user_id'] : 0;
$currentUserId = (int) (($GLOBALS['current_user']['id'] ?? 0));
$currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : ($GLOBALS['current_user'] ?? null);
$permissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);

if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Formulario no válido.', 'type' => 'error'];
}

if ($status !== '' && !$permissions['manage_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para cambiar el estado del formulario.', 'type' => 'error'];
}

if (isset($_POST['owner_user_id']) && !$permissions['manage_edit'] && !$permissions['manage_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para reasignar formularios.', 'type' => 'error'];
}

try {
    $before = formularios_get_form($pdo, $id);
    if (!formularios_update_form_meta($pdo, $id, [
        'status' => $status,
        'owner_user_id' => $ownerUserId,
        'updated_by' => $currentUserId,
    ])) {
        return ['ok' => false, 'msg' => 'No se pudo actualizar el formulario.', 'type' => 'error'];
    }

    $after = formularios_webhook_form_payload($pdo, $id);
    formularios_fire_webhook_event('form.updated', [
        'form' => $after,
        'actor_user_id' => $currentUserId,
    ]);
    if (($before['status'] ?? '') !== 'published' && ($after['status'] ?? '') === 'published') {
        formularios_fire_webhook_event('form.published', [
            'form' => $after,
            'actor_user_id' => $currentUserId,
        ]);
    }

    return ['ok' => true, 'msg' => 'Formulario actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo actualizar el formulario.', 'error' => $e->getMessage(), 'type' => 'error'];
}
