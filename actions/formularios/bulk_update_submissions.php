<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_submissions.editar', 'formularios_submissions.eliminar', 'formularios_submissions.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$rawIds = trim((string) ($_POST['ids_json'] ?? ''));
$status = trim((string) ($_POST['status'] ?? ''));
$archive = (int) ($_POST['archive'] ?? 0) === 1;
$assignedProvided = array_key_exists('assigned_user_id', $_POST);
$assignedUserId = $assignedProvided ? (int) ($_POST['assigned_user_id'] ?? 0) : null;
$currentUserId = (int) (($GLOBALS['current_user']['id'] ?? 0));
$currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : ($GLOBALS['current_user'] ?? null);
$permissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);

if ($rawIds === '') {
    return ['ok' => false, 'msg' => 'No se recibieron respuestas.', 'type' => 'error'];
}

$decodedIds = json_decode($rawIds, true);
if (!is_array($decodedIds)) {
    return ['ok' => false, 'msg' => 'La selección no es válida.', 'type' => 'error'];
}

$ids = array_values(array_unique(array_filter(array_map(static fn($id): int => (int) $id, $decodedIds), static fn(int $id): bool => $id > 0)));
if ($ids === []) {
    return ['ok' => false, 'msg' => 'No se seleccionaron respuestas válidas.', 'type' => 'error'];
}

if ($archive && !$permissions['submissions_delete'] && !$permissions['submissions_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para archivar respuestas.', 'type' => 'error'];
}

if (($status !== '' || $assignedProvided) && !$permissions['submissions_edit'] && !$permissions['submissions_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para editar respuestas.', 'type' => 'error'];
}

if (!$archive && $status === '' && !$assignedProvided) {
    return ['ok' => false, 'msg' => 'No se indicó ninguna acción masiva.', 'type' => 'error'];
}

$updated = 0;

try {
    foreach ($ids as $id) {
        if ($archive) {
            $stmt = $pdo->prepare('UPDATE mod_form_submissions SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute([':id' => $id]);
            $updated += $stmt->rowCount() > 0 ? 1 : 0;
            continue;
        }

        $payload = [];
        if ($status !== '') {
            $payload['status'] = $status;
        }
        if ($assignedProvided) {
            $payload['assigned_user_id'] = $assignedUserId;
        }
        if ($payload !== [] && formularios_update_submission_meta($pdo, $id, $payload, $currentUserId)) {
            $updated++;
        }
    }

    return [
        'ok' => true,
        'msg' => $archive
            ? ('Se archivaron ' . $updated . ' respuesta(s).')
            : ('Se actualizaron ' . $updated . ' respuesta(s).'),
        'updated' => $updated,
    ];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo completar la acción masiva.', 'error' => $e->getMessage(), 'type' => 'error'];
}
