<?php
/**
 * NEX Obras · gob_seguimientos — Crea una TAREA de seguimiento para una oportunidad:
 * interacción tipo 'tarea' con fecha programada en el timeline del lead/cliente
 * asociado + notificación al agente responsable.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? $_POST['oportunidad_id'] ?? 0);
$titulo = trim((string)($_POST['titulo'] ?? ''));
$fecha  = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$detalle = trim((string)($_POST['detalle'] ?? '')) ?: null;

$opp = $id > 0 ? gob_fetch('gob_oportunidades', $id) : null;
if (!$opp) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no existe.', 'type' => 'error']);
if ($titulo === '') return gob_action_respond(['ok' => false, 'msg' => 'Indica el título de la tarea.', 'type' => 'error', 'errors' => ['titulo' => 'El título es obligatorio.']]);

try {
    // El timeline 360 admite entity lead|cliente: usamos el lead origen si existe,
    // si no el cliente; siempre con client_id redundante para el 360 del cliente.
    $entityType = !empty($opp['lead_id']) ? 'lead' : 'cliente';
    $entityId   = !empty($opp['lead_id']) ? (int)$opp['lead_id'] : (int)($opp['client_id'] ?? 0);
    if ($entityId <= 0) return gob_action_respond(['ok' => false, 'msg' => 'La oportunidad no tiene lead ni cliente asociado.', 'type' => 'error']);

    // Apunte en el timeline 360 (gob_interacciones es de gob_clientes360): omitir sin error si falta
    if (gob_table_exists($pdo, 'gob_interacciones')) {
        $pdo->prepare("INSERT INTO gob_interacciones (entity_type, entity_id, client_id, tipo, titulo, detalle, fecha, user_id)
                       VALUES (?, ?, ?, 'tarea', ?, ?, ?, ?)")
            ->execute([$entityType, $entityId, $opp['client_id'] ?: null, $titulo,
                       ($detalle !== null ? $detalle . ' · ' : '') . 'Seguimiento de «' . $opp['nombre'] . '»', $fecha, gob_current_user_id()]);
    }
    gob_audit('crm', 'gob_oportunidades', $id, 'tarea', 'titulo', null, $titulo);
    gob_notify((int)($opp['agente_id'] ?: gob_current_user_id()), 'crm', 'Tarea de seguimiento',
        $titulo . ' — ' . gob_date_es($fecha) . ' («' . $opp['nombre'] . '»)', 'router.php?view=gobs_pipeline');

    // Tarea REAL en el módulo de tareas del core (crm_core.tasks): además del
    // apunte del timeline, para que aparezca y se gestione en Tareas del CRM.
    $coreTaskTable = gob_core_task_create([
        'titulo'     => $titulo,
        'detalle'    => 'Seguimiento de la oportunidad «' . $opp['nombre'] . '»' . ($detalle !== null ? ' · ' . $detalle : ''),
        'fecha'      => $fecha,
        'user_id'    => (int)($opp['agente_id'] ?: gob_current_user_id()),
        'client_id'  => (int)($opp['client_id'] ?? 0) ?: null,
        'created_by' => gob_current_user_id(),
    ]);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al crear la tarea: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'msg' => $coreTaskTable !== null
    ? 'Tarea creada en el módulo de tareas del CRM para el ' . gob_date_es($fecha) . '.'
    : 'Tarea de seguimiento creada para el ' . gob_date_es($fecha) . ' (módulo de tareas del core no disponible: registrada en el timeline).',
    'type' => 'success']);
