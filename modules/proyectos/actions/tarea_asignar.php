<?php
/**
 * PROYECTOS · actions/tarea_asignar.php — reasigna una tarea (id + user_id).
 * Valida que el usuario exista, actualiza, notifica al nuevo asignado (link al
 * cronograma), crea tarea espejo en el core (pj_core_task_create; si crea,
 * nota 'sync_core' en auditoría) y audita responsable old/new. JSON-friendly.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.editar'], ['POST']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/plan.php';

$pdo    = $GLOBALS['pdo'];
$id     = (int)($_POST['id'] ?? 0);
$userId = (int)($_POST['user_id'] ?? 0);

$t = $id > 0 ? pj_fetch('pj_tareas', $id) : null;
if (!$t) {
    return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];
}
$users = pj_users_options();
if ($userId <= 0 || !isset($users[$userId])) {
    return ['ok' => false, 'msg' => 'El usuario indicado no existe.', 'type' => 'error'];
}
if ((int)$t['asignado_user_id'] === $userId) {
    return ['ok' => true, 'msg' => 'La tarea ya estaba asignada a ' . $users[$userId] . '.'];
}

try {
    $pdo->prepare('UPDATE pj_tareas SET asignado_user_id = ?, updated_at = ? WHERE id = ?')
        ->execute([$userId, date('Y-m-d H:i:s'), $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al reasignar: ' . $e->getMessage(), 'type' => 'error'];
}

$pid = (int)$t['proyecto_id'];
$proyecto = pj_fetch('pj_proyectos', $pid);

pj_notify($userId, 'info',
    'Se te ha asignado la tarea «' . $t['titulo'] . '»',
    'Proyecto: ' . (string)($proyecto['nombre'] ?? '#' . $pid)
        . (!empty($t['fecha_limite']) ? ' · Fecha límite ' . pj_date_es($t['fecha_limite']) : ''),
    'router.php?view=proyectos_cronograma&pid=' . $pid);

$tablaCore = pj_core_task_create([
    'titulo'     => '[Proyecto] ' . $t['titulo'],
    'detalle'    => 'Tarea reasignada del proyecto «' . (string)($proyecto['nombre'] ?? '#' . $pid) . '» (módulo Proyectos).',
    'fecha'      => $t['fecha_limite'] ?: null,
    'user_id'    => $userId,
    'client_id'  => (int)($proyecto['client_id'] ?? 0) ?: null,
    'created_by' => pj_current_user_id(),
]);
if ($tablaCore !== null) {
    pj_audit($pid, 'pj_tareas', $id, 'sync_core', 'tarea_espejo', null, 'Creada tarea espejo en el core (tabla ' . $tablaCore . ')');
}

pj_audit($pid, 'pj_tareas', $id, 'asignar', 'responsable',
    !empty($t['asignado_user_id']) ? ($users[(int)$t['asignado_user_id']] ?? ('#' . $t['asignado_user_id'])) : '—',
    $users[$userId]);

return ['ok' => true, 'type' => 'success', 'user_id' => $userId,
        'msg' => 'Tarea «' . $t['titulo'] . '» asignada a ' . $users[$userId] . '.'];
