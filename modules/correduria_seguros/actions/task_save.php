<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_calendario.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TAREAS · crear/editar desde el modal (csPost → JSON {ok,id,msg}).
 * POST id=0|N + title (obligatorio), description, task_type, priority, status,
 * assigned_to (debe existir), client_id, due_date (YYYY-MM-DD), due_time
 * (HH:MM), recurrence. En edición solo toca los campos presentes en el POST
 * (los vínculos policy/siniestro/prospect creados por otros módulos se
 * conservan). Error → {ok:false,errors,old}.
 */
require_once __DIR__ . '/../includes/mod_tareas.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$title = $in('title');
if ($title === '') $errors['title'] = 'El título es obligatorio.';

$type = $in('task_type');
if (!isset(cs_task_types()[$type])) $type = 'gestion';
$priority = $in('priority');
if (!isset(cs_priorities()[$priority])) $priority = 'media';
$status = $in('status');
if (!isset(cs_task_statuses()[$status])) $status = 'pendiente';
$recurrence = $in('recurrence');
if (!isset(cs_task_recurrences()[$recurrence])) $recurrence = 'none';

$assigned = (int)($_POST['assigned_to'] ?? 0);
if ($assigned > 0 && !cs_fetch('cs_agents', $assigned, true)) {
    $errors['assigned_to'] = 'El agente asignado no existe.';
}

$clientId = (int)($_POST['client_id'] ?? 0);
if ($clientId > 0 && !cs_fetch('cs_clients', $clientId)) {
    $errors['client_id'] = 'El cliente vinculado no existe.';
}

$due = $in('due_date');
if ($due !== '') {
    $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $due, $mm) && checkdate((int)$mm[2], (int)$mm[3], (int)$mm[1]);
    if (!$ok) $errors['due_date'] = 'Fecha no válida.';
}

$time = $in('due_time');
if ($time !== '') {
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:\d{2})?$/', $time)) $time = substr($time, 0, 5);
    else $errors['due_time'] = 'Hora no válida (formato HH:MM).';
}
if ($time !== '' && $due === '' && !isset($errors['due_time'])) {
    $errors['due_time'] = 'Indica también la fecha límite.';
}

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$data = [
    'title'       => $title,
    'description' => $in('description') ?: null,
    'task_type'   => $type,
    'priority'    => $priority,
    'status'      => $status,
    'assigned_to' => $assigned > 0 ? $assigned : null,
    'due_date'    => $due ?: null,
    'due_time'    => $time ?: null,
    'recurrence'  => $recurrence,
];
if (array_key_exists('client_id', $_POST))   $data['client_id']   = $clientId > 0 ? $clientId : null;
if (array_key_exists('reminder_at', $_POST)) $data['reminder_at'] = $in('reminder_at') ?: null;

if ($id > 0) {
    $before = cs_fetch('cs_tasks', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Tarea no encontrada.', 'type' => 'error'];

    // Coherencia de completed_at con el estado
    if ($status === 'completada' && $before['status'] !== 'completada') {
        $data['completed_at'] = date('Y-m-d H:i:s');
    } elseif ($status !== 'completada' && $before['status'] === 'completada') {
        $data['completed_at'] = null;
    }

    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_tasks SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('tareas', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $newId = $id;
    $msg = 'Tarea actualizada correctamente.';
} else {
    $newId = cs_task_create($data + ['client_id' => $clientId > 0 ? $clientId : null]);
    cs_audit('tareas', $newId, 'crear', null, null, $title);
    $msg = 'Tarea «' . $title . '» creada.';
}

return ['ok' => true, 'id' => $newId, 'msg' => $msg];
