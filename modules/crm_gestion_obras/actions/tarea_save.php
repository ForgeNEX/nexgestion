<?php
/**
 * CORECONS · Alta/edición de tarea de obra (go_tareas): título, descripción,
 * responsable (go_trabajadores), prioridad, fecha límite, recursos.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? go_fetch('go_tareas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La tarea no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
if (!go_fetch('go_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$titulo = trim((string)($_POST['titulo'] ?? ''));
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$resp   = (int)($_POST['responsable_id'] ?? 0) ?: null;
$prio   = (string)($_POST['prioridad'] ?? 'media');
if (!isset(go_prioridades()[$prio])) $prio = 'media';
$limite = trim((string)($_POST['fecha_limite'] ?? '')) ?: null;
$estado = (string)($_POST['estado'] ?? ($prev['estado'] ?? 'pendiente'));
if (!isset(go_estados_tarea()[$estado])) $estado = 'pendiente';
$rec    = trim((string)($_POST['recursos'] ?? '')) ?: null;

if ($titulo === '') return ['ok' => false, 'errors' => ['titulo' => 'El título es obligatorio.'], 'old' => $_POST];
if ($resp !== null && !go_fetch('go_trabajadores', $resp)) $resp = null;

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE go_tareas SET titulo=?, descripcion=?, responsable_id=?, prioridad=?, fecha_limite=?, estado=?, recursos=? WHERE id=?')
            ->execute([$titulo, $desc, $resp, $prio, $limite, $estado, $rec, $id]);
        go_audit('obras', 'go_tareas', $id, 'editar');
    } else {
        $pdo->prepare('INSERT INTO go_tareas (obra_id, titulo, descripcion, responsable_id, prioridad, fecha_limite, estado, recursos) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$obraId, $titulo, $desc, $resp, $prio, $limite, $estado, $rec]);
        $id = (int)$pdo->lastInsertId();
        go_audit('obras', 'go_tareas', $id, 'crear');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la tarea: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Tarea «' . $titulo . '» guardada.', 'type' => 'success'];
