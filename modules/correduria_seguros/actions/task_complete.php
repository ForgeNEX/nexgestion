<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_calendario.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TAREAS · completar con {id} simple (contrato usado por cliente_detalle.php
 * y el dashboard vía csPost). Marca completada + completed_at; si la tarea es
 * recurrente crea la siguiente ocurrencia (+1 día/semana/mes) y lo indica en
 * el msg. Si ya estaba completada, la reabre (los checkboxes de las fichas
 * disparan onchange también al desmarcar).
 */
require_once __DIR__ . '/../includes/mod_tareas.php';

cs_require('editar');
$id = (int)($_POST['id'] ?? 0);
$t = cs_fetch('cs_tasks', $id);
if (!$t) return ['ok' => false, 'msg' => 'Tarea no encontrada.', 'type' => 'error'];

if ($t['status'] === 'completada') {
    $pdo->prepare("UPDATE cs_tasks SET status = 'pendiente', completed_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$id]);
    cs_audit('tareas', $id, 'reabrir', 'status', 'completada', 'pendiente');
    return ['ok' => true, 'id' => $id, 'msg' => 'Tarea «' . $t['title'] . '» reabierta.'];
}

$pdo->prepare("UPDATE cs_tasks SET status = 'completada', completed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$id]);
cs_audit('tareas', $id, 'completar', 'status', $t['status'], 'completada');
$msg = 'Tarea «' . $t['title'] . '» completada.';

// Recurrencia: siguiente ocurrencia a partir de la fecha límite (o de hoy)
$nextId = null;
$steps = ['diaria' => '+1 day', 'semanal' => '+1 week', 'mensual' => '+1 month'];
if (isset($steps[$t['recurrence'] ?? 'none'])) {
    $base = $t['due_date'] ?: date('Y-m-d');
    $next = date('Y-m-d', strtotime($base . ' ' . $steps[$t['recurrence']]));
    $nextId = cs_task_create([
        'title'        => $t['title'],
        'description'  => $t['description'],
        'task_type'    => $t['task_type'],
        'priority'     => $t['priority'],
        'status'       => 'pendiente',
        'assigned_to'  => $t['assigned_to'] ?: null,
        'created_by'   => $t['created_by'] ?: (int)($_SESSION['user_id'] ?? 1),
        'client_id'    => $t['client_id'] ?: null,
        'policy_id'    => $t['policy_id'] ?: null,
        'siniestro_id' => $t['siniestro_id'] ?: null,
        'prospect_id'  => $t['prospect_id'] ?: null,
        'due_date'     => $next,
        'due_time'     => $t['due_time'] ?: null,
        'reminder_at'  => $t['reminder_at'] ? date('Y-m-d H:i:s', strtotime($t['reminder_at'] . ' ' . $steps[$t['recurrence']])) : null,
        'recurrence'   => $t['recurrence'],
    ]);
    cs_audit('tareas', $nextId, 'crear', 'recurrence', null, 'Siguiente ocurrencia de #' . $id);
    $msg .= ' Al ser recurrente (' . strtolower(cs_task_recurrences()[$t['recurrence']]) . '), se ha creado la siguiente ocurrencia para el ' . cs_date_es($next) . '.';
}

return ['ok' => true, 'id' => $id, 'next_id' => $nextId, 'msg' => $msg];
