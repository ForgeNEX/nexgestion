<?php
/**
 * PROYECTOS · actions/equipo_reasignar.php — reasigna una tarea a otra persona
 * desde el panel de distribución de carga (tarea_id + user_id destino).
 * Valida el usuario, actualiza pj_tareas.asignado_user_id, notifica al nuevo
 * responsable (link al cronograma), crea tarea espejo en el core
 * (pj_core_task_create; nota 'sync_core' en auditoría si se crea) y audita el
 * cambio de responsable (old/new). JSON-friendly (array return).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_equipo.editar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$tareaId = (int)($_POST['tarea_id'] ?? $_POST['id'] ?? 0);
$userId  = (int)($_POST['user_id'] ?? 0);

$t = $tareaId > 0 ? pj_fetch('pj_tareas', $tareaId) : null;
if (!$t) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'La tarea no existe.'];
}
$users = pj_users_options();
if ($userId <= 0 || !isset($users[$userId])) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'El usuario destino no existe.'];
}
$prevUser = (int)($t['asignado_user_id'] ?? 0);
if ($prevUser === $userId) {
    return ['ok' => true, 'type' => 'info', 'user_id' => $userId,
            'msg' => 'La tarea ya estaba asignada a ' . $users[$userId] . '.'];
}

try {
    $pdo->prepare('UPDATE pj_tareas SET asignado_user_id = ?, updated_at = ? WHERE id = ?')
        ->execute([$userId, date('Y-m-d H:i:s'), $tareaId]);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al reasignar: ' . $e->getMessage()];
}

$pid      = (int)$t['proyecto_id'];
$proyecto = pj_fetch('pj_proyectos', $pid);
$nombreProyecto = (string)($proyecto['nombre'] ?? '#' . $pid);

pj_notify($userId, 'info',
    'Se te ha reasignado la tarea «' . $t['titulo'] . '»',
    'Proyecto: ' . $nombreProyecto
        . (!empty($t['fecha_limite']) ? ' · Fecha límite ' . pj_date_es($t['fecha_limite']) : ''),
    'router.php?view=proyectos_cronograma&pid=' . $pid);

$tablaCore = pj_core_task_create([
    'titulo'     => '[Proyecto] ' . $t['titulo'],
    'detalle'    => 'Tarea reasignada del proyecto «' . $nombreProyecto . '» (módulo Proyectos).',
    'fecha'      => $t['fecha_limite'] ?: null,
    'user_id'    => $userId,
    'client_id'  => (int)($proyecto['client_id'] ?? 0) ?: null,
    'created_by' => pj_current_user_id(),
]);
if ($tablaCore !== null) {
    pj_audit($pid, 'pj_tareas', $tareaId, 'sync_core', 'tarea_espejo', null, 'Creada tarea espejo en el core (tabla ' . $tablaCore . ')');
}

pj_audit($pid, 'pj_tareas', $tareaId, 'reasignar', 'responsable',
    $prevUser > 0 ? ($users[$prevUser] ?? ('#' . $prevUser)) : '—',
    $users[$userId]);

return ['ok' => true, 'type' => 'success', 'user_id' => $userId,
        'msg' => 'Tarea «' . $t['titulo'] . '» reasignada a ' . $users[$userId] . '.'];
