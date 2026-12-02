<?php
/**
 * CORECONS · D2 CRM — Crea una TAREA de seguimiento para una oportunidad:
 * interacción tipo 'tarea' con fecha programada en el timeline del lead/cliente
 * asociado + notificación al agente responsable.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/helpers.php';

$id     = (int)($_POST['id'] ?? $_POST['oportunidad_id'] ?? 0);
$titulo = trim((string)($_POST['titulo'] ?? ''));
$fecha  = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$detalle = trim((string)($_POST['detalle'] ?? '')) ?: null;

$opp = $id > 0 ? go_fetch('go_oportunidades', $id) : null;
if (!$opp) return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if ($titulo === '') return go_action_respond(['ok' => false, 'msg' => 'Indica el título de la tarea.', 'type' => 'error', 'errors' => ['titulo' => 'El título es obligatorio.']]);

try {
    // El timeline 360 admite entity lead|cliente: usamos el lead origen si existe,
    // si no el cliente; siempre con client_id redundante para el 360 del cliente.
    $entityType = !empty($opp['lead_id']) ? 'lead' : 'cliente';
    $entityId   = !empty($opp['lead_id']) ? (int)$opp['lead_id'] : (int)($opp['client_id'] ?? 0);
    if ($entityId <= 0) return go_action_respond(['ok' => false, 'msg' => 'La oportunidad no tiene lead ni cliente asociado.', 'type' => 'error']);

    $pdo->prepare("INSERT INTO go_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, user_id)
                   VALUES (?, ?, ?, 'tarea', ?, ?, ?, ?)")
        ->execute([$entityType, $entityId, $opp['client_id'] ?: null, $titulo,
                   ($detalle !== null ? $detalle . ' · ' : '') . 'Seguimiento de «' . $opp['nombre'] . '»', $fecha, go_current_user_id()]);
    go_audit('crm', 'go_oportunidades', $id, 'tarea', 'titulo', null, $titulo);
    go_notify((int)($opp['agente_id'] ?: go_current_user_id()), 'crm', 'Tarea de seguimiento',
        $titulo . ' — ' . go_date_es($fecha) . ' («' . $opp['nombre'] . '»)', 'router.php?view=obras_pipeline');

    // Tarea REAL en el módulo de tareas del core (crm_core.tasks): además del
    // apunte del timeline, para que aparezca y se gestione en Tareas del CRM.
    $coreTaskTable = go_core_task_create([
        'titulo'     => $titulo,
        'detalle'    => 'Seguimiento de la oportunidad «' . $opp['nombre'] . '»' . ($detalle !== null ? ' · ' . $detalle : ''),
        'fecha'      => $fecha,
        'user_id'    => (int)($opp['agente_id'] ?: go_current_user_id()),
        'client_id'  => (int)($opp['client_id'] ?? 0) ?: null,
        'created_by' => go_current_user_id(),
    ]);
} catch (Throwable $e) {
    return go_action_respond(['ok' => false, 'msg' => 'Error al crear la tarea: ' . $e->getMessage(), 'type' => 'error']);
}

return go_action_respond(['ok' => true, 'msg' => $coreTaskTable !== null
    ? 'Tarea creada en el módulo de tareas del CRM para el ' . go_date_es($fecha) . '.'
    : 'Tarea de seguimiento creada para el ' . go_date_es($fecha) . ' (módulo de tareas del core no disponible: registrada en el timeline).',
    'type' => 'success']);
